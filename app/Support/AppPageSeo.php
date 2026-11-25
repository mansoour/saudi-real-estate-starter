<?php

namespace App\Support;

/**
 * What search engines see on the app's public pages, which the browser draws: the start
 * page (onboarding's welcome step) gets its own title, description and structured data
 * (schema.org), and its heading as plain HTML that the app replaces once it starts. Pages
 * for members only get nothing here (the shell tells search engines not to index them).
 * Add a public app page here when you build one.
 */
class AppPageSeo
{
    /**
     * @return array{title: string, description: string, json_ld: list<array<string, mixed>>, heading?: array{title: string, intro: string}}|null
     */
    public function for(string $path): ?array
    {
        $path = trim($path, '/');

        if ($path === 'start') {
            return [
                'title' => __('app.onboarding.steps.welcome.title'),
                'description' => __('app.onboarding.steps.welcome.body'),
                'json_ld' => [StructuredData::breadcrumbs([[__('app.onboarding.steps.welcome.title'), route('dashboard', ['path' => 'start'])]])],
                'heading' => ['title' => __('app.onboarding.steps.welcome.title'), 'intro' => __('app.onboarding.steps.welcome.body')],
            ];
        }

        return null;
    }
}
