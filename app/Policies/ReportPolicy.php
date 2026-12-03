<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class ReportPolicy
{
    public function viewAttendanceReports(User $user): bool
    {
        return $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Principal->value,
            UserRole::HomeroomTeacher->value,
        ]);
    }

    public function viewLateHistory(User $user): bool
    {
        return $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Principal->value,
            UserRole::HomeroomTeacher->value,
            UserRole::Counselor->value,
        ]);
    }

    public function viewCoachingRecap(User $user): bool
    {
        return $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Principal->value,
            UserRole::PicketTeacher->value,
            UserRole::Counselor->value,
        ]);
    }

    public function viewAllClassrooms(User $user): bool
    {
        return $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Principal->value,
            UserRole::PicketTeacher->value,
            UserRole::Counselor->value,
        ]);
    }
}
