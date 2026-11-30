<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Support\ViewCounter;

/** « Ma page publique » : adresse, partage, contenu visible et statistiques. */
class PublicPageController extends AppController
{
    public function index(Request $request)
    {
        $uid = $request->user()->id;
        $profile = $this->profile($request);

        $topPosts = IndividualPost::ownedBy($uid)->published()->orderByDesc('views_count')->limit(5)->get();

        $visible = [
            'posts' => IndividualPost::ownedBy($uid)->published()->count(),
            'photos' => IndividualMedia::ownedBy($uid)->images()->visibleToPublic()->count(),
            'videos' => IndividualMedia::ownedBy($uid)->videos()->visibleToPublic()->count(),
        ];
        $hidden = [
            'drafts' => IndividualPost::ownedBy($uid)->where('status', '!=', 'published')->count(),
            'private_media' => IndividualMedia::ownedBy($uid)->where(fn ($q) => $q->where('is_public', false)->orWhere('status', '!=', 'published'))->count(),
        ];

        $last30 = DB::table('individual_view_stats')->where('owner_user_id', $uid)
            ->where('viewed_on', '>=', now()->subDays(29)->toDateString())
            ->selectRaw('subject_type, COUNT(*) as total')->groupBy('subject_type')->pluck('total', 'subject_type');

        return $this->view($request, 'individuals::app.public-page', [
            'url' => $profile->public_url,
            'discoverable' => $profile->isDiscoverable(),
            'visible' => $visible,
            'hidden' => $hidden,
            'topPosts' => $topPosts,
            'last30' => $last30,
            'daily' => ViewCounter::daily($uid, 30),
        ]);
    }
}
