<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MessageStatus;
use App\Http\Controllers\Admin\Concerns\InboxFilters;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Note;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessageInboxController extends Controller
{
    use InboxFilters;

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('admin/messages/index', [
            'filters' => $filters,
            'counts' => $this->counts(ContactMessage::query(), MessageStatus::cases()),
            'statuses' => $this->statuses(MessageStatus::cases()),
            'messages' => $this->filtered($filters)->latest()->latest('id')->withCount('notes')
                ->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (ContactMessage $message) => $this->row($message)),
        ]);
    }

    public function show(ContactMessage $message): Response
    {
        $message->load(['notes' => fn ($query) => $query->latest()->latest('id')->with('user:id,name')])->loadCount('notes');

        return Inertia::render('admin/messages/show', [
            'message' => [
                ...$this->row($message),
                'message' => $message->message,
                'sourceUrl' => $this->webUrl($message->source_url),
            ],
            'notes' => $message->notes->map(fn (Note $note) => $note->toAdminArray()),
            'statuses' => $this->statuses(MessageStatus::cases()),
        ]);
    }

    public function update(Request $request, ContactMessage $message): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', new Enum(MessageStatus::class)]]);

        $message->update($data);

        return back()->with('success', "Marked as {$message->status->label()}.");
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $message->delete();

        return to_route('admin.messages.index')->with('success', 'Message deleted.');
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($this->filters($request))->oldest()->oldest('id')->lazy()
            ->map(fn (ContactMessage $message) => [
                $message->created_at->format('Y-m-d H:i'),
                $message->name,
                $message->email,
                $message->phone,
                $message->topic,
                $message->message,
                $message->status->label(),
                $message->source_url,
            ]);

        return Csv::download('maidora-messages-'.now()->format('Y-m-d').'.csv', [
            'Received', 'Name', 'Email', 'Phone', 'Topic', 'Message', 'Status', 'Sent from',
        ], $rows);
    }

    /** @return array{status: ?string, search: string} */
    private function filters(Request $request): array
    {
        return [
            'status' => MessageStatus::tryFrom((string) $request->query('status'))?->value,
            'search' => mb_substr((string) $request->query('search'), 0, 100),
        ];
    }

    /**
     * @param  array{status: ?string, search: string}  $filters
     * @return Builder<ContactMessage>
     */
    private function filtered(array $filters): Builder
    {
        $query = ContactMessage::query()->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status));

        return $this->search($query, $filters['search'], ['name', 'email', 'phone', 'topic', 'message']);
    }

    /** @return array<string, mixed> */
    private function row(ContactMessage $message): array
    {
        return [
            'id' => $message->id,
            'name' => $message->name,
            'email' => $message->email,
            'phone' => $message->phone,
            'topic' => $message->topic,
            'excerpt' => Str::limit(preg_replace('/\s+/', ' ', $message->message) ?? '', 140),
            'status' => $message->status->value,
            'notesCount' => (int) $message->notes_count,
            'createdAt' => $message->created_at->toIso8601String(),
        ];
    }
}
