<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosSyncEntry extends Model
{
    protected $fillable = [
        'local_id',
        'type',
        'store_id',
        'user_id',
        'payload_hash',
        'result',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
