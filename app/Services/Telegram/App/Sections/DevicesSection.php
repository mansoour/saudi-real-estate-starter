<?php

namespace App\Services\Telegram\App\Sections;

use App\Extension\ExtensionPairingService;
use App\Services\Telegram\App\FormField;
use App\Services\Telegram\App\FormStart;
use App\Services\Telegram\App\Screen;
use App\Services\Telegram\App\Section;
use App\Settings\SettingsService;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Connected devices: the browsers linked through the site's Chrome extension, linking a new one
 * with the code the extension shows, and removing one.
 */
class DevicesSection extends Section
{
    public function __construct(
        private readonly ExtensionPairingService $pairings,
        private readonly SettingsService $settings,
    ) {}

    public function key(): string
    {
        return 'dev';
    }

    public function feature(): ?string
    {
        return 'extension';
    }

    public function title(string $form): string
    {
        return __('app.devices.connect_title');
    }

    public function show(string $action, string $argument): Screen|FormStart
    {
        return match ($action) {
            'link' => new FormStart('pair'),
            'r' => $this->screen(__('app.devices.revoke'), [e(__('app.devices.revoke_confirm'))], [
                [$this->button(__('telegram.app.buttons.yes_delete'), 'ry', (int) $argument), $this->button(__('telegram.app.buttons.back'))],
            ]),
            'ry' => $this->revoke((int) $argument),
            default => $this->devices(),
        };
    }

    private function devices(bool $linked = false): Screen
    {
        $tokens = $this->user->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->latest('id')->get();
        $lines = [];
        if ($linked) {
            $lines[] = '✅ '.e(__('app.devices.connected'));
            $lines[] = '';
        }
        $lines[] = e(__('app.devices.intro'));
        $lines[] = '';
        $buttons = [];
        foreach ($tokens as $token) {
            /** @var PersonalAccessToken $token */
            $expired = $token->expires_at?->isPast() ?? false;
            $lines[] = '💻 <b>'.e(__('app.devices.kinds.chrome_extension')).'</b> — '.e(__($expired ? 'app.devices.expired_short' : 'app.devices.active'));
            $lines[] = '   '.e(__('app.devices.connected_at', ['date' => $this->date($token->created_at)])).' · '.e($token->last_used_at ? __('app.devices.last_used', ['date' => $this->date($token->last_used_at)]) : __('app.devices.never_used'));
            $buttons[] = [$this->button('🔌 '.__('app.devices.revoke').' · '.$this->date($token->created_at), 'r', $token->id)];
        }
        if ($tokens->isEmpty()) {
            $lines[] = e(__('app.devices.empty'));
        }
        $lines[] = '';
        $lines[] = '<b>'.e(__('app.devices.connect_title')).'</b>';
        foreach (['install', 'open', 'paste'] as $number => $step) {
            $lines[] = ($number + 1).'. '.e(__("app.devices.steps.{$step}"));
        }

        $store = $this->settings->get('extension.store_url');

        return $this->screen('💻 '.__('app.devices.title'), $lines, [
            [$this->button('🔗 '.__('app.devices.connect'), 'link')],
            ...($store ? [[[__('app.devices.open_store'), (string) $store]]] : []),
            $this->nav(),
        ]);
    }

    private function revoke(int $id): Screen
    {
        $token = $this->user->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->whereKey($id)->firstOrFail();
        $this->pairings->revoke($this->user, $token);

        return $this->devices();
    }

    public function fields(string $form, ?int $ref, array $values): array
    {
        return [
            'user_code' => new FormField('user_code', __('app.devices.code'), hint: __('app.devices.connect_help'), optional: false),
            'confirmed' => new FormField('confirmed', __('app.devices.confirm'), 'choice', ['1' => (string) __('app.devices.connect')], 'bool', optional: false),
        ];
    }

    public function check(string $form, ?int $ref, array $values, string $key): ?string
    {
        return $key === 'user_code' && mb_strlen(trim((string) ($values['user_code'] ?? ''))) > 20 ? (string) __('errors.pairing_code_invalid') : null;
    }

    public function store(string $form, ?int $ref, array $data, ?string $key): ?int
    {
        if ($key === null && ($data['confirmed'] ?? false)) {
            $this->pairings->approve($this->user, (string) $data['user_code']);
        }

        return null;
    }

    public function finished(string $form, ?int $ref): Screen
    {
        return $this->devices(linked: true);
    }
}
