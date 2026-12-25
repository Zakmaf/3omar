<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\PayrollValidation;

class SimulerBrutVersNetRequest extends SimulationRequest
{
    public function rules(): array
    {
        return PayrollValidation::brutVersNetRules();
    }

    protected function mode(): string
    {
        return 'gross_to_net';
    }
}
