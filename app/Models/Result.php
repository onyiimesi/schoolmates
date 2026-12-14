<?php

namespace App\Models;

use App\Enum\ResultStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property string $sch_id
 * @property string $campus
 * @property string $campus_type
 * @property string $student_id
 * @property string $student_fullname
 * @property string $admission_number
 * @property string $class_name
 * @property string $period
 * @property string $term
 * @property string $session
 * @property float|null $total
 * @property string|null $grade
 * @property string|null $remark
 * @property int|null $total_subject
 * @property int|null $total_student
 * @property float|null $student_average
 * @property float|null $class_average
 * @property float|null $percent_score
 * @property array|null $results
 * @property int|null $school_opened
 * @property int|null $times_present
 * @property int|null $times_absent
 * @property array|null $affective_disposition
 * @property array|null $psychomotor_skills
 * @property string|null $teacher_comment
 * @property string|null $teacher_id
 * @property string|null $teacher_fullname
 * @property string|null $hos_comment
 * @property string|null $hos_id
 * @property string|null $hos_fullname
 * @property string|null $computed_midterm
 * @property string|null $computed_endterm
 * @property string $status
 * @property string $result_type
 * @property string|null $performance_remark
 * @property-read  Collection<int, StudentScore> $studentScores
 * @property-read  Student $student
 * @property-read  Staff $results
 */
class Result extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'sch_id',
        'campus',
        'campus_type',
        'student_id',
        'student_fullname',
        'admission_number',
        'class_name',
        'period',
        'term',
        'session',
        'total',
        'grade',
        'remark',
        'total_subject',
        'total_student',
        'student_average',
        'class_average',
        'percent_score',
        'results',
        'school_opened',
        'times_present',
        'times_absent',
        'affective_disposition',
        'psychomotor_skills',
        'teacher_comment',
        'teacher_id',
        'teacher_fullname',
        'hos_comment',
        'hos_id',
        'hos_fullname',
        'computed_midterm',
        'computed_endterm',
        'status',
        'computed_midterm',
        'computed_endterm',
        'result_type',
        'performance_remark',
    ];

    protected $casts = [
        'results' => 'array',
        'affective_disposition' => 'array',
        'psychomotor_skills' => 'array',
    ];

    public static function createOne($staff, $data, $hos)
    {
        $create = new self;

        $create->sch_id = $staff->sch_id;
        $create->campus = $staff->campus;
        $create->campus_type = $staff->campus_type;
        $create->student_id = $data->student_id;
        $create->student_fullname = $data->student_fullname;
        $create->admission_number = $data->admission_number;
        $create->class_name = $data->class_name;
        $create->period = $data->period;
        $create->term = $data->term;
        $create->session = $data->session;
        $create->school_opened = $data->school_opened;
        $create->times_present = $data->times_present;
        $create->times_absent = $data->times_absent;
        $create->performance_remark = $data->performance_remark;
        $create->teacher_comment = $data->teacher_comment;
        $create->teacher_id = $data->teacher_id;
        $create->teacher_fullname = $staff->surname.' '.$staff->firstname;
        $create->hos_comment = $data->hos_comment;
        $create->hos_id = $data->hos_id;
        $create->hos_fullname = ! empty($hos) ? "{$hos->surname} {$hos->firstname}" : null;
        $create->computed_endterm = 'true';
        $create->result_type = 'endterm';
        $create->status = ResultStatus::NOTRELEASED->value;
        $create->save();

        return $create;
    }

    public function results()
    {
        return $this->belongsTo(Staff::class);
    }

    public function studentScores(): HasMany
    {
        return $this->hasMany(StudentScore::class, 'result_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function affectiveDispositions()
    {
        return $this->hasMany(AffectiveDisposition::class, 'result_id');
    }

    public function psychomotorskill()
    {
        return $this->hasMany(PsychomotorSkill::class, 'result_id');
    }

    public function resultExtraCurriculars()
    {
        return $this->hasMany(ResultExtraCurricular::class, 'result_id');
    }

    public function abacus()
    {
        return $this->hasOne(Abacus::class, 'result_id');
    }

    public function psychomotorPerformances()
    {
        return $this->hasMany(PsychomotorPerformance::class, 'result_id');
    }

    public function pupilReports()
    {
        return $this->hasMany(PupilReport::class, 'result_id');
    }
}
