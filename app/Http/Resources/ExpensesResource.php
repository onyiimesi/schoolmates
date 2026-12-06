<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpensesResource extends JsonResource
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
                'fund_allocation_id' => $this->fund_allocation_id !== null ? (string) $this->fund_allocation_id : null,
                'chart_account_id' => $this->chart_account_id !== null ? (string) $this->chart_account_id : null,
                'expense_category' => (string) $this->expense_category,
                'bank_name' => (string) $this->bank_name,
                'account_name' => (string) $this->account_name,
                'payment_type' => (string) $this->payment_type,
                'beneficiary' => (string) $this->beneficiary,
                'transaction_id' => (string) $this->transaction_id,
                'amount' => (string) $this->amount,
                'purpose' => (string) $this->purpose,
            ],
        ];
    }
}
