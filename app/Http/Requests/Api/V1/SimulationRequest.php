<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\PayrollValidation;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Validation commune aux deux simulations de l'API v1.
 *
 * Par défaut, un champ inconnu est ignoré : c'est le contrat v1. Un client peut
 * demander son rejet avec `Prefer: handling=strict` (RFC 7240, section 4.4, #301).
 */
abstract class SimulationRequest extends FormRequest
{
    /** Sens du calcul, tel que l'attend PayrollValidation::apiFields(). */
    abstract protected function mode(): string;

    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        return PayrollValidation::apiAttributes($this->rules());
    }

    /**
     * Un corps annoncé en JSON mais illisible serait lu comme une saisie vide :
     * le client recevrait un 422 sur un champ obligatoire qu'il a pourtant
     * envoyé. Le contenu reçu n'est jamais repris dans la réponse.
     */
    protected function prepareForValidation(): void
    {
        $corps = $this->getContent();

        if (! $this->isJson() || trim($corps) === '' || json_validate($corps)) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'type' => 'about:blank',
            'title' => 'Bad Request',
            'status' => 400,
            'detail' => 'The request body is not valid JSON.',
        ], 400));
    }

    /**
     * En mode strict, chaque champ inconnu s'ajoute aux autres erreurs sous son
     * chemin JSON. Sa valeur n'est jamais reprise.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        if (! $this->estStrict()) {
            return [];
        }

        return [function (Validator $validator): void {
            foreach (PayrollValidation::champsInconnus($this->all(), $this->mode()) as $chemin) {
                $validator->errors()->add($chemin, "The {$chemin} field is not accepted by this endpoint.");
            }
        }];
    }

    /**
     * En-têtes de la réponse : la préférence honorée est confirmée au client.
     *
     * @return array<string, string>
     */
    public function enTetesDeReponse(): array
    {
        return $this->estStrict() ? ['Preference-Applied' => 'handling=strict'] : [];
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
        ], 422, $this->enTetesDeReponse()));
    }

    /**
     * Vrai si la première préférence `handling` vaut `strict`. La RFC 7240 ne
     * retient que la première occurrence d'une préférence, sans tenir compte de
     * la casse de son nom.
     */
    private function estStrict(): bool
    {
        foreach (HeaderUtils::split(implode(',', $this->headers->all('prefer')), ',;=') as $preference) {
            if (strtolower($preference[0][0] ?? '') === 'handling') {
                return strtolower($preference[0][1] ?? '') === 'strict';
            }
        }

        return false;
    }
}
