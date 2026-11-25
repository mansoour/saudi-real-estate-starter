{{-- The result of the last action on an Admin → Knowledge page. --}}
@if (session('status') && Lang::has('knowledge.admin.status.'.session('status')))
    <p role="status" class="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('knowledge.admin.status.'.session('status'), ['count' => session('learned', 0)]) }}</p>
@endif
@if ($errors->any())
    <ul role="alert" class="mb-4 list-inside list-disc rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
