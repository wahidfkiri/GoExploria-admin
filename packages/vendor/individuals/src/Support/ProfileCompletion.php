<?php

namespace Vendor\Individuals\Support;

use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Models\IndividualProfile;

/** Pourcentage de complétion du profil + étapes restantes. */
class ProfileCompletion
{
    /** @return array{percent:int, missing:array<int,array{label:string,url:string}>} */
    public static function for(IndividualProfile $profile): array
    {
        $uid = $profile->user_id;
        $checks = [
            ['ok' => (bool) $profile->avatar_url, 'label' => 'Ajouter une photo de profil', 'url' => route('app.profile.edit') . '#photos'],
            ['ok' => (bool) $profile->cover_path, 'label' => 'Ajouter une image de couverture', 'url' => route('app.profile.edit') . '#photos'],
            ['ok' => filled($profile->headline), 'label' => 'Écrire une phrase d\'accroche', 'url' => route('app.profile.edit')],
            ['ok' => mb_strlen((string) $profile->bio) >= 40, 'label' => 'Rédiger votre biographie', 'url' => route('app.profile.edit')],
            ['ok' => filled($profile->country_name) && filled($profile->city), 'label' => 'Indiquer votre pays et votre ville', 'url' => route('app.profile.edit')],
            ['ok' => filled($profile->website) || ! empty(array_filter($profile->social_links ?? [])), 'label' => 'Ajouter un site ou un réseau social', 'url' => route('app.profile.edit')],
            ['ok' => IndividualPost::ownedBy($uid)->published()->exists(), 'label' => 'Publier votre premier article', 'url' => route('app.blogs.create')],
            ['ok' => IndividualMedia::ownedBy($uid)->images()->exists(), 'label' => 'Ajouter vos premières photos', 'url' => route('app.media.index')],
        ];

        $done = count(array_filter($checks, fn ($c) => $c['ok']));

        return [
            'percent' => (int) round($done / count($checks) * 100),
            'missing' => array_values(array_map(fn ($c) => ['label' => $c['label'], 'url' => $c['url']], array_filter($checks, fn ($c) => ! $c['ok']))),
        ];
    }
}
