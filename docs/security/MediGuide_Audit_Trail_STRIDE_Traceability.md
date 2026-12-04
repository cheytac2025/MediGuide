# MediGuide audit trail — STRIDE traceability

Assessment date: 4 December 2026.

Source of threat identifiers: `docs/security/MediGuide_STRIDE_Penetration_Test_Report.md`, STRIDE Threat Matrix, version history through 1.4 (21 November 2026). This assessment does not replace that model.

Only audit-trail attack cases were executed. Spoofing (S-01 to S-04), information disclosure (I-01 to I-03), denial of service (D-01, D-02), clinical-record tampering (T-01), mass assignment (T-02), and elevation cases E-01 and E-02 were not retested here. Their earlier statuses remain those in the approved report.

## Applicable threats

| Threat ID | Category | Approved description | Control exercised | Test cases | Expected | Observed | Evidence | Residual risk |
|---|---|---|---|---|---|---|---|---|
| R-02 | Repudiation | Delete or alter audit history | HMAC-SHA-256 hash chain, append-only application writes, off-database checkpoint | AT-01, AT-02, AT-04, AT-05, AT-06, AT-07, AT-08, AT-10, AT-13, AT-14 | Baseline valid; content, hash, gap, insert, covered deletion, checkpoint tamper, and keyless rebuild detected; fixture restores | Detection passed for those cases. AT-14 restored 5/5. | EV-01, EV-02 | A privileged database administrator can still edit or delete rows. Detection is not prevention. |
| R-02 | Repudiation | Delete or alter audit history | Checkpoint coverage of sequence N | AT-09 | Record the observed result. Do not score an undetected tail deletion as a successful control. | Verification passed after sequences 4 and 5 were deleted and `audit_chain_state` was rewound to sequence 3. | EV-01, EV-02 | Same class as FIND-007. Production currently has 58 events after checkpoint 111 (EV-03). |
| R-01 | Repudiation | Deny an authenticated or administrative action | Actor, role, and action are inside the event HMAC | AT-03, AT-12 | Attribution change detected | `mismatch` at sequence 3 (AT-03) and sequence 1 (AT-12) | EV-01, EV-02 | The chain shows which account the application recorded. It does not prove who physically operated that account. |
| E-03 | Elevation of Privilege | Unauthorized creation of an administrative capability | No audit mutation route; Eloquent and the audit query builder refuse update, delete, and insert | AT-11 | Application modification denied | Model writes threw. Four POST paths returned HTTP 404. Route list contained no audit route. Chain stayed valid. | EV-01, EV-02 | This was not an authenticated patient, staff, doctor, or IT-administrator session test. Denial is structural: there is no audit write interface. A database account is outside that control. |

## Threats reviewed and not claimed as revalidated

| Threat ID | Category | Why it is not closed by this assessment |
|---|---|---|
| T-01 | Tampering | Approved asset is clinical APIs and appointment or record alteration, controlled by the separate record-integrity HMAC. These tests did not modify clinical rows. |
| T-02 | Tampering | Mass assignment was not exercised. There is no audit request body to tamper with. |
| E-01 | Elevation of Privilege | Patient-to-administrator route tests were not repeated. |
| E-02 | Elevation of Privilege | Staff department scope was not repeated. |
| S-01 to S-04, I-01 to I-03, D-01, D-02 | Other STRIDE | Outside the audit-trail attack scope. |

## Prior penetration-test cases

PT-011 and PT-012 in the approved report already recorded audit-chain and checkpoint detection as PASS. This assessment repeats that behavior against direct SQL on MariaDB 10.4.32 with a fresh chain. It does not extend a pass to the uncheckpointed-tail case.

## Count

Required cases AT-01 through AT-14: 14 executed, 13 passed, 1 partial (AT-09), 0 failed, 0 not executed. Pass rate 13/14 (92.86%). AT-09B and AT-13B are observations, not additional required cases, and are not in that rate.
