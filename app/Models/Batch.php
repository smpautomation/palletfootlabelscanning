<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Batch extends Model
{
    protected $guarded = [];

    protected $casts = [
        'models' => 'array',
        'partial' => 'array',
        'mismatch' => 'array',
    ];

    public function records(): HasMany
    {
        return $this->hasMany(ScanRecord::class);
    }

    /** Close the batch and free the station. */
    public function close(string $status, array $extra = []): void
    {
        $this->update(['status' => $status, 'open_station' => null] + $extra);
    }
}
