<?php

namespace App\Rules;

use App\Http\Requests\PayrollValidation;
use App\Services\UniteCotisation;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Une cotisation saisie en pourcentage ne dépasse pas 100 % (#210). */
class TauxSelonUnite implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private string $champUnite) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $unite = $this->data[$this->champUnite] ?? UniteCotisation::CHAMPS[$this->champUnite]['defaut'];

        if ($unite === UniteCotisation::PCT && is_numeric($value) && $value > PayrollValidation::TAUX_MAX) {
            $fail('validation.max.numeric')->translate(['max' => PayrollValidation::TAUX_MAX]);
        }
    }
}
