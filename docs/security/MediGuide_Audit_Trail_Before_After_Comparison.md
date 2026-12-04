# Audit trail — before and after

Baseline files were not overwritten. They remain in `MediGuide_Audit_Trail_Immutability_and_Integrity_Test_Report.pdf`, `MediGuide_Audit_Trail_Test_Results.csv`, and `MediGuide_Audit_Trail_Test_Evidence/`.

Both runs used MariaDB 10.4.32 on 127.0.0.1:3307 and the database `mediguide_audit_attack`. Production is MySQL 8.0.46. The verifier is PHP. The post-hardening run added an independent anchor file outside the project and outside the database.

## Original 14 cases

| | Baseline | Post-hardening |
|---|---|---|
| Executed | 14 | 14 |
| Passed | 13 | 14 |
| Partial | 1 (AT-09) | 0 |
| Failed | 0 | 0 |
| Pass rate | 13/14 (92.86%) | 14/14 (100%) |

The post-hardening rate is only the same 14 cases. AT-22 is not included in it.

## AT-09

| | Baseline | Post-hardening |
|---|---|---|
| Attack | Delete sequences 4 and 5. Set `audit_chain_state` back to sequence 3. | Same attack. |
| Checkpoint | Verified | Still verified |
| Chain rows | 3 of 3 valid | 3 of 3 valid |
| Overall verification | Passed. The deletion was not detected. | Failed. Category `anchor`. First sequence 5. Message: “The independent anchor is ahead of the audit chain.” |
| Control result | Partial. Not a successful control. | Pass. The independent anchor detected the truncation. |

The checkpoint behavior did not change. A newer checkpoint alone would still leave a later tail uncovered. The new control is a file outside the database that must match the chain head.

## What improved

| Area | Baseline | After this change |
|---|---|---|
| Tail deletion plus rewind | Not detected after the checkpoint | Detected once the anchor has been flushed |
| Key-holder rewrite of the database and checkpoint only | Accepted (AT-13B) | Rejected. The anchor no longer matches the event. |
| Application database account | Not measured | Isolated account with INSERT on events and UPDATE on chain state. UPDATE of events returned SQLSTATE 42000. DELETE returned SQLSTATE 42000. Rewind returned SQLSTATE 45000 from the trigger. |
| Privileged DBA | Can edit rows | Still can. The isolated root account dropped the update trigger and then updated a row. |
| Missing anchor | Not applicable | Verification fails. It is not treated as valid history. |
| Anchor write crash | Not applicable | The committed event remains. Verification fails until `mediguide:audit-anchor --execute` extends the file forward. It does not move the anchor backward. |

## What did not become true

The table is not immutable. A privileged database administrator can still edit and delete rows, and can drop the triggers. An attacker who has the audit key and can replace the anchor file can produce a history the verifier accepts. That was observed with the isolated test key in AT-22. It was not a production key.

The interval between commit and anchor flush remains. AT-18 left six events and an anchor at sequence 5, and verification failed closed. AT-19 restored a valid anchor without deleting those events.

Scheduled verification is hourly. A completed attack is visible on the next run of `mediguide:audit-verify`. The test itself reported the failure in the same process, immediately after the attack.
