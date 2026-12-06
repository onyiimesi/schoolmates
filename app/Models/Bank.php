<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property string $sch_id
 * @property string $campus
 * @property string $bank_name
 * @property string $account_name
 * @property string $opening_balance
 * @property string|null $account_number
 * @property string|null $account_purpose
 */
class Bank extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'sch_id',
        'campus',
        'bank_name',
        'account_name',
        'opening_balance',
        'account_number',
        'account_purpose',
    ];

    public function payments()
    {
        return $this->hasMany(Payment::class, 'bank_id');
    }
}
