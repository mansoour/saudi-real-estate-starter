<?php

namespace App\Services\Telegram\App;

use App\Billing\Entitlements;
use App\Exceptions\ApiException;
use App\Http\Requests\Api\Concerns\ValidatesCalendarDates;
use App\Localization\LocalizedUrls;
use App\Models\ChatContact;
use App\Models\TelegramBot;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramError;
use App\Support\Countries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The member's app (/app) in a Telegram chat: its sections behind buttons ("a:…"), and the
 * forms they open, asked one question at a time ("f:…" for the buttons under a question).
 * A linked member uses the same sections as the website; someone not linked yet is asked
 * to link their account (or start on the website). What is typed into a form is saved through the same
 * services, rules and plan allowances as on the website, and the chat log keeps only which
 * question was answered, never the answer.
 */
class TelegramApp
{
    /** @var array<string, class-string<Section>> */
    public const SECTIONS = [
        'home' => Sections\HomeSection::class,
        'tsk' => Sections\TasksSection::class,
        'dev' => Sections\DevicesSection::class,
        'ai' => Sections\AssistantSection::class,
    ];

    /** A form left part way is let go after this long, so a later question is not taken as an answer. */
    private const FORM_MINUTES = 120;

    /** Choices on one page of a question. */
    private const PER_PAGE = 8;

    /** Longest file accepted (Telegram lets bots fetch up to 20 MB). */
    private const MAX_FILE_KB = 10240;

    private ChatContact $person;

    private TelegramBot $bot;

    public function __construct(
        private readonly LocalizedUrls $urls,
        private readonly TelegramClient $telegram,
        private readonly Entitlements $entitlements,
    ) {}

    public function using(TelegramBot $bot, ChatContact $person): static
    {
        $this->bot = $bot;
        $this->person = $person;

        return $this;
    }

    /** A form is waiting for an answer. */
    public function busy(): bool
    {
        $flow = $this->person->bot_flow;
        if (! $flow) {
            return false;
        }
        if (now()->timestamp - (int) ($flow['since'] ?? 0) > self::FORM_MINUTES * 60) {
            $this->forget();

            return false;
        }

        return true;
    }

    /** What the chat log keeps for an answer typed into the form: the question, not the answer. */
    public function logLine(): string
    {
        $flow = (array) $this->person->bot_flow;
        $field = $this->field($flow);

        return '✎ '.($field?->label ?? __('telegram.app.form_answer'));
    }

    public function forget(): void
    {
        if ($this->person->bot_flow !== null) {
            $this->person->forceFill(['bot_flow' => null])->save();
        }
    }

    /** A screen of the app: "home", or "{section}:{action}:{argument}". */
    public function open(string $path): Screen
    {
        [$key, $action, $argument] = array_pad(explode(':', $path, 3), 3, '');
        $class = self::SECTIONS[$key] ?? null;
        if ($class === null) {
            return $this->open('home');
        }

        $section = app($class)->for($this->person, $this->urls);
        if ($blocked = $this->blocked($section)) {
            return $blocked;
        }

        return $this->run($section, fn () => $this->result($section, $section->show($action, $argument)));
    }

    /** A button under a question ("f:{op}:{value}"). */
    public function press(string $data): Screen
    {
        if (! $this->busy()) {
            return $this->open('home');
        }
        [$op, $value] = array_pad(explode(':', $data, 2), 2, '');
        $flow = (array) $this->person->bot_flow;
        $field = $this->field($flow);
        if ($field === null) {
            return $this->finish($flow);
        }

        return match ($op) {
            'v' => array_key_exists($value, $field->options) || $field->type === 'country' ? $this->answer($flow, $field, $field->type === 'country' ? strtoupper($value) : $field->value($value)) : $this->ask($flow),
            't' => $this->toggle($flow, strtoupper($value)),
            'd' => $this->answer($flow, $field, array_values((array) ($flow['picked'] ?? []))),
            's' => $field->optional ? $this->next($flow) : $this->ask($flow),
            'c' => $this->answer($flow, $field, $field->type === 'countries' ? [] : null),
            'b' => $this->previous($flow),
            'p' => $this->ask([...$flow, 'page' => max(0, (int) $value)]),
            'x' => $this->cancel($flow),
            default => $this->ask($flow),
        };
    }

    /** An answer typed while a form is open. */
    public function typed(string $text): Screen
    {
        $flow = (array) $this->person->bot_flow;
        $field = $this->field($flow);
        if ($field === null) {
            return $this->finish($flow);
        }

        if ($field->type === 'file') {
            return $this->ask($flow, __('telegram.app.form.send_file'));
        }
        if (! $field->typed()) {
            return $this->search($flow, $field, $text);
        }

        $value = $this->read($field, $text);
        if ($value === null) {
            return $this->ask($flow, __('telegram.app.form.invalid.'.$field->type));
        }

        return $this->answer($flow, $field, $value);
    }

    /** The question asked a secret (a passport number): its message is removed once saved. */
    public function secret(): bool
    {
        return (bool) $this->field((array) $this->person->bot_flow)?->secret;
    }

    /**
     * A file sent while a form is open (a document to keep).
     *
     * @param  array<string, mixed>  $document  Telegram's document
     */
    public function file(array $document): Screen
    {
        $flow = (array) $this->person->bot_flow;
        $field = $this->field($flow);
        if ($field?->type !== 'file') {
            return $this->ask($flow);
        }

        $name = (string) ($document['file_name'] ?? 'document');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($extension, ['pdf', 'doc', 'docx'], true) || (int) ($document['file_size'] ?? 0) > self::MAX_FILE_KB * 1024) {
            return $this->ask($flow, __('telegram.app.form.invalid.file', ['size' => self::MAX_FILE_KB / 1024]));
        }

        try {
            $contents = $this->telegram->download($this->bot, (string) ($document['file_id'] ?? ''));
        } catch (TelegramError) {
            return $this->ask($flow, __('telegram.app.form.file_failed'));
        }

        $path = tempnam(sys_get_temp_dir(), 'tg');
        file_put_contents($path, $contents);
        $upload = new UploadedFile($path, $name, (string) ($document['mime_type'] ?? 'application/octet-stream'), null, true);

        try {
            return $this->answer($flow, $field, $upload);
        } finally {
            @unlink($path);
        }
    }

    /**
     * The section asks for a confirmed email, a plan feature or a linked account first.
     */
    private function blocked(Section $section): ?Screen
    {
        $user = $this->person->user;
        if ($user === null && ! $section->forGuests()) {
            return new Screen(
                '<b>'.e(__('telegram.app.link.title')).'</b>'."\n\n".e(__('telegram.app.link.text')),
                [[[__('telegram.bot.buttons.link'), $this->urls->for(route('telegram.connect'), app()->getLocale())]], [[__('telegram.app.buttons.start'), $this->urls->for(route('dashboard', ['path' => 'start']), app()->getLocale())]]],
                __('telegram.app.link.title'),
            );
        }
        if ($user && $section->needsVerifiedEmail() && ! $user->hasVerifiedEmail()) {
            return new Screen(
                '<b>'.e(__('telegram.app.verify.title')).'</b>'."\n\n".e(__('telegram.app.verify.text', ['email' => $user->email])),
                [[[__('telegram.app.buttons.verify'), $this->urls->for(route('verification.notice'), app()->getLocale())]], [[__('telegram.app.buttons.menu'), 'a:home']]],
                __('telegram.app.verify.title'),
            );
        }
        if ($user && ($feature = $section->feature()) && ! $this->entitlements->allows($user, $feature)) {
            return $this->notInPlan();
        }

        return null;
    }

    private function notInPlan(): Screen
    {
        return new Screen(
            '<b>'.e(__('telegram.app.plan.title')).'</b>'."\n\n".e(__('telegram.app.plan.text')),
            [[[__('telegram.bot.buttons.plans_page'), $this->urls->for(route('pricing'), app()->getLocale())]], [[__('telegram.app.buttons.menu'), 'a:home']]],
            __('telegram.app.plan.title'),
        );
    }

    /**
     * Runs a step, turning the app's refusals (a plan limit, a stale edit, something not
     * found) into a short message in the chat.
     *
     * @param  callable(): Screen  $step
     */
    private function run(Section $section, callable $step, ?array $flow = null): Screen
    {
        try {
            return $step();
        } catch (ApiException $exception) {
            $message = (string) __('errors.'.$exception->errorCode, $exception->params);
            if (in_array($exception->errorCode, ['feature_unavailable'], true)) {
                return $this->notInPlan();
            }
            if ($flow !== null && $this->field($flow) !== null) {
                return $this->ask($flow, $message);
            }
            $this->forget();

            return new Screen('⚠️ '.e($message), [[[__('telegram.app.buttons.back'), 'a:'.$section->key()], [__('telegram.app.buttons.menu'), 'a:home']]], 'error');
        } catch (ModelNotFoundException|AuthorizationException|HttpException) {
            $this->forget();

            return new Screen('⚠️ '.e(__('telegram.app.not_found')), [[[__('telegram.app.buttons.back'), 'a:'.$section->key()], [__('telegram.app.buttons.menu'), 'a:home']]], 'error');
        }
    }

    /** A section's answer: a screen, or a form to start. */
    private function result(Section $section, Screen|FormStart $result): Screen
    {
        if ($result instanceof Screen) {
            return $result;
        }

        $all = array_keys($section->fields($result->form, $result->ref, $section->current($result->form, $result->ref)));
        $keys = $result->keys === [] ? $all : array_values(array_intersect($result->keys, $all));
        $flow = ['section' => $section->key(), 'form' => $result->form, 'ref' => $result->ref, 'keys' => $keys, 'all' => $result->keys === [], 'at' => 0, 'data' => [], 'since' => now()->timestamp];

        return $this->ask($this->first($flow));
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function section(array $flow): Section
    {
        return app(self::SECTIONS[$flow['section']] ?? Sections\HomeSection::class)->for($this->person, $this->urls);
    }

    /**
     * Saved values with this form's answers on top.
     *
     * @param  array<string, mixed>  $flow
     * @return array<string, mixed>
     */
    private function values(array $flow, ?Section $section = null): array
    {
        $section ??= $this->section($flow);

        return [...$section->current($flow['form'], $flow['ref']), ...(array) $flow['data']];
    }

    /**
     * The question being asked, if any.
     *
     * @param  array<string, mixed>  $flow
     */
    private function field(array $flow): ?FormField
    {
        if (! isset($flow['section'])) {
            return null;
        }
        $section = $this->section($flow);
        $fields = $section->fields($flow['form'], $flow['ref'], $this->values($flow, $section));

        return $fields[$this->keys($flow, $fields)[$flow['at'] ?? 0] ?? ''] ?? null;
    }

    /**
     * The form's questions: all of them as the answers so far make them (a test's section
     * scores once the test is chosen), or the ones asked for.
     *
     * @param  array<string, mixed>  $flow
     * @param  array<string, FormField>  $fields
     * @return list<string>
     */
    private function keys(array $flow, array $fields): array
    {
        return ($flow['all'] ?? false) ? array_keys($fields) : (array) $flow['keys'];
    }

    /**
     * Moves to the first question at or after the current one that applies to the answers so far.
     *
     * @param  array<string, mixed>  $flow
     * @return array<string, mixed>
     */
    private function first(array $flow, int $direction = 1): array
    {
        $section = $this->section($flow);
        $fields = $section->fields($flow['form'], $flow['ref'], $this->values($flow, $section));
        $keys = $this->keys($flow, $fields);

        while (isset($keys[$flow['at']])) {
            $field = $fields[$keys[$flow['at']]] ?? null;
            if ($field && $field->applies($this->values($flow, $section))) {
                break;
            }
            $flow['at'] += $direction;
            if ($flow['at'] < 0) {
                $flow['at'] = 0;
                $direction = 1;
            }
        }

        return $flow;
    }

    /**
     * Asks the current question (or finishes when none is left).
     *
     * @param  array<string, mixed>  $flow
     * @param  list<array{0: string, 1: string}>|null  $choices  found by what was typed
     */
    private function ask(array $flow, ?string $error = null, ?array $choices = null): Screen
    {
        $section = $this->section($flow);
        $values = $this->values($flow, $section);
        $fields = $section->fields($flow['form'], $flow['ref'], $values);
        $keys = $this->keys($flow, $fields);
        $field = $fields[$keys[$flow['at']] ?? ''] ?? null;
        if ($field === null) {
            return $this->finish($flow);
        }

        $this->person->forceFill(['bot_flow' => $flow])->save();

        $count = count(array_filter($keys, fn (string $key) => ($fields[$key] ?? null)?->applies($values)));
        $position = count(array_filter(array_slice($keys, 0, $flow['at'] + 1), fn (string $key) => ($fields[$key] ?? null)?->applies($values)));
        $current = $values[$field->key] ?? null;

        $lines = ['✏️ <b>'.e($section->title($flow['form'])).'</b>'.($count > 1 ? ' · '.$position.'/'.$count : ''), '', '<b>'.e($field->label).'</b>'];
        if ($field->hint) {
            $lines[] = '<i>'.e($field->hint).'</i>';
        }
        if ($field->type === 'countries') {
            $picked = (array) ($flow['picked'] ?? $current ?? []);
            $lines[] = e(__('telegram.app.form.picked', ['countries' => $picked === [] ? '—' : implode('، ', array_map(fn ($code) => Countries::flag($code).' '.Countries::name($code), $picked))]));
        } elseif ($current !== null && $current !== '' && $current !== []) {
            $lines[] = e(__('telegram.app.form.current')).' '.$this->shown($field, $current);
        }
        $lines[] = '';
        $lines[] = e(__('telegram.app.form.how.'.$field->type));
        if ($error) {
            $lines[] = '';
            $lines[] = '⚠️ '.e($error);
        }

        $buttons = $choices ?? $this->choices($flow, $field, $current);
        $controls = [];
        if ($flow['at'] > 0) {
            $controls[] = [__('telegram.app.buttons.previous'), 'f:b'];
        }
        if ($field->optional) {
            $controls[] = [__('telegram.app.buttons.skip'), 'f:s'];
        }
        if ($field->optional && $current !== null && $current !== '' && $current !== [] && $field->type !== 'file') {
            $controls[] = [__('telegram.app.buttons.clear'), 'f:c'];
        }
        $buttons[] = $controls;
        $buttons[] = [[__('telegram.app.buttons.cancel'), 'f:x']];

        return new Screen(implode("\n", $lines), array_values(array_filter($buttons)), '✏️ '.$field->label);
    }

    /**
     * The buttons for a choice: one page at a time, with arrows between pages.
     *
     * @param  array<string, mixed>  $flow
     * @return list<list<array{0: string, 1: string}>>
     */
    private function choices(array $flow, FormField $field, mixed $current): array
    {
        if ($field->type === 'country') {
            return $this->rows(array_map(fn (string $code) => [Countries::flag($code).' '.Countries::name($code), 'f:v:'.$code], array_slice(Countries::COMMON, 0, self::PER_PAGE)));
        }
        if ($field->type === 'countries') {
            $picked = (array) ($flow['picked'] ?? $current ?? []);
            $codes = array_values(array_unique([...$picked, ...array_keys($field->options)]));
            $page = (int) ($flow['page'] ?? 0);
            $shown = array_slice($codes, $page * self::PER_PAGE, self::PER_PAGE);
            $rows = $this->rows(array_map(fn (string $code) => [(in_array($code, $picked, true) ? '✅ ' : '').Countries::flag($code).' '.Countries::name($code), 't:'.$code], $shown), 'f:');
            $rows[] = $this->pages($page, count($codes));
            $rows[] = [[__('telegram.app.buttons.done'), 'f:d']];

            return $rows;
        }
        if ($field->options === []) {
            return [];
        }

        $page = (int) ($flow['page'] ?? 0);
        $options = $field->options;
        $shown = array_slice($options, $page * self::PER_PAGE, self::PER_PAGE, true);
        $rows = $this->rows(array_map(fn (string $value, string $label) => [((string) $value === (string) $this->stored($current) ? '● ' : '').$label, 'f:v:'.$value], array_keys($shown), $shown));
        $rows[] = $this->pages($page, count($options));

        return $rows;
    }

    private function stored(mixed $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    /**
     * Short labels two to a row, longer ones one to a row.
     *
     * @param  list<array{0: string, 1: string}>  $buttons
     * @return list<list<array{0: string, 1: string}>>
     */
    private function rows(array $buttons, string $prefix = ''): array
    {
        $buttons = array_map(fn (array $button) => [$button[0], $prefix.$button[1]], $buttons);
        $short = $buttons !== [] && max(array_map(fn (array $button) => mb_strlen($button[0]), $buttons)) <= 18;

        return array_values(array_map('array_values', array_chunk($buttons, $short ? 2 : 1)));
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function pages(int $page, int $total): array
    {
        $row = [];
        if ($page > 0) {
            $row[] = ['◀️', 'f:p:'.($page - 1)];
        }
        if (($page + 1) * self::PER_PAGE < $total) {
            $row[] = ['▶️', 'f:p:'.($page + 1)];
        }

        return $row;
    }

    /**
     * Typed words on a question with choices: the choices that match them.
     *
     * @param  array<string, mixed>  $flow
     */
    private function search(array $flow, FormField $field, string $text): Screen
    {
        $words = mb_strtolower(trim($text));

        if (in_array($field->type, ['country', 'countries'], true)) {
            $found = array_values(array_filter(Countries::options(), fn (array $country) => str_contains($country['search'], $words) || mb_strtolower($country['code']) === $words));
            if (count($found) === 1 && $field->type === 'country') {
                return $this->answer($flow, $field, $found[0]['code']);
            }
            if (count($found) === 1) {
                return $this->toggle($flow, $found[0]['code']);
            }
            $buttons = array_map(fn (array $country) => [$country['flag'].' '.$country['name'], ($field->type === 'country' ? 'f:v:' : 'f:t:').$country['code']], array_slice($found, 0, self::PER_PAGE));

            return $this->ask($flow, $found === [] ? __('telegram.app.form.no_match') : null, [...$this->rows($buttons), ...($field->type === 'countries' ? [[[__('telegram.app.buttons.done'), 'f:d']]] : [])]);
        }

        $found = array_filter($field->options, fn (string $label) => str_contains(mb_strtolower($label), $words));
        if (count($found) === 1) {
            return $this->answer($flow, $field, $field->value((string) array_key_first($found)));
        }

        $buttons = array_map(fn (string $value, string $label) => [$label, 'f:v:'.$value], array_keys(array_slice($found, 0, self::PER_PAGE, true)), array_slice($found, 0, self::PER_PAGE, true));

        return $this->ask($flow, $found === [] ? __('telegram.app.form.no_match') : null, $found === [] ? null : $this->rows($buttons));
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function toggle(array $flow, string $code): Screen
    {
        if (! in_array($code, Countries::CODES, true)) {
            return $this->ask($flow);
        }
        $field = $this->field($flow);
        $picked = (array) ($flow['picked'] ?? ($this->values($flow)[$field?->key ?? ''] ?? []));
        $flow['picked'] = in_array($code, $picked, true) ? array_values(array_diff($picked, [$code])) : [...$picked, $code];

        return $this->ask($flow);
    }

    /**
     * What was typed, as the question's value: numbers and dates as people write them
     * (Arabic digits, "/" between parts, day first), and a date before 1600 taken as Hijri.
     */
    private function read(FormField $field, string $text): mixed
    {
        // Digits as people type them, for numbers, dates and times only (a document keeps its own).
        $text = trim(in_array($field->type, ['number', 'date', 'cdate', 'month'], true) || $field->key === 'due_time'
            ? strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '،' => ','])
            : $text);
        if ($text === '') {
            return null;
        }

        return match ($field->type) {
            'number' => is_numeric($number = str_replace(',', '.', $text)) ? $number + 0 : null,
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date = ValidatesCalendarDates::normalizeDate($text)) ? $date : null,
            'cdate' => preg_match('/^(\d{4})-\d{2}-\d{2}$/', $date = ValidatesCalendarDates::normalizeDate($text), $m)
                ? ['input' => $date, 'calendar' => (int) $m[1] < 1600 ? 'hijri' : 'gregorian'] : null,
            'month' => preg_match('/^(\d{4})\D+(\d{1,2})$/', $text, $m) ? sprintf('%s-%02d', $m[1], $m[2]) : null,
            default => Str::limit($text, 30000, ''),
        };
    }

    /**
     * Takes an answer: checked by the app's rules, saved as the section does, then on to the
     * next question.
     *
     * @param  array<string, mixed>  $flow
     */
    private function answer(array $flow, FormField $field, mixed $value): Screen
    {
        $section = $this->section($flow);
        $data = [...(array) $flow['data'], $field->key => $value];
        unset($flow['picked'], $flow['page']);

        return $this->run($section, function () use ($section, $flow, $field, $data) {
            if ($error = $section->check($flow['form'], $flow['ref'], [...$section->current($flow['form'], $flow['ref']), ...$data], $field->key)) {
                return $this->ask($flow, $error);
            }
            try {
                $flow['ref'] = $section->store($flow['form'], $flow['ref'], $data, $field->key);
            } catch (ValidationException $exception) {
                return $this->ask($flow, FormRequestRunner::firstMessage($exception));
            }
            // A file is not kept in the form (it is saved, or sent again).
            $flow['data'] = array_filter($data, fn ($answer) => ! $answer instanceof UploadedFile);

            return $this->next($flow);
        }, $flow);
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function next(array $flow): Screen
    {
        unset($flow['picked'], $flow['page']);
        $flow['at']++;
        $flow = $this->first($flow);

        return $this->field($flow) !== null ? $this->ask($flow) : $this->finish($flow);
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function previous(array $flow): Screen
    {
        unset($flow['picked'], $flow['page']);
        $flow['at'] = max(0, $flow['at'] - 1);

        return $this->ask($this->first($flow, -1));
    }

    /**
     * The last answer is in: the section saves what waited for it, and shows where to go next.
     *
     * @param  array<string, mixed>  $flow
     */
    private function finish(array $flow): Screen
    {
        $section = $this->section($flow);

        return $this->run($section, function () use ($section, $flow) {
            try {
                $ref = $section->store($flow['form'], $flow['ref'], (array) $flow['data'], null);
            } catch (ValidationException $exception) {
                // Back to the question the app did not accept, when it is in this form.
                $key = (string) array_key_first($exception->errors());
                $keys = $this->keys($flow, $section->fields($flow['form'], $flow['ref'], $this->values($flow, $section)));
                $at = array_search(Str::before($key, '.input'), $keys, true);
                if ($at === false) {
                    $at = array_search(Str::before($key, '.'), $keys, true);
                }
                if ($at !== false) {
                    return $this->ask([...$flow, 'at' => $at], FormRequestRunner::firstMessage($exception));
                }
                $this->forget();

                return new Screen('⚠️ '.e(FormRequestRunner::firstMessage($exception)), [[[__('telegram.app.buttons.back'), 'a:'.$section->key()]]], 'error');
            }
            $this->forget();

            return $this->result($section, $section->finished($flow['form'], $ref));
        });
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function cancel(array $flow): Screen
    {
        $this->forget();
        $section = $this->section($flow);

        return $this->run($section, fn () => $this->result($section, $section->show('', '')));
    }

    private function shown(FormField $field, mixed $value): string
    {
        if ($field->secret) {
            return '••••'.e(mb_substr((string) $value, -2));
        }
        if (is_bool($value)) {
            return e(__($value ? 'telegram.app.yes' : 'telegram.app.no'));
        }
        if ($field->type === 'country' && is_string($value)) {
            return Countries::flag($value).' '.e(Countries::name($value));
        }
        if (is_array($value)) {
            return e(isset($value['input']) ? (string) $value['input'] : implode('، ', array_map('strval', $value)));
        }
        if ($field->options !== []) {
            return e($field->options[$this->stored($value)] ?? (string) $value);
        }

        return e(Str::limit((string) $value, 200));
    }

    /** Logs a problem without what the member typed. */
    public static function report(\Throwable $error): void
    {
        Log::warning('Telegram app: '.$error->getMessage(), ['exception' => $error::class]);
    }
}
