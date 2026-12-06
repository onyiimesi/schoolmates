<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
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
                'term' => (string) $this->term,
                'session' => (string) $this->session,
                'period' => (string) $this->period,
                'chart_account_id' => $this->chart_account_id !== null ? (string) $this->chart_account_id : null,
                'bank_id' => (int) $this->bank_id,
                'bank_name' => (string) $this->bank_name,
                'account_name' => (string) $this->account_name,
                'student_id' => (string) $this->student_id,
                'student_fullname' => (string) $this->student_fullname,
                'admission_number' => $this->invoice->admission_number,
                'class' => $this->invoice->class,
                'payment_method' => (string) $this->payment_method,
                'amount_paid' => (string) $this->amount_paid,
                'total_amount' => (string) $this->total_amount,
                'amount_due' => (string) $this->amount_due,
                'invoice_number' => $this->invoice->invoice_no,
                'type' => (string) $this->type,
                'status' => (string) $this->status,
            ],
        ];
    }
}
