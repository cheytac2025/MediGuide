<?php

namespace App\Services\SupportChat;

use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Enums\SupportConversationStatus;
use App\Enums\SupportHandledBy;
use App\Enums\SupportMessageSenderType;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Notifications\SupportAdminAttentionNotification;
use App\Notifications\SupportAdminRepliedNotification;
use App\Notifications\SupportConversationResolvedNotification;
use App\Support\Audit\AuditTrailService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportConversationService
{
    public function __construct(
        private SupportAvailabilityService $availability,
        private ClaudeSupportService $claude,
        private AuditTrailService $audit,
    ) {}

    /**
     * @return array{conversation: SupportConversation, message: SupportMessage, ai_message: SupportMessage|null}
     */
    public function start(User $patient, string $body, ?string $subject = null, ?string $clientMessageId = null): array
    {
        $body = $this->normalizeBody($body);
        $subject = $this->normalizeSubject($subject) ?? Str::limit($body, 80, '…');
        $clientMessageId = $this->normalizeClientMessageId($clientMessageId);

        $result = DB::transaction(function () use ($patient, $body, $subject, $clientMessageId): array {
            User::query()->whereKey($patient->id)->lockForUpdate()->first();

            if ($clientMessageId !== null) {
                $existing = $this->existingClientMessage($patient, $clientMessageId, SupportMessageSenderType::Patient);

                if ($existing instanceof SupportMessage) {
                    return [
                        'created' => false,
                        'conversation' => $existing->conversation,
                        'message' => $existing,
                    ];
                }
            }

            $conversation = SupportConversation::query()->create([
                'patient_user_id' => $patient->id,
                'status' => SupportConversationStatus::Pending,
                'handled_by' => SupportHandledBy::None,
                'subject' => $subject,
                'last_message_at' => now(),
            ]);

            $message = $this->storeMessage(
                $conversation,
                SupportMessageSenderType::Patient,
                $patient->id,
                $body,
                $clientMessageId,
            );

            $this->audit->recordFor(
                AuditAction::SupportConversationStarted,
                AuditOutcome::Success,
                $conversation,
                ['subject_length' => mb_strlen((string) $subject)],
                $patient,
            );

            return [
                'created' => true,
                'conversation' => $conversation,
                'message' => $message,
            ];
        });

        $conversation = $result['conversation'];
        $message = $result['message'];

        if ($result['created'] !== true) {
            return [
                'conversation' => $conversation,
                'message' => $message,
                'ai_message' => null,
            ];
        }

        $aiMessage = $this->routeAfterPatientMessage($conversation, $patient, $body, notifyAdmins: true);

        return [
            'conversation' => $conversation->fresh(['messages', 'assignedAdmin']) ?? $conversation,
            'message' => $message,
            'ai_message' => $aiMessage,
        ];
    }

    /**
     * @return array{message: SupportMessage, ai_message: SupportMessage|null, conversation: SupportConversation}
     */
    public function patientReply(SupportConversation $conversation, User $patient, string $body, ?string $clientMessageId = null): array
    {
        $this->assertPatientOwner($conversation, $patient);
        $this->assertOpenForPatientMessaging($conversation);

        $body = $this->normalizeBody($body);
        $clientMessageId = $this->normalizeClientMessageId($clientMessageId);

        if ($clientMessageId !== null) {
            $existing = SupportMessage::query()
                ->where('support_conversation_id', $conversation->id)
                ->where('client_message_id', $clientMessageId)
                ->first();

            if ($existing instanceof SupportMessage) {
                return [
                    'message' => $existing,
                    'ai_message' => null,
                    'conversation' => $conversation->fresh() ?? $conversation,
                ];
            }
        }

        $message = DB::transaction(function () use ($conversation, $patient, $body, $clientMessageId): SupportMessage {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $this->assertOpenForPatientMessaging($conversation);

            $message = $this->storeMessage(
                $conversation,
                SupportMessageSenderType::Patient,
                $patient->id,
                $body,
                $clientMessageId,
            );

            if (! $message->wasRecentlyCreated) {
                return $message;
            }

            $conversation->last_message_at = now();
            $conversation->save();

            $this->audit->recordFor(
                AuditAction::SupportMessageSent,
                AuditOutcome::Success,
                $conversation,
                ['sender' => 'patient'],
                $patient,
            );

            return $message;
        });

        if (! $message->wasRecentlyCreated) {
            return [
                'message' => $message,
                'ai_message' => null,
                'conversation' => $conversation->fresh(['messages', 'assignedAdmin']) ?? $conversation,
            ];
        }

        $conversation = $conversation->fresh() ?? $conversation;
        $aiMessage = null;

        if ($conversation->status === SupportConversationStatus::HumanActive) {
            $this->notifyAdministrators($conversation, 'new_patient_message');
        } else {
            $aiMessage = $this->routeAfterPatientMessage($conversation, $patient, $body, notifyAdmins: true);
        }

        return [
            'message' => $message,
            'ai_message' => $aiMessage,
            'conversation' => $conversation->fresh(['messages', 'assignedAdmin']) ?? $conversation,
        ];
    }

    public function requestHuman(SupportConversation $conversation, User $patient, ?string $note = null): SupportConversation
    {
        $this->assertPatientOwner($conversation, $patient);

        return DB::transaction(function () use ($conversation, $patient, $note): SupportConversation {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if (! $conversation->status->isOpen()) {
                throw ValidationException::withMessages([
                    'conversation' => 'This conversation is closed. Reopen it to request help again.',
                ]);
            }

            $conversation->human_requested_at = now();
            $conversation->status = SupportConversationStatus::Escalated;
            $conversation->escalated_at = now();
            $conversation->escalation_reason = $note !== null && trim($note) !== ''
                ? Str::limit(trim($note), 255, '')
                : 'Patient requested human assistance.';
            $conversation->awaiting_admin_until = null;
            $conversation->save();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                null,
                'You requested help from a hospital administrator. Your concern has been queued for follow-up.',
            );

            $this->audit->recordFor(
                AuditAction::SupportHumanRequested,
                AuditOutcome::Success,
                $conversation,
                [],
                $patient,
            );

            $this->notifyAdministrators($conversation, 'human_requested');

            return $conversation->fresh() ?? $conversation;
        });
    }

    public function close(SupportConversation $conversation, User $patient): SupportConversation
    {
        $this->assertPatientOwner($conversation, $patient);

        return DB::transaction(function () use ($conversation, $patient): SupportConversation {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $conversation->status = SupportConversationStatus::Closed;
            $conversation->closed_at = now();
            $conversation->awaiting_admin_until = null;
            $conversation->save();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                $patient->id,
                'You closed this support conversation.',
            );

            $this->audit->recordFor(
                AuditAction::SupportConversationClosed,
                AuditOutcome::Success,
                $conversation,
                ['by' => 'patient'],
                $patient,
            );

            return $conversation->fresh() ?? $conversation;
        });
    }

    public function reopen(SupportConversation $conversation, User $actor, bool $asPatient = true): SupportConversation
    {
        if ($asPatient) {
            $this->assertPatientOwner($conversation, $actor);
        }

        return DB::transaction(function () use ($conversation, $actor, $asPatient): SupportConversation {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($conversation->status->isOpen()) {
                return $conversation;
            }

            $conversation->status = SupportConversationStatus::Pending;
            $conversation->reopened_at = now();
            $conversation->resolved_at = null;
            $conversation->resolved_by_user_id = null;
            $conversation->closed_at = null;
            $conversation->assigned_admin_user_id = null;
            $conversation->accepted_at = null;
            $conversation->save();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                $actor->id,
                $asPatient
                    ? 'You reopened this support conversation.'
                    : 'An administrator reopened this support conversation.',
            );

            $this->audit->recordFor(
                AuditAction::SupportConversationReopened,
                AuditOutcome::Success,
                $conversation,
                ['by' => $asPatient ? 'patient' : 'admin'],
                $actor,
            );

            return $conversation->fresh() ?? $conversation;
        });
    }

    public function accept(SupportConversation $conversation, User $admin): SupportConversation
    {
        return DB::transaction(function () use ($conversation, $admin): SupportConversation {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if (! $conversation->status->isOpen()) {
                throw ValidationException::withMessages([
                    'conversation' => 'This conversation is already resolved or closed.',
                ]);
            }

            $wasAi = in_array($conversation->status, [
                SupportConversationStatus::AiActive,
                SupportConversationStatus::Escalated,
            ], true) || $conversation->handled_by === SupportHandledBy::Ai
                || $conversation->handled_by === SupportHandledBy::Mixed;

            $conversation->assigned_admin_user_id = $admin->id;
            $conversation->status = SupportConversationStatus::HumanActive;
            $conversation->accepted_at = now();
            $conversation->awaiting_admin_until = null;
            $conversation->handled_by = $this->markHandledBy($conversation->handled_by, SupportHandledBy::Human);
            $conversation->save();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                $admin->id,
                $wasAi
                    ? 'An administrator has taken over this conversation.'
                    : 'An administrator has joined this conversation.',
            );

            $this->audit->recordFor(
                $wasAi ? AuditAction::SupportAdminTakeover : AuditAction::SupportAdminAccepted,
                AuditOutcome::Success,
                $conversation,
                [],
                $admin,
            );

            return $conversation->fresh(['messages', 'patient', 'assignedAdmin']) ?? $conversation;
        });
    }

    public function adminReply(SupportConversation $conversation, User $admin, string $body, ?string $clientMessageId = null): SupportMessage
    {
        $body = $this->normalizeBody($body);
        $clientMessageId = $this->normalizeClientMessageId($clientMessageId);

        return DB::transaction(function () use ($conversation, $admin, $body, $clientMessageId): SupportMessage {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($clientMessageId !== null) {
                $existing = $this->existingClientMessage($admin, $clientMessageId, SupportMessageSenderType::Admin, $conversation->id);

                if ($existing instanceof SupportMessage) {
                    return $existing;
                }
            }

            if (! $conversation->status->isOpen()) {
                throw ValidationException::withMessages([
                    'conversation' => 'Resolve or reopen the conversation before replying.',
                ]);
            }

            $needsTakeover = $conversation->status !== SupportConversationStatus::HumanActive
                || (int) $conversation->assigned_admin_user_id !== (int) $admin->id;

            if ($needsTakeover) {
                $wasAi = in_array($conversation->status, [
                    SupportConversationStatus::AiActive,
                    SupportConversationStatus::Escalated,
                ], true) || in_array($conversation->handled_by, [
                    SupportHandledBy::Ai,
                    SupportHandledBy::Mixed,
                ], true);

                $conversation->assigned_admin_user_id = $admin->id;
                $conversation->accepted_at = now();
                $conversation->status = SupportConversationStatus::HumanActive;
                $conversation->awaiting_admin_until = null;
                $conversation->handled_by = $this->markHandledBy($conversation->handled_by, SupportHandledBy::Human);
                $conversation->save();

                $this->storeMessage(
                    $conversation,
                    SupportMessageSenderType::System,
                    $admin->id,
                    $wasAi
                        ? 'An administrator has taken over this conversation.'
                        : 'An administrator has joined this conversation.',
                );

                $this->audit->recordFor(
                    $wasAi ? AuditAction::SupportAdminTakeover : AuditAction::SupportAdminAccepted,
                    AuditOutcome::Success,
                    $conversation,
                    [],
                    $admin,
                );
            }

            $message = $this->storeMessage(
                $conversation,
                SupportMessageSenderType::Admin,
                $admin->id,
                $body,
                $clientMessageId,
            );

            if (! $message->wasRecentlyCreated) {
                return $message;
            }

            $conversation->last_message_at = now();
            $conversation->status = SupportConversationStatus::HumanActive;
            $conversation->handled_by = $this->markHandledBy($conversation->handled_by, SupportHandledBy::Human);
            $conversation->awaiting_admin_until = null;
            $conversation->save();

            $this->audit->recordFor(
                AuditAction::SupportAdminReplied,
                AuditOutcome::Success,
                $conversation,
                [],
                $admin,
            );

            $patient = $conversation->patient;
            if ($patient instanceof User) {
                $patient->notify(new SupportAdminRepliedNotification($conversation));
            }

            return $message;
        });
    }

    public function resolve(SupportConversation $conversation, User $admin): SupportConversation
    {
        return DB::transaction(function () use ($conversation, $admin): SupportConversation {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $conversation->status = SupportConversationStatus::Resolved;
            $conversation->resolved_at = now();
            $conversation->resolved_by_user_id = $admin->id;
            $conversation->awaiting_admin_until = null;
            $conversation->save();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                $admin->id,
                'This support concern was marked resolved by an administrator.',
            );

            $this->audit->recordFor(
                AuditAction::SupportConversationResolved,
                AuditOutcome::Success,
                $conversation,
                [],
                $admin,
            );

            $patient = $conversation->patient;
            if ($patient instanceof User) {
                $patient->notify(new SupportConversationResolvedNotification($conversation));
            }

            return $conversation->fresh() ?? $conversation;
        });
    }

    /**
     * Process expired awaiting-admin timeouts for a single conversation.
     */
    public function processTimeoutIfNeeded(SupportConversation $conversation, User $patient): ?SupportMessage
    {
        if ($conversation->status !== SupportConversationStatus::AwaitingAdmin) {
            return null;
        }

        if ($conversation->awaiting_admin_until === null || $conversation->awaiting_admin_until->isFuture()) {
            return null;
        }

        $body = DB::transaction(function () use ($conversation): ?string {
            $conversation = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($conversation->status !== SupportConversationStatus::AwaitingAdmin) {
                return null;
            }

            if ($conversation->awaiting_admin_until === null || $conversation->awaiting_admin_until->isFuture()) {
                return null;
            }

            $latestPatient = $conversation->messages()
                ->where('sender_type', SupportMessageSenderType::Patient->value)
                ->orderByDesc('id')
                ->first();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                null,
                'No administrator accepted within the waiting period. Claude AI will assist now. You can still request a human administrator.',
            );

            // Clear the wait window so concurrent polls do not double-timeout.
            $conversation->awaiting_admin_until = null;
            $conversation->status = SupportConversationStatus::AiActive;
            $conversation->save();

            return $latestPatient?->body ?? 'Hello';
        });

        if ($body === null) {
            return null;
        }

        $conversation = $conversation->fresh() ?? $conversation;

        return $this->dispatchAi($conversation, $patient, $body, escalateOnFailure: true);
    }

    private function routeAfterPatientMessage(
        SupportConversation $conversation,
        User $patient,
        string $body,
        bool $notifyAdmins,
    ): ?SupportMessage {
        if ($this->availability->hasAvailableAdministrator()
            && ! in_array($conversation->status, [
                SupportConversationStatus::HumanActive,
                SupportConversationStatus::AiActive,
            ], true)) {
            $timeout = min(300, max(15, (int) config('support_chat.acceptance_timeout_seconds', 60)));
            $conversation->status = SupportConversationStatus::AwaitingAdmin;
            $conversation->awaiting_admin_until = now()->addSeconds($timeout);
            $conversation->save();

            $this->storeMessage(
                $conversation,
                SupportMessageSenderType::System,
                null,
                'An administrator is available. Please wait a moment while we connect you. If no one accepts shortly, Claude AI will assist.',
            );

            if ($notifyAdmins) {
                $this->notifyAdministrators($conversation, 'awaiting_acceptance');
            }

            return null;
        }

        if ($conversation->status === SupportConversationStatus::HumanActive) {
            if ($notifyAdmins) {
                $this->notifyAdministrators($conversation, 'new_patient_message');
            }

            return null;
        }

        return $this->dispatchAi($conversation, $patient, $body, escalateOnFailure: true);
    }

    private function dispatchAi(
        SupportConversation $conversation,
        User $patient,
        string $body,
        bool $escalateOnFailure,
    ): SupportMessage {
        // Prevent duplicate AI replies if an admin just took over.
        $fresh = SupportConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

        if ($fresh->status === SupportConversationStatus::HumanActive) {
            return $this->storeMessage(
                $fresh,
                SupportMessageSenderType::System,
                null,
                'An administrator is handling this conversation.',
                null,
                false,
            );
        }

        $result = $this->claude->respond($fresh, $patient, $body);

        $aiMessage = $this->storeMessage(
            $fresh,
            SupportMessageSenderType::Ai,
            null,
            $result['reply'],
            null,
            true,
            [
                'intent' => $result['intent'],
                'redirect_to_front_desk' => $result['redirect_to_front_desk'],
                'emergency' => $result['emergency'],
                'failed' => $result['failed'],
            ],
        );

        $fresh->last_message_at = now();
        $fresh->handled_by = $this->markHandledBy($fresh->handled_by, SupportHandledBy::Ai);
        $fresh->awaiting_admin_until = null;

        if ($result['failed']) {
            $fresh->ai_failed_at = now();
            $fresh->status = SupportConversationStatus::Escalated;
            $fresh->escalated_at = now();
            $fresh->escalation_reason = $result['escalate_reason'] ?? 'AI support response failed.';

            $this->audit->recordFor(
                AuditAction::SupportAiFailed,
                AuditOutcome::Failure,
                $fresh,
                [],
                $patient,
            );

            $this->notifyAdministrators($fresh, 'ai_failed');
        } elseif ($result['escalate']) {
            $fresh->status = SupportConversationStatus::Escalated;
            $fresh->escalated_at = now();
            $fresh->escalation_reason = $result['escalate_reason'] ?? 'AI recommended human follow-up.';
            $fresh->ai_failed_at = null;

            $this->audit->recordFor(
                AuditAction::SupportConversationEscalated,
                AuditOutcome::Success,
                $fresh,
                ['reason' => $fresh->escalation_reason],
                $patient,
            );

            $this->notifyAdministrators($fresh, 'ai_escalated');
        } else {
            $fresh->status = SupportConversationStatus::AiActive;
        }

        $fresh->save();

        if (! $result['failed']) {
            $this->audit->recordFor(
                AuditAction::SupportAiReplied,
                AuditOutcome::Success,
                $fresh,
                ['intent' => $result['intent']],
                $patient,
            );
        }

        if ($escalateOnFailure && $result['failed']) {
            $this->storeMessage(
                $fresh,
                SupportMessageSenderType::System,
                null,
                'Your concern remains in the administrator follow-up queue.',
            );
        }

        return $aiMessage;
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function storeMessage(
        SupportConversation $conversation,
        SupportMessageSenderType $senderType,
        ?int $senderUserId,
        string $body,
        ?string $clientMessageId = null,
        bool $visible = true,
        ?array $metadata = null,
    ): SupportMessage {
        try {
            $message = SupportMessage::query()->create([
                'support_conversation_id' => $conversation->id,
                'sender_type' => $senderType,
                'sender_user_id' => $senderUserId,
                'body' => $body,
                'client_message_id' => $clientMessageId,
                'is_visible_to_patient' => $visible,
                'metadata' => $metadata,
            ]);
        } catch (QueryException $exception) {
            if ($clientMessageId !== null && $this->isUniqueViolation($exception)) {
                $existing = SupportMessage::query()
                    ->where('support_conversation_id', $conversation->id)
                    ->where('client_message_id', $clientMessageId)
                    ->first();

                if ($existing instanceof SupportMessage) {
                    return $existing;
                }
            }

            throw $exception;
        }

        $conversation->last_message_at = now();
        $conversation->save();

        return $message;
    }

    private function notifyAdministrators(SupportConversation $conversation, string $event): void
    {
        $admins = $event === 'awaiting_acceptance'
            ? $this->availability->availableAdministrators()
            : $this->availability->allAdministrators();

        if ($admins->isEmpty()) {
            $admins = $this->availability->allAdministrators();
        }

        foreach ($admins as $admin) {
            $admin->notify(new SupportAdminAttentionNotification($conversation, $event));
        }
    }

    private function markHandledBy(SupportHandledBy $current, SupportHandledBy $incoming): SupportHandledBy
    {
        if ($current === SupportHandledBy::None) {
            return $incoming;
        }

        if ($current === $incoming) {
            return $current;
        }

        return SupportHandledBy::Mixed;
    }

    private function assertPatientOwner(SupportConversation $conversation, User $patient): void
    {
        if (! $conversation->belongsToPatient($patient)) {
            abort(403);
        }
    }

    private function assertOpenForPatientMessaging(SupportConversation $conversation): void
    {
        if (! $conversation->status->isOpen()) {
            throw ValidationException::withMessages([
                'message' => 'This conversation is closed. Reopen it to send another message.',
            ]);
        }
    }

    private function normalizeBody(string $body): string
    {
        $body = trim($body);
        $max = max(1, (int) config('support_chat.max_message_length', 2000));

        if ($body === '') {
            throw ValidationException::withMessages([
                'message' => 'Please enter a message.',
            ]);
        }

        if (mb_strlen($body) > $max) {
            throw ValidationException::withMessages([
                'message' => "Messages may not exceed {$max} characters.",
            ]);
        }

        return $body;
    }

    private function normalizeSubject(?string $subject): ?string
    {
        if ($subject === null) {
            return null;
        }

        $subject = trim($subject);

        if ($subject === '') {
            return null;
        }

        $max = max(1, (int) config('support_chat.max_subject_length', 120));

        return Str::limit($subject, $max, '');
    }

    private function existingClientMessage(
        User $sender,
        string $clientMessageId,
        SupportMessageSenderType $senderType,
        ?int $conversationId = null,
    ): ?SupportMessage {
        return SupportMessage::query()
            ->where('client_message_id', $clientMessageId)
            ->where('sender_user_id', $sender->id)
            ->where('sender_type', $senderType->value)
            ->when($conversationId !== null, fn ($query) => $query->where('support_conversation_id', $conversationId))
            ->first();
    }

    private function normalizeClientMessageId(?string $clientMessageId): ?string
    {
        if ($clientMessageId === null || trim($clientMessageId) === '') {
            return null;
        }

        $clientMessageId = trim($clientMessageId);

        if (preg_match('/^[A-Za-z0-9-]{8,64}$/', $clientMessageId) !== 1) {
            throw ValidationException::withMessages([
                'client_message_id' => 'Invalid client message id.',
            ]);
        }

        return $clientMessageId;
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000' || $driverCode === 1062 || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
