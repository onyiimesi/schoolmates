<?php

namespace App\Models;

use App\Enum\StaffStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property string $campus
 * @property string $class_name
 * @property string $sub_class
 * @property string $campus_type
 */
class ClassModel extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'id',
        'sch_id',
        'campus',
        'campus_type',
        'class_name',
        'sub_class',
    ];

    protected function className(): Attribute
    {
        return Attribute::make(
            // Always return the canonical format (e.g. "SS 1", "JSS 2")
            // regardless of how the value is stored in the DB.
            get: fn (string $value) => normalizeClassName($value),
            // Store in canonical format so new/updated classes are consistent
            // and always match values in the results table.
            set: fn (string $value) => normalizeClassName($value),
        );
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(SubjectClass::class, 'class_id');
    }

    public function subjectTeachers(): HasMany
    {
        return $this->hasMany(SubjectTeacher::class, 'class_id');
    }

    /**
     * Class teacher is matched by class_name since class_assigned stores the name string.
     */
    public function classTeacher(): HasOne
    {
        $user = userAuth();

        return $this->hasOne(Staff::class, 'class_assigned', 'class_name')
            ->where('sch_id', $user->sch_id)
            ->where('campus', $user->campus)
            ->where('teacher_type', 'class teacher')
            ->where('status', StaffStatus::ACTIVE);
    }
}
