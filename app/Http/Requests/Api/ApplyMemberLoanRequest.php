<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Cooperative\ApplyLoanRequest;
use Illuminate\Support\Arr;

class ApplyMemberLoanRequest extends ApplyLoanRequest
{
    public function rules(): array
    {
        return Arr::except(parent::rules(), 'first_due_date');
    }
}
