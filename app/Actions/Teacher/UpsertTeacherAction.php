<?php

namespace App\Actions\Teacher;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpsertTeacherAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $teacher = null): User
    {
        return DB::transaction(function () use ($data, $teacher): User {
            $roles = $data['roles'] ?? [UserRole::Teacher->value];
            $classroomIds = $data['classroom_ids'] ?? [];
            unset($data['roles'], $data['classroom_ids']);

            if ($teacher === null) {
                $data['is_active'] ??= true;
                $data['activated_at'] = now();
                $teacher = User::query()->create($data);
            } else {
                if (empty($data['password'])) {
                    unset($data['password']);
                }
                $teacher->update($data);
            }

            $teacher->syncRoles($roles);
            $teacher->assignedClassrooms()->sync($classroomIds);

            return $teacher->fresh(['roles', 'assignedClassrooms']);
        });
    }
}
