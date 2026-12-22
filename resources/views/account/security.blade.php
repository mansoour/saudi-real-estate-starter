<x-app-layout>
    <x-slot name="title">{{ __('account.security.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="shield-check" :title="__('account.security.title')" :intro="__('account.security.intro')" />
    </x-slot>

    <x-account.page>
        @if (session('status') === 'social-linked')
            <p role="status" class="rounded-2xl bg-brand-100/50 px-4 py-3 text-sm font-medium text-brand-900 ring-1 ring-brand-300">{{ __('account.linked.linked') }}</p>
        @elseif (session('status') === 'social-unlinked')
            <p role="status" class="rounded-2xl bg-brand-100/50 px-4 py-3 text-sm font-medium text-brand-900 ring-1 ring-brand-300">{{ __('account.linked.unlinked') }}</p>
        @elseif (session('social-error'))
            <p role="alert" class="rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-200">{{ __(session('social-error')) }}</p>
        @endif

        {{-- Two balanced columns: how you sign in (email, phone, password) and the extra protection (two-step, Google or Apple). --}}
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <div class="space-y-6">
                <x-account.card id="account-contact" icon="at-sign" :title="__('account.contact.title')" :intro="__('account.contact.intro')" class="scroll-mt-24" data-test="account-contact">
                    <form id="send-verification" method="post" action="{{ route('verification.send') }}">@csrf</form>
                    @include('profile.partials.contact-form')
                </x-account.card>

                <x-account.card id="password" icon="key-round" :title="$user->hasOwnPassword() ? __('account.password.title') : __('account.password.create_title')" :intro="$user->hasOwnPassword() ? __('account.password.intro') : __('account.password.create_intro', ['method' => __('account.password.methods.'.(in_array($user->signup_method, ['phone', 'email', 'google', 'apple'], true) ? $user->signup_method : 'other'))])" class="scroll-mt-24">
                    @include('profile.partials.update-password-form')
                </x-account.card>
            </div>

            <div class="space-y-6">
                <x-account.card icon="shield-check" :title="__('auth.two_factor.title')" :intro="__('auth.two_factor.intro')">
                    @include('profile.partials.two-factor-form')
                </x-account.card>

                {{-- Sign in with Google or Apple: linked, or a button to link. --}}
                <x-account.card icon="link-2" :title="__('account.linked.title')" :intro="__('account.linked.intro')" data-test="linked-accounts">
                    @if ($user->usesPrivateRelayEmail())
                        <p class="mb-4 flex items-start gap-2 rounded-2xl bg-accent/10 p-3 text-sm text-brand-900 ring-1 ring-accent/30" data-test="private-relay-note">
                            @svg('lucide-info', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true'])
                            <span>{{ __('account.linked.private_relay', ['email' => $user->email]) }} <a href="#account-contact" class="font-semibold underline">{{ __('account.linked.change_email') }}</a></span>
                        </p>
                    @endif
                    @if ($providers === [] && $linked->isEmpty())
                        <p class="text-sm text-gray-500">{{ __('account.linked.none_configured') }}</p>
                    @else
                        <ul class="grid gap-3">
                            @foreach (array_unique([...$providers, ...$linked->keys()->all()]) as $provider)
                                @php($account = $linked->get($provider))
                                <li class="flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 p-4" data-test="linked-{{ $provider }}">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gray-50 ring-1 ring-gray-200">
                                        @if ($provider === 'google')
                                            <svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.27c0-.85-.08-1.67-.22-2.45H12v4.64h6.45a5.52 5.52 0 0 1-2.4 3.62v3h3.88c2.27-2.09 3.57-5.17 3.57-8.81z"/><path fill="#34A853" d="M12 24c3.24 0 5.96-1.07 7.94-2.91l-3.88-3c-1.07.72-2.45 1.15-4.06 1.15-3.12 0-5.77-2.11-6.71-4.95H1.28v3.1A12 12 0 0 0 12 24z"/><path fill="#FBBC05" d="M5.29 14.29A7.2 7.2 0 0 1 4.91 12c0-.8.14-1.57.38-2.29v-3.1H1.28A12 12 0 0 0 0 12c0 1.94.46 3.77 1.28 5.39l4.01-3.1z"/><path fill="#EA4335" d="M12 4.77c1.76 0 3.34.61 4.59 1.8l3.44-3.44A11.53 11.53 0 0 0 12 0 12 12 0 0 0 1.28 6.61l4.01 3.1C6.23 6.88 8.88 4.77 12 4.77z"/></svg>
                                        @else
                                            <svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true"><path fill="currentColor" d="M16.37 12.6c-.03-2.73 2.23-4.04 2.33-4.1-1.27-1.86-3.24-2.11-3.94-2.14-1.68-.17-3.27.99-4.12.99-.85 0-2.16-.96-3.55-.94-1.83.03-3.51 1.06-4.45 2.7-1.9 3.29-.49 8.16 1.36 10.83.9 1.31 1.98 2.78 3.39 2.73 1.36-.05 1.87-.88 3.51-.88 1.64 0 2.1.88 3.54.85 1.46-.02 2.39-1.33 3.28-2.65 1.03-1.52 1.46-2.99 1.48-3.07-.03-.01-2.84-1.09-2.83-4.32zM13.67 4.59c.75-.9 1.25-2.16 1.11-3.41-1.08.04-2.38.72-3.15 1.62-.69.8-1.3 2.08-1.13 3.31 1.2.09 2.42-.61 3.17-1.52z"/></svg>
                                        @endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold text-gray-900">{{ __("account.linked.{$provider}") }}</span>
                                        <span class="block truncate text-xs text-gray-500" dir="auto">{{ $account ? __('account.linked.linked_as', ['email' => $account->email]) : __('account.linked.not_linked') }}</span>
                                    </span>
                                    @if ($account)
                                        <form method="POST" action="{{ route('social.unlink', $provider) }}" class="flex w-full justify-center" onsubmit="return confirm(@js(__('account.linked.unlink_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-medium text-red-700 ring-1 ring-red-200 hover:bg-red-50" data-test="unlink-{{ $provider }}">@svg('lucide-unlink', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('account.linked.unlink') }}</button>
                                        </form>
                                    @elseif (in_array($provider, $providers, true))
                                        <a href="{{ route('social.link', $provider) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700" data-test="link-{{ $provider }}">@svg('lucide-link-2', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('account.linked.link') }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-account.card>
            </div>
        </div>
    </x-account.page>
</x-app-layout>
