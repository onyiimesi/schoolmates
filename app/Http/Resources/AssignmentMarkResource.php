<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentMarkResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => (string) $this->id,
            'attributes' => [
                'sch_id' => (string) $this->sch_id,
                'campus' => (string) $this->campus,
                'period' => (string) $this->period,
                'term' => (string) $this->term,
                'session' => (string) $this->session,
                'student_id' => (string) $this->student_id,
                'subject_id' => $this->subject_class_id,
                'assignment_id' => (string) $this->assignment_id,
                'question_type' => (string) $this->question_type,
                'question' => (string) $this->question,
                'question_number' => (string) $this->question_number,
                'answer' => (string) $this->answer,
                'correct_answer' => (string) $this->correct_answer,
                'submitted' => (string) $this->submitted,
                'mark' => (string) $this->mark,
                'teacher_mark' => (string) $this->teacher_mark,
                'total_question' => (string) $this->assignment?->total_question,
                'question_mark' => (string) $this->assignment?->question_mark,
                'total_mark' => (string) $this->assignment?->total_mark,
                'week' => (string) $this->week,
            ],
        ];
    }
}
