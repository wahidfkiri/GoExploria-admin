<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Vendor\Individuals\Models\ContactMessage;

class MessageController extends AppController
{
    public function index(Request $request)
    {
        $messages = ContactMessage::where('recipient_user_id', $request->user()->id)
            ->latest()->paginate(config('individuals.per_page.dashboard'));

        return $this->view($request, 'individuals::app.messages', ['messages' => $messages]);
    }

    public function markRead(Request $request, int $message)
    {
        $item = ContactMessage::where('recipient_user_id', $request->user()->id)->findOrFail($message);
        $item->read_at ??= now();
        $item->save();

        return back();
    }

    public function destroy(Request $request, int $message)
    {
        ContactMessage::where('recipient_user_id', $request->user()->id)->findOrFail($message)->delete();

        return back()->with('status', 'Message supprimé.');
    }
}
