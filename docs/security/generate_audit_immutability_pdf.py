#!/usr/bin/env python3
"""Build the audit-immutability PDFs from the executed 4 December 2026 results.

No signing keys are embedded. Numbers match terminal.log and the production
read-only verification captured the same day.
"""

from __future__ import annotations

from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER, TA_JUSTIFY, TA_LEFT
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import cm, mm
from reportlab.platypus import (
    PageBreak,
    Paragraph,
    Preformatted,
    SimpleDocTemplate,
    Spacer,
    Table,
    TableStyle,
)

ROOT = Path(__file__).resolve().parent
REPORT = ROOT / "MediGuide_Audit_Trail_Immutability_and_Integrity_Test_Report.pdf"
EXPERT = ROOT / "MediGuide_Audit_Trail_Expert_Validation.pdf"
PAGE_W, PAGE_H = A4
NAVY = colors.HexColor("#0f3d5c")
RULE = colors.HexColor("#99aab5")


def styles():
    base = getSampleStyleSheet()
    base.add(ParagraphStyle(name="CoverTitle", parent=base["Title"], fontSize=20, leading=24, alignment=TA_CENTER, textColor=NAVY, spaceAfter=8))
    base.add(ParagraphStyle(name="CoverSub", parent=base["Normal"], fontSize=11, leading=14, alignment=TA_CENTER, spaceAfter=4))
    base.add(ParagraphStyle(name="H1", parent=base["Heading1"], fontSize=13, leading=16, spaceBefore=12, spaceAfter=6, textColor=NAVY))
    base.add(ParagraphStyle(name="H2", parent=base["Heading2"], fontSize=11, leading=14, spaceBefore=8, spaceAfter=4, textColor=colors.HexColor("#1a5276")))
    base.add(ParagraphStyle(name="Body", parent=base["Normal"], fontSize=9, leading=12, alignment=TA_JUSTIFY, spaceAfter=6))
    base.add(ParagraphStyle(name="Cell", parent=base["Normal"], fontSize=7, leading=9, alignment=TA_LEFT))
    base.add(ParagraphStyle(name="HeadCell", parent=base["Normal"], fontSize=7, leading=9, textColor=colors.white, alignment=TA_LEFT))
    base.add(ParagraphStyle(name="Mono", parent=base["Code"], fontName="Courier", fontSize=7, leading=9))
    return base


S = styles()


def esc(text: str) -> str:
    return (
        text.replace("&", "&amp;")
        .replace("<", "&lt;")
        .replace(">", "&gt;")
    )


def P(text: str, style: str = "Body"):
    return Paragraph(esc(text), S[style])


def cell(text: str, header: bool = False):
    return Paragraph(esc(text), S["HeadCell"] if header else S["Cell"])


def table(rows, widths):
    data = [[cell(c, header=(i == 0)) for c in row] for i, row in enumerate(rows)]
    t = Table(data, colWidths=widths, repeatRows=1)
    t.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, 0), NAVY),
                ("TEXTCOLOR", (0, 0), (-1, 0), colors.white),
                ("FONTNAME", (0, 0), (-1, 0), "Helvetica-Bold"),
                ("GRID", (0, 0), (-1, -1), 0.3, RULE),
                ("VALIGN", (0, 0), (-1, -1), "TOP"),
                ("LEFTPADDING", (0, 0), (-1, -1), 3),
                ("RIGHTPADDING", (0, 0), (-1, -1), 3),
                ("TOPPADDING", (0, 0), (-1, -1), 2),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 2),
                ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, colors.HexColor("#f4f7fa")]),
            ]
        )
    )
    return t


def footer(canvas, doc):
    canvas.saveState()
    canvas.setStrokeColor(NAVY)
    canvas.setLineWidth(0.6)
    canvas.line(1.6 * cm, 1.3 * cm, PAGE_W - 1.6 * cm, 1.3 * cm)
    canvas.setFont("Helvetica", 8)
    canvas.setFillColor(colors.HexColor("#333333"))
    canvas.drawString(1.6 * cm, 0.8 * cm, "MediGuide audit immutability assessment — 4 December 2026")
    canvas.drawRightString(PAGE_W - 1.6 * cm, 0.8 * cm, f"Page {doc.page}")
    canvas.restoreState()


def build_report():
    doc = SimpleDocTemplate(
        str(REPORT),
        pagesize=A4,
        leftMargin=1.6 * cm,
        rightMargin=1.6 * cm,
        topMargin=1.6 * cm,
        bottomMargin=1.8 * cm,
        title="MediGuide Audit Trail Immutability and Integrity Test Report",
        author="MediGuide security assessment",
    )
    story = []
    story.append(Spacer(1, 28 * mm))
    story.append(P("MEDIGUIDE", "CoverTitle"))
    story.append(P("Audit Trail Immutability and Integrity Verification Assessment", "CoverSub"))
    story.append(Spacer(1, 6 * mm))
    story.append(P("Capstone panel revision", "CoverSub"))
    story.append(P("4 December 2026", "CoverSub"))
    story.append(Spacer(1, 8 * mm))
    story.append(P("Production commit verified read-only: acfdebddbf33729b171469d89975be1f4d28d0b5", "CoverSub"))
    story.append(P("Isolated engine: MariaDB 10.4.32. Production engine: MySQL 8.0.46.", "CoverSub"))
    story.append(Spacer(1, 10 * mm))
    story.append(P("This report records tests that were executed. It does not assert that the audit trail is absolutely immutable. Subject-matter experts have not signed it.", "CoverSub"))
    story.append(PageBreak())

    story.append(P("1. Executive summary", "H1"))
    story.append(P("MediGuide’s audit trail is append-only in application code and tamper-evident under HMAC-SHA-256. It is not immutable at the database. A privileged database administrator can update or delete audit_events and audit_chain_state. Verification detects many of those changes. It does not detect every change."))
    story.append(P("Fourteen required scenarios, AT-01 through AT-14, ran on an isolated database named mediguide_audit_attack. The signing key was generated in the test process, was 32 bytes, and was not printed. The checkpoint file was outside the project. The fixture was restored after each attack."))
    story.append(table(
        [
            ["Result", "Count"],
            ["Required cases executed", "14"],
            ["Passed", "13"],
            ["Partial", "1 (AT-09)"],
            ["Failed", "0"],
            ["Not executed", "0"],
            ["Pass rate", "13/14 (92.86%)"],
        ],
        [9 * cm, 7 * cm],
    ))
    story.append(Spacer(1, 3 * mm))
    story.append(P("A pass means the observed behavior met the security requirement. For tamper-detection cases, a verification failure is a pass. AT-09 is partial because verification returned valid after the uncheckpointed tail was deleted and the chain head was rewound. That limitation is not a successful control."))
    story.append(P("Production was not modified. Read-only mediguide:audit-verify reported 169 events, 169 valid, 0 invalid, head 169, checkpoint verified at sequence 111, and 58 events after the checkpoint. The command warned that deletion confined to that tail may remain undetected."))
    story.append(P("The approved capstone manuscript was not found in the repository. Objective numbers were not invented."))

    story.append(P("2. Panelist comment", "H1"))
    story.append(P("“How will the audit trail actually remain immutable? Can a database administrator still edit or delete entries?”"))
    story.append(P("The trail does not remain immutable against a database administrator. The administrator can edit and delete rows. Application code refuses those writes. HMAC-SHA-256 verification detected the modifications, deletions, insertions, and checkpoint edits in AT-02 through AT-08, AT-10, AT-12, and AT-13. AT-09 showed the exception: deleting only the events after the checkpoint, and rewinding the chain head to that checkpoint, left a valid verification result."))

    story.append(P("3. Mentor’s required action", "H1"))
    story.append(P("The mentor required attack-scenario tests of immutability and integrity verification, evaluation against the approved STRIDE threat model, results a subject-matter expert can review, and alignment with the approved project objectives."))
    story.append(P("The tests and the STRIDE mapping were completed. Expert name, assessment, signature, and date are blank. Approved objective sentences could not be quoted because the manuscript is not in the repository."))

    story.append(P("4. Assessment objectives", "H1"))
    story.append(P("Inspect the audit implementation in the codebase. Execute AT-01 through AT-14 on an isolated database and keep the verifier output. Map applicable results to the approved STRIDE identifiers. Answer the panelist from those results. Leave a blank expert-validation sheet."))

    story.append(P("5. Scope and rules of engagement", "H1"))
    story.append(P("In scope: audit_events, audit_chain_state, the HMAC chain, the checkpoint file, mediguide:audit-verify, and application write guards; synthetic rows in mediguide_audit_attack; read-only production verification."))
    story.append(P("Not done: any change to mediguide_demo or the production audit tables; a production checkpoint refresh; printing production signing keys; intrusive tests of clinical APIs; a new public tampering endpoint."))
    story.append(P("The attack harness used MariaDB 10.4.32 because a separate datadir was required. The local XAMPP privilege tables were already corrupt and were not repaired. Production is MySQL 8.0.46. The verifier is PHP HMAC code. The SQL operations are ordinary UPDATE, DELETE, and INSERT. This was not a MySQL 8 execution of the attacks."))

    story.append(P("6. Audit trail architecture", "H1"))
    story.append(P("Events are created by AuditTrailService. The service locks audit_chain_state id 1, assigns the next sequence, and inserts one row. Sequence 1 links to the HMAC of mediguide.audit.genesis.v1 and the key version. Later events link to the previous tag. The event domain is mediguide.audit.event.v1. The algorithm is HMAC-SHA-256, compared with hash_equals."))
    story.append(P("The HMAC covers chain version, key version, sequence, previous tag, actor user id, actor role, action, target type, target id, occurred_at, outcome, correlation id, and an allowlisted context. The key is MEDIGUIDE_AUDIT_KEY, 32 bytes, distinct from APP_KEY and MEDIGUIDE_INTEGRITY_KEY. The surrogate id column and audit_chain_state.updated_at are not in the event HMAC. Context outside the allowlist is dropped before the row is stored."))
    story.append(P("AuditEvent and AuditEventBuilder throw on save, update, delete, and insert. DB::table() and a database administrator are outside that guard. No HTTP route updates audit history."))
    story.append(P("A checkpoint uses mediguide.audit.checkpoint.v1 and is stored outside the web root. Verification reads the latest line only. The head may be newer than checkpoint sequence N and may not be older. Events after N are uncovered. config/audit.php states that MySQL cannot make the table immutable and that a tail deletion may remain undetected when the remaining head is still N."))
    story.append(table(
        [
            ["Term", "What this implementation does"],
            ["Append-only behavior", "The model and query builder refuse update and delete."],
            ["Tamper prevention", "Stops application writes. Does not stop a database administrator."],
            ["Tamper detection", "Recomputed HMAC, linkage, chain-head state, and checkpoint signature."],
            ["Cryptographic integrity", "HMAC-SHA-256 over the canonical event, genesis, and checkpoint."],
            ["Checkpoint protection", "An off-database signed record of sequence N. Later events are not covered."],
            ["Absolute immutability", "Not provided."],
        ],
        [4.5 * cm, 12 * cm],
    ))

    story.append(P("7. Threat model", "H1"))
    story.append(P("Identifiers come from MediGuide_STRIDE_Penetration_Test_Report.md and are not replaced. This assessment exercised R-01, R-02, and the structural denial relevant to E-03. It did not retest T-01, T-02, E-01, E-02, or the spoofing, information-disclosure, and denial-of-service rows. The whole STRIDE model was not validated."))
    story.append(table(
        [
            ["ID", "Category", "Approved threat", "Use in this assessment"],
            ["R-01", "Repudiation", "Deny auth or admin actions", "AT-03 and AT-12"],
            ["R-02", "Repudiation", "Delete or alter audit history", "AT-01 through AT-10, AT-13, AT-14"],
            ["E-03", "Elevation", "Unauthorized admin create", "AT-11, no audit write route"],
            ["T-01", "Tampering", "Clinical record alteration", "Not retested"],
            ["FIND-007", "Repudiation", "Checkpoint coverage lag", "Confirmed in form by AT-09 and by production lag of 58"],
        ],
        [2.2 * cm, 2.6 * cm, 5.5 * cm, 6.2 * cm],
    ))

    story.append(P("8. Testing methodology", "H1"))
    story.append(P("The harness is scripts/security/audit_immutability_attack.php. It aborts unless the connected database is mediguide_audit_attack. It created the two audit tables, recorded five synthetic events through AuditTrailService, checkpointed sequence 3, and restored that snapshot before and after every attack. Actors were synthetic user 101 (patient) and 102 (hospital-staff). Appointment id 501 is not a production row. Each attack called AuditVerificationService::verify()."))

    story.append(P("9. Detailed test cases and results", "H1"))
    story.append(P("Evidence EV-01 is the console transcript. EV-02 is results.json with masked tags. EV-03 is the production read-only command. Every required case restored to a valid chain."))
    story.append(table(
        [
            ["ID", "Attack", "Observed verifier result", "Status"],
            ["AT-01", "No modification", "passed, 5/5, checkpoint verified", "Pass"],
            ["AT-02", "SQL change of action", "mismatch at sequence 2, 1/5", "Pass"],
            ["AT-03", "SQL change of actor", "mismatch at sequence 3, 2/5", "Pass"],
            ["AT-04", "SQL change of timestamp", "mismatch at sequence 2, 1/5", "Pass"],
            ["AT-05", "Delete sequence 3", "gap at sequence 3, 2/4", "Pass"],
            ["AT-06", "Insert sequence 6 outside the service", "mismatch at sequence 6, 5/6", "Pass"],
            ["AT-07", "Change stored tag", "mismatch at sequence 4, 3/5", "Pass"],
            ["AT-08", "Delete sequence 2, covered by checkpoint 3", "gap at sequence 2, 1/4", "Pass"],
            ["AT-09", "Delete sequences 4–5 and rewind head to 3", "passed, 3/3, checkpoint verified", "Partial"],
            ["AT-10", "Change one checkpoint tag character", "checkpoint failed; signature invalid; rows 5/5", "Pass"],
            ["AT-11", "Eloquent writes and POST to audit paths", "exceptions; HTTP 404; no audit route; chain still valid", "Pass"],
            ["AT-12", "Rewrite historical actor", "mismatch at sequence 1, 0/5", "Pass"],
            ["AT-13", "Relink with a different 32-byte key", "mismatch at sequence 2, 1/5", "Pass"],
            ["AT-14", "Restore the original fixture", "passed, 5/5", "Pass"],
        ],
        [1.6 * cm, 5.4 * cm, 6.6 * cm, 1.9 * cm],
    ))
    story.append(Spacer(1, 3 * mm))
    story.append(P("AT-09B, not in the 14-case rate: the same tail deletion without rewinding chain state failed verification with category state at sequence 5. A deletion that leaves the head pointing at a missing row is detected."))
    story.append(P("AT-13B, not in the 14-case rate: the same rewrite signed with the in-process test key, and a consistent checkpoint, was accepted. A holder of the audit key who can also replace the checkpoint can produce a history the verifier accepts. The test key was not a production key."))
    story.append(P("AT-11 limitation: the HTTP requests were unauthenticated. Separate sessions for patient, staff, doctor, and IT administrator were not opened, because no audit mutation route exists. The denial is structural."))
    story.append(P("AT-12 does not prove who physically operated the account. It shows that a later change to the recorded account breaks the HMAC."))
    story.append(P("Required executed 14. Passed 13. Partial 1. Failed 0. Not executed 0. Pass rate 13/14 (92.86%)."))

    story.append(P("10. Terminal evidence", "H1"))
    story.append(P("EV-01. Tags are not printed in this transcript. KEY_CONFIGURED records length only."))
    transcript = (ROOT / "MediGuide_Audit_Trail_Test_Evidence" / "terminal.log").read_text(encoding="utf-8")
    story.append(Preformatted(transcript, S["Mono"]))
    story.append(Spacer(1, 2 * mm))
    story.append(P("EV-03 production read-only. No audit row was written and the checkpoint was not refreshed."))
    production = (ROOT / "MediGuide_Audit_Trail_Test_Evidence" / "production-readonly-verify.txt").read_text(encoding="utf-8")
    story.append(Preformatted(production, S["Mono"]))

    story.append(P("11. STRIDE traceability", "H1"))
    story.append(table(
        [
            ["Threat", "Tests", "Observed", "Residual risk"],
            ["R-02 delete or alter history", "AT-01–AT-08, AT-10, AT-13, AT-14", "Detection or restoration passed", "DBA can still edit rows. Detection is not prevention."],
            ["R-02 tail after checkpoint", "AT-09", "Not detected after a consistent rewind", "FIND-007 class. Production has 58 uncovered events."],
            ["R-01 deny an action", "AT-03, AT-12", "Actor change detected", "Does not prove who used the account."],
            ["E-03 unauthorized admin path", "AT-11", "No route; model throws", "Not a logged-in role-session test. Database accounts are outside it."],
        ],
        [3.6 * cm, 4.2 * cm, 4.0 * cm, 4.7 * cm],
    ))
    story.append(Spacer(1, 3 * mm))
    story.append(P("T-01 remains the clinical-record integrity control and was not retested by these SQL attacks. Prior PT-011 and PT-012 stays as recorded in the approved penetration-test report. This run repeats that detection on a fresh MariaDB chain and does not extend a pass to the uncheckpointed tail."))

    story.append(P("12. Project objective alignment", "H1"))
    story.append(P("No approved capstone manuscript and no General Objective or Specific Objectives section were found. docs/clinical-evaluation/A-clinical-evaluation-guide.md lists seven AI quality objectives. Those are front-desk evaluation criteria, not the approved project objectives, and they are not used as a substitute."))
    story.append(table(
        [
            ["Approved objective", "Result"],
            ["Not located. No objective number or sentence is invented.", "Source missing. Traceability to manuscript wording is incomplete."],
        ],
        [8 * cm, 8.5 * cm],
    ))

    story.append(P("13. Database administrator threat assessment", "H1"))
    story.append(table(
        [
            ["Actor", "Can change audit rows?", "Can defeat verification?"],
            ["Patient account", "No audit interface. AT-11 returned 404.", "Not from the application."],
            ["Hospital staff account", "No audit write route.", "Not from the application."],
            ["Doctor account", "No audit write route.", "Not from the application."],
            ["IT Administrator application account", "An application role, not a MySQL account. No audit write route.", "Not by using the application UI."],
            ["Application database account", "SHOW GRANTS was not completed. Privileges were not measured.", "Protected-field changes are detected unless the key and checkpoint are also compromised."],
            ["Privileged database administrator", "Yes. The isolated SQL updates and deletes were accepted.", "Most tested changes were detected. AT-09 was not."],
            ["Server administrator with the audit key", "Yes, and can replace the checkpoint.", "AT-13B: a key holder produced a chain the verifier accepted."],
        ],
        [4.2 * cm, 6.0 * cm, 6.3 * cm],
    ))
    story.append(Spacer(1, 3 * mm))
    story.append(P("An IT Administrator application account is not a MySQL administrator. A privileged database administrator can directly edit or delete entries. Verification detects protected-field changes, gaps, forged tags, a checkpoint signature mismatch, and a head that still points at a deleted row. It does not detect a tail deletion that leaves a valid chain whose head equals the checkpoint sequence."))

    story.append(P("14. Residual risks", "H1"))
    story.append(P("The trail is tamper-evident, not immutable. Events after the checkpoint can be removed with a matching rewind of audit_chain_state. Production has 58 such events, and this assessment did not refresh that checkpoint. Compromise of the audit key plus the checkpoint file defeats detection. The surrogate id is not in the HMAC. Attribution does not prove physical identity. The attack engine was MariaDB 10.4.32. Application database grants were not printed. The manuscript is missing. No expert has signed."))

    story.append(P("15. Conclusion", "H1"))
    story.append(P("The audit trail will not remain immutable against a database administrator. The administrator can edit and delete rows. The application refuses those writes, and the executed verifier caught the tampering in 13 of the 14 required cases. The case it did not catch is the one the design already documents: deletion confined to the uncheckpointed tail when the chain head is rewound to the checkpoint. Production verification is currently valid, with that tail 58 events long."))

    story.append(P("16. Recommendations", "H1"))
    story.append(P("Describe the control to the panel as tamper detection, not absolute immutability. Under a separate approval, refresh the production checkpoint after an encrypted backup so sequence 169 is covered. Keep the checkpoint and the audit key where the database administrator does not have both. Confirm the application database grants; they were not collected here. Treat loss of the audit key as a loss of audit integrity. File the approved manuscript so objective sentences can be traced. Ask a qualified reviewer to complete the blank validation sheet."))

    story.append(P("17. Subject-matter expert validation", "H1"))
    story.append(P("No expert review is claimed. The separate validation PDF leaves assessment, comments, name, signature, and date blank."))

    story.append(P("18. Appendix — repeatable procedure", "H1"))
    story.append(P("Start an isolated MariaDB or MySQL instance that is not the application database. From the project root run php scripts/security/audit_immutability_attack.php. Read the evidence directory. Production checks, when authorized, are limited to php artisan mediguide:audit-verify."))
    story.append(P("On 4 December 2026, AuditTrailTest and AuditCheckpointTest passed: 29 tests, 29 passed, 333 assertions, using PHPUnit’s sqlite memory database. The full PHPUnit suite on the same date finished with 1216 tests, 1216 passed, and 8466 assertions. Those sqlite tests do not replace the MariaDB attack log."))

    doc.build(story, onFirstPage=footer, onLaterPages=footer)


def build_expert():
    doc = SimpleDocTemplate(
        str(EXPERT),
        pagesize=A4,
        leftMargin=1.4 * cm,
        rightMargin=1.4 * cm,
        topMargin=1.5 * cm,
        bottomMargin=1.7 * cm,
        title="MediGuide Audit Trail Expert Validation Sheet",
        author="MediGuide security assessment",
    )
    story = []
    story.append(P("MediGuide audit trail — subject-matter expert validation sheet", "CoverTitle"))
    story.append(P("4 December 2026. This sheet does not record a completed review.", "CoverSub"))
    story.append(Spacer(1, 3 * mm))
    story.append(P("The assessment, comments, recommendations, name, signature, and date are blank for a qualified reviewer. Nothing in this document asserts that an expert has agreed with the results."))
    rows = [["Test", "Scenario and control", "Expected", "Observed", "Evidence", "Expert assessment"]]
    cases = [
        ("AT-01", "Valid chain. HMAC and checkpoint.", "Valid", "5/5 verified", "EV-01"),
        ("AT-02", "Action edited in SQL. Event HMAC.", "Detected", "mismatch at 2", "EV-02"),
        ("AT-03", "Actor edited in SQL. Event HMAC.", "Detected", "mismatch at 3", "EV-02"),
        ("AT-04", "Timestamp edited. Event HMAC.", "Detected", "mismatch at 2", "EV-02"),
        ("AT-05", "Middle row deleted. Chain link.", "Gap", "gap at 3", "EV-02"),
        ("AT-06", "Forged insert. Event HMAC.", "Detected", "mismatch at 6", "EV-02"),
        ("AT-07", "Stored tag edited. Event HMAC.", "Detected", "mismatch at 4", "EV-02"),
        ("AT-08", "Covered row deleted.", "Detected", "gap at 2", "EV-02"),
        ("AT-09", "Tail deleted and head rewound.", "Record the result", "Not detected; 3/3 valid", "EV-02"),
        ("AT-10", "Checkpoint tag edited.", "Signature fails", "signature invalid", "EV-02"),
        ("AT-11", "Application write. Model and routes.", "Denied", "exceptions; HTTP 404", "EV-02"),
        ("AT-12", "Attribution rewritten.", "Detected", "mismatch at 1", "EV-02"),
        ("AT-13", "Rebuild without the key.", "Rejected", "mismatch at 2", "EV-02"),
        ("AT-14", "Fixture restored.", "Valid", "5/5", "EV-02"),
    ]
    for case in cases:
        rows.append([*case, ""])
    story.append(table(rows, [1.5 * cm, 5.2 * cm, 2.4 * cm, 3.4 * cm, 1.6 * cm, 3.4 * cm]))
    story.append(Spacer(1, 6 * mm))
    story.append(P("Expert comments", "H2"))
    story.append(P(" "))
    story.append(P("______________________________________________________________________________"))
    story.append(P("______________________________________________________________________________"))
    story.append(P("Recommendations", "H2"))
    story.append(P("______________________________________________________________________________"))
    story.append(P("______________________________________________________________________________"))
    story.append(Spacer(1, 8 * mm))
    story.append(P("Name: ________________________________"))
    story.append(P("Signature: ________________________________"))
    story.append(P("Date of validation: ________________________________"))
    story.append(Spacer(1, 4 * mm))
    story.append(P("The reviewer’s own statement of whether these tests were sufficient belongs in the comments above. This sheet does not pre-fill that statement."))
    doc.build(story, onFirstPage=footer, onLaterPages=footer)


if __name__ == "__main__":
    build_report()
    build_expert()
    print(REPORT)
    print(EXPERT)
