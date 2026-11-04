<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreQuoteRequest;
use App\Mail\QuoteReceivedConfirmation;
use App\Mail\QuoteRequested;
use App\Models\QuoteRequest;
use App\Support\ConfirmationLimiter;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

class QuoteRequestController extends Controller
{
    public function store(StoreQuoteRequest $request): RedirectResponse
    {
        // Saved first, so a lead is never lost if the notification email fails.
        $referer = $request->headers->get('referer');
        $quote = QuoteRequest::create([
            ...$request->safe()->except('website'),
            'source_url' => $referer,
            'utm' => QuoteRequest::utmFrom($referer),
        ]);

        $recipients = Settings::recipients('quote');

        if ($recipients !== []) {
            Mail::to($recipients)->queue(new QuoteRequested($quote));
        }

        if (Settings::forms()['quote']['confirmation'] && ConfirmationLimiter::allows($quote->email)) {
            Mail::to($quote->email, $quote->name)->queue(new QuoteReceivedConfirmation($quote));
        }

        return back()->with('success', 'Thanks! We’ve received your request and will be in touch with a tailored quote.');
    }
}
