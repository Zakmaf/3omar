<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\PayrollValidation;

class SimulerNetVersBrutRequest extends SimulationRequest
{
    public function rules(): array
    {
        return PayrollValidation::netVersBrutRules();
    }

    protected function mode(): string
    {
        return 'net_to_gross';
    }
}
