<?php

namespace App\Http\Resources;

use App\Models\Staff;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class MidTermResultResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $auth = Auth::user();

        $signature = Staff::where('sch_id', $auth->sch_id)
            ->where('campus', $auth->campus)
            ->whereClass('class_assigned', $this->class_name)
            ->where('teacher_type', 'class teacher')
            ->get();

        return [
            'id' => (string) $this->id,
            'attributes' => [
                'student_id' => (string) $this->student_id,
                'student_fullname' => (string) $this->student_fullname,
                'admission_number' => (string) $this->admission_number,
                'class_name' => (string) normalizeClassName($this->class_name),
                'period' => (string) $this->period,
                'term' => (string) $this->term,
                'session' => (string) $this->session,
                'result_type' => (string) $this->result_type,
                'results' => $this->studentScores
                    ->filter(fn ($score) => $score->score != 0)
                    ->map(fn ($score) => [
                        'subject' => $score->subject,
                        'score' => $score->score,
                    ])
                    ->toArray(),
                'computed_midterm' => (string) $this->computed_midterm,
                'teacher_comment' => (string) $this->teacher_comment,
                'teachers' => $signature->map(fn ($teacher) => [
                    'name' => "{$teacher->surname} {$teacher->firstname}",
                    'signature' => $teacher->signature,
                ])->toArray(),
                'status' => (string) $this->status,
            ],
        ];
    }
}
