<?php

/**
 * Isolated audit-trail attack assessment.
 *
 * Uses a dedicated MariaDB database and an independent HMAC key.
 * Does not read or write production data. Does not print the test key.
 *
 * Usage: php scripts/security/audit_immutability_attack.php
 */

use App\Enums\AuditAction;
use App\Enums\AuditOutcome;
use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditCheckpointStore;
use App\Support\Audit\AuditTrailService;
use App\Support\Audit\AuditVerificationService;
use App\Support\Audit\CanonicalAuditEvent;
use App\Support\Audit\FileAuditCheckpointStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$evidenceDir = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'security'.DIRECTORY_SEPARATOR.'MediGuide_Audit_Trail_Test_Evidence';
if (! is_dir($evidenceDir) && ! mkdir($evidenceDir, 0777, true) && ! is_dir($evidenceDir)) {
    fwrite(STDERR, "EVIDENCE_DIR_FAILED\n");
    exit(1);
}

$checkpointPath = getenv('TEMP').DIRECTORY_SEPARATOR.'mg-audit-checkpoint'.DIRECTORY_SEPARATOR.'checkpoint.jsonl';
if (! is_dir(dirname($checkpointPath))) {
    mkdir(dirname($checkpointPath), 0700, true);
}
if (is_file($checkpointPath)) {
    unlink($checkpointPath);
}

$testKey = 'base64:'.base64_encode(random_bytes(32));
config([
    'audit.key' => $testKey,
    'audit.key_version' => 1,
    'audit.previous_keys' => '',
    'audit.checkpoint_path' => $checkpointPath,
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

$restore = static function () use ($fixtureEvents, $fixtureState, $fixtureCheckpoint, $checkpointPath): void {
    DB::table('audit_events')->delete();
    DB::table('audit_events')->insert($fixtureEvents);
    DB::table('audit_chain_state')->where('id', 1)->update([
        'last_sequence' => $fixtureState['last_sequence'],
        'last_tag' => $fixtureState['last_tag'],
        'key_version' => $fixtureState['key_version'],
        'updated_at' => $fixtureState['updated_at'],
    ]);
    file_put_contents($checkpointPath, $fixtureCheckpoint);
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
    'expectation' => 'A key holder can produce a chain the verifier accepts. This is a limitation, not a control success.',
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
$log('AT-14 restored_passed='.($final['passed'] ? 'yes' : 'no').' valid='.$final['valid'].'/'.$final['total']);

file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'results.json', json_encode([
    'engine' => $version,
    'database' => 'mediguide_audit_attack',
    'host' => '127.0.0.1:3307',
    'algorithm' => 'HMAC-SHA-256',
    'key_printed' => false,
    'results' => $results,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$log('RESULTS_WRITTEN=yes');
