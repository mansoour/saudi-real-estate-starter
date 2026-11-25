<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Footer;
use App\Branding\SiteMenu;
use App\Http\Controllers\Controller;
use App\Support\SitePages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The site's main menu (Admin → Pages → Site menu): its items, their order, where each leads
 * and its name in each language. The website header and the app header both show it.
 */
class SiteMenuController extends Controller
{
    public function __construct(private readonly SiteMenu $menu) {}

    public function edit(): View
    {
        return view('admin.pages.menu', [
            'items' => $this->menu->stored(),
            'targets' => $this->menu->targets(),
            'customised' => $this->menu->isCustomised(),
            'defaultLabels' => $this->defaultLabels(),
            // Pages that are off now (hidden, or switched off in Settings): shown greyed out.
            'offTargets' => array_map(fn (string $key) => 'page:'.$key, app(SitePages::class)->offPages()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.SiteMenu::MAX_ITEMS],
            'items.*.target' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) || ! $this->menu->validTarget($value)) {
                    $fail(__('admin.pages.menu.invalid_target'));
                }
            }],
            'items.*.url' => ['nullable', 'string', 'max:500', 'required_if:items.*.target,link', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! Footer::validLink((string) $value)) {
                    $fail(__('admin.pages.menu.invalid_link'));
                }
            }],
            'items.*.label.ar' => ['nullable', 'string', 'max:40'],
            'items.*.label.en' => ['nullable', 'string', 'max:40'],
            'items.*.enabled' => ['nullable', 'boolean'],
        ], ['items.*.url.required_if' => __('admin.pages.menu.link_required')]);

        $this->menu->save($data['items'], $request->user());

        return redirect()->route('admin.pages.menu')->with('status', 'menu-saved');
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->menu->reset($request->user());

        return redirect()->route('admin.pages.menu')->with('status', 'menu-reset');
    }

    /**
     * Each target's built-in name in each language, shown as the placeholder of an empty name.
     *
     * @return array<string, array{ar: string, en: string}>
     */
    private function defaultLabels(): array
    {
        $labels = [];
        foreach ([...SiteMenu::SPECIAL, ...array_combine(array_map(fn ($page) => "page:{$page}", array_keys(SiteMenu::PAGES)), SiteMenu::PAGES)] as $target => $key) {
            $labels[$target] = ['ar' => __($key, [], 'ar'), 'en' => __($key, [], 'en')];
        }

        return $labels;
    }
}
