# MediGuide audit trail — post-hardening assessment

| Field | Value |
|---|---|
| Date | 4 December 2026 |
| Baseline preserved | Yes. The 13/14 (92.86%) report and `MediGuide_Audit_Trail_Test_Evidence/` were not overwritten. |
| Isolated engine | MariaDB 10.4.32, database `mediguide_audit_attack` |
| Production engine | MySQL 8.0.46, read-only recheck only |
| Production commit | `acfdebddbf33729b171469d89975be1f4d28d0b5` |
| Expert signature | Blank. No expert review is claimed. |

## Panelist comment

“How will the audit trail actually remain immutable? Can a database administrator still edit or delete entries?”

The trail is not immutable. A privileged database administrator can still edit and delete rows. The application refuses those writes. HMAC-SHA-256 and an independent anchor file detect the attacks that were executed, including the tail deletion the baseline checkpoint missed. An attacker who has the signing key and can replace the anchor file can still produce a history the verifier accepts.

## Mentor’s required action

The attack scenarios were executed. Applicable cases are mapped to approved STRIDE identifiers R-01, R-02, and E-03. The expert sheet is blank. The approved manuscript is not in the repository, so no objective sentence was invented.

## What changed

After the outermost database transaction commits, the application appends an HMAC line to `MEDIGUIDE_AUDIT_ANCHOR_PATH` when that path is set. The file is outside the web root and is not a table in the audit database. Verification passes only when the latest anchor sequence equals the chain head and the anchored tag matches that event.

A head behind the anchor is truncation, which is the original AT-09 attack. A head ahead of the anchor is a missing anchor and is not accepted as valid history. A missing file fails. A bad signature fails. `mediguide:audit-anchor --execute` extends the file forward only. `--enroll` is required before a missing file is treated as a new baseline.

The checkpoint is unchanged. It may still lag. More frequent checkpoints were not used as the claim that AT-09 is closed.

The interval that remains is the time after commit and before the file flush. A crash there keeps the event and fails verification until the anchor is extended. It is not moved backward.

On MySQL and MariaDB, a migration adds triggers that block updates and deletes of `audit_events` and block a decrease of `audit_chain_state.last_sequence`. SQLite tests skip them. A privileged account can drop the triggers. Production was not migrated.

An empty anchor path leaves the new check inactive, so current production behavior does not change until the path is configured.

## Retest of the original 14 cases

| ID | Actual result | Status |
|---|---|---|
| AT-01 | 5/5, checkpoint verified, anchor verified | Pass |
| AT-02 | mismatch at 2 | Pass |
| AT-03 | mismatch at 3 | Pass |
| AT-04 | mismatch at 2 | Pass |
| AT-05 | gap at 3 | Pass |
| AT-06 | mismatch at 6 | Pass |
| AT-07 | mismatch at 4 | Pass |
| AT-08 | gap at 2 | Pass |
| AT-09 | anchor failed; checkpoint still verified; “The independent anchor is ahead of the audit chain.” | Pass |
| AT-10 | checkpoint signature invalid | Pass |
| AT-11 | model exceptions, HTTP 404, chain still valid | Pass |
| AT-12 | mismatch at 1 | Pass |
| AT-13 | mismatch at 2 | Pass |
| AT-14 | restored 5/5, anchor verified | Pass |

Executed 14. Passed 14. Partial 0. Failed 0. Pass rate 14/14 (100%).

AT-09 used the original SQL: delete sequences 4 and 5, set the chain head back to sequence 3. The checkpoint at sequence 3 still verified. The anchor did not. Detection is a pass. The acceptance rule was not edited to force that result.

Baseline for the same 14 cases remains 13 passed, 1 partial, 92.86%.

## Additional cases

| ID | Actual result | Status |
|---|---|---|
| AT-15 | UPDATE SQLSTATE 42000. Rewind SQLSTATE 45000. INSERT allowed. Root updated a row after dropping the trigger. | Pass |
| AT-16 | DELETE SQLSTATE 42000 | Pass |
| AT-17 | Anchor signature invalid | Pass |
| AT-18 | Sixth event kept. Verification failed because the chain was ahead of the anchor. | Pass |
| AT-19 | Failed, then forward extension, then passed. Five events remained. | Pass |
| AT-20 | Workers wrote sequences 6 and 7. Verification passed. | Pass |
| AT-21 | Missing anchor file failed. The checkpoint was still verified. | Pass |
| AT-22 | Isolated test key rewrote sequence 5 and the anchor. Verification accepted it. | Limitation |
| AT-23 | `mediguide:audit-verify` exited 1, reported the category, and did not print the key. | Pass |

Nine additional cases. Eight passed as controls. One limitation. Zero failed. AT-22 is not a successful control.

AT-13B, the earlier key-and-checkpoint rewrite that does not touch the anchor, is now rejected: “The independent anchor does not match the audit event at its sequence.”

## Database administrator

| Actor | Boundary |
|---|---|
| Patient, hospital staff, doctor | No audit write route. AT-11 returned HTTP 404. |
| IT Administrator application account | An application role, not a MySQL administrator. No audit write route. |
| Application database account | Production grants were not re-queried. On the isolated server the test account could insert and could not update or delete events. |
| Privileged database administrator | Can edit, delete, and drop triggers. The anchor detects a rewind below the anchored sequence. |
| Server administrator with the key and the anchor file | AT-22. The verifier accepted the replacement. The key was the isolated test key. |

## STRIDE and objectives

Identifiers are from the approved STRIDE report. R-02 is the history-tampering threat these tests address. R-01 is the actor-attribution threat. E-03 is the lack of an application path, plus the isolated grants. T-01 was not retested. The rest of the model was not retested.

The approved manuscript was not found. The clinical-evaluation guide was not used as a substitute.

## Production

Read-only recheck: commit `acfdebddbf33729b171469d89975be1f4d28d0b5`, MySQL 8.0.46, 169 valid events, head 169, checkpoint 111, 58 events after the checkpoint, result valid. The deployed command still warns that tail deletion may remain undetected. This hardening was not deployed. See `MediGuide_Audit_Trail_Production_Deployment_and_Rollback.md`.

`composer audit` reported 16 advisories in `laravel/framework`. They were not upgraded in this change.

## Demonstration

`scripts/security/audit_trail_defense_demo.php` printed a valid chain, a passing verification, an accepted SQL update, a mismatch, the AT-09 rewind, the anchor failure, and a passing restoration. The transcript is `MediGuide_Audit_Trail_Post_Hardening_Evidence/demo-transcript.txt`. Window-capture steps are in `MediGuide_Audit_Trail_Security_Demo_Recording.md`.

## Conclusion

A database administrator can still edit or delete entries. Once the independent anchor has been flushed, rewinding the database below that sequence fails verification even when the checkpoint still matches. That is stronger detection, not absolute immutability. The commit-to-flush window and a compromise of both the key and the anchor file remain.
