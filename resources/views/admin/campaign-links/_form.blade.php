{{-- A campaign link's fields: new ($link not saved yet) or changed. Errors show under the form that was sent. --}}
@php($mine = $link->exists ? (string) old('link_id') === (string) $link->id : ! old('link_id'))
@php($value = fn (string $field) => $mine ? old($field, $link->{$field}) : $link->{$field})
<form method="POST" action="{{ $link->exists ? route('admin.campaign-links.update', $link) : route('admin.campaign-links.store') }}" class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
    @csrf
    @if ($link->exists) @method('PUT') <input type="hidden" name="link_id" value="{{ $link->id }}"> @endif
    <label class="block"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.name') }}</span>
        <input name="name" required maxlength="120" value="{{ $value('name') }}" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm"></label>
    <label class="block"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.slug') }}</span>
        <span class="mt-1 flex items-center gap-1" dir="ltr"><span class="text-xs text-gray-500">/go/</span><input name="slug" required maxlength="40" pattern="[a-z0-9][a-z0-9_.\-]*" value="{{ $value('slug') }}" class="block w-full rounded-md border-gray-300 font-mono text-sm"></span></label>
    <label class="block"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.destination') }}</span>
        <input name="destination" required maxlength="250" value="{{ $value('destination') }}" dir="ltr" placeholder="/app/start" class="mt-1 block w-full rounded-md border-gray-300 font-mono text-sm"></label>
    <label class="block"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.source') }} <span class="font-mono">utm_source</span></span>
        <input name="source" required maxlength="40" list="campaign-sources" value="{{ $value('source') }}" dir="ltr" class="mt-1 block w-full rounded-md border-gray-300 font-mono text-sm"></label>
    <label class="block"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.medium') }} <span class="font-mono">utm_medium</span></span>
        <input name="medium" required maxlength="40" list="campaign-mediums" value="{{ $value('medium') }}" dir="ltr" class="mt-1 block w-full rounded-md border-gray-300 font-mono text-sm"></label>
    <label class="block"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.campaign') }} <span class="font-mono">utm_campaign</span></span>
        <input name="campaign" required maxlength="60" value="{{ $value('campaign') }}" dir="ltr" placeholder="nov_launch" class="mt-1 block w-full rounded-md border-gray-300 font-mono text-sm"></label>
    <label class="block sm:col-span-2"><span class="text-xs font-medium text-gray-600">{{ __('admin.campaign_links.fields.note') }}</span>
        <input name="note" maxlength="500" value="{{ $value('note') }}" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm"></label>
    <label class="flex items-center gap-2 self-end"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($value('is_active')) class="rounded border-gray-300"> {{ __('admin.campaign_links.fields.active') }}</label>
    @if ($mine)<x-input-error :messages="$errors->all()" class="sm:col-span-2 lg:col-span-3" />@endif
    <p class="text-xs text-gray-500 sm:col-span-2 lg:col-span-3">{{ __('admin.campaign_links.fields.hint') }}</p>
    <div class="sm:col-span-2 lg:col-span-3"><x-primary-button>{{ __('ui.actions.save') }}</x-primary-button></div>
</form>
@once
    <datalist id="campaign-sources">@foreach (\App\Models\CampaignLink::SOURCES as $source)<option value="{{ $source }}">@endforeach</datalist>
    <datalist id="campaign-mediums">@foreach (\App\Models\CampaignLink::MEDIUMS as $medium)<option value="{{ $medium }}">@endforeach</datalist>
@endonce
