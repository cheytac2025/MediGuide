<?php

namespace App\Services\SupportChat;

use App\Models\Appointment;
use App\Models\User;
use App\Support\PatientHeader;
use Illuminate\Support\Carbon;

/**
 * Builds a narrow, patient-owned context snapshot for support AI prompts.
 * Never includes clinical notes, prescriptions, or other patients' data.
 */
class SupportPatientContextBuilder
{
    /**
     * @return array{
     *     patient_name: string,
     *     email_verified: bool,
     *     upcoming_appointments: list<array{id: int, doctor: string, clinic: string|null, date: string, time: string, status: string}>,
     *     recent_appointments: list<array{id: int, doctor: string, clinic: string|null, date: string, time: string, status: string}>
     * }
     */
    public function for(User $patient): array
    {
        $patient->loadMissing('patient');

        $appointments = Appointment::query()
            ->with(['doctor.clinic'])
            ->whereHas('patient', fn ($query) => $query->where('user_id', $patient->id))
            ->orderByDesc('appointment_date')
            ->orderByDesc('start_time')
            ->limit(10)
            ->get();

        $upcoming = [];
        $recent = [];
        $today = now()->startOfDay();

        foreach ($appointments as $appointment) {
            $row = $this->summarize($appointment);
            $date = $appointment->appointment_date;

            if ($date instanceof Carbon && $date->greaterThanOrEqualTo($today) && count($upcoming) < 5) {
                $upcoming[] = $row;
            } elseif (count($recent) < 5) {
                $recent[] = $row;
            }
        }

        return [
            'patient_name' => $patient->name,
            'email_verified' => $patient->hasVerifiedEmail(),
            'upcoming_appointments' => $upcoming,
            'recent_appointments' => $recent,
        ];
    }

    /**
     * @return array{id: int, doctor: string, clinic: string|null, date: string, time: string, status: string}
     */
    private function summarize(Appointment $appointment): array
    {
        $status = $appointment->status;
        $statusValue = is_object($status) && property_exists($status, 'value')
            ? (string) $status->value
            : (string) $status;

        return [
            'id' => (int) $appointment->id,
            'doctor' => (string) ($appointment->doctor?->display_name ?? 'Doctor'),
            'clinic' => $appointment->doctor?->clinic?->name,
            'date' => PatientHeader::formatAppointmentDate($appointment),
            'time' => PatientHeader::formatAppointmentTime($appointment),
            'status' => $statusValue,
        ];
    }
}
