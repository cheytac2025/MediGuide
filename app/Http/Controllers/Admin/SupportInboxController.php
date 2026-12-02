<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportConversationStatus;
use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\SupportChat\SupportAvailabilityService;
use App\Services\SupportChat\SupportConversationService;
use App\Support\AdminHeader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportInboxController extends Controller
{
    public function __construct(
        private SupportConversationService $conversations,
        private SupportAvailabilityService $availability,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $this->normalizeFilter($request->query('filter'));

        $query = SupportConversation::query()
            ->with(['patient'])
            ->whereIn('status', array_map(
                fn (SupportConversationStatus $status): string => $status->value,
                SupportConversationStatus::inboxFilter($filter),
            ))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        $conversations = $query->paginate(20)->withQueryString();

        $availability = $this->availability->forAdmin($user);

        return view('admin.support.index', [
            'admin' => AdminHeader::from($user),
            'active' => 'support',
            'conversations' => $conversations,
            'filter' => $filter,
            'availability' => $availability,
            'effectivelyAvailable' => $this->availability->isEffectivelyAvailable($availability),
            'counts' => [
                'pending' => $this->countFilter('pending'),
                'active' => $this->countFilter('active'),
                'escalated' => $this->countFilter('escalated'),
                'resolved' => $this->countFilter('resolved'),
                'all' => SupportConversation::query()->count(),
            ],
        ]);
    }

    public function show(Request $request, SupportConversation $conversation): View
    {
        /** @var User $user */
        $user = $request->user();

        $conversation->load(['patient', 'assignedAdmin', 'messages.sender']);
        $availability = $this->availability->forAdmin($user);

        $user->unreadNotifications()
            ->where('data->support_conversation_id', $conversation->id)
            ->get()
            ->each->markAsRead();

        return view('admin.support.show', [
            'admin' => AdminHeader::from($user),
            'active' => 'support',
            'conversation' => $conversation,
            'messages' => $conversation->messages,
            'availability' => $availability,
            'effectivelyAvailable' => $this->availability->isEffectivelyAvailable($availability),
            'maxLength' => (int) config('support_chat.max_message_length', 2000),
            'patientSummary' => [
                'name' => $conversation->patient?->name ?? 'Patient',
                'email' => $conversation->patient?->email ?? '',
            ],
        ]);
    }

    public function accept(Request $request, SupportConversation $conversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->conversations->accept($conversation, $user);

        return redirect()
            ->route('admin.support.show', $updated)
            ->with('status', 'You are now handling this conversation.');
    }

    public function reply(Request $request, SupportConversation $conversation): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:'.(int) config('support_chat.max_message_length', 2000)],
            'client_message_id' => ['nullable', 'string', 'max:64'],
        ]);

        $message = $this->conversations->adminReply(
            $conversation,
            $user,
            $validated['message'],
            $validated['client_message_id'] ?? null,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => [
                    'id' => $message->id,
                    'sender_type' => $message->sender_type->value,
                    'body' => $message->body,
                ],
            ]);
        }

        return redirect()
            ->route('admin.support.show', $conversation)
            ->with('status', 'Reply sent.');
    }

    public function resolve(Request $request, SupportConversation $conversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->conversations->resolve($conversation, $user);

        return redirect()
            ->route('admin.support.show', $updated)
            ->with('status', 'Conversation marked resolved.');
    }

    public function reopen(Request $request, SupportConversation $conversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->conversations->reopen($conversation, $user, asPatient: false);

        return redirect()
            ->route('admin.support.show', $updated)
            ->with('status', 'Conversation reopened.');
    }

    public function messages(Request $request, SupportConversation $conversation): JsonResponse
    {
        $afterId = max(0, (int) $request->query('after_id', 0));

        $messages = SupportMessage::query()
            ->where('support_conversation_id', $conversation->id)
            ->when($afterId > 0, fn ($query) => $query->where('id', '>', $afterId))
            ->orderBy('id')
            ->get()
            ->map(fn (SupportMessage $message): array => [
                'id' => $message->id,
                'sender_type' => $message->sender_type->value,
                'sender_label' => $message->sender_type->label(),
                'body' => $message->body,
                'created_at' => optional($message->created_at)->timezone(config('app.timezone'))->format('M j, g:i A') ?? '',
            ]);

        return response()->json([
            'status' => $conversation->fresh()?->status->value,
            'messages' => $messages,
        ]);
    }

    private function normalizeFilter(mixed $filter): string
    {
        return is_string($filter) && in_array($filter, ['pending', 'active', 'escalated', 'resolved', 'all'], true)
            ? $filter
            : 'all';
    }

    private function countFilter(string $filter): int
    {
        return SupportConversation::query()
            ->whereIn('status', array_map(
                fn (SupportConversationStatus $status): string => $status->value,
                SupportConversationStatus::inboxFilter($filter),
            ))
            ->count();
    }
}
