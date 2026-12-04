<?php

/**
 * Short isolated demonstration of audit verification and the AT-09 anchor check.
 *
 * Usage: php scripts/security/audit_trail_defense_demo.php
 *
 * Refuses any database other than mediguide_audit_attack.
 * Does not print the test key and does not touch production.
 */

use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditAnchorStore;
use App\Support\Audit\AuditCheckpointStore;
use App\Support\Audit\AuditTrailService;
use App\Support\Audit\AuditVerificationService;
use App\Support\Audit\FileAuditCheckpointStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$evidenceDir = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'security'.DIRECTORY_SEPARATOR.'MediGuide_Audit_Trail_Post_Hardening_Evidence';
if (! is_dir($evidenceDir)) {
    mkdir($evidenceDir, 0777, true);
}

$checkpointPath = getenv('TEMP').DIRECTORY_SEPARATOR.'mg-audit-demo-checkpoint'.DIRECTORY_SEPARATOR.'checkpoint.jsonl';
$anchorPath = getenv('TEMP').DIRECTORY_SEPARATOR.'mg-audit-demo-anchor'.DIRECTORY_SEPARATOR.'anchor.jsonl';
foreach ([$checkpointPath, $anchorPath] as $path) {
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    if (is_file($path)) {
        unlink($path);
    }
}

config([
    'audit.key' => 'base64:'.base64_encode(random_bytes(32)),
    'audit.key_version' => 1,
    'audit.previous_keys' => '',
    'audit.checkpoint_path' => $checkpointPath,
    'audit.anchor_path' => $anchorPath,
    'database.connections.audit_attack' => [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => '3307',
        'database' => 'mediguide_audit_attack',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
    ],
    'database.default' => 'audit_attack',
]);
$app->forgetInstance(AuditCheckpointStore::class);
$app->forgetInstance(AuditAnchorStore::class);
DB::purge('audit_attack');

$admin = new PDO('mysql:host=127.0.0.1;port=3307', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$admin->exec('DROP DATABASE IF EXISTS mediguide_audit_attack');
$admin->exec('CREATE DATABASE mediguide_audit_attack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
DB::reconnect('audit_attack');

if (DB::getDatabaseName() !== 'mediguide_audit_attack') {
    fwrite(STDERR, "REFUSING_UNEXPECTED_DATABASE\n");
    exit(1);
}

$lines = [];
$say = static function (string $line) use (&$lines): void {
    $lines[] = $line;
    echo $line.PHP_EOL;
};

$say('DEMO database=mediguide_audit_attack engine='.$admin->query('SELECT VERSION()')->fetchColumn());
$say('KEY_CONFIGURED=yes PRINTED=no');
$say('ANCHOR_OUTSIDE_PROJECT='.(FileAuditCheckpointStore::pathIsOutsideWebRoot($anchorPath) ? 'yes' : 'no'));

DB::statement('CREATE TABLE audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sequence BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    actor_role VARCHAR(32) NULL,
    action VARCHAR(64) NOT NULL,
    target_type VARCHAR(32) NULL,
    target_id BIGINT UNSIGNED NULL,
    occurred_at CHAR(27) NOT NULL,
    outcome VARCHAR(16) NOT NULL,
    correlation_id CHAR(36) NULL,
    context TEXT NOT NULL,
    chain_version SMALLINT UNSIGNED NOT NULL,
    key_version INT UNSIGNED NOT NULL,
    previous_tag CHAR(64) NOT NULL,
    tag CHAR(64) NOT NULL,
    UNIQUE KEY audit_events_sequence_unique (sequence)
) ENGINE=InnoDB');
DB::statement('CREATE TABLE audit_chain_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    last_sequence BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_tag CHAR(64) NULL,
    key_version INT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB');
DB::table('audit_chain_state')->insert([
    'id' => 1,
    'last_sequence' => 0,
    'last_tag' => null,
    'key_version' => 1,
    'updated_at' => now(),
]);

$role = new Role;
$role->forceFill(['slug' => 'patient']);
$patient = new User;
$patient->id = 101;
$patient->setRelation('role', $role);
$staffRole = new Role;
$staffRole->forceFill(['slug' => 'hospital-staff']);
$staff = new User;
$staff->id = 102;
$staff->setRelation('role', $staffRole);

$audit = app(AuditTrailService::class);
$verification = app(AuditVerificationService::class);
$show = static function (string $label) use ($say, $verification): void {
    $result = $verification->verify();
    $say($label
        .' passed='.($result['passed'] ? 'yes' : 'no')
        .' valid='.$result['valid'].'/'.$result['total']
        .' category='.($result['category'] ?? 'none')
        .' anchor='.$result['anchor_protection']
        .' anchor_sequence='.($result['anchor_sequence'] ?? 'none')
        .' head='.$result['head_sequence']
        .' message='.($result['message'] ?? 'none'));
};

$audit->record(AuditAction::LoginSucceeded, AuditOutcome::Success, 'appointment', 501, ['reason' => 'role'], $patient);
$audit->record(AuditAction::AppointmentCreated, AuditOutcome::Success, 'appointment', 501, ['reason' => 'role'], $patient);
$audit->record(AuditAction::AppointmentConfirmed, AuditOutcome::Success, 'appointment', 501, ['reason' => 'role'], $staff);
app(AuditCheckpointStore::class)->put($audit->checkpoint());
$say('STEP original records');
foreach (DB::table('audit_events')->orderBy('sequence')->get() as $row) {
    $say('sequence='.$row->sequence.' actor='.$row->actor_user_id.' role='.$row->actor_role.' action='.$row->action);
}
$show('STEP baseline verification');

$audit->record(AuditAction::AppointmentCancelled, AuditOutcome::Success, 'appointment', 501, ['reason' => 'role'], $patient);
$say('STEP authorized cancellation recorded sequence='.DB::table('audit_chain_state')->value('last_sequence'));
$show('STEP verification after authorized action');

$fixtureEvents = DB::table('audit_events')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
$fixtureState = (array) DB::table('audit_chain_state')->where('id', 1)->first();
$fixtureAnchor = (string) file_get_contents($anchorPath);

DB::table('audit_events')->where('sequence', 2)->update(['action' => 'admin.account.status_changed']);
$say('STEP direct SQL changed the action on sequence 2');
$say('database accepted the update');
$show('STEP verification after SQL modification');

DB::table('audit_events')->delete();
DB::table('audit_events')->insert($fixtureEvents);
DB::table('audit_chain_state')->where('id', 1)->update([
    'last_sequence' => $fixtureState['last_sequence'],
    'last_tag' => $fixtureState['last_tag'],
    'key_version' => $fixtureState['key_version'],
]);
file_put_contents($anchorPath, $fixtureAnchor);
$covered = DB::table('audit_events')->where('sequence', 3)->first();
DB::table('audit_events')->where('sequence', '>', 3)->delete();
DB::table('audit_chain_state')->where('id', 1)->update([
    'last_sequence' => 3,
    'last_tag' => $covered->tag,
]);
$say('STEP AT-09 deleted events after sequence 3 and rewound audit_chain_state to 3');
$say('remaining_sequences='.DB::table('audit_events')->orderBy('sequence')->pluck('sequence')->implode(','));
$show('STEP AT-09 verification');

DB::table('audit_events')->delete();
DB::table('audit_events')->insert($fixtureEvents);
DB::table('audit_chain_state')->where('id', 1)->update([
    'last_sequence' => $fixtureState['last_sequence'],
    'last_tag' => $fixtureState['last_tag'],
    'key_version' => $fixtureState['key_version'],
]);
file_put_contents($anchorPath, $fixtureAnchor);
$show('STEP restored verification');
$say('DEMO_COMPLETE');

file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'demo-transcript.txt', implode(PHP_EOL, $lines).PHP_EOL);
