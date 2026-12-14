<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'recorded_at',
        'latitude',
        'longitude',
        'accuracy',
        'distance',
        'is_mocked',
        'is_rooted',
        'is_emulator',
        'dev_mode',
        'qr_verified',
        'device_id',
        'status',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'is_mocked'   => 'boolean',
            'is_rooted'   => 'boolean',
            'is_emulator' => 'boolean',
            'dev_mode'    => 'boolean',
            'qr_verified' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}