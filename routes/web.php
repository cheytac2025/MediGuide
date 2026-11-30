<?php

use App\Enums\RoleName;
use App\Http\Controllers\Admin\ClinicController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DoctorController as AdminDoctorController;
use App\Http\Controllers\Admin\SupportAvailabilityController;
use App\Http\Controllers\Admin\SupportInboxController;
use App\Http\Controllers\Admin\UserAccountController;
use App\Http\Controllers\AiDisclaimerController;
use App\Http\Controllers\Auth\AccountActivationController;
use App\Http\Controllers\Auth\EmailOtpChallengeController;
use App\Http\Controllers\Auth\RegisteredPatientController;
use App\Http\Controllers\DashboardUnavailableController;
use App\Http\Controllers\Doctor\DashboardController as DoctorDashboardController;
use App\Http\Controllers\Doctor\DoctorAppointmentController;
use App\Http\Controllers\Doctor\DoctorConsultationDocumentationController;
use App\Http\Controllers\Doctor\DoctorScheduleController;
use App\Http\Controllers\Patient\AiBookingIntentController;
use App\Http\Controllers\Patient\AiClinicDoctorsController;
use App\Http\Controllers\Patient\AiFrontDeskController;
use App\Http\Controllers\Patient\AiGuidanceController;
use App\Http\Controllers\Patient\BookAppointmentController;
use App\Http\Controllers\Patient\DashboardController;
use App\Http\Controllers\Patient\NotificationController;
use App\Http\Controllers\Patient\PatientAppointmentController;
use App\Http\Controllers\Patient\ProfileController;
use App\Http\Controllers\Patient\SupportChatController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\StaffAppointmentController;
use App\Http\Controllers\Staff\StaffAppointmentRescheduleController;
use App\Http\Controllers\Staff\StaffDoctorScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AiDisclaimerController::class, 'show'])->name('home');

Route::get('/ai-disclaimer', [AiDisclaimerController::class, 'show'])->name('ai-disclaimer');
Route::post('/ai-disclaimer', [AiDisclaimerController::class, 'store'])->name('ai-disclaimer.acknowledge');

Route::middleware('ai.disclaimer')->group(function () {
    Route::get('/ai-front-desk', AiFrontDeskController::class)
        ->name('ai-front-desk');

    Route::post('/ai-front-desk/guidance', [AiGuidanceController::class, 'store'])
        ->middleware('throttle:ai-guidance')
        ->name('ai-front-desk.guidance');

    Route::post('/ai-front-desk/conversation/clear', [AiGuidanceController::class, 'clear'])
        ->name('ai-front-desk.conversation.clear');

    Route::get('/ai-front-desk/clinics/{clinic}/doctors', AiClinicDoctorsController::class)
        ->whereNumber('clinic')
        ->name('ai-front-desk.clinics.doctors');

    Route::post('/ai-front-desk/booking-intent', [AiBookingIntentController::class, 'store'])
        ->name('ai-front-desk.booking-intent');
});

Route::redirect('/patient/ai-front-desk', '/ai-front-desk')->name('patient.ai-front-desk');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard/unavailable', DashboardUnavailableController::class)
        ->name('dashboard.unavailable');

    Route::get('/auth/email-otp', [EmailOtpChallengeController::class, 'show'])
        ->name('auth.email-otp.challenge');
    Route::post('/auth/email-otp', [EmailOtpChallengeController::class, 'verify'])
        ->middleware('throttle:email-otp')
        ->name('auth.email-otp.verify');
    Route::post('/auth/email-otp/resend', [EmailOtpChallengeController::class, 'resend'])
        ->middleware('throttle:email-otp')
        ->name('auth.email-otp.resend');

    Route::middleware('role:'.RoleName::Patient->value)->group(function () {
        Route::get('/patient/dashboard', DashboardController::class)
            ->name('patient.dashboard');

        Route::get('/patient/profile', ProfileController::class)
            ->name('patient.profile');

        Route::middleware('patient.verified')->group(function () {
            Route::get('/patient/notifications', [NotificationController::class, 'index'])
                ->name('patient.notifications');
            Route::patch('/patient/notifications/read-all', [NotificationController::class, 'markAllRead'])
                ->name('patient.notifications.read-all');
            Route::delete('/patient/notifications', [NotificationController::class, 'clear'])
                ->name('patient.notifications.clear');
            Route::patch('/patient/notifications/{notification}/read', [NotificationController::class, 'markRead'])
                ->name('patient.notifications.read');
            Route::delete('/patient/notifications/{notification}', [NotificationController::class, 'destroy'])
                ->name('patient.notifications.destroy');
            Route::get('/patient/notifications/{notification}/open', [NotificationController::class, 'open'])
                ->name('patient.notifications.open');

            Route::get('/patient/book-appointment', [BookAppointmentController::class, 'create'])
                ->name('patient.book-appointment');
            Route::post('/patient/book-appointment/review', [BookAppointmentController::class, 'review'])
                ->name('patient.book-appointment.review');
            Route::post('/patient/book-appointment', [BookAppointmentController::class, 'store'])
                ->name('patient.book-appointment.store');

            Route::get('/patient/appointments', [PatientAppointmentController::class, 'index'])
                ->name('patient.appointments');
            Route::get('/patient/appointments/{appointment}', [PatientAppointmentController::class, 'show'])
                ->whereNumber('appointment')
                ->name('patient.appointments.show');
            Route::patch('/patient/appointments/{appointment}/cancel', [PatientAppointmentController::class, 'cancel'])
                ->whereNumber('appointment')
                ->name('patient.appointments.cancel');

            Route::get('/patient/support', [SupportChatController::class, 'index'])
                ->name('patient.support.index');
            Route::get('/patient/support/new', [SupportChatController::class, 'create'])
                ->name('patient.support.create');
            Route::post('/patient/support', [SupportChatController::class, 'store'])
                ->middleware('throttle:support-chat')
                ->name('patient.support.store');
            Route::get('/patient/support/{conversation}', [SupportChatController::class, 'show'])
                ->whereNumber('conversation')
                ->name('patient.support.show');
            Route::get('/patient/support/{conversation}/messages', [SupportChatController::class, 'messages'])
                ->middleware('throttle:support-poll')
                ->whereNumber('conversation')
                ->name('patient.support.messages');
            Route::post('/patient/support/{conversation}/messages', [SupportChatController::class, 'storeMessage'])
                ->middleware('throttle:support-chat')
                ->whereNumber('conversation')
                ->name('patient.support.messages.store');
            Route::post('/patient/support/{conversation}/request-human', [SupportChatController::class, 'requestHuman'])
                ->middleware('throttle:support-chat')
                ->whereNumber('conversation')
                ->name('patient.support.request-human');
            Route::post('/patient/support/{conversation}/close', [SupportChatController::class, 'close'])
                ->whereNumber('conversation')
                ->name('patient.support.close');
            Route::post('/patient/support/{conversation}/reopen', [SupportChatController::class, 'reopen'])
                ->whereNumber('conversation')
                ->name('patient.support.reopen');
        });
    });

    Route::middleware('role:'.RoleName::Doctor->value)->group(function () {
        Route::get('/doctor/dashboard', DoctorDashboardController::class)
            ->name('doctor.dashboard');

        Route::get('/doctor/appointments', [DoctorAppointmentController::class, 'index'])
            ->name('doctor.appointments');
        Route::get('/doctor/appointments/{appointment}', [DoctorAppointmentController::class, 'show'])
            ->whereNumber('appointment')
            ->name('doctor.appointments.show');
        Route::patch('/doctor/appointments/{appointment}/complete', [DoctorConsultationDocumentationController::class, 'complete'])
            ->whereNumber('appointment')
            ->name('doctor.appointments.complete');
        Route::post('/doctor/appointments/{appointment}/consultation-notes', [DoctorConsultationDocumentationController::class, 'saveDraft'])
            ->whereNumber('appointment')
            ->name('doctor.appointments.consultation.save');
        Route::post('/doctor/appointments/{appointment}/consultation-preview', [DoctorConsultationDocumentationController::class, 'preview'])
            ->whereNumber('appointment')
            ->name('doctor.appointments.consultation.preview');
        Route::post('/doctor/appointments/{appointment}/consultation-publish', [DoctorConsultationDocumentationController::class, 'publish'])
            ->whereNumber('appointment')
            ->name('doctor.appointments.consultation.publish');

        Route::get('/doctor/schedule', DoctorScheduleController::class)
            ->name('doctor.schedule');
    });

    Route::middleware('role:'.RoleName::HospitalStaff->value)->group(function () {
        Route::get('/staff/dashboard', StaffDashboardController::class)
            ->name('staff.dashboard');

        Route::get('/staff/appointments', [StaffAppointmentController::class, 'index'])
            ->name('staff.appointments');
        Route::get('/staff/appointments/{appointment}', [StaffAppointmentController::class, 'show'])
            ->whereNumber('appointment')
            ->name('staff.appointments.show');
        Route::patch('/staff/appointments/{appointment}/confirm', [StaffAppointmentController::class, 'confirm'])
            ->whereNumber('appointment')
            ->name('staff.appointments.confirm');
        Route::patch('/staff/appointments/{appointment}/reject', [StaffAppointmentController::class, 'reject'])
            ->whereNumber('appointment')
            ->name('staff.appointments.reject');
        Route::get('/staff/appointments/{appointment}/reschedule', [StaffAppointmentRescheduleController::class, 'create'])
            ->whereNumber('appointment')
            ->name('staff.appointments.reschedule');
        Route::post('/staff/appointments/{appointment}/reschedule', [StaffAppointmentRescheduleController::class, 'store'])
            ->whereNumber('appointment')
            ->name('staff.appointments.reschedule.store');

        Route::get('/staff/doctor-schedules', [StaffDoctorScheduleController::class, 'index'])
            ->name('staff.doctor-schedules');
        Route::get('/staff/doctor-schedules/{doctor}', [StaffDoctorScheduleController::class, 'show'])
            ->whereNumber('doctor')
            ->name('staff.doctor-schedules.show');
        Route::post('/staff/doctor-schedules/{doctor}', [StaffDoctorScheduleController::class, 'store'])
            ->whereNumber('doctor')
            ->name('staff.doctor-schedules.store');
        Route::patch('/staff/doctor-schedules/{doctorSchedule}', [StaffDoctorScheduleController::class, 'update'])
            ->whereNumber('doctorSchedule')
            ->name('staff.doctor-schedules.update');
        Route::patch('/staff/doctor-schedules/{doctorSchedule}/status', [StaffDoctorScheduleController::class, 'updateStatus'])
            ->whereNumber('doctorSchedule')
            ->name('staff.doctor-schedules.status');
        Route::post('/staff/doctor-schedules/{doctor}/date-overrides', [StaffDoctorScheduleController::class, 'storeOverride'])
            ->whereNumber('doctor')
            ->name('staff.doctor-schedules.date-overrides.store');
        Route::delete('/staff/doctor-schedules/{doctor}/date-overrides', [StaffDoctorScheduleController::class, 'destroyOverride'])
            ->whereNumber('doctor')
            ->name('staff.doctor-schedules.date-overrides.destroy');
    });

    Route::middleware('role:'.RoleName::ItAdministrator->value)->group(function () {
        Route::get('/admin/dashboard', AdminDashboardController::class)
            ->name('admin.dashboard');

        Route::get('/admin/departments', [DepartmentController::class, 'index'])
            ->name('admin.departments');
        Route::get('/admin/departments/create', [DepartmentController::class, 'create'])
            ->name('admin.departments.create');
        Route::post('/admin/departments', [DepartmentController::class, 'store'])
            ->name('admin.departments.store');
        Route::get('/admin/departments/{department}/edit', [DepartmentController::class, 'edit'])
            ->whereNumber('department')
            ->name('admin.departments.edit');
        Route::patch('/admin/departments/{department}', [DepartmentController::class, 'update'])
            ->whereNumber('department')
            ->name('admin.departments.update');
        Route::patch('/admin/departments/{department}/status', [DepartmentController::class, 'updateStatus'])
            ->whereNumber('department')
            ->name('admin.departments.status');

        Route::get('/admin/clinics', [ClinicController::class, 'index'])
            ->name('admin.clinics');
        Route::get('/admin/clinics/create', [ClinicController::class, 'create'])
            ->name('admin.clinics.create');
        Route::post('/admin/clinics', [ClinicController::class, 'store'])
            ->name('admin.clinics.store');
        Route::get('/admin/clinics/{clinic}/edit', [ClinicController::class, 'edit'])
            ->whereNumber('clinic')
            ->name('admin.clinics.edit');
        Route::patch('/admin/clinics/{clinic}', [ClinicController::class, 'update'])
            ->whereNumber('clinic')
            ->name('admin.clinics.update');
        Route::patch('/admin/clinics/{clinic}/status', [ClinicController::class, 'updateStatus'])
            ->whereNumber('clinic')
            ->name('admin.clinics.status');

        Route::get('/admin/doctors', [AdminDoctorController::class, 'index'])
            ->name('admin.doctors');
        Route::get('/admin/doctors/create', [AdminDoctorController::class, 'create'])
            ->name('admin.doctors.create');
        Route::post('/admin/doctors', [AdminDoctorController::class, 'store'])
            ->name('admin.doctors.store');
        Route::get('/admin/doctors/{doctor}/edit', [AdminDoctorController::class, 'edit'])
            ->whereNumber('doctor')
            ->name('admin.doctors.edit');
        Route::patch('/admin/doctors/{doctor}', [AdminDoctorController::class, 'update'])
            ->whereNumber('doctor')
            ->name('admin.doctors.update');
        Route::patch('/admin/doctors/{doctor}/status', [AdminDoctorController::class, 'updateStatus'])
            ->whereNumber('doctor')
            ->name('admin.doctors.status');

        Route::get('/admin/hospital-staff', [UserAccountController::class, 'hospitalStaff'])
            ->name('admin.hospital-staff');

        Route::get('/admin/users', [UserAccountController::class, 'index'])
            ->name('admin.users');
        Route::get('/admin/users/staff/create', [UserAccountController::class, 'createStaff'])
            ->name('admin.users.staff.create');
        Route::post('/admin/users/staff', [UserAccountController::class, 'storeStaff'])
            ->name('admin.users.staff.store');
        Route::get('/admin/users/{user}/edit', [UserAccountController::class, 'edit'])
            ->whereNumber('user')
            ->name('admin.users.edit');
        Route::patch('/admin/users/{user}', [UserAccountController::class, 'update'])
            ->whereNumber('user')
            ->name('admin.users.update');
        Route::patch('/admin/users/{user}/status', [UserAccountController::class, 'updateStatus'])
            ->whereNumber('user')
            ->name('admin.users.status');
        Route::post('/admin/users/{user}/invitation/resend', [UserAccountController::class, 'resendInvitation'])
            ->whereNumber('user')
            ->name('admin.users.invitation.resend');
        Route::post('/admin/users/{user}/invitation/revoke', [UserAccountController::class, 'revokeInvitation'])
            ->whereNumber('user')
            ->name('admin.users.invitation.revoke');
        Route::post('/admin/users/{user}/invitation/claim', [UserAccountController::class, 'sendClaimInvitation'])
            ->whereNumber('user')
            ->name('admin.users.invitation.claim');

        Route::get('/admin/support', [SupportInboxController::class, 'index'])
            ->name('admin.support.index');
        Route::get('/admin/support/{conversation}', [SupportInboxController::class, 'show'])
            ->whereNumber('conversation')
            ->name('admin.support.show');
        Route::get('/admin/support/{conversation}/messages', [SupportInboxController::class, 'messages'])
            ->middleware('throttle:support-poll')
            ->whereNumber('conversation')
            ->name('admin.support.messages');
        Route::post('/admin/support/{conversation}/accept', [SupportInboxController::class, 'accept'])
            ->whereNumber('conversation')
            ->name('admin.support.accept');
        Route::post('/admin/support/{conversation}/reply', [SupportInboxController::class, 'reply'])
            ->middleware('throttle:support-chat-admin')
            ->whereNumber('conversation')
            ->name('admin.support.reply');
        Route::post('/admin/support/{conversation}/resolve', [SupportInboxController::class, 'resolve'])
            ->whereNumber('conversation')
            ->name('admin.support.resolve');
        Route::post('/admin/support/{conversation}/reopen', [SupportInboxController::class, 'reopen'])
            ->whereNumber('conversation')
            ->name('admin.support.reopen');
        Route::patch('/admin/support-availability', [SupportAvailabilityController::class, 'update'])
            ->name('admin.support.availability');
        Route::post('/admin/support-availability/heartbeat', [SupportAvailabilityController::class, 'heartbeat'])
            ->middleware('throttle:support-heartbeat')
            ->name('admin.support.heartbeat');
    });
});

Route::middleware('guest')->group(function () {
    Route::get('/account/activate/{token}', [AccountActivationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('signed')
        ->name('account.activate.show');
    Route::post('/account/activate/{token}', [AccountActivationController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware(['signed', 'throttle:6,1'])
        ->name('account.activate.store');

    Route::get('/register', [RegisteredPatientController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredPatientController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');
});


Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
