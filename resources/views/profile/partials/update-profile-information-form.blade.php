<section>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="space-y-5">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('auth.fields.name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div class="flex flex-wrap items-center justify-center gap-4">
            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p class="flex items-center gap-1.5 text-sm font-medium text-green-700" role="status">@svg('lucide-circle-check', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('ui.actions.saved') }}</p>
            @endif
        </div>
    </form>
</section>
