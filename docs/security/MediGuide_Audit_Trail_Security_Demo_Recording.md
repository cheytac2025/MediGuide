# Audit trail demonstration — how to record

The isolated demonstration script is `scripts/security/audit_trail_defense_demo.php`.

It refuses any database other than `mediguide_audit_attack`. It does not read production keys and it does not change production rows.

## Before recording

1. Start the isolated MariaDB on 127.0.0.1 port 3307. Do not start it against the XAMPP data directory.
2. Open one terminal whose window contains only this demonstration.
3. Start a window capture of that terminal, not the whole desktop.
4. From the project root, run:

```
php scripts/security/audit_trail_defense_demo.php
```

5. Stop the capture when the script prints `DEMO_COMPLETE`.
6. Save the file as `docs/security/MediGuide_Audit_Trail_Security_Demo.mp4`.

The script shows a valid chain, one new audited action, a passing verification, a direct SQL change, the failed verification, the original AT-09 deletion and rewind, the anchor failure, the restoration, and a final passing verification.

`docs/security/MediGuide_Audit_Trail_Security_Demo.mp4` is a playback of the actual isolated transcript from 4 December 2026. It is not a desktop capture. The steps above are the way to record the terminal window itself. The transcript is `docs/security/MediGuide_Audit_Trail_Post_Hardening_Evidence/demo-transcript.txt`.
