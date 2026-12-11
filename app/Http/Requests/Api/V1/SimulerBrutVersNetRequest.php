<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\PayrollValidation;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SimulerBrutVersNetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Nouvelle requête sans exercice (absent, null ou blanc) : exercice des
     * nouvelles simulations (2027, #349), inscrit avant la validation pour que
     * catégories et provenance soient jugées sous le même exercice.
     */
    protected function prepareForValidation(): void
    {
        PayrollValidation::normaliserNouvelleSimulation($this);
    }

    public function rules(): array
    {
        return PayrollValidation::brutVersNetRules();
    }

    public function attributes(): array
    {
        return PayrollValidation::apiAttributes($this->rules());
    }

    protected function failedValidation(Validator $validator): void
    {
        $errors = $validator->errors();
        $firstMessage = $errors->first();

        throw new HttpResponseException(response()->json([
            'type' => 'about:blank',
            'title' => 'Unprocessable Content',
            'status' => 422,
            'detail' => $firstMessage,
            'errors' => $errors->toArray(),
        ], 422));
    }
}
