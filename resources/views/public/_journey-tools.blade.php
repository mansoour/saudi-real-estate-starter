@php
    // The product's tools, two wide cards then smaller ones (public.home.steps_tools.*).
    $journeyTools = [
        'tasks' => 'list-checks',
        'assistant' => 'bot',
        'community' => 'users-round',
        'notifications' => 'bell',
        'billing' => 'credit-card',
        'extension' => 'puzzle',
        'languages' => 'languages',
        'security' => 'shield-check',
    ];
@endphp
<section class="journey-tools-section border-y border-gray-100" aria-labelledby="steps-title" data-test="journey-tools">
    <div class="home-section-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div data-reveal class="max-w-3xl">
            <h2 id="steps-title" class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $homepage->text('public.home.steps_tools_title') }}</h2>
            <p class="mt-3 leading-relaxed text-gray-600">{{ $homepage->text('public.home.steps_tools_intro') }}</p>
        </div>
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
            @foreach ($journeyTools as $key => $icon)
                <li data-reveal data-test="journey-tool-{{ $key }}" @class(['min-w-0', 'lg:col-span-3' => in_array($key, ['tasks', 'assistant']), 'lg:col-span-2' => ! in_array($key, ['tasks', 'assistant'])]) style="--reveal-delay: {{ ($loop->index % 3) * 100 }}ms">
                    <div class="journey-tool-card flex h-full items-center gap-4 rounded-3xl border border-gray-200 bg-white p-6 sm:p-7">
                        <span class="journey-tool-icon flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-primary sm:h-16 sm:w-16" aria-hidden="true">
                            @svg('lucide-'.$icon, 'h-7 w-7 sm:h-8 sm:w-8', ['aria-hidden' => 'true'])
                        </span>
                        <div class="min-w-0">
                            <h3 class="journey-tool-title font-display text-lg font-bold leading-snug text-primary">{{ $homepage->text('public.home.steps_tools.'.$key.'.title') }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $homepage->text('public.home.steps_tools.'.$key.'.body') }}</p>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
