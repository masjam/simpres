<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\AttendancePolicy;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return (int) $user->id === $id;
});

Broadcast::channel('parent.{userId}', function (User $user, int $userId): bool {
    return (int) $user->id === $userId
        && $user->hasRole(UserRole::Parent->value)
        && $user->children()->exists();
});

Broadcast::channel('school.pickups', function (User $user): bool {
    return app(AttendancePolicy::class)->managePicket($user);
});
