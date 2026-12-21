<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RequestForm;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The request forms (request a property, list your property, valuation, and the viewing /
 * interest box on a property's page): shown or not, sign-in required, a payment (a deposit or
 * the full price) and staff's own questions, added, edited, ordered and removed here.
 */
class RequestFormController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.request-forms.index', ['forms' => RequestForm::query()->get()->sortBy(fn (RequestForm $form) => array_search($form->key, RequestForm::KEYS, true))]);
    }

    public function edit(RequestForm $form): View
    {
        return view('admin.request-forms.edit', ['form' => $form]);
    }

    public function update(Request $request, RequestForm $form): RedirectResponse
    {
        $data = $request->validate([
            'payment_mode' => ['required', Rule::in(RequestForm::PAYMENT_MODES)],
            'payment_amount' => ['nullable', Rule::requiredIf($request->input('payment_mode') !== 'none'), 'numeric', 'min:1', 'max:10000000'],
            'fields' => ['nullable', 'array', 'max:20'],
            'fields.*.key' => ['nullable', 'string', 'regex:/^[a-z0-9_]{3,40}$/', 'distinct'],
            'fields.*.label' => ['required', 'array'],
            'fields.*.label.*' => ['nullable', 'string', 'max:200'],
            'fields.*.type' => ['required', Rule::in(RequestForm::FIELD_TYPES)],
            'fields.*.options' => ['nullable', 'string', 'max:3000'],
        ]);

        $fields = [];
        foreach (array_values($data['fields'] ?? []) as $index => $field) {
            $label = array_filter((array) $field['label'], 'filled');
            if ($label === []) {
                throw ValidationException::withMessages(["fields.{$index}.label" => __('requests.forms.label_required')]);
            }
            $options = [];
            if ($field['type'] === 'select') {
                foreach (preg_split('/\R/', (string) ($field['options'] ?? '')) as $line) {
                    [$en, $ar] = array_map('trim', explode('|', $line, 2) + [1 => '']);
                    if ($en !== '' || $ar !== '') {
                        $options[] = array_filter(['en' => $en, 'ar' => $ar], 'filled');
                    }
                }
                if ($options === []) {
                    throw ValidationException::withMessages(["fields.{$index}.options" => __('requests.forms.options_required')]);
                }
            }
            $fields[] = [
                'key' => $field['key'] ?? null ?: 'q_'.Str::lower(Str::random(8)),
                'label' => $label,
                'type' => $field['type'],
                'required' => (bool) ($request->input("fields.{$index}.required") ?? false),
                'options' => $options,
            ];
        }

        $form->update([
            'is_enabled' => $request->boolean('is_enabled'),
            'requires_login' => $request->boolean('requires_login'),
            'payment_mode' => $data['payment_mode'],
            'payment_amount' => $data['payment_mode'] === 'none' ? null : $data['payment_amount'],
            'fields' => $fields,
        ]);
        $this->audit->record('request_forms.updated', $form, ['form' => $form->key, 'enabled' => $form->is_enabled, 'questions' => count($fields)]);

        return redirect()->route('admin.request-forms.edit', $form)->with('status', 'saved');
    }
}
