<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Vendor\Individuals\Models\ContactMessage;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Support\ProfileCompletion;
use Vendor\Individuals\Support\ViewCounter;

class DashboardController extends AppController
{
    public function index(Request $request)
    {
        $uid = $request->user()->id;
        $profile = $this->profile($request);

        $stats = [
            'posts' => IndividualPost::ownedBy($uid)->published()->count(),
            'drafts' => IndividualPost::ownedBy($uid)->where('status', 'draft')->count(),
            'media' => IndividualMedia::ownedBy($uid)->images()->count(),
            'videos' => IndividualMedia::ownedBy($uid)->videos()->count(),
            'profile_views' => (int) $profile->profile_views,
            'post_views' => (int) IndividualPost::ownedBy($uid)->sum('views_count'),
        ];

        return $this->view($request, 'individuals::app.dashboard', [
            'stats' => $stats,
            'completion' => ProfileCompletion::for($profile),
            'activities' => $this->recentActivities($uid),
            'daily' => ViewCounter::daily($uid, 30),
        ]);
    }

    /** Fil d'activité récent : articles, médias, vidéos et messages, triés par date. */
    private function recentActivities(int $uid): array
    {
        $items = collect();

        IndividualPost::ownedBy($uid)->latest('updated_at')->limit(5)->get()->each(function ($p) use ($items) {
            $items->push([
                'icon' => 'fa-pen-nib',
                'text' => ($p->status === 'published' ? 'Article publié : ' : 'Brouillon modifié : ') . $p->title,
                'url' => route('app.blogs.edit', $p->id),
                'at' => $p->updated_at,
            ]);
        });

        IndividualMedia::ownedBy($uid)->latest()->limit(5)->get()->each(function ($m) use ($items) {
            $items->push([
                'icon' => $m->type === 'video' ? 'fa-video' : 'fa-image',
                'text' => ($m->type === 'video' ? 'Vidéo ajoutée : ' : 'Photo ajoutée : ') . $m->display_title,
                'url' => $m->type === 'video' ? route('app.videos.edit', $m->id) : route('app.media.index'),
                'at' => $m->created_at,
            ]);
        });

        ContactMessage::where('recipient_user_id', $uid)->latest()->limit(5)->get()->each(function ($c) use ($items) {
            $items->push([
                'icon' => 'fa-envelope',
                'text' => 'Message de ' . $c->sender_name,
                'url' => route('app.messages.index'),
                'at' => $c->created_at,
            ]);
        });

        return $items->filter(fn ($i) => $i['at'])->sortByDesc('at')->take(8)->values()->all();
    }
}
