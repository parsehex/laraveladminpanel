<?php

namespace App\Models;

use App\Enums\TruckCostMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Truck extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'units_on_truck',
        'cost_of_truck',
        'shipping_cost',
        'cost_method',
        'cost_percent',
        'arrival_date',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'cost_method' => 'spread',
    ];

    protected function casts(): array
    {
        return [
            'arrival_date' => 'date',
            'units_on_truck' => 'integer',
            'cost_of_truck' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'cost_method' => TruckCostMethod::class,
            'cost_percent' => 'decimal:2',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function appliances(): HasMany
    {
        return $this->hasMany(TruckAppliance::class);
    }
}
