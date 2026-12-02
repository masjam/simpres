<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = [
        'date',
        'name',
        'grade_level',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'grade_level' => 'integer',
        ];
    }
}
