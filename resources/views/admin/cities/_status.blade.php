@if (session('status') && Lang::has('places.admin.flash.'.session('status')))
    <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-amber-50 text-amber-900' => session('status') === 'in-use', 'bg-green-50 text-green-800' => session('status') !== 'in-use'])>{{ __('places.admin.flash.'.session('status')) }}</p>
@endif
<x-input-error :messages="$errors->all()" class="mt-4" />
