# Audit trail hardening — production deployment and rollback

This plan is not an authorization to deploy. Do not change production audit keys, grants, anchor storage, or checkpoints until a separate change is approved. Do not run `mediguide:audit-checkpoint --execute` or `mediguide:audit-anchor --execute` against production as part of this assessment.

## Current production baseline

Read-only checks are recorded in the post-hardening evidence directory after this assessment’s production recheck. The last confirmed baseline before that recheck was commit `acfdebddbf33729b171469d89975be1f4d28d0b5`, 169 valid events, checkpoint sequence 111, and 58 events after the checkpoint.

## What the application change does

- After the outermost database transaction commits, the application appends an HMAC line to `MEDIGUIDE_AUDIT_ANCHOR_PATH` when that path is configured.
- An empty path leaves anchor protection inactive. Existing deployments stay on chain-and-checkpoint verification until the path is set.
- `mediguide:audit-verify` fails closed when a configured anchor is missing, stale, rewound, or badly signed.
- `mediguide:audit-anchor --execute` extends the anchor forward only. `--enroll` is required to create a missing file, and only after the database chain verifies.
- A MySQL/MariaDB migration adds triggers that block `UPDATE` and `DELETE` on `audit_events` and block a decrease of `audit_chain_state.last_sequence`. SQLite tests skip them. A privileged administrator can drop them.

## Preconditions

1. Encrypted backup of the application database, including `audit_events` and `audit_chain_state`.
2. Copy of the current checkpoint file.
3. The audit key remains the existing key. Do not regenerate it.
4. Choose an absolute anchor path outside the project directory and outside the database host if operations can support that. The directory should be writable by the PHP user and not by the web server’s document root.
5. Maintenance window. The first request after the code is deployed, and before the path is set, behaves as today.

## Deploy sequence

1. Deploy the application code. Leave `MEDIGUIDE_AUDIT_ANCHOR_PATH` empty.
2. Run `php artisan mediguide:audit-verify` and confirm the previous result. This is still read-only.
3. Run the trigger migration only after review: `php artisan migrate --force --path=database/migrations/2026_12_04_160000_add_audit_append_only_triggers.php`.
4. Confirm a normal audited action still inserts a row. Do not use a real patient appointment for that check if a synthetic staff action is available.
5. Create the anchor directory with mode `0700`.
6. Set `MEDIGUIDE_AUDIT_ANCHOR_PATH` to that absolute file and reload PHP.
7. Verification will now fail because the file is missing. That is intentional.
8. Enroll the current head: `php artisan mediguide:audit-anchor --execute --enroll`.
9. Run `php artisan mediguide:audit-verify`. The anchor sequence must equal the chain head.
10. Schedule `php artisan mediguide:audit-verify` hourly. The repository registers that schedule; the server cron must run `php artisan schedule:run` each minute.
11. Review grants separately using `database/sql/audit_least_privilege.sql`. Do not apply them in the same step as the code deploy.

## Detection latency

The anchor is written in the same request, after the database commit and before the response returns, except when the commit is nested in a transaction that later rolls back. The remaining gap is a crash between commit and the file flush. Verification then fails until the anchor is extended forward. A completed attack is reported on the next scheduled verification, at most about one hour later, or immediately when an operator runs the command.

## Rollback

1. Remove `MEDIGUIDE_AUDIT_ANCHOR_PATH` and reload PHP. Verification returns to the previous checkpoint behavior. Do not delete the anchor file; keep it as evidence.
2. To remove the triggers: `php artisan migrate:rollback --path=database/migrations/2026_12_04_160000_add_audit_append_only_triggers.php`.
3. Restore grants from the pre-change `SHOW GRANTS` output if they were changed.
4. Restore the database from the encrypted backup only if a migration or grant change damaged data. Rolling back the code does not require deleting audit rows.
5. Re-run `php artisan mediguide:audit-verify` and compare the event count with the backup.

## Do not

- Regenerate `MEDIGUIDE_AUDIT_KEY`.
- Refresh the production checkpoint in the same unreviewed window.
- Treat enrollment as a response to a missing anchor until the database chain has been compared with a backup. Enrollment accepts the current database head as a new baseline.
