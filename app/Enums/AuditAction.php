<?php

namespace App\Enums;

/**
 * Stable identifiers for security-relevant actions. Values are stored in the
 * audit chain and must not be renamed after events exist.
 */
enum AuditAction: string
{
    case LoginSucceeded = 'auth.login.succeeded';
    case LoginFailed = 'auth.login.failed';
    case LoginInactive = 'auth.login.inactive';
    case Logout = 'auth.logout';
    case InactiveSessionDenied = 'auth.inactive_session.denied';
    case PasskeySucceeded = 'auth.passkey.succeeded';
    case PasskeyFailed = 'auth.passkey.failed';
    case EmailVerificationSent = 'auth.email_verification.sent';
    case EmailVerificationSucceeded = 'auth.email_verification.succeeded';
    case EmailVerificationFailed = 'auth.email_verification.failed';
    case EmailOtpSent = 'auth.email_otp.sent';
    case EmailOtpSucceeded = 'auth.email_otp.succeeded';
    case EmailOtpFailed = 'auth.email_otp.failed';
    case EmailOtpResent = 'auth.email_otp.resent';
    case StaffAccountCreated = 'admin.staff.created';
    case AccountInvitationSent = 'admin.account.invitation_sent';
    case AccountInvitationResent = 'admin.account.invitation_resent';
    case AccountInvitationRevoked = 'admin.account.invitation_revoked';
    case AccountInvitationAccepted = 'admin.account.invitation_accepted';
    case AccountInvitationExpired = 'admin.account.invitation_expired';
    case AccountClaimInvitationSent = 'admin.account.claim_invitation_sent';
    case AccountStatusChanged = 'admin.account.status_changed';
    case DepartmentAssignmentChanged = 'admin.staff.departments_changed';
    case DepartmentCreated = 'admin.department.created';
    case DepartmentUpdated = 'admin.department.updated';
    case DepartmentStatusChanged = 'admin.department.status_changed';
    case RecordProvenanceChanged = 'admin.record.provenance_changed';
    case RecordVerified = 'admin.record.verified';
    case RecordVerificationRevoked = 'admin.record.verification_revoked';
    case ClinicCreated = 'admin.clinic.created';
    case ClinicUpdated = 'admin.clinic.updated';
    case ClinicStatusChanged = 'admin.clinic.status_changed';
    case DoctorCreated = 'admin.doctor.created';
    case DoctorUpdated = 'admin.doctor.updated';
    case DoctorStatusChanged = 'admin.doctor.status_changed';
    case AppointmentConfirmed = 'staff.appointment.confirmed';
    case AppointmentRejected = 'staff.appointment.rejected';
    case AppointmentRescheduled = 'staff.appointment.rescheduled';
    case ScheduleCreated = 'staff.schedule.created';
    case ScheduleUpdated = 'staff.schedule.updated';
    case ScheduleStatusChanged = 'staff.schedule.status_changed';
    case DateOverrideSaved = 'staff.schedule.date_override_saved';
    case DateOverrideRemoved = 'staff.schedule.date_override_removed';
    case AppointmentCreated = 'patient.appointment.created';
    case AppointmentCancelled = 'patient.appointment.cancelled';
    case AppointmentCompleted = 'doctor.appointment.completed';
    case ConsultationNotesSaved = 'doctor.consultation.notes_saved';
    case PatientInstructionsDraftSaved = 'doctor.instructions.draft_saved';
    case PatientInstructionsPublished = 'doctor.instructions.published';
    case IntegrityFailed = 'security.integrity.failed';
    case AuthorizationDenied = 'security.authorization.denied';
    case SupportConversationStarted = 'support.conversation.started';
    case SupportMessageSent = 'support.message.sent';
    case SupportHumanRequested = 'support.human.requested';
    case SupportAiReplied = 'support.ai.replied';
    case SupportAiFailed = 'support.ai.failed';
    case SupportAdminAccepted = 'support.admin.accepted';
    case SupportAdminReplied = 'support.admin.replied';
    case SupportAdminTakeover = 'support.admin.takeover';
    case SupportConversationEscalated = 'support.conversation.escalated';
    case SupportConversationResolved = 'support.conversation.resolved';
    case SupportConversationReopened = 'support.conversation.reopened';
    case SupportConversationClosed = 'support.conversation.closed';
    case SupportAvailabilityChanged = 'support.availability.changed';
    case SupportRetentionPurged = 'support.retention.purged';
}
