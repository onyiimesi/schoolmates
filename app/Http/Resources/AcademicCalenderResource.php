<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AcademicCalenderResource extends JsonResource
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
                'period' => (string) $this->period,
                'term' => (string) $this->term,
                'session' => (string) $this->session,
                'title' => (string) $this->title,
                'description' => (string) $this->description,
                'file' => (string) $this->file,
            ],
        ];
    }
}
