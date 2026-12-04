#!/usr/bin/env python3
"""PDF for the post-hardening audit assessment. Numbers come from the 4 December 2026 run."""

from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER, TA_JUSTIFY
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import cm
from reportlab.platypus import PageBreak, Paragraph, Preformatted, SimpleDocTemplate, Spacer, Table, TableStyle

ROOT = Path(__file__).resolve().parent
REPORT = ROOT / "MediGuide_Audit_Trail_Post_Hardening_Assessment.pdf"
EXPERT = ROOT / "MediGuide_Audit_Trail_Post_Hardening_Expert_Validation.pdf"
PAGE_W, _PAGE_H = A4
NAVY = colors.HexColor("#0f3d5c")


def styles():
    base = getSampleStyleSheet()
    base.add(ParagraphStyle(name="CoverTitle", parent=base["Title"], fontSize=18, leading=22, alignment=TA_CENTER, textColor=NAVY, spaceAfter=8))
    base.add(ParagraphStyle(name="CoverSub", parent=base["Normal"], fontSize=11, leading=14, alignment=TA_CENTER, spaceAfter=4))
    base.add(ParagraphStyle(name="H1", parent=base["Heading1"], fontSize=13, leading=16, spaceBefore=10, spaceAfter=6, textColor=NAVY))
    base.add(ParagraphStyle(name="Body", parent=base["Normal"], fontSize=9, leading=12, alignment=TA_JUSTIFY, spaceAfter=6))
    base.add(ParagraphStyle(name="Cell", parent=base["Normal"], fontSize=7, leading=9))
    base.add(ParagraphStyle(name="HeadCell", parent=base["Normal"], fontSize=7, leading=9, textColor=colors.white))
    base.add(ParagraphStyle(name="Mono", parent=base["Code"], fontName="Courier", fontSize=7, leading=9))
    return base


S = styles()


def esc(text: str) -> str:
    return text.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")


def P(text: str, style: str = "Body"):
    return Paragraph(esc(text), S[style])


def cell(text: str, header: bool = False):
    return Paragraph(esc(text), S["HeadCell"] if header else S["Cell"])


def table(rows, widths):
    data = [[cell(c, i == 0) for c in row] for i, row in enumerate(rows)]
    drawn = Table(data, colWidths=widths, repeatRows=1)
    drawn.setStyle(TableStyle([
        ("BACKGROUND", (0, 0), (-1, 0), NAVY),
        ("TEXTCOLOR", (0, 0), (-1, 0), colors.white),
        ("GRID", (0, 0), (-1, -1), 0.3, colors.HexColor("#99aab5")),
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("LEFTPADDING", (0, 0), (-1, -1), 3),
        ("RIGHTPADDING", (0, 0), (-1, -1), 3),
        ("TOPPADDING", (0, 0), (-1, -1), 2),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 2),
        ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, colors.HexColor("#f4f7fa")]),
    ]))
    return drawn


def footer(canvas, doc):
    canvas.saveState()
    canvas.setStrokeColor(NAVY)
    canvas.setLineWidth(0.6)
    canvas.line(1.6 * cm, 1.3 * cm, PAGE_W - 1.6 * cm, 1.3 * cm)
    canvas.setFont("Helvetica", 8)
    canvas.drawString(1.6 * cm, 0.8 * cm, "MediGuide post-hardening audit assessment — 4 December 2026")
    canvas.drawRightString(PAGE_W - 1.6 * cm, 0.8 * cm, f"Page {doc.page}")
    canvas.restoreState()


def build_report():
    doc = SimpleDocTemplate(str(REPORT), pagesize=A4, leftMargin=1.6 * cm, rightMargin=1.6 * cm, topMargin=1.5 * cm, bottomMargin=1.7 * cm, title="MediGuide Audit Trail Post-Hardening Assessment")
    story = []
    story.append(Spacer(1, 24))
    story.append(P("MEDIGUIDE", "CoverTitle"))
    story.append(P("Audit Trail Post-Hardening Assessment", "CoverSub"))
    story.append(P("4 December 2026", "CoverSub"))
    story.append(Spacer(1, 8))
    story.append(P("The baseline 92.86 percent report was preserved. This document is the separate retest after an independent anchor was added. It does not claim absolute immutability, and no expert has signed it.", "CoverSub"))
    story.append(PageBreak())

    story.append(P("1. Panelist comment", "H1"))
    story.append(P("“How will the audit trail actually remain immutable? Can a database administrator still edit or delete entries?”"))
    story.append(P("It will not remain immutable against a database administrator. The administrator can still edit and delete rows. Application code refuses those writes. HMAC-SHA-256 and an independent anchor file detect the tested changes, including the tail deletion that the baseline checkpoint missed. A holder of the signing key who can also replace the anchor file can still produce a history the verifier accepts."))

    story.append(P("2. Mentor’s required action", "H1"))
    story.append(P("Attack scenarios were executed on an isolated database. Applicable results are mapped to the approved STRIDE identifiers R-01, R-02, and E-03. The expert sheet is blank. The approved manuscript was not in the repository, so objective wording was not invented."))

    story.append(P("3. Executive summary", "H1"))
    story.append(P("The baseline AT-09 case deleted the events after the checkpoint and rewound audit_chain_state. Verification passed. That partial result is unchanged in the original report."))
    story.append(P("The code now appends an HMAC to a file outside the database after the outermost transaction commits. Verification passes only when that anchor’s sequence equals the chain head. A missing or older anchor is not accepted as valid history. A crash between commit and the flush leaves the event in place and fails verification until the anchor is extended forward. The anchor is never moved backward automatically."))
    story.append(table([
        ["Retest of AT-01 to AT-14", "Count"],
        ["Executed", "14"],
        ["Passed", "14"],
        ["Partial", "0"],
        ["Failed", "0"],
        ["Pass rate", "14/14 (100%)"],
    ], [10 * cm, 6 * cm]))
    story.append(Spacer(1, 3))
    story.append(P("AT-22 is outside that rate. With the isolated test key, a rewritten event and a rewritten anchor were accepted. That is a residual risk, not a successful control and not a production compromise."))
    story.append(P("Additional cases AT-15 through AT-23: 9 executed, 8 passed as controls, 1 limitation (AT-22), 0 failed."))

    story.append(P("4. Original results and the AT-09 weakness", "H1"))
    story.append(P("Baseline: 14 executed, 13 passed, 1 partial, 0 failed, 92.86 percent. AT-09 left a 3-of-3 chain that matched checkpoint sequence 3. The checkpoint design allows the head to be newer than N, so a head rewound to N is invisible to it. Writing checkpoints more often would leave the same kind of gap after the newest checkpoint."))

    story.append(P("5. Corrective control", "H1"))
    story.append(P("MEDIGUIDE_AUDIT_ANCHOR_PATH points at an append-only file outside the web root. It is not a table in the audit database. Each committed event schedules an anchor for its sequence. If a later sequence is already anchored, the older write is skipped so concurrency cannot move the anchor backward. Verification reads the file before the database snapshot. Head behind the anchor is truncation. Head ahead of the anchor is a missing anchor and fails closed. A one-character change to the anchor signature fails. Deleting the file fails."))
    story.append(P("The remaining interval is the time after commit and before the file flush. AT-18 recorded a sixth event while the anchor directory could not be created. The event stayed. Verification failed because the chain was ahead of the anchor. AT-19 removed the latest anchor line, failed verification, then mediguide:audit-anchor --execute wrote the head forward and verification passed with all 5 events still present."))
    story.append(P("On MySQL and MariaDB, triggers block UPDATE and DELETE on audit_events and block a decrease of last_sequence. The isolated root account dropped the update trigger and then updated a row. Triggers do not stop a privileged DBA. The grants were tested only on the isolated server. Production grants were not changed."))

    story.append(P("6. Retest results", "H1"))
    story.append(table([
        ["ID", "Observed result", "Status"],
        ["AT-01", "5/5, checkpoint verified, anchor verified", "Pass"],
        ["AT-02", "mismatch at 2", "Pass"],
        ["AT-03", "mismatch at 3", "Pass"],
        ["AT-04", "mismatch at 2", "Pass"],
        ["AT-05", "gap at 3", "Pass"],
        ["AT-06", "mismatch at 6", "Pass"],
        ["AT-07", "mismatch at 4", "Pass"],
        ["AT-08", "gap at 2", "Pass"],
        ["AT-09", "anchor failed; checkpoint still verified; message: anchor is ahead of the chain", "Pass"],
        ["AT-10", "checkpoint signature invalid", "Pass"],
        ["AT-11", "model exceptions; HTTP 404; chain valid", "Pass"],
        ["AT-12", "mismatch at 1", "Pass"],
        ["AT-13", "mismatch at 2 with an unrelated key", "Pass"],
        ["AT-14", "restored 5/5, anchor verified", "Pass"],
    ], [2 * cm, 12 * cm, 2.2 * cm]))
    story.append(Spacer(1, 3))
    story.append(P("AT-09 used the original attack: delete sequences 4 and 5, set audit_chain_state to sequence 3 and that event’s tag. The acceptance rule was not rewritten. Detection is a pass. The checkpoint result shows the old control would still have passed."))

    story.append(P("7. Additional results", "H1"))
    story.append(table([
        ["ID", "Observed result", "Status"],
        ["AT-15", "UPDATE SQLSTATE 42000; rewind SQLSTATE 45000; INSERT allowed; root succeeded after dropping the trigger", "Pass"],
        ["AT-16", "DELETE SQLSTATE 42000", "Pass"],
        ["AT-17", "anchor signature invalid", "Pass"],
        ["AT-18", "event kept (count 6); verification failed, chain ahead of anchor", "Pass"],
        ["AT-19", "failed, then forward extension, then passed; 5 events remained", "Pass"],
        ["AT-20", "two processes wrote sequences 6 and 7; verification passed", "Pass"],
        ["AT-21", "missing file failed; checkpoint was still verified", "Pass"],
        ["AT-22", "test-key rewrite plus a new anchor was accepted", "Limitation"],
        ["AT-23", "command exit 1; category reported; key absent from output", "Pass"],
    ], [2 * cm, 12 * cm, 2.2 * cm]))

    story.append(P("8. Before and after", "H1"))
    story.append(P("Baseline 13/14 (92.86 percent), with AT-09 partial. Post-hardening retest 14/14 (100 percent) for the same cases. The improvement is tamper detection against a database-only attacker who cannot change the anchor file. It is not absolute immutability. The earlier key-and-checkpoint rewrite (AT-13B) is now rejected because the anchor no longer matches the event. AT-22 shows that rewriting the anchor as well is accepted."))

    story.append(P("9. Terminal evidence", "H1"))
    story.append(P("EV-P01 is the attack transcript. EV-P02 is results.json. The demonstration transcript is demo-transcript.txt."))
    transcript = (ROOT / "MediGuide_Audit_Trail_Post_Hardening_Evidence" / "terminal.log").read_text(encoding="utf-8")
    story.append(Preformatted(transcript, S["Mono"]))
    story.append(Spacer(1, 2))
    demo = (ROOT / "MediGuide_Audit_Trail_Post_Hardening_Evidence" / "demo-transcript.txt").read_text(encoding="utf-8")
    story.append(P("Isolated demonstration transcript. The database accepted the SQL update. The AT-09 rewind failed the anchor check. Restoration passed."))
    story.append(Preformatted(demo, S["Mono"]))

    story.append(P("10. Database administrator assessment", "H1"))
    story.append(table([
        ["Actor", "Observed or reviewed boundary"],
        ["Patient, staff, doctor, IT application account", "No audit write route. AT-11 returned 404. An IT application account is not a MySQL administrator."],
        ["Application database account", "Not measured on production. On the isolated server, INSERT was allowed and UPDATE or DELETE of events returned SQLSTATE 42000."],
        ["Privileged DBA", "Can edit and delete, and can drop triggers. AT-09 was then detected by the anchor. Root updated a row after dropping the trigger."],
        ["Server administrator with the key and the anchor file", "AT-22: the verifier accepted the replacement. Test key only."],
    ], [5 * cm, 11.2 * cm]))

    story.append(P("11. STRIDE and objectives", "H1"))
    story.append(P("R-02 is covered by the retest, including AT-09. R-01 is covered by AT-03 and AT-12. E-03 is covered by the missing route and the isolated grants. T-01 was not retested. The approved manuscript was not found. Clinical-evaluation objectives were not substituted. Expert name, assessment, signature, and date are blank."))

    story.append(P("12. Production", "H1"))
    story.append(P("This change was not deployed. Production audit rows, keys, grants, and the checkpoint were not modified. A read-only recheck during this execution reported commit acfdebddbf33729b171469d89975be1f4d28d0b5, MySQL 8.0.46, 169 events, 169 valid, 0 invalid, head 169, checkpoint verified at 111, and 58 events after the checkpoint. The live command still warns that tail deletion may remain undetected, which matches the code that is deployed today. The anchor columns are not on that command until this change is deployed. The deployment and rollback steps are in MediGuide_Audit_Trail_Production_Deployment_and_Rollback.md and are not an approval to run them."))
    story.append(P("The isolated engine was MariaDB 10.4.32 because the local XAMPP privilege tables are corrupt and were not repaired. Composer audit reported 16 advisories in laravel/framework. They were not upgraded in this change."))

    story.append(P("13. Residual risk and conclusion", "H1"))
    story.append(P("A privileged DBA can still edit or delete entries. After the anchor is flushed, rewinding the chain below that sequence fails verification even when the checkpoint still matches. Before the flush, or if the attacker also has the key and the anchor file, detection does not hold. Attribution still does not prove who physically used the account."))
    story.append(P("Recommendations: describe the control as tamper detection; keep the anchor file where the DBA does not have write access; do not enroll a missing production anchor until the database has been compared with a backup; schedule mediguide:audit-verify hourly after the path is approved; confirm production grants before restricting them; file the approved manuscript; ask a reviewer to sign the blank sheet."))

    story.append(P("14. Expert validation", "H1"))
    story.append(P("No expert review is claimed. The separate validation PDF leaves assessment, comments, name, signature, and date blank."))
    doc.build(story, onFirstPage=footer, onLaterPages=footer)


def build_expert():
    doc = SimpleDocTemplate(str(EXPERT), pagesize=A4, leftMargin=1.4 * cm, rightMargin=1.4 * cm, topMargin=1.5 * cm, bottomMargin=1.7 * cm, title="MediGuide Post-Hardening Expert Validation")
    story = [P("MediGuide audit trail — post-hardening expert validation", "CoverTitle"), P("4 December 2026. This sheet does not record a completed review.", "CoverSub"), Spacer(1, 4)]
    rows = [["Test", "Control", "Expected", "Observed", "Evidence", "Expert assessment"]]
    cases = [
        ("AT-09", "Independent anchor", "Record detection", "Anchor ahead of chain; checkpoint still verified", "EV-P01"),
        ("AT-15", "Grants and rewind trigger", "Denied", "42000 and 45000; root bypassed the trigger", "EV-P02"),
        ("AT-17", "Anchor HMAC", "Signature fails", "Signature invalid", "EV-P01"),
        ("AT-18", "Fail closed on anchor loss", "Event kept; verify fails", "Count 6; chain ahead of anchor", "EV-P01"),
        ("AT-22", "Key and anchor compromise", "Document the limit", "Test-key rewrite accepted", "EV-P01"),
        ("AT-01 to AT-14", "Retest", "Detection is a pass", "14/14 passed", "EV-P01"),
    ]
    for case in cases:
        rows.append([*case, ""])
    story.append(table(rows, [2.2 * cm, 3.2 * cm, 2.8 * cm, 4.2 * cm, 1.8 * cm, 2.4 * cm]))
    story.extend([
        Spacer(1, 8),
        P("Expert comments"),
        P("________________________________________________________________"),
        P("Recommendations"),
        P("________________________________________________________________"),
        Spacer(1, 6),
        P("Name: ________________________________"),
        P("Signature: ________________________________"),
        P("Date of validation: ________________________________"),
        P("The reviewer’s own statement belongs above. This sheet does not pre-fill it."),
    ])
    doc.build(story, onFirstPage=footer, onLaterPages=footer)


if __name__ == "__main__":
    build_report()
    build_expert()
    print(REPORT)
    print(EXPERT)
