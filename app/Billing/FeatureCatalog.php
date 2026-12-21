<?php

namespace App\Billing;

use App\Models\Task;
use Illuminate\Database\Eloquent\Model;

/**
 * Every feature the application checks, by its stable code. Each can be switched off for
 * everyone and given one allowance per member (Admin → Features), except core features:
 * they are what every account has, and data download is a member's right.
 *
 * - core: always on
 * - meter: how the allowance is counted:
 *     count    the most records a member may keep at once (the model is in COUNTED)
 *     monthly  uses per calendar month (each subject counts once a month)
 *     daily    uses per day (business timezone), e.g. personal answers in chat (ADR-016)
 * - uses: the feature whose allowance this one draws from
 *
 * Adding a feature: docs/adding-a-feature.md.
 */
final class FeatureCatalog
{
    /** code => [group, core, meter, uses] */
    public const FEATURES = [
        'languages' => ['essentials', true, null, null],
        'tasks' => ['workspace', false, 'count', null],
        'ai_basic' => ['assistance', false, 'monthly', null],
        'ai_writing' => ['assistance', false, 'monthly', null],
        'ai_review' => ['assistance', false, 'monthly', null],
        'chat_assistant' => ['assistance', false, 'daily', null],
        'export' => ['essentials', true, null, null],
    ];

    public const GROUPS = ['workspace', 'assistance', 'essentials'];

    public const METERS = ['count', 'monthly', 'daily'];

    /**
     * For "count" features: the model whose rows (by user_id) fill the allowance.
     *
     * @var array<string, class-string<Model>>
     */
    public const COUNTED = [
        'tasks' => Task::class,
    ];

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

    /**
     * The model a "count" feature counts, or null.
     *
     * @return class-string<Model>|null
     */
    public static function countedModel(string $code): ?string
    {
        return self::COUNTED[$code] ?? null;
    }

    /**
     * The feature whose allowance a use counts against: itself, or the one it draws from.
     */
    public static function allowanceOf(string $code): string
    {
        return self::FEATURES[$code][3] ?? $code;
    }
}
