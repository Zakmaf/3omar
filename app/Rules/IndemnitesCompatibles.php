<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Deux indemnités qui ne se cumulent pas (#158) : la seconde ligne est refusée.
 * Les paires viennent de config('payroll.indemnites.*.exclut').
 */
class IndemnitesCompatibles implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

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
        $exclus = is_string($value) ? config("payroll.indemnites.{$value}.exclut", []) : [];
        $cle = explode('.', $attribute)[1] ?? '';

        foreach ((array) ($this->data['indemnites'] ?? []) as $rang => $ligne) {
            if ((string) $rang === $cle) {
                return;
            }

            $autre = is_array($ligne) ? ($ligne['type'] ?? null) : null;

            if (in_array($autre, $exclus, true)) {
                $fail(__('ui.allowances.incompatible', [
                    'a' => __("ui.allowances.types.{$autre}.label"),
                    'b' => __("ui.allowances.types.{$value}.label"),
                ]));

                return;
            }
        }
    }
}
