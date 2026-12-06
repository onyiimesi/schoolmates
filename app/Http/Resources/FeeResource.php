<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeResource extends JsonResource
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
                'feetype' => (string) $this->feetype,
                'amount' => (string) $this->amount,
                'term' => (string) $this->term,
                'session' => (string) $this->session,
                'period' => (string) $this->period,
                'fee_status' => (string) $this->fee_status,
                'category' => (string) $this->category,
                'is_general' => $this->campus === 'General',
            ],
        ];
    }
}
