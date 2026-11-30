<?php

namespace Tests\Feature\Support;

use App\Enums\RoleName;
use App\Enums\SupportConversationStatus;
use App\Enums\SupportMessageSenderType;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\SupportChat\SupportRetentionService;
use App\Support\PatientDataEncryption;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupportRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        config(['support_chat.retention_days' => 365, 'support_chat.retention_enabled' => false]);
    }

    public function test_support_index_names_fit_mysql_identifier_limit(): void
    {
        foreach ([
            'administrator_support_availability',
            'support_conversations',
            'support_messages',
        ] as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                $this->assertLessThanOrEqual(64, strlen($index['name']), $table.' '.$index['name']);
            }
        }
    }

    public function test_dry_run_does_not_delete_expired_conversations(): void
    {
        $conversation = $this->closedConversation(daysAgo: 400);

        $this->artisan('mediguide:support-retention')
            ->assertSuccessful()
            ->expectsOutputToContain('DRY RUN')
            ->expectsOutputToContain('Eligible closed conversations: 1');

        $this->assertDatabaseHas('support_conversations', ['id' => $conversation->id]);
    }

    public function test_execute_is_refused_until_retention_policy_is_enabled(): void
    {
        $conversation = $this->closedConversation(daysAgo: 400);

        $exit = Artisan::call('mediguide:support-retention', ['--execute' => true]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not approved', Artisan::output());
        $this->assertDatabaseHas('support_conversations', ['id' => $conversation->id]);
    }

    public function test_enabled_purge_removes_only_expired_closed_conversations(): void
    {
        config(['support_chat.retention_enabled' => true]);

        $expired = $this->closedConversation(daysAgo: 400);
        $recent = $this->closedConversation(daysAgo: 10);
        $open = $this->openConversation(daysAgo: 500);

        $removed = app(SupportRetentionService::class)->purge();

        $this->assertSame(1, $removed);
        $this->assertDatabaseMissing('support_conversations', ['id' => $expired->id]);
        $this->assertDatabaseMissing('support_messages', ['support_conversation_id' => $expired->id]);
        $this->assertDatabaseHas('support_conversations', ['id' => $recent->id]);
        $this->assertDatabaseHas('support_conversations', ['id' => $open->id]);
        $this->assertTrue(
            DB::table('audit_events')->where('action', 'support.retention.purged')->exists()
        );
    }

    public function test_support_message_bodies_are_encrypted_at_rest(): void
    {
        Http::fake();

        $patient = User::factory()->role(RoleName::Patient)->create();
        $conversation = SupportConversation::query()->create([
            'patient_user_id' => $patient->id,
            'status' => SupportConversationStatus::Pending,
            'subject' => 'Encryption',
            'last_message_at' => now(),
        ]);

        SupportMessage::query()->create([
            'support_conversation_id' => $conversation->id,
            'sender_type' => SupportMessageSenderType::Patient,
            'sender_user_id' => $patient->id,
            'body' => 'Please help with my login.',
        ]);

        $raw = DB::table('support_messages')->value('body');

        $this->assertIsString($raw);
        $this->assertNotSame('Please help with my login.', $raw);
        $this->assertSame(PatientDataEncryption::ENCRYPTED, PatientDataEncryption::classify($raw));
    }

    public function test_medical_redirect_points_patients_to_the_front_desk(): void
    {
        config([
            'services.anthropic.key' => 'test-anthropic-key',
            'services.anthropic.model' => 'claude-sonnet-5',
            'services.anthropic.version' => '2023-06-01',
            'services.anthropic.timeout' => 5,
        ]);

        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'stop_reason' => 'end_turn',
                'content' => [[
                    'type' => 'text',
                    'text' => json_encode([
                        'reply' => 'I can help with portal questions only.',
                        'intent' => 'medical_redirect',
                        'escalate' => false,
                        'escalate_reason' => null,
                        'redirect_to_front_desk' => true,
                    ], JSON_THROW_ON_ERROR),
                ]],
            ]),
        ]);

        $patient = User::factory()->role(RoleName::Patient)->create();

        $this->actingAs($patient)
            ->post(route('patient.support.store'), [
                'message' => 'Where should I go for a headache?',
            ])
            ->assertRedirect();

        $ai = SupportMessage::query()->where('sender_type', SupportMessageSenderType::Ai->value)->firstOrFail();

        $this->assertStringContainsString('AI Virtual Front Desk', $ai->body);
        $this->assertStringNotContainsString('diagnosis', strtolower($ai->body));
    }

    private function closedConversation(int $daysAgo): SupportConversation
    {
        Carbon::setTestNow(now());

        $patient = User::factory()->role(RoleName::Patient)->create();
        $closedAt = now()->subDays($daysAgo);

        $conversation = SupportConversation::query()->create([
            'patient_user_id' => $patient->id,
            'status' => SupportConversationStatus::Closed,
            'subject' => 'Old concern',
            'closed_at' => $closedAt,
            'last_message_at' => $closedAt,
        ]);

        SupportMessage::query()->create([
            'support_conversation_id' => $conversation->id,
            'sender_type' => SupportMessageSenderType::Patient,
            'sender_user_id' => $patient->id,
            'body' => 'Closed message',
        ]);

        return $conversation;
    }

    private function openConversation(int $daysAgo): SupportConversation
    {
        $patient = User::factory()->role(RoleName::Patient)->create();
        $when = now()->subDays($daysAgo);

        return SupportConversation::query()->create([
            'patient_user_id' => $patient->id,
            'status' => SupportConversationStatus::AiActive,
            'subject' => 'Still open',
            'last_message_at' => $when,
            'created_at' => $when,
            'updated_at' => $when,
        ]);
    }
}
