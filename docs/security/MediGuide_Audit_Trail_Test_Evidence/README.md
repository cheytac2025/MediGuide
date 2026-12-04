# Audit trail test evidence

These files are the observed output of the 4 December 2026 assessment. HMAC tags are masked to eight leading and four trailing hex characters. No signing key is stored here.

| ID | File | What it shows |
|---|---|---|
| EV-01 | terminal.log | Console transcript of AT-01 through AT-14, plus AT-09B and AT-13B |
| EV-02 | results.json | Per-scenario before/after rows, verifier output, and restoration |
| EV-03 | production-readonly-verify.txt | Read-only production `mediguide:audit-verify` |

The repeatable harness is `scripts/security/audit_immutability_attack.php`. It refuses to run unless the database name is `mediguide_audit_attack`.
