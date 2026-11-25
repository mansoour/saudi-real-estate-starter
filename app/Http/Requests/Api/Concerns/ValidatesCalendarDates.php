<?php

namespace App\Http\Requests\Api\Concerns;

use App\Support\CalendarDate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * Date fields sent as {input: "YYYY-MM-DD", calendar: "gregorian"|"hijri"}.
 */
trait ValidatesCalendarDates
{
    /**
     * Dates as people type them become YYYY-MM-DD before validation: Arabic-Indic digits,
     * "/" or "." between parts, one-digit days and months, and day-month-year order.
     */
    protected function prepareForValidation(): void
    {
        foreach ($this->all() as $key => $value) {
            if (is_array($value) && is_string($value['input'] ?? null)) {
                $this->merge([$key => [...$value, 'input' => self::normalizeDate($value['input'])]]);
            }
        }
    }

    public static function normalizeDate(string $input): string
    {
        $text = strtr(trim($input), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
        $text = preg_replace('/\s*[\/.\-،\s]\s*/u', '-', $text) ?? $text;

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m)) {
            return sprintf('%s-%02d-%02d', $m[1], $m[2], $m[3]);
        }
        if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $text, $m)) {
            return sprintf('%s-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return $text;
    }

    /**
     * The date's own name for its parts, so errors read "Completed on" and not "completed.input".
     *
     * @param  array<string, string>  $labels  field => name
     * @return array<string, string>
     */
    protected function calendarDateAttributes(array $labels): array
    {
        return collect($labels)->flatMap(fn (string $label, string $field) => [$field => $label, "{$field}.input" => $label, "{$field}.calendar" => $label])->all();
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    protected function calendarDateMessages(array $fields): array
    {
        return collect($fields)->mapWithKeys(fn (string $field) => ["{$field}.input.regex" => __('validation.calendar_date')])->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function calendarDateRules(string $field): array
    {
        return [
            $field => ['nullable', 'array:input,calendar'],
            "{$field}.input" => ["required_with:{$field}", 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            "{$field}.calendar" => ["required_with:{$field}", Rule::in(CalendarDate::CALENDARS)],
        ];
    }

    /**
     * Real-date check (e.g. no 30th of a 29-day Hijri month) and optional ordering.
     *
     * @param  list<string>  $fields
     * @param  array{0: string, 1: string}|null  $order  [earlier, later]
     */
    protected function checkCalendarDates(Validator $validator, array $fields, ?array $order = null): void
    {
        $dates = [];

        foreach ($fields as $field) {
            $value = $this->input($field);

            if (! is_array($value) || ! isset($value['input'], $value['calendar']) || $validator->errors()->has("{$field}.*")) {
                continue;
            }

            try {
                $dates[$field] = CalendarDate::toGregorian((string) $value['input'], (string) $value['calendar']);
            } catch (InvalidArgumentException) {
                $validator->errors()->add("{$field}.input", __('validation.date', ['attribute' => $this->attributes()[$field] ?? $field]));
            }
        }

        if ($order && isset($dates[$order[0]], $dates[$order[1]]) && $dates[$order[1]] < $dates[$order[0]]) {
            $validator->errors()->add("{$order[1]}.input", __('validation.after_or_equal', [
                'attribute' => $this->attributes()[$order[1]] ?? $order[1],
                'date' => $this->attributes()[$order[0]] ?? $order[0],
            ]));
        }
    }
}
