<?php

namespace Tests\Feature\Security;

use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Enums\RoleName;
use App\Models\User;
use App\Support\Audit\AuditAnchorStatus;
use App\Support\Audit\AuditAnchorStore;
use App\Support\Audit\AuditTrailService;
use App\Support\Audit\AuditVerificationService;
use App\Support\Audit\FileAuditAnchorStore;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AuditAnchorTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @var list<string>
     */
    private array $directories = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Carbon::setTestNow('2026-10-05 08:00:00');
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        config(['audit.anchor_path' => '']);
        $this->app->forgetInstance(AuditAnchorStore::class);

        foreach ($this->directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($directory);
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_anchor_protection_is_inactive_until_a_path_is_configured(): void
    {
        $result = app(AuditVerificationService::class)->verify();

        $this->assertTrue($result['passed']);
        $this->assertSame('inactive', $result['anchor_protection']);
        $this->artisan('mediguide:audit-verify')
            ->assertSuccessful()
            ->expectsOutputToContain('Independent anchor protection is inactive.');
    }

    public function test_a_committed_chain_is_anchored_and_a_rewound_tail_is_rejected(): void
    {
        $this->useAnchorPath();
        $user = User::factory()->role(RoleName::Patient)->create();
        $audit = app(AuditTrailService::class);
        $audit->record(AuditAction::LoginSucceeded, AuditOutcome::Success, actor: $user);
        $audit->record(AuditAction::Logout, AuditOutcome::Success, actor: $user);

        $verified = app(AuditVerificationService::class)->verify();

        $this->assertTrue($verified['passed']);
        $this->assertSame('verified', $verified['anchor_protection']);
        $this->assertSame(2, $verified['anchor_sequence']);
        $this->assertSame(0, $verified['events_after_anchor']);

        $kept = DB::table('audit_events')->where('sequence', 1)->first();
        DB::table('audit_events')->where('sequence', 2)->delete();
        DB::table('audit_chain_state')->where('id', 1)->update([
            'last_sequence' => 1,
            'last_tag' => $kept->tag,
        ]);

        $attack = app(AuditVerificationService::class)->verify();

        $this->assertFalse($attack['passed']);
        $this->assertSame('anchor', $attack['category']);
        $this->assertSame(2, $attack['first_sequence']);
        $this->assertSame('The independent anchor is ahead of the audit chain.', $attack['message']);
    }

    public function test_a_rolled_back_event_does_not_leave_an_anchor(): void
    {
        $path = $this->useAnchorPath();
        $user = User::factory()->role(RoleName::Patient)->create();

        try {
            DB::transaction(function () use ($user): void {
                app(AuditTrailService::class)->record(AuditAction::Logout, AuditOutcome::Success, actor: $user);
                throw new RuntimeException('undo');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('undo', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('audit_events')->count());
        $this->assertFileDoesNotExist($path);
    }

    public function test_an_unanchored_suffix_fails_until_forward_extension(): void
    {
        $path = $this->useAnchorPath();
        $user = User::factory()->role(RoleName::Patient)->create();
        $audit = app(AuditTrailService::class);
        $audit->record(AuditAction::LoginSucceeded, AuditOutcome::Success, actor: $user);
        $first = (string) file_get_contents($path);
        $audit->record(AuditAction::Logout, AuditOutcome::Success, actor: $user);
        file_put_contents($path, $first);

        $lag = app(AuditVerificationService::class)->verify();

        $this->assertFalse($lag['passed']);
        $this->assertSame('The audit chain is ahead of the independent anchor.', $lag['message']);
        $this->assertSame(1, $lag['events_after_anchor']);

        $this->artisan('mediguide:audit-anchor', ['--execute' => true])->assertSuccessful();
        $restored = app(AuditVerificationService::class)->verify();
        $this->assertTrue($restored['passed']);
        $this->assertSame(2, $restored['anchor_sequence']);
        $this->assertSame(2, DB::table('audit_events')->count());
    }

    public function test_a_missing_anchor_file_is_not_enrolled_automatically(): void
    {
        $user = User::factory()->role(RoleName::Patient)->create();
        app(AuditTrailService::class)->record(AuditAction::Logout, AuditOutcome::Success, actor: $user);
        $path = $this->useAnchorPath();

        $missing = app(AuditVerificationService::class)->verify();

        $this->assertFalse($missing['passed']);
        $this->assertSame('missing', $missing['anchor_protection']);
        $this->artisan('mediguide:audit-anchor', ['--execute' => true])->assertFailed();
        $this->assertFileDoesNotExist($path);
        $this->artisan('mediguide:audit-anchor', ['--execute' => true, '--enroll' => true])->assertSuccessful();
        $this->assertTrue(app(AuditVerificationService::class)->verify()['passed']);
    }

    public function test_anchor_signature_tampering_fails_without_revealing_the_key(): void
    {
        $path = $this->useAnchorPath();
        $user = User::factory()->role(RoleName::Patient)->create();
        app(AuditTrailService::class)->record(AuditAction::Logout, AuditOutcome::Success, actor: $user);
        $raw = (string) file_get_contents($path);
        $tampered = preg_replace('/"anchor_tag":"[0-9a-f]/', '"anchor_tag":"0', $raw, 1);
        $this->assertIsString($tampered);
        file_put_contents($path, $tampered);

        $result = app(AuditVerificationService::class)->verify();

        $this->assertFalse($result['passed']);
        $this->assertSame('The independent anchor signature is invalid.', $result['message']);
        $this->artisan('mediguide:audit-verify')
            ->assertFailed()
            ->expectsOutputToContain('Category: anchor')
            ->doesntExpectOutputToContain((string) config('audit.key'));
    }

    public function test_an_anchor_write_failure_keeps_the_event_and_fails_verification(): void
    {
        $this->app->instance(AuditAnchorStore::class, new class implements AuditAnchorStore
        {
            public function status(): AuditAnchorStatus
            {
                return AuditAnchorStatus::problem('missing', FileAuditAnchorStore::MESSAGES['missing']);
            }

            public function exclusive(callable $callback): mixed
            {
                throw new RuntimeException('disk full');
            }

            public function put(array $anchor): void
            {
                throw new RuntimeException('disk full');
            }
        });

        $user = User::factory()->role(RoleName::Patient)->create();
        app(AuditTrailService::class)->record(AuditAction::Logout, AuditOutcome::Success, actor: $user);

        $this->assertSame(1, DB::table('audit_events')->count());
        $result = app(AuditVerificationService::class)->verify();
        $this->assertFalse($result['passed']);
        $this->assertSame('anchor', $result['category']);
        $this->assertSame('missing', $result['anchor_protection']);
    }

    public function test_a_relative_anchor_path_is_rejected_without_echoing_the_path(): void
    {
        config(['audit.anchor_path' => 'storage/anchor.jsonl']);
        $this->app->forgetInstance(AuditAnchorStore::class);

        $result = app(AuditVerificationService::class)->verify();

        $this->assertFalse($result['passed']);
        $this->assertSame('misconfigured', $result['anchor_protection']);
        $this->assertStringNotContainsString('storage', (string) $result['message']);
    }

    private function useAnchorPath(): string
    {
        $directory = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'mediguide-anchor-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        $this->directories[] = $directory;
        $path = $directory.DIRECTORY_SEPARATOR.'anchor.jsonl';
        config(['audit.anchor_path' => $path]);
        $this->app->forgetInstance(AuditAnchorStore::class);

        return $path;
    }
}
