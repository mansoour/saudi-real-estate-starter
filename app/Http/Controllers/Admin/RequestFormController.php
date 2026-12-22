<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PropertyRequest;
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
        return view('admin.request-forms.index', ['forms' => RequestForm::query()->orderBy('is_custom')->orderBy('sort_order')->orderBy('id')->get()
            ->sortBy(fn (RequestForm $form) => $form->is_custom ? 100 + $form->sort_order : array_search($form->key, RequestForm::KEYS, true))]);
    }

    /** A new form of staff's own, switched off until its questions are ready. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([...RequestForm::localizedRules('name', max: 120)]);
        $name = array_filter($data['name'], 'filled');
        $base = Str::slug($name['en'] ?? '') ?: 'form';
        $key = $base;
        for ($n = 2; RequestForm::query()->where('key', $key)->exists() || in_array($key, [...RequestForm::KEYS, ...config('real_estate.request_kinds')], true); $n++) {
            $key = $base.'-'.$n;
        }
        $form = RequestForm::query()->create(['key' => $key, 'is_custom' => true, 'name' => $name, 'is_enabled' => false, 'sort_order' => (int) RequestForm::query()->max('sort_order') + 1]);
        $this->audit->record('request_forms.created', $form, ['form' => $key]);

        return redirect()->route('admin.request-forms.edit', $form)->with('status', 'created');
    }

    /** A form staff added; one that has requests is switched off instead, so their history stays readable. */
    public function destroy(RequestForm $form): RedirectResponse
    {
        abort_unless($form->is_custom, 404);
        if (PropertyRequest::query()->where('kind', $form->key)->exists()) {
            return redirect()->route('admin.request-forms.edit', $form)->with('status', 'in-use');
        }
        $form->delete();
        $this->audit->record('request_forms.deleted', $form, ['form' => $form->key]);

        return redirect()->route('admin.request-forms.index')->with('status', 'deleted');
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
            'payment_total' => ['nullable', 'numeric', 'min:1', 'max:10000000', 'gte:payment_amount'],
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

        if ($form->is_custom) {
            $texts = $request->validate([...RequestForm::localizedRules('name', max: 120), ...RequestForm::localizedRules('intro', required: false, max: 1000)]);
            $form->fill(['name' => array_filter($texts['name'], 'filled'), 'intro' => array_filter((array) ($texts['intro'] ?? []), 'filled') ?: null]);
        }
        $form->update([
            'is_enabled' => $request->boolean('is_enabled'),
            'requires_login' => $request->boolean('requires_login'),
            'auto_publish' => $form->key === 'listing' && $request->boolean('auto_publish'),
            'payment_mode' => $data['payment_mode'],
            'payment_amount' => $data['payment_mode'] === 'none' ? null : $data['payment_amount'],
            'payment_total' => $data['payment_mode'] === 'deposit' ? ($data['payment_total'] ?? null) : null,
            'fields' => $fields,
        ]);
        $this->audit->record('request_forms.updated', $form, ['form' => $form->key, 'enabled' => $form->is_enabled, 'questions' => count($fields)]);

        return redirect()->route('admin.request-forms.edit', $form)->with('status', 'saved');
    }
}
