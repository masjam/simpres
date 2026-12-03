<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\User;

class AttendancePolicy
{
    public function manageHomeroomClassroom(User $user, Classroom $classroom): bool
    {
        if ($user->hasRole(UserRole::Admin->value)) {
            return true;
        }

        return $user->hasRole(UserRole::HomeroomTeacher->value)
            && $classroom->homeroom_teacher_id === $user->id;
    }

    public function manageHomeroomStudent(User $user, Student $student): bool
    {
        if ($user->hasRole(UserRole::Admin->value)) {
            return true;
        }

        if (! $user->hasRole(UserRole::HomeroomTeacher->value)) {
            return false;
        }

        $classroom = $student->activeEnrollment?->classroom;

        return $classroom !== null && $classroom->homeroom_teacher_id === $user->id;
    }

    public function manageHomeroomAttendance(User $user, Attendance $attendance): bool
    {
        if ($user->hasRole(UserRole::Admin->value)) {
            return true;
        }

        if (! $user->hasRole(UserRole::HomeroomTeacher->value)) {
            return false;
        }

        return $attendance->classroom?->homeroom_teacher_id === $user->id;
    }

    public function manageAssignedTeacherStudent(User $user, Student $student): bool
    {
        if ($user->hasRole(UserRole::Admin->value)) {
            return true;
        }

        if (! $user->hasRole(UserRole::Teacher->value)) {
            return false;
        }

        $classroomId = $student->activeEnrollment?->classroom_id;

        return $classroomId !== null
            && $user->assignedClassrooms()->whereKey($classroomId)->exists();
    }

    public function managePicket(User $user): bool
    {
        return $user->hasAnyRole([UserRole::Admin->value, UserRole::PicketTeacher->value]);
    }
}
