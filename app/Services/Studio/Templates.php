<?php

namespace App\Services\Studio;

use App\Branding\Branding;
use App\Branding\Styling;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Picture templates for Admin → Studio: designs in several versions, each a set of settings (where the
 * words sit, background, photo frame and tone, shapes, logo, badge, how the details are laid out, footer…) that start from the built-in defaults here and can be
 * changed in Studio → Templates. A design can change any setting for one picture without
 * touching the template. Studio → Templates also sets the default template and the order they are
 * listed in when choosing one.
 */
class Templates
{
    private const SETTING = 'studio_templates';

    private const CACHE_KEY = 'saas.studio.templates.v1';

    /** The default template and the order of the list (Studio → Templates). */
    private const OPTIONS = 'studio_template_options';

    private const OPTIONS_CACHE_KEY = 'saas.studio.template-options.v1';

    /** Each setting => its allowed values (true/false for switches, [min, max] for numbers). */
    public const SCHEMA = [
        'layout' => ['bottom', 'top', 'center', 'card', 'split', 'framed'],
        'align' => ['start', 'center', 'end'],
        'background' => ['photo', 'primary', 'cream', 'accent'],
        'overlay' => [0, 100],
        'photo_style' => ['color', 'mono', 'duotone'],
        'frame_shape' => ['rounded', 'pill', 'oval', 'arch', 'circle'],
        'frame_position' => ['top', 'end', 'middle'],
        'frame_size' => [25, 70],
        'frame_line' => 'bool',
        'card_color' => ['cream', 'white', 'primary'],
        'shapes' => ['arcs', 'curves', 'dots', 'burst', 'blocks', 'ribbon', 'swoosh', 'glow', 'grid', 'rings', 'rays', 'tape', 'barcode', 'quote', 'glyph', 'none'],
        'shape_color' => ['auto', 'primary', 'accent', 'cream'],
        'shape_opacity' => [0, 100],
        'shape_corner' => ['top-end', 'top-start', 'bottom-end', 'bottom-start'],
        'shape_direction' => ['along', 'down'],
        'shape_flip' => 'bool',
        'logo_position' => ['top-start', 'top-end', 'top-center', 'hidden'],
        'logo_background' => 'bool',
        'badge' => 'bool',
        'badge_position' => ['top', 'above_headline', 'above_card'],
        'badge_style' => ['pill', 'outline', 'sticker', 'label'],
        'number_style' => ['none', 'big', 'box'],
        'headline_size' => ['m', 'l', 'xl', 'xxl'],
        'headline_color' => ['text', 'accent'],
        'emphasis' => ['none', 'pill', 'box', 'color', 'underline', 'circle'],
        'text_color' => ['light', 'dark'],
        'details' => 'bool',
        'lines_style' => ['plain', 'numbered', 'checklist', 'pills', 'markers', 'bubbles', 'facts', 'dates', 'circles', 'stack'],
        'button' => 'bool',
        'arrow' => ['none', 'corner', 'line'],
        'footer' => ['classic', 'social', 'corners', 'none'],
        'second_logo' => 'bool',
        'tagline' => 'bool',
        'site' => 'bool',
    ];

    /** What every template starts from. */
    private const BASE = [
        'layout' => 'bottom', 'align' => 'start', 'background' => 'photo', 'overlay' => 75, 'photo_style' => 'color',
        'frame_shape' => 'rounded', 'frame_position' => 'top', 'frame_size' => 45, 'frame_line' => false, 'card_color' => 'cream',
        'shapes' => 'arcs', 'shape_color' => 'auto', 'shape_opacity' => 22, 'shape_corner' => 'top-end', 'shape_direction' => 'along', 'shape_flip' => false,
        'logo_position' => 'top-start', 'logo_background' => false, 'badge' => true,
        'badge_position' => 'top', 'badge_style' => 'pill', 'number_style' => 'none', 'headline_size' => 'l', 'headline_color' => 'text',
        'emphasis' => 'color', 'text_color' => 'light', 'details' => true, 'lines_style' => 'plain', 'button' => false, 'arrow' => 'none',
        'footer' => 'classic', 'second_logo' => true, 'tagline' => true, 'site' => true,
    ];

    /** Built-in templates: versions of each design (its family is the name before "_"), as changes from the base. */
    private const VERSIONS = [
        // The photo under a forest shade, the words at the foot; or at the top; or in the middle.
        'classic' => [],
        'classic_top' => ['layout' => 'top', 'shapes' => 'curves', 'shape_opacity' => 18, 'shape_corner' => 'bottom-end', 'badge_position' => 'above_headline'],
        'classic_center' => ['layout' => 'center', 'align' => 'center', 'overlay' => 85, 'shapes' => 'none', 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'xl'],
        // The photo with a card holding the words, the badge just above it: cream, white, or forest.
        'card' => ['layout' => 'card', 'overlay' => 25, 'shapes' => 'none', 'badge_position' => 'above_card', 'headline_size' => 'm', 'text_color' => 'dark'],
        'card_white' => ['layout' => 'card', 'overlay' => 15, 'card_color' => 'white', 'shapes' => 'dots', 'shape_opacity' => 35, 'badge_position' => 'above_card', 'headline_size' => 'm', 'text_color' => 'dark'],
        'card_forest' => ['layout' => 'card', 'overlay' => 10, 'card_color' => 'primary', 'shapes' => 'none', 'logo_background' => true, 'badge_position' => 'above_card', 'headline_size' => 'm', 'text_color' => 'light'],
        // Half photo, half panel with the words: forest, cream, or lime.
        'split' => ['layout' => 'split', 'background' => 'primary', 'shapes' => 'none', 'badge_position' => 'above_headline', 'headline_size' => 'm', 'second_logo' => false],
        'split_cream' => ['layout' => 'split', 'background' => 'cream', 'shapes' => 'arcs', 'shape_opacity' => 18, 'badge_position' => 'above_headline', 'headline_size' => 'm', 'text_color' => 'dark', 'second_logo' => false],
        'split_lime' => ['layout' => 'split', 'background' => 'accent', 'shapes' => 'dots', 'shape_opacity' => 30, 'logo_background' => true, 'badge_position' => 'above_headline', 'headline_size' => 'm', 'text_color' => 'dark', 'second_logo' => false],
        // A big headline in the middle: on forest, on cream, or over the photo.
        'headline' => ['layout' => 'center', 'align' => 'center', 'background' => 'primary', 'shapes' => 'curves', 'shape_corner' => 'bottom-end', 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'details' => false, 'second_logo' => false],
        'headline_cream' => ['layout' => 'center', 'align' => 'center', 'background' => 'cream', 'shapes' => 'arcs', 'shape_opacity' => 25, 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark', 'details' => false, 'second_logo' => false],
        'headline_photo' => ['layout' => 'center', 'align' => 'center', 'overlay' => 82, 'shapes' => 'none', 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'details' => false],
        // Bright, for deadlines and news that must stand out: lime, cream with lime, or forest with lime.
        'highlight' => ['layout' => 'center', 'align' => 'center', 'background' => 'accent', 'shapes' => 'dots', 'shape_opacity' => 28, 'logo_position' => 'top-center', 'logo_background' => true, 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark'],
        'highlight_cream' => ['layout' => 'center', 'align' => 'center', 'background' => 'cream', 'shapes' => 'curves', 'shape_opacity' => 30, 'shape_corner' => 'bottom-end', 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark'],
        'highlight_forest' => ['layout' => 'top', 'align' => 'start', 'background' => 'primary', 'shapes' => 'dots', 'shape_opacity' => 30, 'badge_position' => 'above_headline', 'headline_size' => 'xl'],
        // Posters: one very large headline, small words in the corners (cream, forest with a barcode, lime with an asterisk).
        'poster' => ['background' => 'cream', 'shapes' => 'none', 'badge_style' => 'label', 'headline_size' => 'xxl', 'text_color' => 'dark', 'emphasis' => 'pill', 'second_logo' => false, 'footer' => 'corners'],
        'poster_forest' => ['layout' => 'top', 'background' => 'primary', 'shapes' => 'barcode', 'shape_opacity' => 70, 'badge_position' => 'above_headline', 'headline_size' => 'xxl', 'headline_color' => 'accent', 'second_logo' => false, 'footer' => 'corners'],
        'poster_lime' => ['background' => 'accent', 'shapes' => 'burst', 'shape_color' => 'cream', 'shape_opacity' => 100, 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark', 'emphasis' => 'underline', 'second_logo' => false, 'footer' => 'corners'],
        // A big number first (a discount, a price), or a countdown box.
        'number' => ['layout' => 'top', 'background' => 'cream', 'shapes' => 'none', 'badge_style' => 'label', 'number_style' => 'big', 'headline_size' => 'm', 'text_color' => 'dark', 'arrow' => 'line', 'second_logo' => false, 'footer' => 'corners'],
        'number_forest' => ['background' => 'primary', 'shapes' => 'glow', 'shape_opacity' => 35, 'badge_style' => 'label', 'number_style' => 'big', 'headline_size' => 'm', 'arrow' => 'corner', 'second_logo' => false, 'footer' => 'corners'],
        'number_countdown' => ['layout' => 'center', 'align' => 'center', 'background' => 'primary', 'shapes' => 'rings', 'shape_opacity' => 25, 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'number_style' => 'box', 'headline_size' => 'm', 'second_logo' => false, 'footer' => 'social'],
        // The details as a list: steps, a checklist, tags, marker bars, figures, dates, circles or a stack of words.
        'list_steps' => ['layout' => 'top', 'background' => 'primary', 'shapes' => 'none', 'badge_style' => 'label', 'headline_size' => 'm', 'emphasis' => 'pill', 'lines_style' => 'numbered', 'second_logo' => false, 'footer' => 'corners'],
        'list_check' => ['layout' => 'top', 'background' => 'cream', 'shapes' => 'swoosh', 'shape_color' => 'accent', 'shape_opacity' => 90, 'shape_corner' => 'bottom-end', 'badge_position' => 'above_headline', 'headline_size' => 'm', 'text_color' => 'dark', 'lines_style' => 'checklist', 'second_logo' => false, 'footer' => 'social'],
        'list_markers' => ['layout' => 'center', 'align' => 'center', 'background' => 'primary', 'shapes' => 'none', 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'l', 'lines_style' => 'markers', 'second_logo' => false, 'footer' => 'corners'],
        'list_tags' => ['layout' => 'top', 'background' => 'accent', 'shapes' => 'none', 'logo_background' => true, 'badge_style' => 'label', 'headline_size' => 'l', 'text_color' => 'dark', 'lines_style' => 'pills', 'second_logo' => false, 'footer' => 'corners'],
        'list_facts' => ['layout' => 'top', 'background' => 'primary', 'shapes' => 'none', 'badge_style' => 'label', 'headline_size' => 'm', 'lines_style' => 'facts', 'second_logo' => false, 'footer' => 'corners'],
        'list_dates' => ['layout' => 'top', 'background' => 'cream', 'shapes' => 'none', 'badge_position' => 'above_headline', 'headline_size' => 'm', 'text_color' => 'dark', 'lines_style' => 'dates', 'second_logo' => false, 'footer' => 'social'],
        'list_circles' => ['layout' => 'top', 'align' => 'center', 'background' => 'primary', 'shapes' => 'none', 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'm', 'lines_style' => 'circles', 'second_logo' => false, 'footer' => 'corners'],
        'list_stack' => ['layout' => 'center', 'align' => 'center', 'background' => 'primary', 'shapes' => 'none', 'logo_position' => 'top-center', 'badge_style' => 'label', 'headline_size' => 'm', 'lines_style' => 'stack', 'second_logo' => false, 'footer' => 'corners'],
        // A quote: big quote marks, the headline as the words and the details as who said it.
        'quote' => ['layout' => 'center', 'background' => 'primary', 'shapes' => 'quote', 'shape_opacity' => 100, 'shape_corner' => 'top-start', 'logo_position' => 'top-end', 'badge' => false, 'headline_size' => 'l', 'second_logo' => false, 'footer' => 'corners'],
        'quote_cream' => ['layout' => 'center', 'background' => 'cream', 'shapes' => 'quote', 'shape_opacity' => 100, 'shape_corner' => 'top-start', 'logo_position' => 'top-end', 'badge' => false, 'headline_size' => 'l', 'text_color' => 'dark', 'emphasis' => 'underline', 'second_logo' => false, 'footer' => 'social'],
        // A conversation: the details as chat bubbles, for questions and answers.
        'chat' => ['layout' => 'top', 'background' => 'primary', 'shapes' => 'none', 'badge_style' => 'label', 'headline_size' => 'm', 'lines_style' => 'bubbles', 'second_logo' => false, 'footer' => 'corners'],
        'chat_cream' => ['layout' => 'top', 'background' => 'cream', 'shapes' => 'dots', 'shape_opacity' => 20, 'shape_corner' => 'bottom-start', 'badge_style' => 'label', 'headline_size' => 'm', 'text_color' => 'dark', 'lines_style' => 'bubbles', 'second_logo' => false, 'footer' => 'social'],
        // The photo in a frame on a plain background: rounded on top, a pill, beside the words with ribbons, an oval or a circle.
        'framed' => ['layout' => 'framed', 'background' => 'primary', 'shapes' => 'none', 'badge_style' => 'label', 'headline_size' => 'l', 'second_logo' => false, 'footer' => 'corners'],
        'framed_pill' => ['layout' => 'framed', 'background' => 'cream', 'frame_shape' => 'pill', 'frame_size' => 40, 'shapes' => 'none', 'badge_position' => 'above_headline', 'headline_size' => 'l', 'text_color' => 'dark', 'emphasis' => 'box', 'second_logo' => false, 'footer' => 'corners'],
        'framed_side' => ['layout' => 'framed', 'background' => 'cream', 'frame_position' => 'end', 'frame_shape' => 'arch', 'frame_size' => 70, 'shapes' => 'ribbon', 'shape_color' => 'primary', 'shape_opacity' => 35, 'badge_position' => 'above_headline', 'headline_size' => 'm', 'text_color' => 'dark', 'button' => true, 'second_logo' => false, 'tagline' => false],
        'framed_oval' => ['layout' => 'framed', 'align' => 'center', 'background' => 'accent', 'frame_position' => 'middle', 'frame_shape' => 'oval', 'frame_size' => 50, 'shapes' => 'none', 'logo_position' => 'top-center', 'logo_background' => true, 'badge_style' => 'outline', 'badge_position' => 'above_headline', 'headline_size' => 'l', 'text_color' => 'dark', 'details' => false, 'second_logo' => false, 'footer' => 'corners'],
        'framed_circle' => ['layout' => 'framed', 'align' => 'center', 'background' => 'primary', 'frame_position' => 'middle', 'frame_shape' => 'circle', 'frame_size' => 40, 'shapes' => 'rings', 'shape_opacity' => 30, 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'm', 'second_logo' => false, 'footer' => 'corners'],
        // The photo in black and white or in forest tones, with lime words.
        'mono' => ['photo_style' => 'mono', 'overlay' => 55, 'frame_line' => true, 'shapes' => 'none', 'headline_size' => 'xl', 'emphasis' => 'pill'],
        'mono_duotone' => ['layout' => 'top', 'photo_style' => 'duotone', 'overlay' => 35, 'shapes' => 'none', 'badge_style' => 'sticker', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'second_logo' => false, 'footer' => 'social'],
        'mono_split' => ['layout' => 'split', 'photo_style' => 'mono', 'background' => 'accent', 'shapes' => 'none', 'logo_background' => true, 'badge_position' => 'above_headline', 'headline_size' => 'm', 'text_color' => 'dark', 'button' => true, 'second_logo' => false],
        // Magazine-like: a small framed photo with small words around it, or a grid with circled words.
        'editorial' => ['layout' => 'framed', 'align' => 'center', 'background' => 'cream', 'frame_position' => 'middle', 'frame_size' => 40, 'frame_line' => true, 'shapes' => 'none', 'logo_position' => 'top-center', 'badge_style' => 'label', 'headline_size' => 'm', 'text_color' => 'dark', 'details' => false, 'second_logo' => false, 'footer' => 'corners'],
        'editorial_grid' => ['layout' => 'top', 'background' => 'cream', 'shapes' => 'grid', 'shape_opacity' => 25, 'badge_style' => 'outline', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark', 'emphasis' => 'circle', 'lines_style' => 'pills', 'second_logo' => false, 'footer' => 'corners'],
        // Bold: tape across the picture, a tilted sticker on the photo, a big question mark, a glow, pixel blocks or a sunburst.
        'bold_tape' => ['layout' => 'center', 'align' => 'center', 'background' => 'primary', 'shapes' => 'tape', 'shape_opacity' => 100, 'logo_position' => 'top-center', 'badge' => false, 'headline_size' => 'xl', 'details' => false, 'second_logo' => false, 'footer' => 'corners'],
        'bold_sticker' => ['layout' => 'top', 'overlay' => 60, 'shapes' => 'none', 'badge_style' => 'sticker', 'badge_position' => 'above_headline', 'headline_size' => 'xxl', 'emphasis' => 'box', 'details' => false],
        'bold_question' => ['layout' => 'center', 'align' => 'center', 'background' => 'primary', 'shapes' => 'glyph', 'shape_opacity' => 10, 'logo_position' => 'top-center', 'badge_position' => 'above_headline', 'headline_size' => 'l', 'button' => true, 'second_logo' => false, 'footer' => 'corners'],
        'bold_glow' => ['background' => 'primary', 'shapes' => 'glow', 'shape_opacity' => 45, 'badge_style' => 'sticker', 'badge_position' => 'above_headline', 'headline_size' => 'l', 'arrow' => 'line', 'second_logo' => false, 'footer' => 'corners'],
        'bold_blocks' => ['background' => 'cream', 'shapes' => 'blocks', 'shape_color' => 'accent', 'shape_opacity' => 100, 'badge_style' => 'outline', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark', 'second_logo' => false, 'footer' => 'corners'],
        'bold_rays' => ['background' => 'accent', 'shapes' => 'rays', 'shape_color' => 'primary', 'shape_opacity' => 100, 'logo_background' => true, 'badge_style' => 'outline', 'badge_position' => 'above_headline', 'headline_size' => 'xl', 'text_color' => 'dark', 'emphasis' => 'underline', 'second_logo' => false, 'footer' => 'corners'],
    ];

    /** The template each kind of idea starts with. */
    public const FOR_KIND = [
        'blog_post' => 'card', 'announcement' => 'headline', 'promotion' => 'number',
        'plan' => 'list_check', 'custom' => 'classic',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, array<string, mixed>> every template's settings: the saved ones over the built-in defaults */
    public function all(): array
    {
        $saved = Cache::rememberForever(self::CACHE_KEY, fn (): array => json_decode((string) DB::table('settings')->where('key', self::SETTING)->value('value'), true) ?: []);

        return array_map(fn (string $name) => array_replace(self::defaults($name), $this->clean((array) ($saved[$name] ?? []))), array_combine(array_keys(self::VERSIONS), array_keys(self::VERSIONS)));
    }

    /** @return list<string> every template name */
    public static function names(): array
    {
        return array_keys(self::VERSIONS);
    }

    /** @return array{default: ?string, order: list<string>} the default template (null: by the idea's kind) and the chosen order */
    public function options(): array
    {
        $saved = Cache::rememberForever(self::OPTIONS_CACHE_KEY, fn (): array => json_decode((string) DB::table('settings')->where('key', self::OPTIONS)->value('value'), true) ?: []);
        $default = $saved['default'] ?? null;

        return [
            'default' => in_array($default, self::names(), true) ? $default : null,
            'order' => array_values(array_intersect((array) ($saved['order'] ?? []), self::names())),
        ];
    }

    /** @return list<string> every template name, in the order chosen in Studio → Templates (any not placed after, in the built-in order) */
    public function ordered(): array
    {
        $order = $this->options()['order'];

        return [...$order, ...array_values(array_diff(self::names(), $order))];
    }

    /** The template an idea is designed with: its own, else the default template, else the one for its kind. */
    public function for(SocialPost $idea): string
    {
        return match (true) {
            in_array($idea->template, self::names(), true) => $idea->template,
            ($default = $this->options()['default']) !== null => $default,
            default => self::FOR_KIND[$idea->kind] ?? 'classic',
        };
    }

    /**
     * @param  list<string>  $order
     */
    public function saveOptions(?string $default, array $order, User $actor): void
    {
        $value = [
            'default' => in_array($default, self::names(), true) ? $default : null,
            'order' => array_values(array_unique(array_intersect($order, self::names()))),
        ];
        DB::table('settings')->updateOrInsert(['key' => self::OPTIONS], ['value' => json_encode($value), 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget(self::OPTIONS_CACHE_KEY);
        $this->audit->record('studio.template_options_saved', metadata: ['default' => $value['default']], actor: $actor);
    }

    /** @return array<string, mixed> the built-in defaults for a template */
    public static function defaults(string $name): array
    {
        return array_replace(self::BASE, self::VERSIONS[$name] ?? []);
    }

    /**
     * Only known settings with allowed values; anything else is dropped.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function clean(array $settings): array
    {
        $clean = [];
        foreach (self::SCHEMA as $key => $allowed) {
            if (! array_key_exists($key, $settings)) {
                continue;
            }
            $value = $settings[$key];
            if ($allowed === 'bool') {
                $clean[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            } elseif (is_int($allowed[0])) {
                $clean[$key] = max($allowed[0], min($allowed[1], (int) $value));
            } elseif (in_array($value, $allowed, true)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /** @param  array<string, mixed>  $settings */
    public function save(string $name, array $settings, User $actor): void
    {
        $this->store($name, $this->clean($settings), $actor);
        $this->audit->record('studio.template_saved', metadata: ['template' => $name], actor: $actor);
    }

    /**
     * Sample words for a template with no idea behind it (labelled samples, not real data).
     *
     * @return array<string, array<string, mixed>>
     */
    public function sample(): array
    {
        return array_map(function (string $locale) {
            $lines = explode("\n", __('studio.templates.sample_lines', [], $locale));
            $badge = __('studio.design.badges.promotion', [], $locale);
            $headline = __('studio.templates.sample_headline', [], $locale);

            return [
                'badge' => $badge, 'tagline' => __('studio.design.tagline', [], $locale), 'headline' => $headline,
                'number' => '20%',
                'lines' => $lines, 'slides' => [['badge' => $badge, 'headline' => $headline, 'lines' => $lines]],
                'photo' => null, 'logo' => null,
            ];
        }, ['ar' => 'ar', 'en' => 'en']);
    }

    /** @return array<string, mixed> the site's colours, logos and icons (the social accounts, a globe) for drawing */
    public function brand(): array
    {
        $colors = app(Styling::class)->all()['light'];

        return [
            'primary' => $colors['primary'] ?? Styling::COLORS['primary'],
            'accent' => $colors['accent'] ?? Styling::COLORS['accent'],
            'cream' => $colors['cream'] ?? Styling::COLORS['cream'],
            'logo' => ['ar' => app(Branding::class)->logoUrl('ar'), 'en' => app(Branding::class)->logoUrl('en')],
            'icons' => [
                ...array_map(fn (string $name) => svg('lucide-'.$name)->toHtml(), ['globe' => 'globe', 'instagram' => 'instagram', 'tiktok' => 'music-2', 'snapchat' => 'ghost', 'youtube' => 'youtube', 'telegram' => 'send', 'linkedin' => 'linkedin']),
                // X's own mark, which Lucide does not have.
                'x' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/></svg>',
            ],
        ];
    }

    /** Back to the built-in defaults. */
    public function reset(string $name, User $actor): void
    {
        $this->store($name, null, $actor);
        $this->audit->record('studio.template_reset', metadata: ['template' => $name], actor: $actor);
    }

    /** @param  array<string, mixed>|null  $settings */
    private function store(string $name, ?array $settings, User $actor): void
    {
        $saved = json_decode((string) DB::table('settings')->where('key', self::SETTING)->value('value'), true) ?: [];
        if ($settings === null) {
            unset($saved[$name]);
        } else {
            $saved[$name] = $settings;
        }
        DB::table('settings')->updateOrInsert(['key' => self::SETTING], ['value' => json_encode($saved), 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget(self::CACHE_KEY);
    }
}
