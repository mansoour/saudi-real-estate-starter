<?php

namespace App\Services\Properties;

use App\Billing\Money;
use App\Billing\Payments\Checkout;
use App\Mail\PropertyRequestReceivedMail;
use App\Models\PaymentAccount;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use App\Models\User;
use App\Notifications\StaffAlerts;
use App\Security\Recaptcha;
use App\Support\RealEstateCatalog;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Requests from visitors (config real_estate.request_kinds): what each kind asks for, and what
 * happens when one comes in: it is saved for Admin > Requests, staff hear of it through their
 * alert channels (Admin > Staff alerts), and the visitor gets a confirmation email when they
 * gave an address.
 */
final class PropertyRequests
{
    /** The kinds asked from a property's page; the others have pages of their own. */
    public const PROPERTY_KINDS = ['viewing', 'interest'];

    /** The page of each kind that has one: kind => route name. */
    public const PAGES = ['wanted' => 'requests.wanted', 'listing' => 'requests.listing', 'valuation' => 'requests.valuation'];

    /** What a request is about, kept in `details`, by kind. */
    public const DETAILS = [
        'viewing' => [],
        'interest' => [],
        'wanted' => ['purpose', 'type', 'city', 'district', 'budget_min', 'budget_max', 'bedrooms', 'area_min'],
        'listing' => ['purpose', 'type', 'city', 'district', 'address', 'price', 'area', 'bedrooms', 'bathrooms', 'age_years', 'ad_license', 'latitude', 'longitude'],
        'valuation' => ['type', 'city', 'district', 'address', 'area', 'age_years', 'reason'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(string $kind, ?string $ip = null): array
    {
        $config = config('real_estate');
        $catalog = app(RealEstateCatalog::class);
        $cities = $catalog->cityCodes();
        $types = $catalog->typeCodes();

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || Checkout::normalizeMobile($value) === null) {
                    $fail(__('requests.errors.phone'));
                }
            }],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:0'],
            // Required while reCAPTCHA is on, so leaving the field out does not skip the check.
            'recaptcha_token' => [Rule::requiredIf(fn () => app(Recaptcha::class)->enabledFor('contact')), function (string $attribute, mixed $value, \Closure $fail) use ($ip) {
                if (! app(Recaptcha::class)->passes('contact', is_string($value) ? $value : null, $ip)) {
                    $fail(__('ui.recaptcha.failed'));
                }
            }],
        ];

        $place = [
            'city' => ['required', 'string', Rule::in($cities)],
            'district' => ['nullable', 'string', 'max:40'],
        ];

        return $rules + $this->questionRules($kind) + match ($kind) {
            'viewing' => [
                'preferred_date' => ['nullable', 'date', 'after_or_equal:today', 'before:'.now()->addDays(90)->toDateString()],
                'preferred_time' => ['nullable', 'string', Rule::in($config['viewing_times'])],
            ],
            'wanted' => $place + [
                'purpose' => ['required', 'string', Rule::in($config['purposes'])],
                'type' => ['required', 'string', Rule::in($types)],
                'budget_min' => ['nullable', 'integer', 'min:0', 'max:999999999'],
                'budget_max' => ['nullable', 'integer', 'min:0', 'max:999999999'],
                'bedrooms' => ['nullable', 'integer', 'min:0', 'max:50'],
                'area_min' => ['nullable', 'integer', 'min:0', 'max:99999999'],
            ],
            'listing' => $place + [
                'purpose' => ['required', 'string', Rule::in($config['purposes'])],
                'type' => ['required', 'string', Rule::in($types)],
                'address' => ['nullable', 'string', 'max:255'],
                'price' => ['nullable', 'integer', 'min:0', 'max:999999999'],
                'area' => ['nullable', 'integer', 'min:1', 'max:99999999'],
                'bedrooms' => ['nullable', 'integer', 'min:0', 'max:50'],
                'bathrooms' => ['nullable', 'integer', 'min:0', 'max:50'],
                'age_years' => ['nullable', 'integer', 'min:0', 'max:200'],
                'ad_license' => ['nullable', 'string', 'max:40'],
                'latitude' => ['nullable', 'numeric', 'between:16,33', 'required_with:longitude'],
                'longitude' => ['nullable', 'numeric', 'between:34,56', 'required_with:latitude'],
                'photos' => ['nullable', 'array', 'max:'.(int) $config['listing_photos']],
                'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            ],
            'valuation' => $place + [
                'type' => ['required', 'string', Rule::in($types)],
                'address' => ['nullable', 'string', 'max:255'],
                'area' => ['nullable', 'integer', 'min:1', 'max:99999999'],
                'age_years' => ['nullable', 'integer', 'min:0', 'max:200'],
                'reason' => ['required', 'string', Rule::in($config['valuation_reasons'])],
            ],
            default => [],
        };
    }

    /**
     * Staff's own questions on the form (Admin > Properties > Request forms), under answers.{key}.
     *
     * @return array<string, mixed>
     */
    public function questionRules(string $kind): array
    {
        $rules = [];
        foreach (RequestForm::for(RequestForm::keyFor($kind))['fields'] as $field) {
            $key = 'answers.'.$field['key'];
            $presence = $field['required'] ? 'required' : 'nullable';
            $rules[$key] = match ($field['type']) {
                'number' => [$presence, 'numeric', 'min:0', 'max:999999999'],
                'date' => [$presence, 'date'],
                'select' => [$presence, 'string', Rule::in(array_map('strval', array_keys($field['options'] ?? [])))],
                'checkbox' => [$field['required'] ? 'accepted' : 'nullable', 'boolean'],
                'textarea' => [$presence, 'string', 'max:2000'],
                default => [$presence, 'string', 'max:500'],
            };
        }

        return $rules;
    }

    /**
     * The answers to staff's questions, each with its wording at the time, so later edits to the
     * form never change what a request says.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{label: array<string, string>, value: string}>
     */
    private function answers(string $kind, array $data): array
    {
        $answers = [];
        foreach (RequestForm::for(RequestForm::keyFor($kind))['fields'] as $field) {
            $value = $data['answers'][$field['key']] ?? null;
            if ($value === null || $value === '' || ($field['type'] === 'checkbox' && ! filter_var($value, FILTER_VALIDATE_BOOLEAN))) {
                continue;
            }
            $value = match ($field['type']) {
                'select' => $field['options'][(int) $value] ?? ['en' => (string) $value],
                'checkbox' => ['en' => 'Yes', 'ar' => 'نعم'],
                default => (string) $value,
            };
            $answers[] = ['label' => (array) $field['label'], 'value' => $value];
        }

        return $answers;
    }

    /** The district must be one of the chosen city's, and a budget's top no lower than its bottom. */
    public function checkDetails(Validator $validator): void
    {
        $data = $validator->getData();
        $min = $data['budget_min'] ?? null;
        $max = $data['budget_max'] ?? null;
        if (is_numeric($min) && is_numeric($max) && (int) $max < (int) $min && ! $validator->errors()->has('budget_max')) {
            $validator->errors()->add('budget_max', __('requests.errors.budget'));
        }

        $district = $data['district'] ?? null;
        if (! is_string($district) || $district === '') {
            return;
        }
        $districts = app(RealEstateCatalog::class)->allDistrictCodes(is_string($data['city'] ?? null) ? $data['city'] : null);
        if (! in_array($district, $districts, true)) {
            $validator->errors()->add('district', __('requests.errors.district'));
        }
    }

    /**
     * Saves a request, its pictures (a property to list), alerts staff and confirms to the visitor.
     *
     * @param  array<string, mixed>  $data  validated input
     * @param  list<UploadedFile>  $photos
     */
    public function submit(string $kind, array $data, ?User $user = null, ?Property $property = null, array $photos = []): PropertyRequest
    {
        $details = [];
        foreach (self::DETAILS[$kind] ?? [] as $key) {
            if (($data[$key] ?? null) !== null && $data[$key] !== '') {
                $details[$key] = $data[$key];
            }
        }

        $form = RequestForm::for(RequestForm::keyFor($kind));
        $charges = RequestForm::charges(RequestForm::keyFor($kind));
        if (($answers = $this->answers($kind, $data)) !== []) {
            $details['answers'] = $answers;
        }

        $request = PropertyRequest::query()->create([
            'payment_status' => $charges ? 'pending' : null,
            'payment_mode' => $charges ? $form['payment_mode'] : null,
            'payment_amount' => $charges ? $form['payment_amount'] : null,
            'payment_total' => $charges && $form['payment_mode'] === 'deposit' ? ($form['payment_total'] ?? null) : null,
            'kind' => $kind,
            'status' => 'new',
            'property_id' => $property?->id,
            'user_id' => $user?->id,
            'name' => trim((string) $data['name']),
            'phone' => Checkout::normalizeMobile((string) $data['phone']),
            'email' => ($data['email'] ?? null) ?: null,
            'preferred_date' => $kind === 'viewing' ? ($data['preferred_date'] ?? null) : null,
            'preferred_time' => $kind === 'viewing' ? ($data['preferred_time'] ?? null) : null,
            'message' => ($message = trim((string) ($data['message'] ?? ''))) !== '' ? $message : null,
            'details' => $details ?: null,
            'locale' => app()->getLocale(),
        ]);

        $request->record('created', ['payment' => $request->payment_status]);

        foreach (array_values($photos) as $position => $file) {
            $path = Storage::disk(Property::DISK)->putFileAs('requests/'.$request->id, $file, Str::lower(Str::random(24)).'.'.strtolower($file->extension() ?: 'jpg'));
            $request->images()->create(['path' => $path, 'sort_order' => $position + 1]);
        }

        StaffAlerts::send('staff_property_request', [
            'reference' => $request->reference(),
            'request_kind' => $kind,
            'name' => $request->name,
            'property' => $property ? $property->reference() : '',
        ], route('admin.requests.show', $request));

        if ($request->email) {
            try {
                Mail::to($request->email)->locale($request->locale ?: app()->getLocale())->queue(new PropertyRequestReceivedMail($request));
            } catch (\Throwable $e) {
                // The request is saved and staff know of it; a confirmation that could not be sent is not the visitor's problem.
                Log::warning('Request confirmation not sent', ['request' => $request->id, 'error' => $e->getMessage()]);
            }
        }

        return $request;
    }

    /**
     * The visitor paid by bank or wallet transfer: their receipt is kept privately, the request
     * waits for staff to check it, and staff who handle requests are told.
     */
    public function receipt(PropertyRequest $request, PaymentAccount $account, UploadedFile $file): void
    {
        $path = 'payment-receipts/requests/'.$request->id.'/'.Str::lower(Str::random(24)).'.'.strtolower($file->extension() ?: 'jpg');
        UploadStorage::disk()->put($path, (string) file_get_contents($file->getRealPath()));
        if ($request->receipt_path) {
            UploadStorage::disk()->delete($request->receipt_path);
        }
        $request->update([
            'payment_account_id' => $account->id, 'receipt_path' => $path, 'receipt_type' => $file->getMimeType(),
            'receipt_uploaded_at' => now(), 'receipt_note' => null, 'payment_status' => 'review',
        ]);
        $request->record('receipt_uploaded', ['account' => $account->name()]);

        StaffAlerts::send('staff_request_receipt', [
            'reference' => $request->reference(),
            'name' => $request->name,
            'amount' => Money::amount((float) $request->payment_amount, (string) config('saas.currency', 'SAR')),
            'account' => $account->name(),
        ], route('admin.requests.show', $request));
    }
}
