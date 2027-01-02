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
            $inconnus = PayrollValidation::champsInconnus($this->all(), $this->mode());

            foreach (array_merge($inconnus, $this->lignesTableauxVides()) as $chemin) {
                $validator->errors()->add($chemin, "The {$chemin} field is not accepted by this endpoint.");
            }
        }];
    }

    /**
     * Laravel convertit [] et {} en tableau vide. Relire le JSON uniquement
     * pour les distinguer, sans modifier la saisie ni les autres erreurs.
     *
     * @return list<string>
     */
    private function lignesTableauxVides(): array
    {
        if (! $this->isJson()) {
            return [];
        }

        $json = $this->getContent();
        $corps = json_decode($json);
        $clesPrefixees = json_last_error() === JSON_ERROR_INVALID_PROPERTY_NAME;
        if ($clesPrefixees) {
            // PHP refuse les propriétés commençant par NUL. Dans la copie de lecture,
            // préfixer U+0000 et U+0001 par U+0001 pour garder les clés distinctes.
            $copie = preg_replace('/([,{]\s*+")(?=\\\\u000[01])/', '$1\u0001', $json);
            $corps = json_decode($copie ?? '');
        }

        $chemins = [];
        foreach (['heures_sup', 'indemnites'] as $rubrique) {
            $lignes = $corps->{$rubrique} ?? null;
            if (! is_array($lignes) && ! is_object($lignes)) {
                continue;
            }

            foreach ($lignes as $cle => $ligne) {
                if ($ligne !== []) {
                    continue;
                }

                if ($clesPrefixees && str_starts_with((string) $cle, "\x01")) {
                    $cle = substr($cle, 1);
                }

                $chemins[] = "{$rubrique}.{$cle}";
            }
        }

        return $chemins;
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
