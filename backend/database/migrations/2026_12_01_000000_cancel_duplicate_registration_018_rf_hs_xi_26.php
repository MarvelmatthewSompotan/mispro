<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Registration 018/RF.No-HS/XI-26 (student 2640054) was made on 16 Nov 2026 for
 * 2026/2027 semester 1, although the student already had the confirmed registration
 * 054/RF.No-HS/XI-25 for that year and semester; the re-registration for 2027/2028 was
 * made later the same day as 023/RF.No-HS/XI-26. The duplicate counted the student twice
 * in the Logbook (467 High School students against 466 in Analytics).
 *
 * The cancel action of the Registration menu cannot cancel it, because it is not the
 * student's latest registration. It is marked Cancelled here, the way an Old registration
 * is cancelled (form Cancelled, enrollment INACTIVE), with an audit log entry. Nothing is
 * deleted; the student stays active and the other two registrations are not touched.
 *
 * Every condition is checked first; if the data is not exactly as described, nothing changes.
 */
return new class extends Migration
{
    private const DUPLICATE = '018/RF.No-HS/XI-26';
    private const KEPT = '054/RF.No-HS/XI-25';
    private const STUDENT_ID = '2640054';

    public function up(): void
    {
        $duplicate = $this->registration(self::DUPLICATE);
        $kept = $this->registration(self::KEPT);

        $matches = $duplicate && $kept
            && (string) $duplicate->student_id === self::STUDENT_ID
            && (string) $kept->student_id === self::STUDENT_ID
            && $duplicate->id == $kept->id
            && $duplicate->school_year_id == $kept->school_year_id
            && $duplicate->semester_id == $kept->semester_id
            && $duplicate->form_status === 'Confirmed'
            && $kept->form_status === 'Confirmed';

        if (!$matches) {
            return;
        }

        $now = now();
        $note = 'Duplicate registration: the student was already registered for this school year and semester as '
            . self::KEPT . '. The 2027/2028 re-registration is 023/RF.No-HS/XI-26.';

        DB::transaction(function () use ($duplicate, $now, $note) {
            DB::table('application_forms')
                ->where('application_id', $duplicate->application_id)
                ->update(['status' => 'Cancelled', 'notes' => $note]);

            DB::table('enrollments')
                ->where('enrollment_id', $duplicate->enrollment_id)
                ->update(['status' => 'INACTIVE']);

            DB::table('audit_logs')->insert([
                'user_id' => null,
                'action' => 'Cancel Enrollment',
                'ip' => null,
                'user_agent' => 'migration',
                'metadata' => json_encode([
                    'category' => 'Cancellation (Duplicate registration in the same school year)',
                    'application_id' => $duplicate->application_id,
                    'registration_id' => self::DUPLICATE,
                    'student_id' => self::STUDENT_ID,
                    'reason' => 'Invalid Data',
                    'notes' => $note,
                    'action_detail' => 'Application form set to Cancelled and enrollment to INACTIVE. Nothing deleted; the student stays active.',
                    'data_changes' => ['application_status' => 'Cancelled', 'enrollment' => 'INACTIVE'],
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        Cache::forget('analytics_full_v2_' . $now->format('Y-m-d'));
    }

    /**
     * Not reversed automatically: the registration was a mistake. To restore it, set the
     * application form back to Confirmed and the enrollment to ACTIVE.
     */
    public function down(): void
    {
    }

    private function registration(string $registrationId): ?object
    {
        return DB::table('enrollments as e')
            ->join('students as s', 's.id', '=', 'e.id')
            ->join('application_forms as f', 'f.enrollment_id', '=', 'e.enrollment_id')
            ->where('e.registration_id', $registrationId)
            ->select('e.enrollment_id', 'e.id', 'e.school_year_id', 'e.semester_id', 's.student_id', 'f.application_id', 'f.status as form_status')
            ->first();
    }
};
