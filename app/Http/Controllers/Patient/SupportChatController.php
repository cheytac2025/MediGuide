<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\SupportChat\SupportAvailabilityService;
use App\Services\SupportChat\SupportConversationService;
use App\Support\PatientHeader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportChatController extends Controller
{
    public function __construct(
        private SupportConversationService $conversations,
        private SupportAvailabilityService $availability,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $threads = SupportConversation::query()
            ->where('patient_user_id', $user->id)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('patient.support.index', [
            'patient' => PatientHeader::from($user),
            'active' => 'help',
            'conversations' => $threads,
            'adminAvailable' => $this->availability->hasAvailableAdministrator(),
        ]);
    }

    public function create(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('patient.support.create', [
            'patient' => PatientHeader::from($user),
            'active' => 'help',
            'adminAvailable' => $this->availability->hasAvailableAdministrator(),
            'maxLength' => (int) config('support_chat.max_message_length', 2000),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:'.(int) config('support_chat.max_message_length', 2000)],
            'subject' => ['nullable', 'string', 'max:'.(int) config('support_chat.max_subject_length', 120)],
            'client_message_id' => ['nullable', 'string', 'max:64'],
        ]);

        $result = $this->conversations->start(
            $user,
            $validated['message'],
            $validated['subject'] ?? null,
            $validated['client_message_id'] ?? null,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'conversation_id' => $result['conversation']->id,
                'redirect' => route('patient.support.show', $result['conversation']),
            ]);
        }

        return redirect()->route('patient.support.show', $result['conversation']);
    }

    public function show(Request $request, SupportConversation $conversation): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizePatient($conversation, $user);

        $this->conversations->processTimeoutIfNeeded($conversation, $user);
        $conversation->refresh()->load(['messages.sender', 'assignedAdmin']);

        return view('patient.support.show', [
            'patient' => PatientHeader::from($user),
            'active' => 'help',
            'conversation' => $conversation,
            'messages' => $conversation->messages->where('is_visible_to_patient', true)->values(),
            'adminAvailable' => $this->availability->hasAvailableAdministrator(),
            'maxLength' => (int) config('support_chat.max_message_length', 2000),
            'pollUrl' => route('patient.support.messages', $conversation),
            'pollIntervalMs' => (int) config('support_chat.poll_interval_ms', 4000),
            'config' => [
                'sendUrl' => route('patient.support.messages.store', $conversation),
                'requestHumanUrl' => route('patient.support.request-human', $conversation),
                'closeUrl' => route('patient.support.close', $conversation),
                'reopenUrl' => route('patient.support.reopen', $conversation),
                'csrf' => csrf_token(),
                'initials' => $user->initials(),
                'maxLength' => (int) config('support_chat.max_message_length', 2000),
                'isOpen' => $conversation->status->isOpen(),
            ],
        ]);
    }

    public function messages(Request $request, SupportConversation $conversation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizePatient($conversation, $user);

        $this->conversations->processTimeoutIfNeeded($conversation, $user);
        $conversation->refresh();

        $afterId = max(0, (int) $request->query('after_id', 0));

        $messages = SupportMessage::query()
            ->where('support_conversation_id', $conversation->id)
            ->where('is_visible_to_patient', true)
            ->when($afterId > 0, fn ($query) => $query->where('id', '>', $afterId))
            ->orderBy('id')
            ->get()
            ->map(fn (SupportMessage $message): array => $this->presentMessage($message));

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'status' => $conversation->status->value,
                'status_label' => $conversation->status->label(),
                'is_open' => $conversation->status->isOpen(),
                'handled_by' => $conversation->handled_by->value,
            ],
            'messages' => $messages,
        ]);
    }

    public function storeMessage(Request $request, SupportConversation $conversation): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizePatient($conversation, $user);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:'.(int) config('support_chat.max_message_length', 2000)],
            'client_message_id' => ['nullable', 'string', 'max:64'],
        ]);

        $this->conversations->processTimeoutIfNeeded($conversation, $user);

        $result = $this->conversations->patientReply(
            $conversation->fresh() ?? $conversation,
            $user,
            $validated['message'],
            $validated['client_message_id'] ?? null,
        );

        if ($request->expectsJson()) {
            $payload = [
                'conversation' => [
                    'id' => $result['conversation']->id,
                    'status' => $result['conversation']->status->value,
                    'status_label' => $result['conversation']->status->label(),
                    'is_open' => $result['conversation']->status->isOpen(),
                ],
                'message' => $this->presentMessage($result['message']),
                'ai_message' => $result['ai_message'] instanceof SupportMessage
                    ? $this->presentMessage($result['ai_message'])
                    : null,
            ];

            return response()->json($payload);
        }

        return redirect()->route('patient.support.show', $result['conversation']);
    }

    public function requestHuman(Request $request, SupportConversation $conversation): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizePatient($conversation, $user);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->conversations->requestHuman($conversation, $user, $validated['note'] ?? null);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $updated->status->value,
                'message' => 'Human assistance requested.',
            ]);
        }

        return redirect()
            ->route('patient.support.show', $updated)
            ->with('status', 'Human assistance requested. An administrator will follow up.');
    }

    public function close(Request $request, SupportConversation $conversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizePatient($conversation, $user);

        $updated = $this->conversations->close($conversation, $user);

        return redirect()
            ->route('patient.support.show', $updated)
            ->with('status', 'Conversation closed.');
    }

    public function reopen(Request $request, SupportConversation $conversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizePatient($conversation, $user);

        $updated = $this->conversations->reopen($conversation, $user, asPatient: true);

        return redirect()
            ->route('patient.support.show', $updated)
            ->with('status', 'Conversation reopened.');
    }

    private function authorizePatient(SupportConversation $conversation, User $user): void
    {
        if (! $conversation->belongsToPatient($user)) {
            abort(403);
        }
    }

    /**
     * @return array{id: int, sender_type: string, sender_label: string, body: string, created_at: string}
     */
    private function presentMessage(SupportMessage $message): array
    {
        return [
            'id' => $message->id,
            'sender_type' => $message->sender_type->value,
            'sender_label' => $message->sender_type->label(),
            'body' => $message->body,
            'created_at' => optional($message->created_at)->timezone(config('app.timezone'))->format('M j, g:i A') ?? '',
        ];
    }
}
