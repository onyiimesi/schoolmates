<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffLoginDetailsResource extends JsonResource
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
                'designation_id' => (string) $this->designation_id,
                'surname' => (string) $this->surname,
                'firstname' => (string) $this->firstname,
                'middlename' => (string) $this->middlename,
                'username' => (string) $this->username,
                'pass_word' => (string) $this->pass_word,
                'class_assigned' => (string) $this->class_assigned,
                'teacher_type' => (string) $this->teacher_type,
                'subjects' => $this->subjectTeachers->flatMap(fn ($item) => $item->subject),
            ],
        ];
    }
}
