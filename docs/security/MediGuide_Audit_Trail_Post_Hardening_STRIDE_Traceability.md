# Post-hardening STRIDE traceability

Date: 4 December 2026.

Threat identifiers are from `docs/security/MediGuide_STRIDE_Penetration_Test_Report.md`. This file does not replace that model and does not replace `MediGuide_Audit_Trail_STRIDE_Traceability.md`, which records the baseline.

The approved capstone manuscript was not in the repository. No project-objective sentence is invented. `docs/clinical-evaluation/A-clinical-evaluation-guide.md` is a different document and is not used as a substitute.

Only audit-trail cases were executed. S-01 through S-04, T-01, T-02, I-01 through I-03, D-01, D-02, E-01, and E-02 were not retested.

| Objective | Threat | Category | Threat description | Mechanism | Test | Expected | Actual | Evidence | Residual risk |
|---|---|---|---|---|---|---|---|---|---|
| Source not located | R-02 | Repudiation | Delete or alter audit history | HMAC-SHA-256 chain | AT-02, AT-04, AT-05, AT-06, AT-07, AT-08, AT-10, AT-13, AT-14 | Detection or a valid restore | Detection or 5/5 restore | EV-P01 | A DBA can still change rows. |
| Source not located | R-02 | Repudiation | Delete or alter audit history | Independent anchor file, equal to the chain head | AT-09, AT-17, AT-21 | The original tail-rewind attack is reported, not accepted | AT-09 failed closed with the anchor ahead of the chain. Checkpoint at sequence 3 was still verified. | EV-P01 | Crash window before the file flush. Key plus anchor file compromise (AT-22). |
| Source not located | R-01 | Repudiation | Deny an authenticated action | Actor fields inside the event HMAC | AT-03, AT-12 | Attribution change detected | mismatch at 3 and at 1 | EV-P01 | The record does not prove who was at the keyboard. |
| Source not located | E-03 | Elevation of Privilege | Unauthorized administrative change | No audit route; model guards; isolated grants and triggers | AT-11, AT-15, AT-16 | Application and restricted SQL writes denied | Model exceptions, HTTP 404, SQLSTATE 42000 and 45000 | EV-P01 | Root dropped the trigger and updated a row. An IT application account is not a MySQL administrator. |

T-01 remains clinical-record integrity and was not part of these SQL attacks. The whole STRIDE model was not validated.

## Retest count

AT-01 through AT-14: 14 executed, 14 passed, 0 partial, 0 failed. Pass rate 14/14 (100%).

Additional cases AT-15 through AT-23: 9 executed, 8 passed as controls, 1 limitation (AT-22), 0 failed. AT-22 is not a successful control.
