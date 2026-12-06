<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property string $sch_id
 * @property string $campus
 * @property string|null $period
 * @property string|null $term
 * @property string|null $session
 * @property int|null $fund_allocation_id
 * @property int|null $chart_account_id
 * @property int|null $created_by
 * @property string $expense_category
 * @property string $bank_name
 * @property string $account_name
 * @property string $payment_type
 * @property string $beneficiary
 * @property string $transaction_id
 * @property string $amount
 * @property string $purpose
 */
class Expenses extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'sch_id',
        'campus',
        'period',
        'term',
        'session',
        'fund_allocation_id',
        'created_by',
        'chart_account_id',
        'expense_category',
        'bank_name',
        'account_name',
        'payment_type',
        'beneficiary',
        'transaction_id',
        'amount',
        'purpose',
    ];

    public function fundAllocation(): BelongsTo
    {
        return $this->belongsTo(GeneralExpenseAllocation::class, 'fund_allocation_id');
    }
}
