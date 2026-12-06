<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Schools extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'sch_id',
        'schname',
        'schlocation',
        'schaddr',
        'schphone',
        'schemail',
        'schmotto',
        'schwebsite',
        'schlogo',
        'password',
        'hpsw',
        'dome',
        'folder',
        'remark',
        'signed_up',
        'status',
        'dos',
        'auto_generate',
        'admission_number_initial',
        'pricing_id',
        'plan_id',
    ];

    protected $casts = [
        'auto_generate' => 'boolean',
    ];

    public function schoolPayment()
    {
        return $this->hasOne(SchoolPayment::class, 'sch_id', 'sch_id');
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'id');
    }

    /**
     * Per-school feature overrides (most specific level of control).
     */
    public function featureOverrides()
    {
        return $this->belongsToMany(Feature::class, 'school_feature', 'school_id', 'feature_id')
            ->withPivot('is_enabled')
            ->withTimestamps();
    }

    public function campuses()
    {
        return $this->hasMany(Campus::class, 'sch_id', 'sch_id');
    }

    public function staffs()
    {
        return $this->hasMany(Staff::class, 'sch_id', 'sch_id');
    }

    public function students()
    {
        return $this->hasMany(Student::class, 'sch_id', 'sch_id');
    }

    public function pricing()
    {
        return $this->belongsTo(Pricing::class, 'pricing_id', 'id');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'school_id', 'id');
    }

    public function activeSubscription()
    {
        return $this->hasOne(Subscription::class, 'school_id', 'id')
            ->where('status', 'active')
            ->whereDate('ends_at', '>=', now());
    }

    public function currentAcademicPeriod()
    {
        return $this->hasOne(AcademicPeriod::class, 'sch_id', 'sch_id')
            ->where('is_current_period', true);
    }
}
