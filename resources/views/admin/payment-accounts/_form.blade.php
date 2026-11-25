{{--
    Add or edit a payment account: a bank (account holder, IBAN, account number) or a mobile
    wallet (holder and the number to send to). Expects $account, $action and $method. The new
    account's form is the one that reads back what was typed after a failed check.
--}}
@php
    $id = $account->exists ? 'account-'.$account->id : 'account-new';
    $value = fn (string $field, mixed $default = null) => $account->exists ? ($account->{$field} ?? $default) : old($field, $account->{$field} ?? $default);
    $providers = ['bank' => \App\Models\PaymentAccount::providers('bank'), 'wallet' => \App\Models\PaymentAccount::providers('wallet')];
    $providerName = fn (string $code) => $code === \App\Models\PaymentAccount::OTHER ? __('admin.payment_accounts.other') : __('partners.methods.'.$code);
@endphp
<form method="POST" action="{{ $action }}" class="space-y-4 text-sm"
      x-data="{ kind: @js($value('kind', 'bank')), provider: @js($value('provider')) }" data-test="payment-account-form">
    @csrf
    @if ($method !== 'POST') @method($method) @endif

    <fieldset>
        <legend class="font-medium text-gray-700">{{ __('admin.payment_accounts.kind') }}</legend>
        <div class="mt-1 flex flex-wrap gap-4">
            @foreach (\App\Models\PaymentAccount::KINDS as $kind)
                <label class="flex items-center gap-2"><input type="radio" name="kind" value="{{ $kind }}" x-model="kind" @change="provider = null" class="text-brand-600"> {{ __('admin.payment_accounts.kinds.'.$kind) }}</label>
            @endforeach
        </div>
    </fieldset>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <x-input-label :for="$id.'-provider'" :value="__('admin.payment_accounts.provider')" />
            <select id="{{ $id }}-provider" name="provider" x-model="provider" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('admin.payment_accounts.choose') }}</option>
                @foreach ($providers as $kind => $codes)
                    @foreach ($codes as $code)
                        <option value="{{ $code }}" x-show="kind === @js($kind)" @selected($value('provider') === $code && $value('kind') === $kind)>{{ $providerName($code) }}</option>
                    @endforeach
                @endforeach
            </select>
            <x-input-error :messages="$account->exists ? [] : $errors->get('provider')" class="mt-1" />
        </div>
        <div x-show="provider === @js(\App\Models\PaymentAccount::OTHER)" x-cloak>
            <x-input-label :for="$id.'-label'" :value="__('admin.payment_accounts.label')" />
            <x-text-input :id="$id.'-label'" name="label" :value="$value('label')" maxlength="80" class="mt-1 block w-full" />
            <x-input-error :messages="$account->exists ? [] : $errors->get('label')" class="mt-1" />
        </div>
        <div>
            <x-input-label :for="$id.'-account_name'" :value="__('admin.payment_accounts.account_name')" />
            <x-text-input :id="$id.'-account_name'" name="account_name" :value="$value('account_name')" required maxlength="120" class="mt-1 block w-full" />
            <x-input-error :messages="$account->exists ? [] : $errors->get('account_name')" class="mt-1" />
        </div>
        <div x-show="kind === 'bank'">
            <x-input-label :for="$id.'-iban'" :value="__('admin.payment_accounts.iban')" />
            <x-text-input :id="$id.'-iban'" name="iban" :value="$value('iban')" maxlength="40" dir="ltr" placeholder="SA0000000000000000000000" class="mt-1 block w-full font-mono" />
            <x-input-error :messages="$account->exists ? [] : $errors->get('iban')" class="mt-1" />
        </div>
        <div x-show="kind === 'bank'">
            <x-input-label :for="$id.'-account_number'" :value="__('admin.payment_accounts.account_number')" />
            <x-text-input :id="$id.'-account_number'" name="account_number" :value="$value('account_number')" maxlength="40" dir="ltr" class="mt-1 block w-full font-mono" />
        </div>
        <div x-show="kind === 'wallet'" x-cloak>
            <x-input-label :for="$id.'-phone'" :value="__('admin.payment_accounts.phone')" />
            <x-text-input :id="$id.'-phone'" name="phone" :value="$value('phone')" maxlength="20" dir="ltr" placeholder="05XXXXXXXX" class="mt-1 block w-full font-mono" />
            <x-input-error :messages="$account->exists ? [] : $errors->get('phone')" class="mt-1" />
        </div>
        <div>
            <x-input-label :for="$id.'-sort_order'" :value="__('admin.payment_accounts.sort_order')" />
            <x-text-input :id="$id.'-sort_order'" name="sort_order" type="number" min="0" max="999" :value="$value('sort_order', 0)" class="mt-1 block w-28" />
        </div>
    </div>

    <x-admin.localized-field name="note" :label="__('admin.payment_accounts.note')" :value="(array) $value('note', [])" textarea :rows="2" :hint="__('admin.payment_accounts.note_hint')" />

    <label class="flex items-center gap-2">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked($value('is_active', true)) class="rounded border-gray-300">
        {{ __('admin.payment_accounts.active') }}
    </label>

    <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
</form>
