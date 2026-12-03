<?php

namespace App\Actions\Student;

use Illuminate\Support\Facades\DB;

class ImportStudentsAction
{
    public function __construct(private UpsertStudentAction $upsertStudent) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function execute(array $rows): int
    {
        return DB::transaction(function () use ($rows): int {
            $count = 0;

            foreach ($rows as $row) {
                $this->upsertStudent->execute([
                    'nis' => (string) $row['nis'],
                    'nisn' => $row['nisn'] ?? null,
                    'name' => $row['name'],
                    'nickname' => $row['nickname'] ?? null,
                    'pronunciation_name' => $row['pronunciation_name'] ?? null,
                    'birth_date' => $row['birth_date'],
                    'gender' => $row['gender'],
                    'classroom_id' => $row['classroom_id'],
                    'rfid_uid' => $row['rfid_uid'] ?? null,
                ]);
                $count++;
            }

            return $count;
        });
    }
}
