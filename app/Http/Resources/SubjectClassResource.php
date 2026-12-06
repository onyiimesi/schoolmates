<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubjectClassResource extends JsonResource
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
            'attributes' => [
                'campus' => (string) $this->campus,
                'class' => (string) $this->class_name,
                'subject' => $this->subjects->map(fn ($name) => [
                    'id' => $name->id,
                    'name' => $name->subject,
                ])->toArray(),
            ],
        ];
    }
}
