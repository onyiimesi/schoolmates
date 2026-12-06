<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class GeneralExpenseAllocation extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'sch_id',
        'general_expense_fund_id',
        'campus',
        'period',
        'term',
        'session',
        'amount',
        'memo',
        'allocated_by',
        'allocated_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function fund(): BelongsTo
    {
        return $this->belongsTo(GeneralExpenseFund::class, 'general_expense_fund_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expenses::class, 'fund_allocation_id');
    }

    public function spent(): float
    {
        return (float) $this->expenses()->sum('amount');
    }

    public function balance(): float
    {
        return (float) $this->amount - $this->spent();
    }
}
