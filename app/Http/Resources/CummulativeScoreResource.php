<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CummulativeScoreResource extends JsonResource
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
            'subject' => $this['subject'],
            'First Term' => $this['First Term'],
            'Second Term' => $this['Second Term'],
            'Third Term' => $this['Third Term'],
            'Total Score' => $this['Total Score'],
            'Average Score' => $this['Average Score'],
            'Remark' => $this['Remark'],
            'Rank' => $this['Rank'],
            'Class Average' => $this['Class Average'],
            'Highest' => $this['Highest'],
            'Lowest' => $this['Lowest'],
        ];
    }
}
