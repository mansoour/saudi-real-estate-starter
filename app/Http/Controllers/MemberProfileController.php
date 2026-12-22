<?php

namespace App\Http\Controllers;

use App\Models\MemberProfile;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The member's profile, edited on the account page (/account): the account name, the name
 * and photo others see (reviews, blog comments, staff screens) and the details they add,
 * and the profile photo (member uploads disk).
 */
class MemberProfileController extends Controller
{
    /** The profile is edited on the account page now; old links still land there. */
    public function edit(): RedirectResponse
    {
        return redirect()->to(route('profile.edit').'#member-profile');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->memberProfile ?? $user->memberProfile()->make();

        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'lowercase', 'regex:'.MemberProfile::USERNAME_PATTERN, Rule::unique('member_profiles', 'username')->ignore($profile->id)],
            'display_name' => ['nullable', 'string', 'max:60'],
            'bio' => ['nullable', 'string', 'max:500'],
            'headline' => ['nullable', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'website_url' => ['nullable', 'url:https,http', 'max:255'],
            'avatar' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=64,min_height=64,max_width=2000,max_height=2000'],
            'remove_avatar' => ['boolean'],
        ];

        // A username or a short address becomes the network's full address.
        $request->merge(['social' => MemberProfile::normalizeSocial((array) $request->input('social', []))]);

        foreach (MemberProfile::SOCIAL as $network => [, $hosts]) {
            // Only the network's own addresses, over https.
            $pattern = '#^https://([a-z0-9-]+\.)?('.implode('|', array_map('preg_quote', $hosts)).')/#i';
            $rules["social.{$network}"] = ['nullable', 'url:https', 'max:255', 'regex:'.$pattern];
        }

        $data = $request->validateWithBag('memberProfile', $rules);

        if (isset($data['name'])) {
            $user->forceFill(['name' => $data['name']])->save();
        }

        $profile->fill(collect($data)->except(['name', 'avatar', 'remove_avatar', 'social'])->all());
        $profile->country_code = isset($data['country_code']) ? strtoupper($data['country_code']) : null;
        $profile->social_links = array_filter($data['social'] ?? [], fn ($url) => filled($url)) ?: null;

        if ($request->boolean('remove_avatar') || $request->file('avatar')) {
            $this->deleteAvatar($profile);
        }

        if ($request->file('avatar') instanceof UploadedFile) {
            $file = $request->file('avatar');
            $path = 'avatars/'.$user->id.'-'.Str::random(10).'.'.($file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension());
            UploadStorage::disk()->put($path, $file->getContent());
            $profile->avatar_path = $path;
        }

        $profile->save();

        return redirect()->route('profile.edit')->with('status', 'member-profile-updated');
    }

    public function avatar(User $user, UploadStorage $uploads): Response
    {
        $path = $user->memberProfile?->avatar_path;
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo((string) $path, PATHINFO_EXTENSION)] ?? null;
        abort_unless($path && $type, 404);

        return $uploads->response($path, $type);
    }

    private function deleteAvatar(MemberProfile $profile): void
    {
        if ($profile->avatar_path) {
            UploadStorage::disk()->delete($profile->avatar_path);
            $profile->avatar_path = null;
        }
    }
}
