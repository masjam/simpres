<?php

namespace Database\Seeders;

use App\Enums\CoachingTriggerType;
use App\Models\CoachingRule;
use App\Models\CoachingType;
use Illuminate\Database\Seeder;

class CoachingSeeder extends Seeder
{
    public function run(): void
    {
        $mushola = CoachingType::query()->firstOrCreate(
            ['name' => 'Mengaji 5 menit di mushola'],
            [
                'description' => 'Pembinaan rohani membaca Al-Quran selama 5 menit saat istirahat.',
                'is_active' => true,
            ],
        );

        CoachingRule::query()->firstOrCreate(
            [
                'coaching_type_id' => $mushola->id,
                'trigger_type' => CoachingTriggerType::EveryLate->value,
            ],
            [
                'threshold_count' => 1,
                'period_days' => 1,
                'is_active' => true,
            ],
        );

        CoachingType::query()->firstOrCreate(
            ['name' => 'Membaca di perpustakaan'],
            [
                'description' => 'Membaca buku pilihan selama jam istirahat.',
                'is_active' => true,
            ],
        );

        CoachingType::query()->firstOrCreate(
            ['name' => 'Kebersihan lingkungan'],
            [
                'description' => 'Merapikan area taman atau kelas bersama guru piket.',
                'is_active' => true,
            ],
        );
    }
}
