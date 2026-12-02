<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Principal = 'principal';
    case HomeroomTeacher = 'homeroom_teacher';
    case Teacher = 'teacher';
    case PicketTeacher = 'picket_teacher';
    case Counselor = 'counselor';
    case Parent = 'parent';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Principal => 'Kepala Sekolah',
            self::HomeroomTeacher => 'Wali Kelas',
            self::Teacher => 'Guru',
            self::PicketTeacher => 'Guru Piket',
            self::Counselor => 'BK',
            self::Parent => 'Orang Tua',
        };
    }
}
