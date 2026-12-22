{{-- Before a request form: the sign-in a form needs (Admin → Properties → Request forms), and what the request will cost (left out with $showCost false where a pricing card shows it). The page leaves its form out while a visitor must sign in. $form: the form's settings; $dark: on the property page's dark box. --}}
@php
    $dark ??= false;
    $showCost ??= true;
    $blocked = $form['requires_login'] && ! auth()->check();
    $charges = $form['payment_mode'] !== 'none' && ($form['payment_amount'] ?? 0) > 0;
@endphp
@if ($blocked)
    <div @class(['rounded-2xl p-5 text-center', 'bg-white/10 ring-1 ring-white/15' => $dark, 'bg-sage' => ! $dark]) data-test="request-sign-in">
        <p @class(['text-sm', 'text-white/90' => $dark, 'text-gray-700' => ! $dark])>{{ __('requests.sign_in_first') }}</p>
        <div class="mt-4 flex flex-wrap justify-center gap-2">
            <a href="{{ route('login') }}" data-auth-open class="home-btn">{{ __('ui.nav.log_in') }}</a>
            @if ($registrationOpen ?? true)
                <a href="{{ route('register') }}" data-auth-open @class(['rounded-full px-5 py-2.5 text-sm font-medium ring-1', 'text-white ring-white/30' => $dark, 'text-brand-800 ring-gray-300' => ! $dark])>{{ __('ui.nav.register') }}</a>
            @endif
        </div>
    </div>
@elseif ($charges && $showCost)
    <p @class(['flex items-start gap-2 rounded-xl px-4 py-3 text-sm', 'bg-white/10 text-white/90' => $dark, 'bg-sage text-brand-900' => ! $dark]) data-test="request-cost">
        @svg('lucide-wallet', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true'])
        @if ($form['payment_mode'] === 'deposit' && ($form['payment_total'] ?? 0) > 0)
            {{ __('requests.cost.deposit_of_total', ['amount' => \App\Billing\Money::amount((float) $form['payment_amount'], (string) config('saas.currency', 'SAR')), 'total' => \App\Billing\Money::amount((float) $form['payment_total'], (string) config('saas.currency', 'SAR'))]) }}
        @else
            {{ __('requests.cost.'.$form['payment_mode'], ['amount' => \App\Billing\Money::amount((float) $form['payment_amount'], (string) config('saas.currency', 'SAR'))]) }}
        @endif
    </p>
@endif
