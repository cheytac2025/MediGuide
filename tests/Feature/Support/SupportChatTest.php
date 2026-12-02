<?php

namespace Tests\Feature\Support;

use App\Enums\AdminSupportAvailabilityStatus;
use App\Enums\AuditAction;
use App\Enums\RoleName;
use App\Enums\SupportConversationStatus;
use App\Enums\SupportMessageSenderType;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Notifications\SupportAdminAttentionNotification;
use App\Notifications\SupportAdminRepliedNotification;
use App\Services\SupportChat\SupportAvailabilityService;
use App\Services\SupportChat\SupportConversationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        config([
            'services.anthropic.key' => 'test-anthropic-key',
            'services.anthropic.model' => 'claude-sonnet-5',
            'services.anthropic.version' => '2023-06-01',
            'services.anthropic.timeout' => 5,
            'support_chat.acceptance_timeout_seconds' => 30,
            'support_chat.heartbeat_ttl_seconds' => 60,
        ]);
    }

    public function test_guests_cannot_access_support_chat(): void
    {
        $this->get(route('patient.support.index'))->assertRedirect(route('login'));
        $this->get(route('patient.support.create'))->assertRedirect(route('login'));
    }

    public function test_non_patients_cannot_access_patient_support_chat(): void
    {
        foreach ([RoleName::HospitalStaff, RoleName::Doctor, RoleName::ItAdministrator] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('patient.support.index'))
                ->assertForbidden();
        }
    }

    public function test_authenticated_patient_can_open_support_chat(): void
    {
        $this->actingAs($this->patient())
            ->get(route('patient.support.index'))
            ->assertOk()
            ->assertSee('Help & Support')
            ->assertSee('New Conversation');
    }

    public function test_patients_cannot_access_admin_support_inbox(): void
    {
        $this->actingAs($this->patient())
            ->get(route('admin.support.index'))
            ->assertForbidden();
    }

    public function test_it_administrator_can_access_support_inbox(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.support.index'))
            ->assertOk()
            ->assertSee('Support Inbox')
            ->assertSee('Your Chat Availability');
    }

    public function test_ai_assists_when_no_administrator_is_available(): void
    {
        $this->fakeSupportClaude([
            'reply' => 'You can cancel an appointment from My Appointments.',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'How do I cancel an appointment?',
                'subject' => 'Cancel appointment',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();

        $this->assertSame(SupportConversationStatus::AiActive, $conversation->status);
        $this->assertDatabaseHas('support_messages', [
            'support_conversation_id' => $conversation->id,
            'sender_type' => SupportMessageSenderType::Ai->value,
        ]);
        $this->assertTrue(
            SupportMessage::query()
                ->where('support_conversation_id', $conversation->id)
                ->where('sender_type', SupportMessageSenderType::Ai->value)
                ->get()
                ->contains(fn (SupportMessage $message): bool => str_contains($message->body, 'cancel an appointment'))
        );
    }

    public function test_available_admin_puts_conversation_in_awaiting_state(): void
    {
        Http::fake();

        $admin = $this->admin();
        app(SupportAvailabilityService::class)->setStatus($admin, AdminSupportAvailabilityStatus::Available);

        $patient = $this->patient();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'I need help verifying my email.',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();

        $this->assertSame(SupportConversationStatus::AwaitingAdmin, $conversation->status);
        $this->assertNotNull($conversation->awaiting_admin_until);
        Http::assertNothingSent();
    }

    public function test_timeout_triggers_ai_fallback(): void
    {
        $this->fakeSupportClaude([
            'reply' => 'AI can help while an administrator is unavailable.',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        Carbon::setTestNow('2026-11-30 10:00:00');

        $admin = $this->admin();
        app(SupportAvailabilityService::class)->setStatus($admin, AdminSupportAvailabilityStatus::Available);

        $patient = $this->patient();
        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'Need login help',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(SupportConversationStatus::AwaitingAdmin, $conversation->status);

        Carbon::setTestNow('2026-11-30 10:01:00');

        $this->actingAs($patient)
            ->get(route('patient.support.show', $conversation))
            ->assertOk()
            ->assertSee('AI can help while an administrator is unavailable.');

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::AiActive, $conversation->status);

        Carbon::setTestNow();
    }

    public function test_admin_can_take_over_ai_conversation_and_reply(): void
    {
        Notification::fake();

        $this->fakeSupportClaude([
            'reply' => 'Temporary AI reply.',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();
        $admin = $this->admin();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'How do I book an appointment?',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(SupportConversationStatus::AiActive, $conversation->status);

        $this->actingAs($admin)
            ->post(route('admin.support.accept', $conversation))
            ->assertRedirect(route('admin.support.show', $conversation));

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::HumanActive, $conversation->status);
        $this->assertSame($admin->id, $conversation->assigned_admin_user_id);

        $this->actingAs($admin)
            ->post(route('admin.support.reply', $conversation), [
                'message' => 'I can walk you through booking now.',
            ])
            ->assertRedirect();

        Notification::assertSentTo($patient, SupportAdminRepliedNotification::class);

        $this->assertTrue(
            SupportMessage::query()
                ->where('support_conversation_id', $conversation->id)
                ->where('sender_type', SupportMessageSenderType::Admin->value)
                ->exists()
        );
    }

    public function test_patient_cannot_view_another_patients_conversation(): void
    {
        $owner = $this->patient(['email' => 'owner@example.com']);
        $other = $this->patient(['email' => 'other@example.com']);

        $conversation = SupportConversation::query()->create([
            'patient_user_id' => $owner->id,
            'status' => SupportConversationStatus::AiActive,
            'subject' => 'Private',
            'last_message_at' => now(),
        ]);

        $this->actingAs($other)
            ->get(route('patient.support.show', $conversation))
            ->assertForbidden();
    }

    public function test_patient_can_request_human_assistance_and_admins_are_notified(): void
    {
        Notification::fake();

        $this->fakeSupportClaude([
            'reply' => 'Here is AI help.',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();
        $admin = $this->admin();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'I still need a person.',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();

        $this->actingAs($patient)
            ->post(route('patient.support.request-human', $conversation))
            ->assertRedirect();

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Escalated, $conversation->status);

        Notification::assertSentTo($admin, SupportAdminAttentionNotification::class);
    }

    public function test_ai_failure_queues_escalation_instead_of_discarding_concern(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => ['type' => 'api_error']], 500),
        ]);

        $patient = $this->patient();
        $admin = $this->admin();
        Notification::fake();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'Please help with OTP.',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(SupportConversationStatus::Escalated, $conversation->status);
        $this->assertNotNull($conversation->ai_failed_at);

        Notification::assertSentTo($admin, SupportAdminAttentionNotification::class);
    }

    public function test_duplicate_client_message_id_does_not_create_duplicate_patient_messages(): void
    {
        $this->fakeSupportClaude([
            'reply' => 'AI reply',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();
        $service = app(SupportConversationService::class);

        $first = $service->start($patient, 'Hello support', null, '11111111-1111-1111-1111-111111111111');
        $conversation = $first['conversation'];

        $before = SupportMessage::query()->where('sender_type', SupportMessageSenderType::Patient->value)->count();

        $service->patientReply($conversation, $patient, 'Hello support', '22222222-2222-2222-2222-222222222222');
        $service->patientReply($conversation->fresh(), $patient, 'Hello support', '22222222-2222-2222-2222-222222222222');

        $after = SupportMessage::query()->where('sender_type', SupportMessageSenderType::Patient->value)->count();

        $this->assertSame($before + 1, $after);
        Http::assertSentCount(2);
    }

    public function test_repeated_start_client_message_id_opens_one_conversation(): void
    {
        $this->fakeSupportClaude([
            'reply' => 'AI reply',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();
        $service = app(SupportConversationService::class);
        $clientMessageId = '66666666-6666-6666-6666-666666666666';

        $first = $service->start($patient, 'How do I book an appointment?', null, $clientMessageId);
        $second = $service->start($patient, 'How do I book an appointment?', null, $clientMessageId);

        $this->assertSame($first['conversation']->id, $second['conversation']->id);
        $this->assertSame(1, SupportConversation::query()->count());
        $this->assertNull($second['ai_message']);
        Http::assertSentCount(1);
    }

    public function test_repeated_admin_client_message_id_sends_one_reply_and_one_notification(): void
    {
        Notification::fake();
        $this->fakeSupportClaude([
            'reply' => 'Temporary AI reply.',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();
        $admin = $this->admin();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'How do I book an appointment?',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();
        $clientMessageId = '33333333-3333-3333-3333-333333333333';

        $this->actingAs($admin)
            ->post(route('admin.support.reply', $conversation), [
                'message' => 'Open My Appointments and choose the booking.',
                'client_message_id' => $clientMessageId,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.support.reply', $conversation), [
                'message' => 'Open My Appointments and choose the booking.',
                'client_message_id' => $clientMessageId,
            ])
            ->assertRedirect();

        $this->assertSame(
            1,
            SupportMessage::query()
                ->where('support_conversation_id', $conversation->id)
                ->where('sender_type', SupportMessageSenderType::Admin->value)
                ->count()
        );
        Notification::assertSentToTimes($patient, SupportAdminRepliedNotification::class, 1);
    }

    public function test_identical_admin_text_with_new_client_ids_is_kept(): void
    {
        Notification::fake();
        $this->fakeSupportClaude([
            'reply' => 'Temporary AI reply.',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();
        $admin = $this->admin();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'How do I book an appointment?',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();

        foreach (['44444444-4444-4444-4444-444444444444', '55555555-5555-5555-5555-555555555555'] as $clientMessageId) {
            $this->actingAs($admin)
                ->post(route('admin.support.reply', $conversation), [
                    'message' => 'Please check My Appointments.',
                    'client_message_id' => $clientMessageId,
                ])
                ->assertRedirect();
        }

        $this->assertSame(
            2,
            SupportMessage::query()
                ->where('support_conversation_id', $conversation->id)
                ->where('sender_type', SupportMessageSenderType::Admin->value)
                ->count()
        );
        Notification::assertSentToTimes($patient, SupportAdminRepliedNotification::class, 2);
    }

    public function test_urgent_medical_message_escalates_without_diagnosis(): void
    {
        Http::fake();

        $patient = $this->patient();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'I have chest pain and I cannot breathe.',
            ])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();
        $this->assertSame(SupportConversationStatus::Escalated, $conversation->status);

        $ai = SupportMessage::query()
            ->where('support_conversation_id', $conversation->id)
            ->where('sender_type', SupportMessageSenderType::Ai->value)
            ->firstOrFail();

        $this->assertStringContainsString('emergency', strtolower($ai->body));
        $this->assertStringNotContainsString('diagnosis', strtolower($ai->body));
        Http::assertNothingSent();
    }

    public function test_login_alone_does_not_make_admin_available(): void
    {
        $admin = $this->admin();
        $service = app(SupportAvailabilityService::class);

        $this->assertFalse($service->hasAvailableAdministrator());

        $record = $service->forAdmin($admin);
        $this->assertSame(AdminSupportAvailabilityStatus::Offline, $record->status);
    }

    public function test_stale_heartbeat_is_not_treated_as_available(): void
    {
        $admin = $this->admin();
        $service = app(SupportAvailabilityService::class);
        $service->setStatus($admin, AdminSupportAvailabilityStatus::Available);

        Carbon::setTestNow(now()->addMinutes(10));

        $this->assertFalse($service->hasAvailableAdministrator());

        Carbon::setTestNow();
    }

    public function test_support_actions_are_audited(): void
    {
        $this->fakeSupportClaude([
            'reply' => 'Audited AI reply',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'How do I verify email?',
            ])
            ->assertRedirect();

        $this->assertTrue(
            DB::table('audit_events')
                ->where('action', AuditAction::SupportConversationStarted->value)
                ->exists()
        );
        $this->assertTrue(
            DB::table('audit_events')
                ->where('action', AuditAction::SupportAiReplied->value)
                ->exists()
        );
    }

    public function test_patient_can_close_and_reopen_conversation(): void
    {
        $this->fakeSupportClaude([
            'reply' => 'AI reply',
            'intent' => 'faq',
            'escalate' => false,
            'escalate_reason' => null,
            'redirect_to_front_desk' => false,
        ]);

        $patient = $this->patient();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), ['message' => 'Need help'])
            ->assertRedirect();

        $conversation = SupportConversation::query()->firstOrFail();

        $this->actingAs($patient)
            ->post(route('patient.support.close', $conversation))
            ->assertRedirect();

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Closed, $conversation->status);

        $this->actingAs($patient)
            ->post(route('patient.support.reopen', $conversation))
            ->assertRedirect();

        $conversation->refresh();
        $this->assertSame(SupportConversationStatus::Pending, $conversation->status);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fakeSupportClaude(array $payload): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'id' => 'msg_support_test',
                'type' => 'message',
                'role' => 'assistant',
                'stop_reason' => 'end_turn',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($payload, JSON_THROW_ON_ERROR),
                    ],
                ],
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function patient(array $attributes = []): User
    {
        return User::factory()->role(RoleName::Patient)->create($attributes);
    }

    private function admin(): User
    {
        return User::factory()->role(RoleName::ItAdministrator)->create([
            'first_name' => 'Dev',
            'last_name' => 'Admin',
            'name' => 'Dev Admin',
            'email' => 'it-support-admin@example.com',
        ]);
    }
}
