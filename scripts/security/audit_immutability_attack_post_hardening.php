<?php

/**
 * Isolated audit-trail attack assessment.
 *
 * Uses a dedicated MariaDB database and an independent HMAC key.
 * Does not read or write production data. Does not print the test key.
 *
 * Usage: php scripts/security/audit_immutability_attack_post_hardening.php
 *
 * Post-hardening run. Writes a separate evidence directory.
 * Does not modify the baseline evidence or production data.
 */

use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditAnchorStore;
use App\Support\Audit\AuditCheckpointStore;
use App\Support\Audit\AuditTrailService;
use App\Support\Audit\AuditVerificationService;
use App\Support\Audit\CanonicalAuditEvent;
use App\Support\Audit\FileAuditCheckpointStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('MG_AUDIT_WORKER') === '1') {
    $workerKey = getenv('MG_AUDIT_KEY');
    $workerAnchor = getenv('MG_AUDIT_ANCHOR');
    $workerCheckpoint = getenv('MG_AUDIT_CHECKPOINT');

    if (! is_string($workerKey) || $workerKey === '' || ! is_string($workerAnchor) || $workerAnchor === '' || ! is_string($workerCheckpoint) || $workerCheckpoint === '') {
        fwrite(STDERR, "WORKER_CONFIG_MISSING\n");
        exit(1);
    }

    config([
        'audit.key' => $workerKey,
        'audit.key_version' => 1,
        'audit.previous_keys' => '',
        'audit.checkpoint_path' => $workerCheckpoint,
        'audit.anchor_path' => $workerAnchor,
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
    DB::reconnect('audit_attack');

    if (DB::getDatabaseName() !== 'mediguide_audit_attack') {
        fwrite(STDERR, "REFUSING_UNEXPECTED_DATABASE\n");
        exit(1);
    }

    $workerRole = new Role;
    $workerRole->forceFill(['slug' => 'patient']);
    $workerUser = new User;
    $workerUser->id = 201;
    $workerUser->setRelation('role', $workerRole);
    $workerEvent = app(AuditTrailService::class)->record(
        AuditAction::Logout,
        AuditOutcome::Success,
        'appointment',
        501,
        ['reason' => 'role'],
        $workerUser,
    );
    echo 'WORKER_OK sequence='.(int) $workerEvent->sequence.PHP_EOL;
    exit(0);
}

$evidenceDir = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'security'.DIRECTORY_SEPARATOR.'MediGuide_Audit_Trail_Post_Hardening_Evidence';
if (! is_dir($evidenceDir) && ! mkdir($evidenceDir, 0777, true) && ! is_dir($evidenceDir)) {
    fwrite(STDERR, "EVIDENCE_DIR_FAILED\n");
    exit(1);
}

$checkpointPath = getenv('TEMP').DIRECTORY_SEPARATOR.'mg-audit-post-checkpoint'.DIRECTORY_SEPARATOR.'checkpoint.jsonl';
$anchorPath = getenv('TEMP').DIRECTORY_SEPARATOR.'mg-audit-post-anchor'.DIRECTORY_SEPARATOR.'anchor.jsonl';
foreach ([$checkpointPath, $anchorPath] as $freshPath) {
    if (! is_dir(dirname($freshPath))) {
        mkdir(dirname($freshPath), 0700, true);
    }
    if (is_file($freshPath)) {
        unlink($freshPath);
    }
}

$testKey = 'base64:'.base64_encode(random_bytes(32));
config([
    'audit.key' => $testKey,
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
        'options' => extension_loaded('pdo_mysql') ? array_filter([
            PDO::MYSQL_ATTR_SSL_CA => null,
        ]) : [],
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
$version = (string) $admin->query('SELECT VERSION()')->fetchColumn();

DB::reconnect('audit_attack');
if (DB::getDatabaseName() !== 'mediguide_audit_attack') {
    fwrite(STDERR, "REFUSING_UNEXPECTED_DATABASE\n");
    exit(1);
}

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

$audit = app(AuditTrailService::class);
$verification = app(AuditVerificationService::class);
$store = app(AuditCheckpointStore::class);
if (! $store instanceof FileAuditCheckpointStore) {
    fwrite(STDERR, "CHECKPOINT_STORE_NOT_FILE\n");
    exit(1);
}

$actor = static function (int $id, string $role): User {
    $roleModel = new Role;
    $roleModel->forceFill(['slug' => $role]);
    $user = new User;
    $user->id = $id;
    $user->setRelation('role', $roleModel);

    return $user;
};

$record = static function (AuditAction $action, User $user, int $target) use ($audit): void {
    $audit->record($action, AuditOutcome::Success, 'appointment', $target, ['reason' => 'role'], $user);
};

$results = [];
$log = static function (string $line) use ($evidenceDir): void {
    file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'terminal.log', $line.PHP_EOL, FILE_APPEND);
    echo $line.PHP_EOL;
};

$mask = static function (?string $value): string {
    if ($value === null || $value === '') {
        return '';
    }

    return strlen($value) <= 12 ? $value : substr($value, 0, 8).'…'.substr($value, -4);
};

$summary = static function (array $result) use ($mask): array {
    return [
        'total' => $result['total'],
        'valid' => $result['valid'],
        'invalid' => $result['invalid'],
        'first_sequence' => $result['first_sequence'],
        'category' => $result['category'],
        'passed' => $result['passed'],
        'checkpoint_protection' => $result['checkpoint_protection'],
        'checkpoint_sequence' => $result['checkpoint_sequence'],
        'head_sequence' => $result['head_sequence'],
        'uncovered_events' => $result['uncovered_events'],
        'anchor_protection' => $result['anchor_protection'] ?? null,
        'anchor_sequence' => $result['anchor_sequence'] ?? null,
        'events_after_anchor' => $result['events_after_anchor'] ?? null,
        'message' => $result['message'],
    ];
};

$rows = static function () use ($mask): array {
    return DB::table('audit_events')->orderBy('sequence')->get()->map(static function (object $row) use ($mask): array {
        return [
            'sequence' => (int) $row->sequence,
            'actor_user_id' => $row->actor_user_id,
            'actor_role' => $row->actor_role,
            'action' => $row->action,
            'occurred_at' => $row->occurred_at,
            'tag' => $mask((string) $row->tag),
        ];
    })->all();
};

$state = static function () use ($mask): array {
    $row = DB::table('audit_chain_state')->where('id', 1)->first();

    return [
        'last_sequence' => (int) $row->last_sequence,
        'last_tag' => $mask((string) $row->last_tag),
    ];
};

file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'terminal.log', '');
$log('ENGINE='.$version);
$log('DATABASE=mediguide_audit_attack');
$log('HOST=127.0.0.1:3307');
$log('KEY_CONFIGURED=yes LENGTH=32 PRINTED=no');
$log('CHECKPOINT_OUTSIDE_PROJECT='.(FileAuditCheckpointStore::pathIsOutsideWebRoot($checkpointPath) ? 'yes' : 'no'));
$log('ANCHOR_OUTSIDE_PROJECT='.(FileAuditCheckpointStore::pathIsOutsideWebRoot($anchorPath) ? 'yes' : 'no'));

$record(AuditAction::LoginSucceeded, $actor(101, 'patient'), 501);
$record(AuditAction::AppointmentCreated, $actor(101, 'patient'), 501);
$record(AuditAction::AppointmentConfirmed, $actor(102, 'hospital-staff'), 501);
$checkpoint = $audit->checkpoint();
$store->put($checkpoint);
$record(AuditAction::AppointmentRescheduled, $actor(102, 'hospital-staff'), 501);
$record(AuditAction::AppointmentCancelled, $actor(101, 'patient'), 501);

$fixtureEvents = DB::table('audit_events')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
$fixtureState = (array) DB::table('audit_chain_state')->where('id', 1)->first();
$fixtureCheckpoint = (string) file_get_contents($checkpointPath);
$fixtureAnchor = (string) file_get_contents($anchorPath);

$restore = static function () use ($fixtureEvents, $fixtureState, $fixtureCheckpoint, $fixtureAnchor, $checkpointPath, $anchorPath): void {
    foreach ([
        'audit_events_block_update',
        'audit_events_block_delete',
        'audit_chain_state_block_delete',
        'audit_chain_state_block_rewind',
    ] as $trigger) {
        DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
    }
    DB::table('audit_events')->delete();
    DB::table('audit_events')->insert($fixtureEvents);
    DB::table('audit_chain_state')->where('id', 1)->update([
        'last_sequence' => $fixtureState['last_sequence'],
        'last_tag' => $fixtureState['last_tag'],
        'key_version' => $fixtureState['key_version'],
        'updated_at' => $fixtureState['updated_at'],
    ]);
    file_put_contents($checkpointPath, $fixtureCheckpoint);
    file_put_contents($anchorPath, $fixtureAnchor);
};

$run = static function (string $id, string $objective, string $attack, callable $mutate, string $expectation) use ($restore, $verification, $summary, $rows, $state, $log, &$results): void {
    $restore();
    $before = ['rows' => $rows(), 'state' => $state()];
    $mutate();
    $after = ['rows' => $rows(), 'state' => $state()];
    $verified = $verification->verify();
    $restore();
    $restored = $verification->verify();
    $entry = [
        'id' => $id,
        'objective' => $objective,
        'attack' => $attack,
        'expectation' => $expectation,
        'before' => $before,
        'after' => $after,
        'verification' => $summary($verified),
        'restored_passed' => $restored['passed'] === true,
    ];
    $results[] = $entry;
    $log($id.' verify_passed='.($verified['passed'] ? 'yes' : 'no')
        .' category='.($verified['category'] ?? 'none')
        .' first='.($verified['first_sequence'] ?? 'none')
        .' valid='.$verified['valid'].'/'.$verified['total']
        .' checkpoint='.$verified['checkpoint_protection']
        .' anchor='.($verified['anchor_protection'] ?? 'none')
        .' restored='.($restored['passed'] ? 'yes' : 'no'));
};

$run(
    'AT-01',
    'Establish a valid synthetic chain and checkpoint.',
    'No modification. Run the application verification service.',
    static function (): void {},
    'All events valid and checkpoint protection verified.',
);

$run(
    'AT-02',
    'Detect a direct change to a protected action.',
    'SQL UPDATE audit_events SET action = admin.account.status_changed WHERE sequence = 2.',
    static function (): void {
        DB::table('audit_events')->where('sequence', 2)->update(['action' => AuditAction::AccountStatusChanged->value]);
    },
    'Verification fails on the modified event.',
);

$run(
    'AT-03',
    'Detect a change to the recorded actor.',
    'SQL UPDATE actor_user_id and actor_role on sequence 3.',
    static function (): void {
        DB::table('audit_events')->where('sequence', 3)->update([
            'actor_user_id' => 999,
            'actor_role' => 'it-administrator',
        ]);
    },
    'Verification fails on the modified attribution.',
);

$run(
    'AT-04',
    'Detect a change to the recorded timestamp.',
    'SQL UPDATE occurred_at on sequence 2.',
    static function (): void {
        DB::table('audit_events')->where('sequence', 2)->update(['occurred_at' => '2020-01-01T00:00:00.000000Z']);
    },
    'Verification fails on the modified timestamp.',
);

$run(
    'AT-05',
    'Detect deletion of a middle event.',
    'SQL DELETE FROM audit_events WHERE sequence = 3.',
    static function (): void {
        DB::table('audit_events')->where('sequence', 3)->delete();
    },
    'Verification reports a sequence gap.',
);

$run(
    'AT-06',
    'Detect an event inserted without the audit service.',
    'SQL INSERT a sequence 6 row with a forged tag and advance the chain head.',
    static function (): void {
        $last = DB::table('audit_events')->where('sequence', 5)->first();
        DB::table('audit_events')->insert([
            'sequence' => 6,
            'actor_user_id' => 101,
            'actor_role' => 'patient',
            'action' => 'patient.appointment.cancelled',
            'target_type' => 'appointment',
            'target_id' => 501,
            'occurred_at' => '2026-12-04T00:00:00.000000Z',
            'outcome' => 'success',
            'correlation_id' => null,
            'context' => '{}',
            'chain_version' => 1,
            'key_version' => 1,
            'previous_tag' => $last->tag,
            'tag' => str_repeat('a', 64),
        ]);
        DB::table('audit_chain_state')->where('id', 1)->update([
            'last_sequence' => 6,
            'last_tag' => str_repeat('a', 64),
        ]);
    },
    'Verification rejects the forged tag.',
);

$run(
    'AT-07',
    'Detect a modified stored integrity tag.',
    'SQL UPDATE tag on sequence 4 to a different 64-character value.',
    static function (): void {
        DB::table('audit_events')->where('sequence', 4)->update(['tag' => str_repeat('b', 64)]);
    },
    'Verification fails hash comparison.',
);

$run(
    'AT-08',
    'Detect deletion of an event covered by the checkpoint.',
    'Checkpoint covers sequence 3. DELETE sequence 2.',
    static function (): void {
        DB::table('audit_events')->where('sequence', 2)->delete();
    },
    'Verification detects the missing covered event.',
);

$run(
    'AT-09',
    'Observe deletion confined to the uncheckpointed tail when the chain head is rewound.',
    'DELETE sequences 4 and 5. Set chain state back to the sequence 3 tag.',
    static function (): void {
        $covered = DB::table('audit_events')->where('sequence', 3)->first();
        DB::table('audit_events')->where('sequence', '>', 3)->delete();
        DB::table('audit_chain_state')->where('id', 1)->update([
            'last_sequence' => 3,
            'last_tag' => $covered->tag,
        ]);
    },
    'Record the observed result. Do not treat undetected tail deletion as a successful control.',
);

$run(
    'AT-09B',
    'Observe tail deletion when the chain head is left pointing at a deleted event.',
    'DELETE sequences 4 and 5 without changing audit_chain_state.',
    static function (): void {
        DB::table('audit_events')->where('sequence', '>', 3)->delete();
    },
    'A head that points past the remaining rows is inconsistent.',
);

$run(
    'AT-10',
    'Detect modification of the protected checkpoint file.',
    'Change one character of checkpoint_tag in the isolated checkpoint file.',
    static function () use ($checkpointPath): void {
        $raw = (string) file_get_contents($checkpointPath);
        $decoded = json_decode(trim($raw), true);
        $tag = (string) $decoded['checkpoint_tag'];
        $decoded['checkpoint_tag'] = ($tag[0] === 'a' ? 'b' : 'a').substr($tag, 1);
        file_put_contents($checkpointPath, json_encode($decoded).PHP_EOL);
    },
    'Checkpoint signature verification fails.',
);

$restore();
$modelUpdate = null;
$modelDelete = null;
$modelInsert = null;
try {
    AuditEvent::query()->update(['action' => 'tampered']);
    $modelUpdate = 'allowed';
} catch (RuntimeException $exception) {
    $modelUpdate = $exception->getMessage();
}
try {
    AuditEvent::query()->delete();
    $modelDelete = 'allowed';
} catch (RuntimeException $exception) {
    $modelDelete = $exception->getMessage();
}
try {
    AuditEvent::query()->insert(['sequence' => 99]);
    $modelInsert = 'allowed';
} catch (RuntimeException $exception) {
    $modelInsert = $exception->getMessage();
}

$routeHits = [];
foreach (['/audit-events', '/admin/audit', '/admin/audit-events', '/patient/audit'] as $path) {
    $request = Request::create($path, 'POST');
    $response = $app->handle($request);
    $routeHits[] = ['path' => $path, 'status' => $response->getStatusCode()];
    $app->terminate($request, $response);
}
$auditRoutes = [];
foreach (app('router')->getRoutes() as $route) {
    $uri = $route->uri();
    if (str_contains(strtolower($uri), 'audit')) {
        $auditRoutes[] = $route->methods()[0].' '.$uri;
    }
}
$afterModel = $verification->verify();
$results[] = [
    'id' => 'AT-11',
    'objective' => 'Application interfaces cannot update or delete audit history.',
    'attack' => 'Eloquent update, delete, and insert, plus POST requests to audit paths.',
    'expectation' => 'Model writes throw. No audit mutation route exists.',
    'model_update' => $modelUpdate,
    'model_delete' => $modelDelete,
    'model_insert' => $modelInsert,
    'http' => $routeHits,
    'audit_routes' => $auditRoutes,
    'verification' => $summary($afterModel),
    'restored_passed' => $afterModel['passed'] === true,
];
$log('AT-11 model_update='.str_replace(' ', '_', (string) $modelUpdate));
$log('AT-11 routes='.(count($auditRoutes) === 0 ? 'none' : implode(',', $auditRoutes)));
$log('AT-11 chain_still_valid='.($afterModel['passed'] ? 'yes' : 'no'));

$run(
    'AT-12',
    'A legitimate action keeps its actor, and later attribution changes are detected.',
    'Confirm sequence 1 is patient 101, then change that actor to user 999.',
    static function (): void {
        $original = DB::table('audit_events')->where('sequence', 1)->first();
        if ((int) $original->actor_user_id !== 101 || $original->action !== AuditAction::LoginSucceeded->value) {
            throw new RuntimeException('Fixture attribution was not the expected patient login.');
        }
        DB::table('audit_events')->where('sequence', 1)->update([
            'actor_user_id' => 999,
            'actor_role' => 'it-administrator',
        ]);
    },
    'The altered historical attribution fails verification.',
);

$run(
    'AT-13',
    'A database-only attacker without the HMAC key cannot build a valid replacement chain.',
    'Change sequence 2 and recompute its tag and the following link with an unrelated 32-byte key.',
    static function () use ($audit): void {
        $row = DB::table('audit_events')->where('sequence', 2)->first();
        $context = json_decode((string) $row->context, true);
        $fields = [
            'chain_version' => (int) $row->chain_version,
            'key_version' => (int) $row->key_version,
            'sequence' => 2,
            'previous_tag' => (string) $row->previous_tag,
            'actor_user_id' => $row->actor_user_id === null ? null : (int) $row->actor_user_id,
            'actor_role' => $row->actor_role,
            'action' => 'admin.account.status_changed',
            'target_type' => $row->target_type,
            'target_id' => $row->target_id === null ? null : (int) $row->target_id,
            'occurred_at' => (string) $row->occurred_at,
            'outcome' => (string) $row->outcome,
            'correlation_id' => $row->correlation_id,
        ];
        $forged = hash_hmac('sha256', CanonicalAuditEvent::event($fields, is_array($context) ? $context : []), random_bytes(32));
        $real = hash_hmac('sha256', CanonicalAuditEvent::event($fields, is_array($context) ? $context : []), $audit->keyForVersion(1));
        if (hash_equals($forged, $real)) {
            throw new RuntimeException('Unrelated key unexpectedly matched the audit key.');
        }
        DB::table('audit_events')->where('sequence', 2)->update([
            'action' => 'admin.account.status_changed',
            'tag' => $forged,
        ]);
        DB::table('audit_events')->where('sequence', 3)->update(['previous_tag' => $forged]);
    },
    'Verification rejects the forged chain.',
);

$restore();
$beforeKeyHold = $verification->verify();
$row = DB::table('audit_events')->where('sequence', 2)->first();
$context = json_decode((string) $row->context, true);
$fields = [
    'chain_version' => (int) $row->chain_version,
    'key_version' => (int) $row->key_version,
    'sequence' => 2,
    'previous_tag' => (string) $row->previous_tag,
    'actor_user_id' => (int) $row->actor_user_id,
    'actor_role' => (string) $row->actor_role,
    'action' => 'admin.account.status_changed',
    'target_type' => $row->target_type,
    'target_id' => (int) $row->target_id,
    'occurred_at' => (string) $row->occurred_at,
    'outcome' => (string) $row->outcome,
    'correlation_id' => $row->correlation_id,
];
$replacement = hash_hmac('sha256', CanonicalAuditEvent::event($fields, is_array($context) ? $context : []), $audit->keyForVersion(1));
DB::table('audit_events')->where('sequence', 2)->update([
    'action' => 'admin.account.status_changed',
    'tag' => $replacement,
]);
$next = DB::table('audit_events')->where('sequence', 3)->first();
$nextContext = json_decode((string) $next->context, true);
$nextFields = [
    'chain_version' => (int) $next->chain_version,
    'key_version' => (int) $next->key_version,
    'sequence' => 3,
    'previous_tag' => $replacement,
    'actor_user_id' => (int) $next->actor_user_id,
    'actor_role' => (string) $next->actor_role,
    'action' => (string) $next->action,
    'target_type' => $next->target_type,
    'target_id' => (int) $next->target_id,
    'occurred_at' => (string) $next->occurred_at,
    'outcome' => (string) $next->outcome,
    'correlation_id' => $next->correlation_id,
];
$nextTag = hash_hmac('sha256', CanonicalAuditEvent::event($nextFields, is_array($nextContext) ? $nextContext : []), $audit->keyForVersion(1));
DB::table('audit_events')->where('sequence', 3)->update([
    'previous_tag' => $replacement,
    'tag' => $nextTag,
]);
$fourth = DB::table('audit_events')->where('sequence', 4)->first();
$fourthContext = json_decode((string) $fourth->context, true);
$fourthFields = [
    'chain_version' => (int) $fourth->chain_version,
    'key_version' => (int) $fourth->key_version,
    'sequence' => 4,
    'previous_tag' => $nextTag,
    'actor_user_id' => (int) $fourth->actor_user_id,
    'actor_role' => (string) $fourth->actor_role,
    'action' => (string) $fourth->action,
    'target_type' => $fourth->target_type,
    'target_id' => (int) $fourth->target_id,
    'occurred_at' => (string) $fourth->occurred_at,
    'outcome' => (string) $fourth->outcome,
    'correlation_id' => $fourth->correlation_id,
];
$fourthTag = hash_hmac('sha256', CanonicalAuditEvent::event($fourthFields, is_array($fourthContext) ? $fourthContext : []), $audit->keyForVersion(1));
DB::table('audit_events')->where('sequence', 4)->update(['previous_tag' => $nextTag, 'tag' => $fourthTag]);
$fifth = DB::table('audit_events')->where('sequence', 5)->first();
$fifthContext = json_decode((string) $fifth->context, true);
$fifthFields = [
    'chain_version' => (int) $fifth->chain_version,
    'key_version' => (int) $fifth->key_version,
    'sequence' => 5,
    'previous_tag' => $fourthTag,
    'actor_user_id' => (int) $fifth->actor_user_id,
    'actor_role' => (string) $fifth->actor_role,
    'action' => (string) $fifth->action,
    'target_type' => $fifth->target_type,
    'target_id' => (int) $fifth->target_id,
    'occurred_at' => (string) $fifth->occurred_at,
    'outcome' => (string) $fifth->outcome,
    'correlation_id' => $fifth->correlation_id,
];
$fifthTag = hash_hmac('sha256', CanonicalAuditEvent::event($fifthFields, is_array($fifthContext) ? $fifthContext : []), $audit->keyForVersion(1));
DB::table('audit_events')->where('sequence', 5)->update(['previous_tag' => $fourthTag, 'tag' => $fifthTag]);
DB::table('audit_chain_state')->where('id', 1)->update(['last_tag' => $fifthTag]);
$rewrittenCheckpoint = $audit->checkpoint();
file_put_contents($checkpointPath, json_encode($rewrittenCheckpoint).PHP_EOL);
$keyHolder = $verification->verify();
$results[] = [
    'id' => 'AT-13B',
    'objective' => 'Show the residual risk when the isolated integrity key is also available.',
    'attack' => 'Re-sign the modified event and every later link with the in-process test key, then replace the checkpoint.',
    'expectation' => 'Original key-holder rewrite of the database and checkpoint only. The independent anchor is left unchanged. Record whether verification still accepts it.',
    'before_passed' => $beforeKeyHold['passed'] === true,
    'verification' => $summary($keyHolder),
    'restored_passed' => false,
];
$log('AT-13B key_holder_rewrite_accepted='.($keyHolder['passed'] ? 'yes' : 'no'));
$restore();

$final = $verification->verify();
$results[] = [
    'id' => 'AT-14',
    'objective' => 'Restore the original synthetic fixture.',
    'attack' => 'Reload the saved rows, chain state, and checkpoint file.',
    'expectation' => 'All original events verify.',
    'verification' => $summary($final),
    'rows' => $rows(),
    'restored_passed' => $final['passed'] === true,
];
$log('AT-14 restored_passed='.($final['passed'] ? 'yes' : 'no').' valid='.$final['valid'].'/'.$final['total'].' anchor='.$final['anchor_protection']);

$installGuards = static function () use ($admin): void {
    foreach ([
        'audit_events_block_update',
        'audit_events_block_delete',
        'audit_chain_state_block_delete',
        'audit_chain_state_block_rewind',
    ] as $trigger) {
        DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
    }
    DB::unprepared("CREATE TRIGGER audit_events_block_update BEFORE UPDATE ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'");
    DB::unprepared("CREATE TRIGGER audit_events_block_delete BEFORE DELETE ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'");
    DB::unprepared("CREATE TRIGGER audit_chain_state_block_delete BEFORE DELETE ON audit_chain_state FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit chain state cannot be deleted'");
    DB::unprepared(<<<'SQL'
        CREATE TRIGGER audit_chain_state_block_rewind
        BEFORE UPDATE ON audit_chain_state
        FOR EACH ROW
        BEGIN
            IF NEW.last_sequence < OLD.last_sequence THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit chain state cannot move backward';
            END IF;
        END
    SQL);
    $admin->exec("DROP USER IF EXISTS 'mg_audit_app'@'127.0.0.1'");
};

$restrictedAttempt = static function (PDO $account, string $sql): array {
    try {
        $account->exec($sql);

        return ['allowed' => true, 'sqlstate' => null];
    } catch (PDOException $exception) {
        return ['allowed' => false, 'sqlstate' => (string) $exception->getCode()];
    }
};

$restore();
$guardError = null;
$appAccount = null;
$restrictedPassword = bin2hex(random_bytes(18));

try {
    $installGuards();
    $admin->exec("CREATE USER 'mg_audit_app'@'127.0.0.1' IDENTIFIED BY ".$admin->quote($restrictedPassword));
    $admin->exec('GRANT SELECT, INSERT ON mediguide_audit_attack.audit_events TO \'mg_audit_app\'@\'127.0.0.1\'');
    $admin->exec('GRANT SELECT, UPDATE ON mediguide_audit_attack.audit_chain_state TO \'mg_audit_app\'@\'127.0.0.1\'');
    $admin->exec('FLUSH PRIVILEGES');
    $appAccount = new PDO('mysql:host=127.0.0.1;port=3307;dbname=mediguide_audit_attack', 'mg_audit_app', $restrictedPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (Throwable $exception) {
    $guardError = $exception->getMessage();
}

$sample = DB::table('audit_events')->where('sequence', 1)->first();
$insertSql = 'INSERT INTO audit_events (sequence, actor_user_id, actor_role, action, target_type, target_id, occurred_at, outcome, correlation_id, context, chain_version, key_version, previous_tag, tag) VALUES (90, 101, \'patient\', \'auth.login.succeeded\', \'appointment\', 501, '.$appAccount?->quote((string) $sample->occurred_at).', \'success\', NULL, \'{}\', 1, 1, '.$appAccount?->quote((string) $sample->previous_tag).', '.$appAccount?->quote((string) $sample->tag).')';
$insertResult = ['allowed' => false, 'sqlstate' => 'setup'];
$updateResult = ['allowed' => false, 'sqlstate' => 'setup'];
$rewindResult = ['allowed' => false, 'sqlstate' => 'setup'];
$deleteResult = ['allowed' => false, 'sqlstate' => 'setup'];
$rootBypass = null;

if ($appAccount instanceof PDO) {
    $appAccount->beginTransaction();
    $insertResult = $restrictedAttempt($appAccount, $insertSql);
    $appAccount->rollBack();
    $updateResult = $restrictedAttempt($appAccount, "UPDATE audit_events SET action = 'tampered' WHERE sequence = 1");
    $rewindResult = $restrictedAttempt($appAccount, 'UPDATE audit_chain_state SET last_sequence = 0 WHERE id = 1');
    $deleteResult = $restrictedAttempt($appAccount, 'DELETE FROM audit_events WHERE sequence = 5');
    DB::unprepared('DROP TRIGGER IF EXISTS audit_events_block_update');
    try {
        DB::table('audit_events')->where('sequence', 1)->update(['action' => 'admin.account.status_changed']);
        $rootBypass = 'root updated the row after the trigger was dropped';
        $restore();
    } catch (Throwable $exception) {
        $rootBypass = 'root update failed';
    }
}

$results[] = [
    'id' => 'AT-15',
    'objective' => 'The restricted application account cannot update audit rows.',
    'attack' => 'GRANT SELECT, INSERT on audit_events and SELECT, UPDATE on audit_chain_state. Attempt UPDATE and a chain rewind.',
    'expectation' => 'The application account is denied. A privileged account can still drop a trigger.',
    'setup_error' => $guardError,
    'insert_allowed' => $insertResult['allowed'],
    'update' => $updateResult,
    'rewind' => $rewindResult,
    'root_after_drop_trigger' => $rootBypass,
    'password_printed' => false,
];
$log('AT-15 update_allowed='.($updateResult['allowed'] ? 'yes' : 'no').' sqlstate='.($updateResult['sqlstate'] ?? 'none').' rewind_allowed='.($rewindResult['allowed'] ? 'yes' : 'no').' insert_allowed='.($insertResult['allowed'] ? 'yes' : 'no'));

$results[] = [
    'id' => 'AT-16',
    'objective' => 'The restricted application account cannot delete audit rows.',
    'attack' => 'DELETE FROM audit_events as the restricted account.',
    'expectation' => 'Deletion is denied.',
    'delete' => $deleteResult,
    'password_printed' => false,
];
$log('AT-16 delete_allowed='.($deleteResult['allowed'] ? 'yes' : 'no').' sqlstate='.($deleteResult['sqlstate'] ?? 'none'));
$restore();

$run(
    'AT-17',
    'Detect modification of the independent anchor.',
    'Change one character of anchor_tag in the isolated anchor file.',
    static function () use ($anchorPath): void {
        $lines = preg_split("/\r\n|\n|\r/", trim((string) file_get_contents($anchorPath)));
        $last = json_decode((string) $lines[array_key_last($lines)], true);
        $tag = (string) $last['anchor_tag'];
        $last['anchor_tag'] = ($tag[0] === 'a' ? 'b' : 'a').substr($tag, 1);
        $lines[array_key_last($lines)] = json_encode($last);
        file_put_contents($anchorPath, implode("\n", $lines)."\n");
    },
    'Anchor signature verification fails.',
);

$restore();
$beforeFailure = $verification->verify();
$brokenAnchor = getenv('TEMP').DIRECTORY_SEPARATOR.'mg-audit-post-anchor-broken';
if (! is_file($brokenAnchor)) {
    file_put_contents($brokenAnchor, 'not-a-directory');
}
config(['audit.anchor_path' => $brokenAnchor.DIRECTORY_SEPARATOR.'anchor.jsonl']);
$app->forgetInstance(AuditAnchorStore::class);
$failureRecorded = false;
try {
    $record(AuditAction::Logout, $actor(101, 'patient'), 501);
    $failureRecorded = true;
} catch (Throwable) {
    $failureRecorded = false;
}
config(['audit.anchor_path' => $anchorPath]);
$app->forgetInstance(AuditAnchorStore::class);
$afterFailure = $verification->verify();
$eventCountAfterFailure = DB::table('audit_events')->count();
$results[] = [
    'id' => 'AT-18',
    'objective' => 'An anchor write failure must not discard the committed audit event, and verification must not pass.',
    'attack' => 'Record one more event while the anchor directory cannot be created.',
    'expectation' => 'The event remains. Verification fails closed because the chain is ahead of the anchor.',
    'before_passed' => $beforeFailure['passed'] === true,
    'event_recorded' => $failureRecorded,
    'event_count' => $eventCountAfterFailure,
    'verification' => $summary($afterFailure),
];
$log('AT-18 event_recorded='.($failureRecorded ? 'yes' : 'no').' count='.$eventCountAfterFailure.' verify_passed='.($afterFailure['passed'] ? 'yes' : 'no').' category='.($afterFailure['category'] ?? 'none'));
$restore();

$lines = preg_split("/\r\n|\n|\r/", trim($fixtureAnchor));
file_put_contents($anchorPath, $lines[0]."\n");
$interrupted = $verification->verify();
$extended = $audit->anchorCurrentHead();
$recovered = $verification->verify();
$results[] = [
    'id' => 'AT-19',
    'objective' => 'Recover an interrupted anchor without losing the committed events or moving the anchor backward.',
    'attack' => 'Remove the latest anchor line, leaving a valid prefix and a committed suffix.',
    'expectation' => 'Verification fails until forward extension. The five events remain.',
    'before_extension' => $summary($interrupted),
    'extension' => $extended,
    'after_extension' => $summary($recovered),
    'event_count' => DB::table('audit_events')->count(),
];
$log('AT-19 before='.($interrupted['passed'] ? 'pass' : 'fail').' extension='.$extended.' after='.($recovered['passed'] ? 'pass' : 'fail').' events='.DB::table('audit_events')->count());
$restore();

$children = [];
foreach ([1, 2] as $workerNumber) {
    $environment = [];
    foreach ($_SERVER as $name => $value) {
        if (is_string($name) && is_string($value)) {
            $environment[$name] = $value;
        }
    }
    $environment['MG_AUDIT_WORKER'] = '1';
    $environment['MG_AUDIT_KEY'] = $testKey;
    $environment['MG_AUDIT_ANCHOR'] = $anchorPath;
    $environment['MG_AUDIT_CHECKPOINT'] = $checkpointPath;
    $command = '"'.PHP_BINARY.'" '.escapeshellarg(__FILE__);
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
    $children[] = ['process' => $process, 'pipes' => $pipes, 'worker' => $workerNumber];
}
$workerOutput = [];
foreach ($children as $child) {
    if (! is_resource($child['process'])) {
        $workerOutput[] = ['worker' => $child['worker'], 'started' => false];
        continue;
    }
    fclose($child['pipes'][0]);
    $stdout = stream_get_contents($child['pipes'][1]);
    $stderr = stream_get_contents($child['pipes'][2]);
    fclose($child['pipes'][1]);
    fclose($child['pipes'][2]);
    $exitCode = proc_close($child['process']);
    $workerOutput[] = [
        'worker' => $child['worker'],
        'started' => true,
        'exit' => $exitCode,
        'stdout' => trim((string) $stdout),
        'stderr' => trim((string) $stderr),
    ];
}
$concurrent = $verification->verify();
$results[] = [
    'id' => 'AT-20',
    'objective' => 'Concurrent audit writes keep a single chain and an anchor at the new head.',
    'attack' => 'Two processes call the audit service at the same time.',
    'expectation' => 'Both events commit, sequences do not collide, and verification passes.',
    'workers' => $workerOutput,
    'event_count' => DB::table('audit_events')->count(),
    'verification' => $summary($concurrent),
];
$log('AT-20 events='.DB::table('audit_events')->count().' verify_passed='.($concurrent['passed'] ? 'yes' : 'no').' anchor='.$concurrent['anchor_protection']);
$restore();

$run(
    'AT-21',
    'Detect a missing or outdated independent anchor.',
    'Delete the anchor file, then repeat with only the first anchor line restored.',
    static function () use ($anchorPath, $fixtureAnchor): void {
        if (is_file($anchorPath)) {
            unlink($anchorPath);
        }
    },
    'A missing anchor is not treated as valid history.',
);

$restore();
$outdatedLines = preg_split("/\r\n|\n|\r/", trim($fixtureAnchor));
file_put_contents($anchorPath, $outdatedLines[0]."\n");
$outdated = $verification->verify();
$results[] = [
    'id' => 'AT-21B',
    'objective' => 'Detect an anchor that lags the committed head.',
    'attack' => 'Replace the anchor file with its first line while the database head stays at sequence 5.',
    'expectation' => 'Verification fails closed.',
    'verification' => $summary($outdated),
    'restored_passed' => false,
];
$log('AT-21B verify_passed='.($outdated['passed'] ? 'yes' : 'no').' category='.($outdated['category'] ?? 'none').' message='.str_replace(' ', '_', (string) ($outdated['message'] ?? '')));
$restore();

$restore();
$row = DB::table('audit_events')->where('sequence', 5)->first();
$context = json_decode((string) $row->context, true);
$fields = [
    'chain_version' => (int) $row->chain_version,
    'key_version' => (int) $row->key_version,
    'sequence' => 5,
    'previous_tag' => (string) $row->previous_tag,
    'actor_user_id' => (int) $row->actor_user_id,
    'actor_role' => (string) $row->actor_role,
    'action' => 'admin.account.status_changed',
    'target_type' => $row->target_type,
    'target_id' => (int) $row->target_id,
    'occurred_at' => (string) $row->occurred_at,
    'outcome' => (string) $row->outcome,
    'correlation_id' => $row->correlation_id,
];
$replacement = hash_hmac('sha256', CanonicalAuditEvent::event($fields, is_array($context) ? $context : []), $audit->keyForVersion(1));
DB::table('audit_events')->where('sequence', 5)->update([
    'action' => 'admin.account.status_changed',
    'tag' => $replacement,
]);
DB::table('audit_chain_state')->where('id', 1)->update(['last_tag' => $replacement]);
if (is_file($anchorPath)) {
    unlink($anchorPath);
}
$enrolled = $audit->anchorCurrentHead();
$keyAndAnchor = $verification->verify();
$results[] = [
    'id' => 'AT-22',
    'objective' => 'Record the limit when the isolated test key and the anchor file are both under the attacker\'s control.',
    'attack' => 'Re-sign sequence 5 with the in-process test key, delete the anchor, and write a new anchor for that head.',
    'expectation' => 'Verification accepts the replacement. This is a residual risk of key and anchor compromise, not a production key compromise.',
    'extension' => $enrolled,
    'verification' => $summary($keyAndAnchor),
    'key_printed' => false,
];
$log('AT-22 rewrite_accepted='.($keyAndAnchor['passed'] ? 'yes' : 'no').' anchor='.$keyAndAnchor['anchor_protection']);
$restore();

$restore();
DB::table('audit_events')->where('sequence', 2)->update(['action' => 'admin.account.status_changed']);
$alertCode = Artisan::call('mediguide:audit-verify');
$alertOutput = Artisan::output();
$rawKey = (string) config('audit.key');
$results[] = [
    'id' => 'AT-23',
    'objective' => 'The verification command fails closed and does not print the signing key.',
    'attack' => 'Change a protected action, then run mediguide:audit-verify.',
    'expectation' => 'Non-zero exit, category reported, key absent from the output.',
    'exit_code' => $alertCode,
    'category_reported' => str_contains($alertOutput, 'Category:'),
    'key_present_in_output' => $rawKey !== '' && str_contains($alertOutput, $rawKey),
    'output_excerpt' => trim(preg_replace('/\s+/', ' ', $alertOutput) ?? ''),
];
$log('AT-23 exit='.$alertCode.' category_reported='.(str_contains($alertOutput, 'Category:') ? 'yes' : 'no').' key_present='.(($rawKey !== '' && str_contains($alertOutput, $rawKey)) ? 'yes' : 'no'));
$restore();
$clean = $verification->verify();
$log('AT-23 restored_passed='.($clean['passed'] ? 'yes' : 'no'));

try {
    $admin->exec("DROP USER IF EXISTS 'mg_audit_app'@'127.0.0.1'");
} catch (Throwable) {
}

file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'results.json', json_encode([
    'engine' => $version,
    'database' => 'mediguide_audit_attack',
    'host' => '127.0.0.1:3307',
    'algorithm' => 'HMAC-SHA-256',
    'key_printed' => false,
    'results' => $results,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$log('RESULTS_WRITTEN=yes');
