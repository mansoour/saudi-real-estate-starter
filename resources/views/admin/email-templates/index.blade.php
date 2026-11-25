<x-layouts.admin :title="__('admin.email_templates.title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.email_templates.intro') }}</p>
    @if (session('status') && Lang::has('admin.email_templates.status.'.session('status')))
        <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-red-50 text-red-800' => session('status') === 'test-failed', 'bg-green-50 text-green-800' => session('status') !== 'test-failed'])>{{ __('admin.email_templates.status.'.session('status')) }}</p>
    @endif

    <div class="mt-6 space-y-6">
        @foreach ($groups as $group => $templates)
            <section class="rounded-lg border border-gray-200 bg-white" aria-labelledby="templates-{{ $group }}">
                <h2 id="templates-{{ $group }}" class="border-b border-gray-100 px-4 py-3 text-sm font-semibold">{{ __("admin.email_templates.groups.{$group}") }}</h2>
                <ul class="divide-y divide-gray-100">
                    @foreach ($templates as $template)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3" data-test="template-{{ $template['key'] }}">
                            <div class="min-w-0">
                                <a href="{{ route('admin.email-templates.edit', $template['key']) }}" class="font-medium text-gray-900 hover:text-brand-700">{{ app(\App\Notifications\EmailTemplates::class)->label($template['key']) }}</a>
                                <p class="text-xs text-gray-500">{{ app(\App\Notifications\EmailTemplates::class)->label($template['key'], 'hint') }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                @if ($template['customized'])
                                    <span class="rounded-full bg-brand-50 px-2 py-0.5 font-medium text-brand-700">{{ __('admin.email_templates.customized') }}</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-600">{{ __('admin.email_templates.built_in') }}</span>
                                @endif
                                @unless ($template['enabled'])
                                    <span class="rounded-full bg-red-50 px-2 py-0.5 font-medium text-red-700">{{ __('admin.email_templates.off') }}</span>
                                @endunless
                                <form method="POST" action="{{ route('admin.email-templates.test', $template['key']) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" data-test="send-test-{{ $template['key'] }}">@svg('lucide-send', 'h-3.5 w-3.5 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __('admin.email_templates.send_test') }}</button>
                                </form>
                                <a href="{{ route('admin.email-templates.edit', $template['key']) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.forums.edit') }}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts.admin>
