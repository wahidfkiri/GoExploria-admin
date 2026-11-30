<?php

namespace Vendor\Individuals\Http\Controllers\App;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Vendor\Individuals\Models\ContactMessage;
use Vendor\Individuals\Models\IndividualProfile;

/** Base des contrôleurs /app : profil courant + données communes au gabarit. */
abstract class AppController extends Controller
{
    use AuthorizesRequests;

    protected function profile(Request $request): IndividualProfile
    {
        return $request->attributes->get('individualProfile');
    }

    protected function layoutData(Request $request): array
    {
        return [
            'me' => $this->profile($request),
            'unreadMessages' => ContactMessage::where('recipient_user_id', $request->user()->id)->whereNull('read_at')->count(),
        ];
    }

    protected function view(Request $request, string $view, array $data = [])
    {
        return view($view, $this->layoutData($request) + $data);
    }
}
