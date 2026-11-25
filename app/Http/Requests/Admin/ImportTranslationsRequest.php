<?php

namespace App\Http\Requests\Admin;

use App\Localization\TranslationInventory;
use Illuminate\Foundation\Http\FormRequest;

class ImportTranslationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:2048', 'mimetypes:application/json,text/plain']];
    }

    /**
     * The uploaded file as {group: {dotted.key: value}}, or null if it is not a valid
     * export. Accepts the export format ({"groups": {...}}) or the bare groups object.
     * Unknown groups are ignored; the data is never executed.
     *
     * @return array<string, array<string, string>>|null
     */
    public function translationGroups(): ?array
    {
        $decoded = json_decode((string) file_get_contents($this->file('file')->getRealPath()), true);

        if (! is_array($decoded)) {
            return null;
        }

        $groups = is_array($decoded['groups'] ?? null) ? $decoded['groups'] : $decoded;
        $known = app(TranslationInventory::class)->groups();
        $result = [];

        foreach ($groups as $group => $lines) {
            if (! in_array($group, $known, true) || ! is_array($lines)) {
                continue;
            }

            foreach ($lines as $key => $value) {
                if (is_string($key) && is_string($value) && mb_strlen($value) <= 5000) {
                    $result[$group][$key] = $value;
                }
            }
        }

        return $result === [] ? null : $result;
    }
}
