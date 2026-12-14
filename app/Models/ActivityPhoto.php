<?php

// Simpan sebagai: app/Models/ActivityPhoto.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityPhoto extends Model
{
    protected $fillable = [
        'assignment_id',
        'user_id',
        'path',
        'caption',
        'place_name',
        'latitude',
        'longitude',
        'accuracy',
        'is_mocked',
        'is_rooted',
        'is_emulator',
        'dev_mode',
        'device_id',
        'client_time',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'is_mocked'   => 'boolean',
            'is_rooted'   => 'boolean',
            'is_emulator' => 'boolean',
            'dev_mode'    => 'boolean',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}