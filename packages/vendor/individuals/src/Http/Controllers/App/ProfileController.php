<?php

namespace Vendor\Individuals\Http\Controllers\App;

use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Vendor\Individuals\Models\IndividualProfile;
use Vendor\Individuals\Support\IndividualAccounts;
use Vendor\Individuals\Support\MediaStorage;

class ProfileController extends AppController
{
    public function edit(Request $request)
    {
        return $this->view($request, 'individuals::app.profile', [
            'countries' => Country::query()->select('id', 'name')->orderBy('name')->get(),
            'networks' => config('individuals.social_networks'),
        ]);
    }

    public function update(Request $request)
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('individual_profiles', 'username')->ignore($profile->id)],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'city' => ['required', 'string', 'max:120'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'social' => ['nullable', 'array'],
            'social.*' => ['nullable', 'url:http,https', 'max:255'],
            'visibility' => ['required', Rule::in(['public', 'private'])],
        ], [
            'username.regex' => 'Lettres minuscules, chiffres et tirets uniquement.',
            'username.unique' => 'Cette adresse de profil est déjà prise.',
        ]);

        if (IndividualAccounts::isReservedUsername($data['username'])) {
            return back()->withInput()->withErrors(['username' => 'Cette adresse de profil est réservée.']);
        }

        $networks = array_keys(config('individuals.social_networks'));
        $profile->fill([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'headline' => $data['headline'] ?? null,
            'bio' => $data['bio'] ?? null,
            'country_id' => $data['country_id'],
            'country_name' => Country::whereKey($data['country_id'])->value('name'),
            'city' => $data['city'],
            'website' => $data['website'] ?? null,
            'social_links' => array_filter(array_intersect_key($data['social'] ?? [], array_flip($networks))),
            'visibility' => $data['visibility'],
        ]);
        $profile->username = $data['username'];
        $profile->save();

        $request->user()->forceFill(['name' => $profile->full_name])->save();

        return back()->with('status', 'Profil mis à jour.');
    }

    public function images(Request $request)
    {
        $profile = $this->profile($request);
        $request->validate([
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . config('individuals.limits.avatar_kb'), 'dimensions:min_width=100,min_height=100,max_width=8000,max_height=8000'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . config('individuals.limits.image_kb'), 'dimensions:min_width=600,min_height=200,max_width=10000,max_height=10000'],
        ]);

        if (! $request->hasFile('avatar') && ! $request->hasFile('cover')) {
            return back()->withErrors(['avatar' => 'Choisissez une image.']);
        }

        if ($request->hasFile('avatar')) {
            MediaStorage::delete($profile->avatar_path);
            $profile->avatar_path = MediaStorage::storeImage($request->file('avatar'), $profile->user_id, 'profile', 800)['path'];
        }
        if ($request->hasFile('cover')) {
            MediaStorage::delete($profile->cover_path);
            $profile->cover_path = MediaStorage::storeImage($request->file('cover'), $profile->user_id, 'profile', 2400)['path'];
        }
        $profile->save();

        return redirect()->to(route('app.profile.edit') . '#photos')->with('status', 'Image enregistrée.');
    }

    public function removeImage(Request $request, string $kind)
    {
        $profile = $this->profile($request);
        $column = $kind === 'avatar' ? 'avatar_path' : 'cover_path';
        MediaStorage::delete($profile->{$column});
        $profile->{$column} = null;
        $profile->save();

        return redirect()->to(route('app.profile.edit') . '#photos')->with('status', 'Image retirée.');
    }
}
