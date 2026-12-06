<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PreSchoolSubjectClassResource extends JsonResource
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
                // 'sch_id' => (string)$this->sch_id,
                // 'campus' => (string)$this->campus,
                // 'period' => (string)$this->period,
                // 'term' => (string)$this->term,
                // 'session' => (string)$this->session,
                'class' => (string) $this->class,
                'category' => (string) $this->category,
                'subjects' => (array) $this->subjects,
            ],
        ];
    }
}
