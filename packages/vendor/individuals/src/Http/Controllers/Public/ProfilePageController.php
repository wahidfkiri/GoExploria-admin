<?php

namespace Vendor\Individuals\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Vendor\Individuals\Mail\ContactMessageReceived;
use Vendor\Individuals\Models\ContactMessage;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Models\IndividualProfile;
use Vendor\Individuals\Support\ViewCounter;

/**
 * Profil public /individuals/{username} et ses contenus.
 * Rien n'est montré d'un profil privé, suspendu ou inachevé (404, sans
 * révéler s'il existe), hormis à son propriétaire.
 */
class ProfilePageController extends Controller
{
    private function resolve(Request $request, string $username): IndividualProfile
    {
        $profile = IndividualProfile::with('user')->where('username', $username)->firstOrFail();
        $isOwner = $request->user()?->id === $profile->user_id;

        abort_unless($isOwner || $profile->isDiscoverable(), 404);

        return $profile;
    }

    public function show(Request $request, string $username)
    {
        $profile = $this->resolve($request, $username);
        $uid = $profile->user_id;

        if (ViewCounter::record($request, $uid, 'profile', $profile->id)) {
            $profile->increment('profile_views');
        }

        $posts = IndividualPost::ownedBy($uid)->published()->latest('published_at')
            ->paginate(config('individuals.per_page.public'), ['*'], 'articles');

        return view('individuals::public.profile', [
            'profile' => $profile,
            'posts' => $posts,
            'photos' => IndividualMedia::ownedBy($uid)->images()->visibleToPublic()->latest()->limit(24)->get(),
            'videos' => IndividualMedia::ownedBy($uid)->videos()->visibleToPublic()->latest()->limit(12)->get(),
            'isOwner' => $request->user()?->id === $uid,
        ]);
    }

    public function post(Request $request, string $username, string $slug)
    {
        $profile = $this->resolve($request, $username);
        $post = IndividualPost::ownedBy($profile->user_id)->where('slug', $slug)->published()->firstOrFail();

        if (ViewCounter::record($request, $profile->user_id, 'post', $post->id)) {
            $post->increment('views_count');
        }

        $related = IndividualPost::ownedBy($profile->user_id)->published()
            ->where('id', '!=', $post->id)
            ->when($post->category, fn ($q) => $q->orderByRaw('category = ? DESC', [$post->category]))
            ->latest('published_at')->limit(3)->get();

        return view('individuals::public.post', [
            'profile' => $profile,
            'post' => $post,
            'related' => $related,
            'isPreview' => false,
        ]);
    }

    public function video(Request $request, string $username, int $video)
    {
        $profile = $this->resolve($request, $username);
        $item = IndividualMedia::ownedBy($profile->user_id)->videos()->visibleToPublic()->findOrFail($video);

        if (ViewCounter::record($request, $profile->user_id, 'video', $item->id)) {
            $item->increment('views_count');
        }

        return view('individuals::public.video', ['profile' => $profile, 'video' => $item]);
    }

    public function contact(Request $request, string $username)
    {
        $profile = $this->resolve($request, $username);
        abort_unless($profile->allow_contact, 404);

        // Champ piège : rempli uniquement par les robots.
        if (filled($request->input('website_url'))) {
            return back()->with('contact_sent', true);
        }

        $data = $request->validate([
            'sender_name' => ['required', 'string', 'max:120'],
            'sender_email' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ], [], ['sender_name' => 'nom', 'sender_email' => 'e-mail', 'message' => 'message']);

        $contact = new ContactMessage($data);
        $contact->recipient_user_id = $profile->user_id;
        $contact->visitor_hash = ViewCounter::visitorHash($request);
        $contact->save();

        if ($profile->notificationPref('contact_messages')) {
            try {
                Mail::to($profile->user->email)->send(new ContactMessageReceived($contact, $profile->first_name));
            } catch (\Throwable $e) {
                Log::warning('individuals: notification de message non envoyée', ['error' => $e->getMessage()]);
            }
        }

        return redirect()->to(route('individuals.profile', $profile->username) . '#contact')->with('contact_sent', true);
    }
}
