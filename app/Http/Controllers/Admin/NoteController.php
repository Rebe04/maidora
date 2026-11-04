<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Customer;
use App\Models\JobApplication;
use App\Models\Note;
use App\Models\QuoteRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Internal notes on inbox items. Anyone on the team adds them; the author or the owner deletes them. */
class NoteController extends Controller
{
    /** Inbox URL segment => the model its notes belong to. */
    private const NOTABLE = [
        'quotes' => QuoteRequest::class,
        'messages' => ContactMessage::class,
        'applications' => JobApplication::class,
        'bookings' => Booking::class,
        'customers' => Customer::class,
    ];

    public function store(Request $request, string $inbox, string $id): RedirectResponse
    {
        $model = self::NOTABLE[$inbox] ?? abort(404);
        $notable = $model::query()->findOrFail($id);

        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'for_crew' => ['boolean']]);

        $notable->notes()->create([
            'body' => trim($data['body']),
            // Only a booking has a cleaner to share it with.
            'for_crew' => $inbox === 'bookings' && ($data['for_crew'] ?? false),
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Note added.');
    }

    public function destroy(Request $request, Note $note): RedirectResponse
    {
        abort_unless($note->user_id === $request->user()->id || $request->user()->isOwner(), 403);

        $note->delete();

        return back()->with('success', 'Note deleted.');
    }
}
