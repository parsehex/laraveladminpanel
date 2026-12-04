<?php

namespace App\Models;

use App\Support\ActionSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryStatusHistory extends Model
{
    protected $fillable = [
        'truck_appliance_id',
        'status',
        'notes',
        'parts_ordered',
        'user_id',
        'source',
        'api_token_name',
    ];

    protected static function booted(): void
    {
        static::creating(fn (InventoryStatusHistory $history) => ActionSource::stamp($history));
    }

    public function viaApi(): bool
    {
        return $this->source === ActionSource::API;
    }

    protected function casts(): array
    {
        return [
            'truck_appliance_id' => 'integer',
            'parts_ordered' => 'boolean',
        ];
    }

    public function appliance(): BelongsTo
    {
        return $this->belongsTo(TruckAppliance::class, 'truck_appliance_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function testingResultId(): ?string
    {
        if (! preg_match('/\[testing-result:([^\]]+)\]/', (string) ($this->notes ?? ''), $matches)) {
            return null;
        }

        return $matches[1];
    }

    public function displayNotes(): string
    {
        $notes = trim(preg_replace('/\s*\[(testing|repair)-result:[^\]]+\]/', '', (string) ($this->notes ?? '')) ?? '');

        return $notes !== '' ? $notes : 'N/A';
    }

    public function repairResultId(): ?string
    {
        if (! preg_match('/\[repair-result:([^\]]+)\]/', (string) ($this->notes ?? ''), $matches)) {
            return null;
        }

        return $matches[1];
    }
}
