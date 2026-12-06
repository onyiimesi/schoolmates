<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class GeneralExpenseFund extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'sch_id',
        'period',
        'term',
        'session',
        'bank_name',
        'account_name',
        'reference',
        'description',
        'amount',
        'received_date',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function allocations()
    {
        return $this->hasMany(GeneralExpenseAllocation::class, 'general_expense_fund_id');
    }
}
