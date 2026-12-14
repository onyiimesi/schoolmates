<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Result|null $result
 */
class StudentScore extends Model
{
    use HasFactory;

    protected $fillable = [
        'subject',
        'score',
    ];

    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class);
    }
}
