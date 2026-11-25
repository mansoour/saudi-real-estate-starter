<?php

namespace App\Billing;

use App\Models\Task;
use Illuminate\Database\Eloquent\Model;

/**
 * Every feature the application checks, by its stable code, grouped for plan cards and the
 * admin. Plans include them (Admin -> Plans) and each can be switched off for everyone,
 * except core features: they are what every account has, and data download is a member's right.
 *
 * - core: always on and in every plan
 * - meter: how the plan's allowance is counted:
 *     count    the most records a member may keep at once (the model is in COUNTED)
 *     lifetime uses per paid plan period (a new period, renewed or upgraded, starts them again)
 *     monthly  uses per plan month (each subject counts once a month)
 *     daily    uses per day (business timezone), e.g. personal answers in chat (ADR-016); no extra-use packs
 * - uses: the feature whose allowance this one draws from
 * - planned: not built yet, so including it changes nothing today
 *
 * Adding a feature: docs/adding-a-feature.md.
 */
final class FeatureCatalog
{
    /** code => [group, core, meter, planned, uses] */
    public const FEATURES = [
        'languages' => ['essentials', true, null, false, null],
        'tasks' => ['workspace', false, 'count', false, null],
        'extension' => ['workspace', false, null, false, null],
        'ai_basic' => ['assistance', false, 'monthly', false, null],
        'ai_writing' => ['assistance', false, 'monthly', false, null],
        'ai_review' => ['assistance', false, 'monthly', false, null],
        'chat_assistant' => ['assistance', false, 'daily', false, null],
        'community_post' => ['community', false, null, false, null],
        'community_pictures' => ['community', false, null, false, null],
        'profile_comments' => ['community', false, null, false, null],
        'priority_support' => ['essentials', false, null, false, null],
        'export' => ['essentials', true, null, false, null],
    ];

    public const GROUPS = ['workspace', 'assistance', 'community', 'essentials'];

    public const METERS = ['count', 'lifetime', 'monthly', 'daily'];

    /**
     * For "count" features: the model whose rows (by user_id) fill the allowance.
     *
     * @var array<string, class-string<Model>>
     */
    public const COUNTED = [
        'tasks' => Task::class,
    ];

    /**
     * Basics every account has. They stay fully on, but plan cards don't list them: they
     * aren't what anyone chooses a plan for.
     */
    public const NOT_ON_PLAN_CARDS = ['languages', 'export', 'community_post', 'community_pictures', 'profile_comments'];

    /** Allowances counted in something more specific than operations (feature => public.pricing.allowance.* key). */
    private const ALLOWANCE_UNITS = ['tasks' => 'tasks'];

    public static function has(string $code): bool
    {
        return isset(self::FEATURES[$code]);
    }

    public static function group(string $code): ?string
    {
        return self::FEATURES[$code][0] ?? null;
    }

    public static function isCore(string $code): bool
    {
        return self::FEATURES[$code][1] ?? false;
    }

    public static function meter(string $code): ?string
    {
        return self::FEATURES[$code][2] ?? null;
    }

    public static function isMetered(string $code): bool
    {
        return self::meter($code) !== null;
    }

    /** The public.pricing.allowance.* label for a feature's allowance. */
    public static function allowanceLabel(string $code): string
    {
        return 'public.pricing.allowance.'.(self::ALLOWANCE_UNITS[$code] ?? self::meter($code) ?? 'count');
    }

    /**
     * The model a "count" feature counts, or null.
     *
     * @return class-string<Model>|null
     */
    public static function countedModel(string $code): ?string
    {
        return self::COUNTED[$code] ?? null;
    }

    public static function isPlanned(string $code): bool
    {
        return self::FEATURES[$code][3] ?? false;
    }

    /**
     * The feature whose allowance a use counts against: itself, or the one it draws from.
     */
    public static function allowanceOf(string $code): string
    {
        return self::FEATURES[$code][4] ?? $code;
    }

    /**
     * Features extra uses can be sold for: every limited feature with an allowance of its
     * own (for a list size, extra places in the list).
     *
     * @return list<string>
     */
    public static function packable(): array
    {
        return array_values(array_filter(array_keys(self::FEATURES),
            fn (string $code) => self::meter($code) !== null && self::allowanceOf($code) === $code));
    }
}
