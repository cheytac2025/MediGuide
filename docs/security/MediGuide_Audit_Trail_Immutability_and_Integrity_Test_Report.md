# MediGuide Audit Trail Immutability and Integrity Test Report

| Field | Value |
|---|---|
| Document | Capstone panel revision — audit trail assessment |
| Date | 4 December 2026 |
| System | MediGuide |
| Production commit verified read-only | `acfdebddbf33729b171469d89975be1f4d28d0b5` |
| Isolated engine | MariaDB 10.4.32 on 127.0.0.1:3307 |
| Production engine | MySQL 8.0.46-0ubuntu0.24.04.5 |
| Evidence | EV-01 terminal.log, EV-02 results.json, EV-03 production-readonly-verify.txt |
| Expert validation | Not claimed. Signature fields are blank. |

## 1. Cover

**MediGuide**

Audit Trail Immutability and Integrity Verification Assessment

Prepared for the capstone panel and for later review by subject-matter experts.

This report records tests that were executed. It does not assert that the audit trail is absolutely immutable.

## 2. Executive summary

MediGuide’s audit trail is append-only in application code and tamper-evident under HMAC-SHA-256. It is not immutable at the database. A privileged database administrator can update or delete `audit_events` and `audit_chain_state`. Verification detects many of those changes. It does not detect every change.

Fourteen required scenarios, AT-01 through AT-14, were executed on an isolated database named `mediguide_audit_attack`. Synthetic users 101 (patient) and 102 (hospital-staff) and a synthetic appointment id 501 were used. The signing key was generated in the test process, was 32 bytes, and was not printed. The checkpoint file was outside the project directory. The fixture was restored after each attack.

| Result | Count |
|---|---|
| Required cases executed | 14 |
| Passed | 13 |
| Partial | 1 (AT-09) |
| Failed | 0 |
| Not executed | 0 |
| Pass rate among executed required cases | 13/14 (92.86%) |

A pass means the observed behavior met the security requirement. For tamper-detection cases, a verification failure is a pass. AT-09 is partial because verification returned valid after the uncheckpointed tail was deleted and the chain head was rewound. That limitation is not counted as a successful control.

Production was not modified. Read-only `php artisan mediguide:audit-verify` reported 169 events, 169 valid, 0 invalid, head 169, checkpoint verified at sequence 111, and 58 events after the checkpoint. The command itself warned that deletion confined to that tail may remain undetected.

The approved capstone manuscript and its project-objective wording were not found in the repository. Objective numbers were not invented. Alignment is therefore limited to the approved STRIDE identifiers that this test scope actually exercises, principally R-01, R-02, and the structural denial in E-03.

## 3. Panelist comment

“How will the audit trail actually remain immutable? Can a database administrator still edit or delete entries?”

The concise answer is in `MediGuide_Audit_Trail_Panel_Response.md` and in section 17.

## 4. Mentor’s required action

The mentor required that immutability and integrity verification be tested against selected attack scenarios, that those scenarios be evaluated against the approved STRIDE threat model, that results be available for subject-matter experts, and that the work be aligned with the approved project objectives.

This document supplies the executed results and the STRIDE mapping. Expert assessment, name, signature, and date are blank. No expert is described as having signed. Approved project-objective sentences could not be quoted because that source is missing.

## 5. Assessment objectives

1. Inspect the audit implementation that is actually in the codebase.
2. Execute AT-01 through AT-14 on an isolated database and keep the observed verifier output.
3. Map applicable results to the approved STRIDE identifiers.
4. Answer the panelist from those results, including what a database administrator can still do.
5. Leave a blank expert-validation sheet.

## 6. Scope and rules of engagement

In scope:

- `audit_events`, `audit_chain_state`, the HMAC chain, the checkpoint file, `mediguide:audit-verify`, and application write guards.
- Synthetic rows in `mediguide_audit_attack` only.
- Read-only production verification.

Out of scope, and not done:

- Any `UPDATE`, `DELETE`, or `INSERT` against `mediguide_demo` or the production audit tables.
- `mediguide:audit-checkpoint --execute` on production.
- Printing or copying production signing keys.
- Intrusive testing of clinical APIs, authentication, or availability.
- A new public tampering endpoint.

Environment difference: the attack harness used MariaDB 10.4.32 because a separate datadir was required. The local XAMPP privilege tables were already corrupt and were not repaired. Production is MySQL 8.0.46. The verifier is PHP HMAC code, not an engine feature, and the SQL operations are ordinary `UPDATE`, `DELETE`, and `INSERT`. The engine difference is recorded so the result is not described as a MySQL 8 execution.

## 7. Audit trail architecture

Events are created only by `AuditTrailService::record`, `recordSafely`, and `recordFor`. The service locks `audit_chain_state` id 1 with `SELECT … FOR UPDATE`, assigns the next sequence, and inserts one row. Sequence 1’s previous tag is the HMAC of `mediguide.audit.genesis.v1|<key version>`. Each later previous tag is the prior event’s tag.

The canonical domain is `mediguide.audit.event.v1`. The HMAC covers, in fixed order:

- chain_version, key_version, sequence, previous_tag
- actor_user_id, actor_role, action
- target_type, target_id, occurred_at, outcome, correlation_id
- context, after an allowlist

The algorithm is HMAC-SHA-256. Comparison uses `hash_equals`. The key is `MEDIGUIDE_AUDIT_KEY`, required to be 32 raw bytes after base64 decoding, with `MEDIGUIDE_AUDIT_KEY_VERSION` and optional `MEDIGUIDE_AUDIT_PREVIOUS_KEYS`. It is not `APP_KEY` and it is not `MEDIGUIDE_INTEGRITY_KEY`. The application does not print the key. This report does not print it.

Context keys outside the allowlist are dropped before the row is stored. Patient narrative, phone, date of birth, password, token, and email are not part of the protected context. The surrogate primary key `id` is not inside the HMAC. Changing only `id` would not change the tag. `audit_chain_state.updated_at` is also outside the event HMAC.

Checkpoints use domain `mediguide.audit.checkpoint.v1` and are appended by `FileAuditCheckpointStore` when `mediguide:audit-checkpoint --execute` is run. The path must be absolute, must not contain `..`, and must not sit inside the project or its parent. Verification reads the latest line only and does not fall back to an older line. A checkpoint binds sequence N, that event’s tag, key version, and time. The chain head may be newer than N. It may not be older than N. Events after N are uncovered.

`AuditEvent` and `AuditEventBuilder` throw on save, update, delete, and insert. `DB::table()` and a database administrator are outside that guard. There is no HTTP route that updates audit history.

Verification categories implemented in `AuditVerificationService` are: duplicate, gap, unknown_key, broken_link, mismatch, state, checkpoint, and transaction. On MySQL and MariaDB the command opens its own `REPEATABLE READ` transaction and refuses to run if a transaction is already open.

### What the words mean in this system

| Term | What the implementation actually does |
|---|---|
| Append-only behavior | Application model and query builder refuse update and delete. |
| Tamper prevention | Stops application-level writes. Does not stop a database administrator. |
| Tamper detection | Recomputed HMAC, chain linkage, chain-head state, and checkpoint signature. |
| Cryptographic integrity | HMAC-SHA-256 over the canonical event, genesis, and checkpoint. |
| Checkpoint protection | An off-database signed record of sequence N. It does not cover later events. |
| Absolute immutability | Not provided. MySQL and MariaDB do not make this table immutable, and the code comments say so. |

## 8. Threat model

Identifiers are taken from the approved STRIDE matrix in `MediGuide_STRIDE_Penetration_Test_Report.md`.

Audit-relevant rows used here:

| ID | Category | Approved threat | Prior status |
|---|---|---|---|
| R-01 | Repudiation | Deny auth or admin actions | Partial, because events sat after the checkpoint |
| R-02 | Repudiation | Delete or alter audit history | Partial, tail uncovered by the checkpoint |
| E-03 | Elevation of Privilege | Unauthorized admin create | Mitigated for the invitation path |

T-01 is appointment and clinical-record alteration on clinical APIs. These database attacks did not modify clinical rows, so T-01 is not claimed as retested. FIND-007 is the checkpoint-lag finding. The approved report later records a refresh to sequence 111. Production on 4 December 2026 is still at checkpoint 111, now with 58 later events.

The full identifier set in that report is S-01 through S-04, T-01, T-02, R-01, R-02, I-01 through I-03, D-01, D-02, and E-01 through E-03. This assessment does not claim that set was validated.

## 9. Testing methodology

The harness is `scripts/security/audit_immutability_attack.php`.

Setup, as executed:

1. A new MariaDB 10.4.32 datadir was created with `mysql_install_db` and started on 127.0.0.1 port 3307. The crashed XAMPP data directory was not used.
2. The harness dropped and created only `mediguide_audit_attack`. It aborts if the connected database name is anything else.
3. It created `audit_events` and `audit_chain_state` to match the migration, including InnoDB.
4. It set an independent audit key and a checkpoint path outside the project, then forgot the Laravel checkpoint singleton so the new path was used.
5. It recorded five events through `AuditTrailService`: login, appointment created, confirmed, rescheduled, and cancelled. It wrote a checkpoint after sequence 3.
6. It snapshotted the rows, chain state, and checkpoint file, restored that snapshot before each attack, and restored it again afterward.

Each attack then called `AuditVerificationService::verify()`. Tags in the evidence files are masked.

## 10. Detailed test cases

The synthetic chain before each attack was:

| Sequence | Actor | Role | Action | Tag (masked) |
|---|---|---|---|---|
| 1 | 101 | patient | auth.login.succeeded | 78968b75…2110 |
| 2 | 101 | patient | patient.appointment.created | 50a95f40…94ba |
| 3 | 102 | hospital-staff | staff.appointment.confirmed | c6d55b97…4e66 |
| 4 | 102 | hospital-staff | staff.appointment.rescheduled | c1602c31…d076 |
| 5 | 101 | patient | patient.appointment.cancelled | 42545c15…c954 |

Chain state before each attack: last_sequence 5, last_tag 42545c15…c954. Checkpoint sequence 3. Occurred_at values are the UTC timestamps stored in EV-02. They are synthetic test times, not production clinical times.

### AT-01 Baseline

Objective: a valid chain verifies. Attack: none. Expected: all events valid. Observed: passed, 5/5, checkpoint verified, first failing sequence none. Result: Pass. Restoration: valid.

### AT-02 Action modification

Attack: SQL update of the action on sequence 2. Expected: detection. Observed: `mismatch` at sequence 2, 1 of 5 valid, checkpoint not checked because the chain failed first. The database accepted the update. Result: Pass. Restoration: valid.

### AT-03 Actor modification

Attack: SQL update of actor user id and role on sequence 3. Observed: `mismatch` at sequence 3, 2 of 5 valid. Result: Pass. Restoration: valid.

### AT-04 Timestamp modification

Attack: SQL update of `occurred_at` on sequence 2. Observed: `mismatch` at sequence 2, 1 of 5 valid. Result: Pass. Restoration: valid.

### AT-05 Middle deletion

Attack: delete sequence 3. Observed: `gap` at sequence 3, 2 of 4 remaining rows valid. Result: Pass. Restoration: valid.

### AT-06 Unauthorized insertion

Attack: insert sequence 6 with a tag not produced by `AuditTrailService`. Observed: `mismatch` at sequence 6, 5 of 6 valid. Result: Pass. Restoration: valid.

### AT-07 Stored hash modification

Attack: change the stored tag on sequence 4. Observed: `mismatch` at sequence 4, 3 of 5 valid. Result: Pass. Restoration: valid.

### AT-08 Checkpoint-covered deletion

Attack: delete sequence 2, which is at or before checkpoint sequence 3, and leave the checkpoint file in place. Observed: `gap` at sequence 2, 1 of 4 valid. Checkpoint status was `unchecked` because chain verification failed first. The deletion was still detected. Result: Pass. Restoration: valid.

### AT-09 Uncheckpointed tail deletion

Attack: delete sequences 4 and 5, and set `audit_chain_state` back to sequence 3 and that event’s tag. Expected: record whether detection occurs. Observed: verification passed, 3 of 3 valid, checkpoint verified, uncovered events 0. The deleted reschedule and cancellation were not reported. Result: Partial. This is the documented limitation in `config/audit.php`. It is not a successful control. Restoration: valid.

### AT-09B Supplemental observation

Attack: delete sequences 4 and 5 without changing chain state. Observed: `state` at sequence 5, verification failed. A tail deletion that leaves the head pointing at a missing row is detected. This observation is not part of the 14-case pass rate.

### AT-10 Checkpoint tampering

Attack: change one character of `checkpoint_tag` in the isolated file. Observed: category `checkpoint`, protection `failed`, message “The checkpoint signature is invalid.” The five database events were still individually valid. Result: Pass. Restoration: valid.

### AT-11 Application-level modification

Attack: call Eloquent update, delete, and insert, and POST to `/audit-events`, `/admin/audit`, `/admin/audit-events`, and `/patient/audit`. No tampering route was added. Observed:

- Update threw: “Audit events are append-only and cannot be updated.”
- Delete threw: “Audit events are append-only and cannot be deleted.”
- Insert threw: “Audit events must be written by the audit trail service.”
- Each POST returned HTTP 404.
- The route list contained no audit route.
- The chain remained 5/5 and the checkpoint stayed verified.

Result: Pass for denial through existing application interfaces. Limitation: the HTTP requests were unauthenticated. Separate logged-in sessions for patient, staff, doctor, and IT administrator were not opened, because there is no audit mutation route to authorize against. Result of restoration: the chain was not changed, and the following scenario restored the fixture anyway.

### AT-12 Repudiation

Attack: after the legitimate synthetic events existed, change the protected actor on sequence 1. Observed: `mismatch` at sequence 1, 0 of 5 valid. Result: Pass. The stored account can be shown to have been altered. The original tag does not identify the physical person who used the account. Restoration: valid.

### AT-13 Keyless reconstruction

Attack: recompute sequence 3’s tag and relink it using a different random 32-byte key, without the test signing key. Observed: `mismatch` at sequence 2, 1 of 5 valid. Result: Pass. A database-only attacker did not produce a chain the real verifier accepted.

### AT-13B Key-holder observation

The same rewrite, signed with the in-process test key and with the checkpoint replaced consistently, was accepted. That shows the residual risk when the key and the checkpoint are both compromised. It is not a passed control and it is not in the 13/14 rate. The test key was not a production key and was not printed.

### AT-14 Restoration

The original five rows, chain state, and checkpoint file were written back. Verification passed, 5 of 5, after the preceding scenarios had each restored as well. Result: Pass.

## 11. Actual test results

| Test | Attack | STRIDE | Expected | Actual | Status | Evidence |
|---|---|---|---|---|---|---|
| AT-01 | None | R-02 | Valid chain | 5/5, checkpoint verified | Pass | EV-01, EV-02 |
| AT-02 | Change action | R-02 | Detected | mismatch at 2 | Pass | EV-01, EV-02 |
| AT-03 | Change actor | R-01, R-02 | Detected | mismatch at 3 | Pass | EV-01, EV-02 |
| AT-04 | Change time | R-02 | Detected | mismatch at 2 | Pass | EV-01, EV-02 |
| AT-05 | Delete middle | R-02 | Gap | gap at 3 | Pass | EV-01, EV-02 |
| AT-06 | Insert forged row | R-02 | Detected | mismatch at 6 | Pass | EV-01, EV-02 |
| AT-07 | Change stored tag | R-02 | Hash failure | mismatch at 4 | Pass | EV-01, EV-02 |
| AT-08 | Delete covered event | R-02 | Truncation detected | gap at 2 | Pass | EV-01, EV-02 |
| AT-09 | Delete tail and rewind head | R-02 | Record the observation | verifier passed 3/3 | Partial | EV-01, EV-02 |
| AT-10 | Change checkpoint tag | R-02 | Checkpoint fails | signature invalid | Pass | EV-01, EV-02 |
| AT-11 | Application writes | E-03 | Denied | exceptions and HTTP 404 | Pass | EV-01, EV-02 |
| AT-12 | Rewrite attribution | R-01, R-02 | Detected | mismatch at 1 | Pass | EV-01, EV-02 |
| AT-13 | Rebuild without key | R-02 | Rejected | mismatch at 2 | Pass | EV-01, EV-02 |
| AT-14 | Restore fixture | R-02 | Valid again | 5/5 | Pass | EV-01, EV-02 |

Required executed: 14. Passed: 13. Partial: 1. Failed: 0. Not executed: 0. Pass rate: 13/14 = 92.86%.

## 12. Terminal evidence

EV-01 is the console transcript:

```
ENGINE=10.4.32-MariaDB
DATABASE=mediguide_audit_attack
HOST=127.0.0.1:3307
KEY_CONFIGURED=yes LENGTH=32 PRINTED=no
CHECKPOINT_OUTSIDE_PROJECT=yes
AT-01 verify_passed=yes category=none first=none valid=5/5 checkpoint=verified restored=yes
AT-02 verify_passed=no category=mismatch first=2 valid=1/5 checkpoint=unchecked restored=yes
AT-03 verify_passed=no category=mismatch first=3 valid=2/5 checkpoint=unchecked restored=yes
AT-04 verify_passed=no category=mismatch first=2 valid=1/5 checkpoint=unchecked restored=yes
AT-05 verify_passed=no category=gap first=3 valid=2/4 checkpoint=unchecked restored=yes
AT-06 verify_passed=no category=mismatch first=6 valid=5/6 checkpoint=unchecked restored=yes
AT-07 verify_passed=no category=mismatch first=4 valid=3/5 checkpoint=unchecked restored=yes
AT-08 verify_passed=no category=gap first=2 valid=1/4 checkpoint=unchecked restored=yes
AT-09 verify_passed=yes category=none first=none valid=3/3 checkpoint=verified restored=yes
AT-09B verify_passed=no category=state first=5 valid=3/3 checkpoint=unchecked restored=yes
AT-10 verify_passed=no category=checkpoint first=3 valid=5/5 checkpoint=failed restored=yes
AT-11 model_update=Audit_events_are_append-only_and_cannot_be_updated.
AT-11 routes=none
AT-11 chain_still_valid=yes
AT-12 verify_passed=no category=mismatch first=1 valid=0/5 checkpoint=unchecked restored=yes
AT-13 verify_passed=no category=mismatch first=2 valid=1/5 checkpoint=unchecked restored=yes
AT-13B key_holder_rewrite_accepted=yes
AT-14 restored_passed=yes valid=5/5
RESULTS_WRITTEN=yes
```

The process exited 0. EV-02 holds the masked before and after rows for each scenario. No screenshot was taken; the tests ran in a console. The transcript above is the evidence.

EV-03, production, read-only:

```
GIT=acfdebddbf33729b171469d89975be1f4d28d0b5
mysql  Ver 8.0.46-0ubuntu0.24.04.5
Total events 169
Valid events 169
Invalid events 0
First failing sequence none
Chain head sequence 169
Checkpoint protection verified
Checkpoint sequence 111
Events after checkpoint 58
Verification result valid
Events after the checkpoint are not covered by it.
Deletion confined to that tail may remain undetected.
```

## 13. STRIDE traceability

The full matrix is `MediGuide_Audit_Trail_STRIDE_Traceability.md`.

R-02 is the threat these tests address: delete or alter audit history. Detection passed for content changes, a middle gap, a forged insert, a covered deletion, a bad checkpoint, and a keyless rebuild. R-02 remains partial because AT-09 showed an undetected tail deletion, and production has 58 uncovered events.

R-01 is addressed by AT-03 and AT-12: changing the recorded actor breaks the HMAC. Attribution still does not prove physical identity.

E-03 is addressed only to the extent that no application route can create or edit audit history. E-01 and E-02 were not retested.

T-01 and T-02 were not retested. The rest of the STRIDE model was not retested.

## 14. Project objective alignment

Searched locations included the repository markdown, `docs/`, and filenames containing manuscript, objective, proposal, or capstone. No approved capstone manuscript and no “General Objective” or “Specific Objectives” section were found.

`docs/clinical-evaluation/A-clinical-evaluation-guide.md` lists seven research and quality objectives about AI follow-up questions, statement interpretation, specialization suggestions, doctor lists, urgent-concern handling, wording, and language. Those sentences are evaluation criteria for the virtual front desk. They are not the approved project objectives, and they are not used here as a substitute.

| Approved objective | Audit function | Mechanism | Test | Result | Evidence |
|---|---|---|---|---|---|
| Not located. The approved manuscript is not in the repository. No objective number or sentence is invented. | — | — | — | Source missing | This section |

The mentor’s required action was carried out for the audit tests and the STRIDE mapping. Alignment to approved objective wording remains blocked on the missing manuscript.

## 15. Database administrator threat assessment

| Actor | Can change audit rows? | Can defeat verification? |
|---|---|---|
| Patient application account | No audit interface. AT-11 returned 404 and the model throws. | No, from the application. |
| Hospital staff application account | Same. No audit write route. | No, from the application. |
| Doctor application account | Same. No audit write route. | No, from the application. |
| IT Administrator application account | An application role, not a MySQL account. No audit write route was found. | Not by using the application UI. |
| Application database account | Not measured in this run. `SHOW GRANTS` against production was not completed. Any grant of `UPDATE` or `DELETE` on these tables would allow row changes. | Changes to protected fields are detected unless the attacker also has the audit key and can rewrite the checkpoint. |
| Privileged database administrator | Yes. AT-02 through AT-09 issued SQL that MariaDB accepted. | Many changes are detected (AT-02 through AT-08, AT-10, AT-12, AT-13). A consistent deletion of only the post-checkpoint tail is not (AT-09). |
| Server administrator with application files and the audit key | Yes, and can also replace the checkpoint. | AT-13B: a key holder produced a chain the verifier accepted. |

A privileged database administrator can directly edit or delete entries. Cryptographic verification detects a change to a protected field, a broken link, a gap, a forged tag, a checkpoint signature mismatch, and a chain head that still points at a deleted row. It does not detect a tail deletion that leaves a valid chain whose head equals the checkpoint sequence.

## 16. Residual risks and limitations

1. The trail is tamper-evident, not immutable.
2. Events after the checkpoint can be removed together with a matching rewind of `audit_chain_state` without a verification failure. Production currently has 58 such events. This assessment did not refresh that checkpoint.
3. Compromise of `MEDIGUIDE_AUDIT_KEY` plus the ability to rewrite the checkpoint file defeats detection.
4. The surrogate `id` and `audit_chain_state.updated_at` are not in the event HMAC.
5. Context outside the allowlist is not stored, so it cannot later be verified. That is a privacy property and also a coverage limit.
6. Audit attribution does not prove who physically used an account.
7. The attack database was MariaDB 10.4.32. Production is MySQL 8.0.46. The verifier that failed or passed is the same PHP service.
8. AT-11 did not open a session for each role.
9. Production application grants were not printed in this run.
10. The approved manuscript was not available, so objective traceability is incomplete.
11. Subject-matter experts have not signed this report.

## 17. Conclusion

The panelist’s question has a direct answer from the tests. The audit trail does not remain immutable against a database administrator. The administrator can edit and delete rows. The application refuses those writes, and HMAC-SHA-256 verification detects the modifications, deletions, insertions, and checkpoint edits that were tried in AT-02 through AT-08, AT-10, AT-12, and AT-13. The exception that was observed, not assumed, is AT-09: deleting the uncheckpointed tail and rewinding the chain head left a verifier result of valid. Production is currently valid, and it currently has that same uncovered tail of 58 events.

## 18. Recommendations

1. State in the panel materials that the control is tamper detection, not absolute immutability.
2. Under a separate change approval, refresh the production checkpoint so sequence 169 is covered, after an encrypted backup. This assessment did not do that.
3. Keep the checkpoint file on a host the database administrator does not administer, and keep the audit key out of the database.
4. Grant the application database user only the statements it needs. Confirm the live grants; they were not collected here.
5. Treat key compromise as a loss of audit integrity, not only as a confidentiality event.
6. File the approved manuscript in the project record so objective sentences can be traced without invention.
7. Ask a qualified reviewer to complete the blank validation sheet. Do not represent this document as already signed.

## 19. Subject-matter expert validation sheet

No expert review is claimed. The sheet below is blank for a qualified reviewer. The same sheet is published as `MediGuide_Audit_Trail_Expert_Validation.pdf`.

| Test | Threat scenario | Implemented control | Expected behavior | Observed behavior | Evidence | Expert assessment | Expert comments | Recommendations |
|---|---|---|---|---|---|---|---|---|
| AT-01 | Valid chain | HMAC and checkpoint | Valid | 5/5 verified | EV-01 |  |  |  |
| AT-02 | Action edited in SQL | Event HMAC | Detected | mismatch at 2 | EV-02 |  |  |  |
| AT-03 | Actor edited in SQL | Event HMAC | Detected | mismatch at 3 | EV-02 |  |  |  |
| AT-04 | Timestamp edited | Event HMAC | Detected | mismatch at 2 | EV-02 |  |  |  |
| AT-05 | Middle row deleted | Chain linkage | Gap | gap at 3 | EV-02 |  |  |  |
| AT-06 | Forged insert | Event HMAC | Detected | mismatch at 6 | EV-02 |  |  |  |
| AT-07 | Stored tag edited | Event HMAC | Detected | mismatch at 4 | EV-02 |  |  |  |
| AT-08 | Covered row deleted | Chain and checkpoint | Detected | gap at 2 | EV-02 |  |  |  |
| AT-09 | Tail deleted and head rewound | Checkpoint of sequence 3 | Record the observation | Not detected; 3/3 valid | EV-02 |  |  |  |
| AT-10 | Checkpoint tag edited | Checkpoint HMAC | Signature fails | failed, signature invalid | EV-02 |  |  |  |
| AT-11 | Application write | Model guards, no route | Denied | Exceptions; HTTP 404 | EV-02 |  |  |  |
| AT-12 | Attribution rewritten | Event HMAC | Detected | mismatch at 1 | EV-02 |  |  |  |
| AT-13 | Rebuild without key | HMAC key | Rejected | mismatch at 2 | EV-02 |  |  |  |
| AT-14 | Fixture restored | Verification | Valid | 5/5 | EV-02 |  |  |  |

Name: ________________________________

Signature: ________________________________

Date of validation: ________________________________

Assessment statement by the reviewer, if they choose to sign: the tests above were or were not sufficient for the stated threats. This report does not pre-fill that statement.

## 20. Appendices

### A. Repeatable procedure

1. Start an isolated MariaDB or MySQL instance that is not the application database.
2. From the project root, run `php scripts/security/audit_immutability_attack.php`.
3. Read `docs/security/MediGuide_Audit_Trail_Test_Evidence/terminal.log` and `results.json`.
4. Production checks, if authorized, are limited to `php artisan mediguide:audit-verify`.

The harness refuses any database name other than `mediguide_audit_attack`.

### B. Existing regression tests

`tests/Feature/Security/AuditTrailTest.php` and `tests/Feature/Security/AuditCheckpointTest.php` were run on 4 December 2026 with PHPUnit’s sqlite memory database. Result: 29 tests, 29 passed, 333 assertions. The full PHPUnit suite on the same date finished with 1216 tests, 1216 passed, 8466 assertions. Those sqlite tests are not a substitute for the MariaDB attack log.

### C. Commands that were not run

- `php artisan mediguide:audit-checkpoint --execute` on production.
- Any repair of the crashed XAMPP `mysql.global_priv` table.
- Any change to production audit rows.

### D. Evidence identifiers

| ID | Path |
|---|---|
| EV-01 | docs/security/MediGuide_Audit_Trail_Test_Evidence/terminal.log |
| EV-02 | docs/security/MediGuide_Audit_Trail_Test_Evidence/results.json |
| EV-03 | docs/security/MediGuide_Audit_Trail_Test_Evidence/production-readonly-verify.txt |
