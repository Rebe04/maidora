<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessageReceived;
use App\Mail\MessageReceivedConfirmation;
use App\Models\ContactMessage;
use App\Support\ConfirmationLimiter;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

class ContactMessageController extends Controller
{
    public function store(StoreContactMessageRequest $request): RedirectResponse
    {
        // Saved first, so a message is never lost if the notification email fails.
        $message = ContactMessage::create([
            ...$request->safe()->except('website'),
            'source_url' => $request->headers->get('referer'),
        ]);

        $recipients = Settings::recipients('message');

        if ($recipients !== []) {
            Mail::to($recipients)->queue(new ContactMessageReceived($message));
        }

        if (Settings::forms()['message']['confirmation'] && ConfirmationLimiter::allows($message->email)) {
            Mail::to($message->email, $message->name)->queue(new MessageReceivedConfirmation($message));
        }

        return back()->with('success', 'Thanks! Your message is on its way.');
    }
}
