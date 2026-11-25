<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Hero;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateHeroRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin / Homepage / Hero: shared background and buttons, the three scenes and
 * their artwork. Saved separately from the site palette so neither form overwrites the other.
 */
class HeroController extends Controller
{
    public function update(UpdateHeroRequest $request, Hero $hero): RedirectResponse
    {
        $data = $request->validated();
        $current = $hero->all();
        $uploads = $current['uploads'];

        $store = function ($file, bool $trim = true) use ($hero, &$uploads): string {
            $stored = $hero->storeUpload($file, $trim);
            $uploads[$stored['name']] = $stored['size'];

            return $stored['reference'];
        };

        $background = $request->file('background_upload') ? $store($request->file('background_upload'), false) : $data['background'];

        $scenes = [];
        foreach ($data['scenes'] as $index => $scene) {
            $elements = [];
            foreach ($scene['elements'] as $slot => $element) {
                $upload = $request->file("scenes.{$index}.elements.{$slot}.upload");
                $elements[] = [
                    // The role is fixed per slot: it names the artwork in the form, not something staff edit.
                    'role' => $current['scenes'][$index]['elements'][$slot]['role'] ?? 'element',
                    'asset' => $upload ? $store($upload) : ($element['asset'] ?? null),
                    'x' => (int) $element['x'], 'y' => (int) $element['y'], 'w' => (int) $element['w'], 'z' => (int) $element['z'],
                    'mobile' => (bool) $element['mobile'], 'float' => (bool) $element['float'],
                    'enter' => $element['enter'], 'delay' => (int) $element['delay'], 'enter_distance' => (int) $element['enter_distance'],
                    'enter_duration' => (int) $element['enter_duration'],
                    'anchor' => $element['anchor'], 'descend' => (bool) $element['descend'],
                    'scroll_drift' => (int) $element['scroll_drift'],
                    'float_x' => (int) $element['float_x'], 'float_y' => (int) $element['float_y'],
                    'float_rotate' => (float) $element['float_rotate'], 'float_seconds' => (float) $element['float_seconds'],
                ];
            }
            $scenes[] = [
                'key' => $current['scenes'][$index]['key'],
                'name' => $scene['name'],
                'enabled' => (bool) $scene['enabled'],
                'order' => (int) $scene['order'],
                'title_ar' => (string) ($scene['title_ar'] ?? ''), 'title_en' => (string) ($scene['title_en'] ?? ''),
                'description_ar' => (string) ($scene['description_ar'] ?? ''), 'description_en' => (string) ($scene['description_en'] ?? ''),
                'descent' => [
                    'enabled' => (bool) $scene['descent']['enabled'], 'mobile' => (bool) $scene['descent']['mobile'],
                    'range' => (int) $scene['descent']['range'], 'travel' => (int) $scene['descent']['travel'],
                    'blur' => (int) $scene['descent']['blur'],
                ],
                'elements' => $elements,
            ];
        }

        $hero->save([
            'enabled' => (bool) $data['enabled'],
            'animations' => (bool) $data['animations'],
            'autoplay' => (bool) $data['autoplay'],
            'show_scene_buttons' => (bool) $data['show_scene_buttons'],
            'show_pause_button' => (bool) $data['show_pause_button'],
            'duration' => (int) $data['duration'],
            'logo' => [
                ...(isset($data['logo']) ? [
                    'enabled' => (bool) $data['logo']['enabled'], 'scroll' => (bool) $data['logo']['scroll'],
                    'trigger' => (int) $data['logo']['trigger'], 'width' => (int) $data['logo']['width'],
                    'target_width' => (int) $data['logo']['target_width'], 'blur' => (int) $data['logo']['blur'],
                ] : $current['logo']),
                // Its own picture: a new upload, kept, or removed (back to the site logo).
                'image' => $request->file('logo_upload') ? $store($request->file('logo_upload'))
                    : ($request->boolean('logo_image_remove') ? null : ($current['logo']['image'] ?? null)),
            ],
            'background' => $background,
            'bg_desktop_x' => (int) $data['bg_desktop_x'], 'bg_desktop_y' => (int) $data['bg_desktop_y'],
            'bg_mobile_x' => (int) $data['bg_mobile_x'], 'bg_mobile_y' => (int) $data['bg_mobile_y'],
            'overlay_opacity' => (int) $data['overlay_opacity'],
            'colors' => array_map('strtoupper', $data['colors']),
            'uploads' => $uploads,
            'buttons' => array_map(fn (array $button): array => [
                'enabled' => (bool) $button['enabled'],
                'label_ar' => (string) ($button['label_ar'] ?? ''), 'label_en' => (string) ($button['label_en'] ?? ''),
                'url' => (string) ($button['url'] ?? ''), 'style' => $button['style'], 'new_tab' => (bool) $button['new_tab'],
                'action' => ($button['action'] ?? 'link') === 'video' ? 'video' : 'link', 'video_url' => (string) ($button['video_url'] ?? ''),
            ], array_values($data['buttons'])),
            'scenes' => $scenes,
        ], $request->user());

        return to_route('admin.homepage.edit')->withFragment('hero')->with('status', 'hero-saved');
    }

    public function resetScene(Request $request, Hero $hero, int $scene): RedirectResponse
    {
        abort_unless($scene >= 0 && $scene < Hero::SCENES, 404);
        $hero->resetScene($scene, $request->user());

        return to_route('admin.homepage.edit')->withFragment('hero')->with('status', 'hero-scene-reset');
    }

    public function reset(Request $request, Hero $hero): RedirectResponse
    {
        $hero->reset($request->user());

        return to_route('admin.homepage.edit')->withFragment('hero')->with('status', 'hero-reset');
    }
}
