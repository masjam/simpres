<?php

namespace Database\Seeders;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\Gender;
use App\Enums\RfidCardStatus;
use App\Enums\StudentStatus;
use App\Enums\TapResult;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\KioskDevice;
use App\Models\Semester;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LoadTestSeeder extends Seeder
{
    /**
     * Seed 1,000 students with 3 months of attendance & tap_logs for load testing.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LoadTestSeeder tidak boleh dijalankan di lingkungan production.');
        }

        $now = now();
        $year = AcademicYear::query()->firstOrCreate(
            ['name' => '2026/2027'],
            ['start_date' => '2026-07-15', 'end_date' => '2027-06-30', 'is_active' => true],
        );

        Semester::query()->firstOrCreate(
            ['academic_year_id' => $year->id, 'number' => 1],
            ['start_date' => '2026-07-15', 'end_date' => '2026-12-20', 'is_active' => true],
        );

        $classrooms = [];
        foreach (range(1, 6) as $grade) {
            foreach (['A', 'B', 'C'] as $rombel) {
                $classrooms[] = Classroom::query()->firstOrCreate(
                    ['academic_year_id' => $year->id, 'name' => "{$grade}{$rombel}"],
                    ['grade_level' => $grade],
                );
            }
        }

        $device = KioskDevice::query()->firstOrCreate(
            ['name' => 'Kiosk Uji Beban'],
            ['location' => 'Lobi Utama', 'token_hash' => hash('sha256', 'load-test-device'), 'is_active' => true],
        );

        $studentRows = [];
        for ($i = 1; $i <= 1000; $i++) {
            $nis = 'LT'.str_pad((string) $i, 6, '0', STR_PAD_LEFT);
            $studentRows[] = [
                'nis' => $nis,
                'nisn' => '013'.str_pad((string) $i, 7, '0', STR_PAD_LEFT),
                'name' => "Siswa Uji {$i}",
                'nickname' => "Siswa{$i}",
                'pronunciation_name' => "Siswa {$i}",
                'birth_date' => '2017-05-10',
                'gender' => $i % 2 === 0 ? Gender::Male->value : Gender::Female->value,
                'status' => StudentStatus::Active->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($studentRows, 500) as $chunk) {
            DB::table('students')->insertOrIgnore($chunk);
        }

        $students = DB::table('students')
            ->where('nis', 'like', 'LT%')
            ->orderBy('id')
            ->get(['id', 'nis']);

        $enrollmentRows = [];
        $rfidRows = [];
        $studentClassroomMap = [];

        foreach ($students as $index => $student) {
            $classroom = $classrooms[$index % count($classrooms)];
            $studentClassroomMap[$student->id] = $classroom->id;
            $uid = '99'.str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT);

            $enrollmentRows[] = [
                'student_id' => $student->id,
                'classroom_id' => $classroom->id,
                'academic_year_id' => $year->id,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $rfidRows[] = [
                'uid' => $uid,
                'student_id' => $student->id,
                'status' => RfidCardStatus::Active->value,
                'issued_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($enrollmentRows, 500) as $chunk) {
            DB::table('student_enrollments')->insertOrIgnore($chunk);
        }

        foreach (array_chunk($rfidRows, 500) as $chunk) {
            DB::table('rfid_cards')->insertOrIgnore($chunk);
        }

        // Generate 3 months (~60 school days) of attendance + tap_logs
        $schoolDates = [];
        $cursor = CarbonImmutable::today()->subDays(90);
        $today = CarbonImmutable::today();
        while ($cursor->lt($today)) {
            if ($cursor->isWeekday()) {
                $schoolDates[] = $cursor;
            }
            $cursor = $cursor->addDay();
        }

        foreach ($schoolDates as $date) {
            $dateStr = $date->format('Y-m-d');
            $checkIn = $date->setTime(6, 55)->format('Y-m-d H:i:s');
            $checkOut = $date->setTime(12, 30)->format('Y-m-d H:i:s');

            $attendanceChunk = [];
            $tapChunk = [];

            foreach ($students as $index => $student) {
                $isLate = ($index % 15 === 0);
                $attendanceChunk[] = [
                    'student_id' => $student->id,
                    'classroom_id' => $studentClassroomMap[$student->id],
                    'date' => $dateStr,
                    'status' => $isLate ? AttendanceStatus::Late->value : AttendanceStatus::Present->value,
                    'check_in_at' => $checkIn,
                    'check_out_at' => $checkOut,
                    'late_minutes' => $isLate ? 10 : 0,
                    'counts_toward_attendance' => true,
                    'source' => AttendanceSource::Kiosk->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $uid = '99'.str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT);
                $tapChunk[] = [
                    'uuid' => (string) Str::uuid(),
                    'student_id' => $student->id,
                    'uid' => $uid,
                    'tapped_at' => $checkIn,
                    'received_at' => $checkIn,
                    'clock_offset_seconds' => 0,
                    'is_suspicious_time' => false,
                    'kiosk_device_id' => $device->id,
                    'result' => TapResult::AcceptedIn->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($attendanceChunk) >= 500) {
                    DB::table('attendances')->insertOrIgnore($attendanceChunk);
                    DB::table('tap_logs')->insertOrIgnore($tapChunk);
                    $attendanceChunk = [];
                    $tapChunk = [];
                }
            }

            if ($attendanceChunk !== []) {
                DB::table('attendances')->insertOrIgnore($attendanceChunk);
                DB::table('tap_logs')->insertOrIgnore($tapChunk);
            }
        }
    }
}
