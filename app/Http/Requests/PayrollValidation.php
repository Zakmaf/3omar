<?php

namespace App\Http\Requests;

use App\Rules\CategorieFraisProSupportee;
use App\Rules\IndemnitesCompatibles;
use App\Rules\TauxSelonUnite;
use App\Services\ExercicesFiscaux;
use App\Services\ModeAmo;
use App\Services\UniteCotisation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PayrollValidation
{
    /**
     * Bornes techniques de saisie (#167), pas des valeurs réglementaires : elles
     * écartent les entrées absurdes avant le moteur. Taux en pourcentage, montants
     * mensuels en MAD (même plafond que salaire_base et net_cible).
     */
    public const TAUX_MAX = 100;

    public const MONTANT_MAX = 10000000;

    public static function commonRules(): array
    {
        return [
            'nb_annees_anciennete' => 'nullable|integer|min:0|max:50',
            'prime_bilan' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'prime_rendement' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'autres_primes' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            // Catégorie connue, puis calculable dans l'exercice demandé (#282).
            'type_frais_pro' => ['required', 'in:commun,journaliste,artiste', new CategorieFraisProSupportee],
            'nb_enfants' => 'nullable|integer|min:0|max:20',
            'conjoint_charge' => 'nullable|boolean',
            'cimr_taux' => 'nullable|numeric|min:0|max:'.self::TAUX_MAX,
            'cimr_taux_employeur' => 'nullable|numeric|min:0|max:'.self::TAUX_MAX,
            'amo_mode' => ['nullable', 'string', Rule::in(ModeAmo::cases())],
            'amo_taux_salarie_personnalise' => 'nullable|boolean',
            'amo_taux_salarie' => 'required_if:amo_mode,personnalise|nullable|numeric|min:0|max:'.self::TAUX_MAX,
            // Sans effet hors du mode sans_prelevement (#159).
            'amo_exoneration_partielle' => 'nullable|boolean',
            'retraite_complementaire_mensuel' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'rc_mode' => ['nullable', 'string', Rule::in(['paie', 'paie_sans_deduction', 'hors_paie'])],
            'rc_part_employeur' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            // Montant en MAD ou pourcentage selon l'unité (#210).
            'mutuelle_salarie' => static::cotisationRules('mutuelle_salarie_unite'),
            'mutuelle_salarie_unite' => static::uniteRules(),
            'prevoyance_salarie' => static::cotisationRules('prevoyance_salarie_unite'),
            'prevoyance_salarie_unite' => static::uniteRules(),
            'prevoyance_deductible' => 'nullable|boolean',
            'mutuelle_patronale' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'assurance_at_taux' => static::cotisationRules('assurance_at_unite'),
            'assurance_at_unite' => static::uniteRules(),
            'assurance_rc_pro' => static::cotisationRules('assurance_rc_pro_unite'),
            'assurance_rc_pro_unite' => static::uniteRules(),
            'retenues_exonerees_ir' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'retenues_imposees_ir' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'jours_travailles' => 'nullable|integer|min:1|max:31',
            'heures_sup' => 'nullable|array|max:10',
            'heures_sup.*.type' => 'required_with:heures_sup.*.nb_heures|in:semaine_diurne,semaine_nocturne,repos_diurne,repos_nocturne',
            'heures_sup.*.nb_heures' => 'nullable|numeric|min:0|max:744',
            'indemnites' => 'nullable|array|max:10',
            'indemnites.*.type' => ['required_with:indemnites.*.montant', 'distinct', Rule::in(array_keys(config('payroll.indemnites'))), new IndemnitesCompatibles],
            'indemnites.*.montant' => 'nullable|numeric|min:0|max:1000000',
            // Aides sociales ponctuelles : cumul de l'année avant ce mois (#54).
            'aides_sociales_deja_versees' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'avantages_cnss' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX,
            'exercice' => static::exerciceRules(),
        ];
    }

    /** @return list<mixed> */
    private static function cotisationRules(string $champUnite): array
    {
        return ['nullable', 'numeric', 'min:0', 'max:'.self::MONTANT_MAX, new TauxSelonUnite($champUnite)];
    }

    /** @return list<mixed> */
    private static function uniteRules(): array
    {
        return ['nullable', 'string', Rule::in([UniteCotisation::MAD, UniteCotisation::PCT])];
    }

    /**
     * Soumission du formulaire web : un exercice absent, null ou blanc devient
     * l'exercice par défaut AVANT la validation, pour que le lien partagé le
     * porte. Une valeur présente, même malformée, est jugée par exerciceRules().
     */
    public static function normaliserExercice(Request $request): void
    {
        $exercices = app(ExercicesFiscaux::class);

        if ($exercices->estAbsent($request->input('exercice'))) {
            $request->merge(['exercice' => $exercices->defaut()]);
        }
    }

    /**
     * Exercice fiscal facultatif (#281). Absent ou null : exercice par défaut.
     * Bornes : exercices déclarés dans config('payroll.exercices'). Un exercice
     * retiré est donc refusé, comme un exercice déclaré mais non calculable
     * (trajectoire du barème seule, 2028 à 2031), selon la même règle que le
     * moteur.
     */
    public static function exerciceRules(): array
    {
        $annees = app(ExercicesFiscaux::class)->declares();

        return [
            'nullable', 'integer', 'min:'.min($annees), 'max:'.max($annees),
            function (string $attribute, mixed $value, \Closure $fail): void {
                $erreur = app(ExercicesFiscaux::class)->erreur($value);

                if ($erreur !== null) {
                    $fail($erreur);
                }
            },
        ];
    }

    public static function brutVersNetRules(): array
    {
        return array_merge(
            ['salaire_base' => ['required', 'numeric', 'min:0', 'max:'.self::MONTANT_MAX]],
            static::commonRules(),
            ['autres_retenues' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX],
        );
    }

    public static function netVersBrutRules(): array
    {
        return array_merge(
            ['net_cible' => ['required', 'numeric', 'min:0.01', 'max:'.self::MONTANT_MAX]],
            static::commonRules(),
            ['autres_retenues' => 'nullable|numeric|min:0|max:'.self::MONTANT_MAX],
        );
    }

    public static function webRules(string $mode): array
    {
        return array_merge(
            [
                'mode' => ['nullable', Rule::in(['gross_to_net', 'net_to_gross'])],
                'salaire_base' => [
                    Rule::excludeIf($mode !== 'gross_to_net'),
                    Rule::requiredIf($mode === 'gross_to_net'),
                    'nullable', 'numeric', 'min:0', 'max:'.self::MONTANT_MAX,
                ],
                'net_cible' => [
                    Rule::excludeIf($mode !== 'net_to_gross'),
                    Rule::requiredIf($mode === 'net_to_gross'),
                    'nullable', 'numeric', 'min:0.01', 'max:'.self::MONTANT_MAX,
                ],
            ],
            static::commonRules(),
            [
                'rc_part_employeur_inconnu' => 'nullable|boolean',
                'cimr_taux_employeur_inconnu' => 'nullable|boolean',
                'mutuelle_patronale_inconnu' => 'nullable|boolean',
                'assurance_at_taux_inconnu' => 'nullable|boolean',
                'assurance_rc_pro_inconnu' => 'nullable|boolean',
            ],
        );
    }

    public static function webMessages(): array
    {
        return [
            'salaire_base.required' => __('ui.validation.base_required'),
            'salaire_base.min' => __('ui.validation.base_positive'),
            'net_cible.required' => __('ui.validation.net_target_required'),
            'net_cible.min' => __('ui.validation.net_target_positive'),
            'type_frais_pro.in' => __('ui.validation.category_invalid'),
            'indemnites.*.type.distinct' => __('ui.validation.allowance_distinct'),
        ];
    }

    /**
     * Noms lisibles des champs de ligne du formulaire web (#57). Le numéro suit
     * l'ordre des lignes envoyées, donc l'affichage, et non leur clé : après une
     * suppression, les clés 0 et 2 restent telles quelles pour que chaque erreur
     * reste rattachée à sa ligne, mais la seconde est annoncée « ligne 2 ».
     */
    public static function webAttributes(array $input): array
    {
        $libelles = trans('validation.attributes');
        if (! is_array($libelles)) {
            return [];
        }

        $attributes = [];
        foreach (['heures_sup' => ['type', 'nb_heures'], 'indemnites' => ['type', 'montant']] as $rubrique => $champs) {
            if (! is_array($input[$rubrique] ?? null)) {
                continue;
            }
            foreach (array_keys($input[$rubrique]) as $rang => $cle) {
                foreach ($champs as $champ) {
                    $modele = $libelles["{$rubrique}.*.{$champ}"] ?? null;
                    if (is_string($modele)) {
                        $attributes["{$rubrique}.{$cle}.{$champ}"] = str_replace(':position', (string) ($rang + 1), $modele);
                    }
                }
            }
        }

        return $attributes;
    }

    /**
     * Bornes des messages du formulaire web, milliers séparés par une espace
     * insécable : « 10 000 000 ». Quatre chiffres restent groupés, car une borne
     * peut être une année. L'API garde ses messages bruts.
     */
    public static function formaterBornes(Validator $validator): void
    {
        foreach (['min', 'max'] as $regle) {
            $validator->addReplacer($regle, function (string $message, string $attribute, string $rule, array $parameters) use ($regle): string {
                $borne = (string) $parameters[0];

                return str_replace(':'.$regle, ctype_digit($borne) && strlen($borne) > 4 ? number_format((int) $borne, 0, ',', "\u{00A0}") : $borne, $message);
            });
        }
    }

    /**
     * Noms de champs des messages de l'API (#187) : la clé JSON du contrat, index
     * compris (heures_sup.0.type), plutôt que le libellé lisible du formulaire web.
     */
    public static function apiAttributes(array $rules): array
    {
        $attributes = [];

        foreach (array_keys($rules) as $field) {
            $attributes[$field] = str_replace('*', ':index', $field);
        }

        return $attributes;
    }

    public static function commonFields(): array
    {
        return [
            'nb_annees_anciennete',
            'prime_bilan', 'prime_rendement', 'autres_primes',
            'type_frais_pro', 'nb_enfants', 'conjoint_charge',
            'cimr_taux', 'cimr_taux_employeur',
            'amo_mode',
            'amo_taux_salarie_personnalise', 'amo_taux_salarie', 'amo_exoneration_partielle',
            'retraite_complementaire_mensuel', 'rc_mode', 'rc_part_employeur',
            'mutuelle_salarie', 'mutuelle_salarie_unite', 'mutuelle_patronale',
            'prevoyance_salarie', 'prevoyance_salarie_unite', 'prevoyance_deductible',
            'assurance_at_taux', 'assurance_at_unite',
            'assurance_rc_pro', 'assurance_rc_pro_unite',
            'retenues_exonerees_ir', 'retenues_imposees_ir',
            'heures_sup', 'indemnites', 'aides_sociales_deja_versees',
            'jours_travailles',
            'avantages_cnss',
            'exercice',
        ];
    }

    public static function apiFields(string $mode): array
    {
        $primary = $mode === 'net_to_gross' ? 'net_cible' : 'salaire_base';

        return array_merge([$primary], static::commonFields(), ['autres_retenues']);
    }

    /**
     * Chemins JSON des entrées que l'API ne lit pas (#301) : champ racine absent
     * de apiFields(), clé absente des règles d'une ligne répétable, ou ligne qui
     * n'est pas un objet. Les clés illisibles en UTF-8 sont nettoyées pour que la
     * réponse JSON reste possible.
     *
     * @param  array<array-key, mixed>  $saisie
     * @return list<string>
     */
    public static function champsInconnus(array $saisie, string $mode): array
    {
        $inconnus = array_keys(array_diff_key($saisie, array_flip(static::apiFields($mode))));

        foreach (static::champsDeLigne() as $rubrique => $champs) {
            if (! is_array($saisie[$rubrique] ?? null)) {
                continue;
            }

            foreach ($saisie[$rubrique] as $cle => $ligne) {
                $inconnues = is_array($ligne) ? array_keys(array_diff_key($ligne, array_flip($champs))) : [null];

                foreach ($inconnues as $champ) {
                    $inconnus[] = implode('.', array_filter([$rubrique, $cle, $champ], fn ($partie): bool => $partie !== null));
                }
            }
        }

        return array_map(fn (int|string $chemin): string => mb_scrub((string) $chemin, 'UTF-8'), $inconnus);
    }

    /**
     * Champs de chaque ligne répétable, lus dans les règles `rubrique.*.champ`.
     *
     * @return array<string, list<string>>
     */
    private static function champsDeLigne(): array
    {
        $champs = [];

        foreach (array_keys(static::commonRules()) as $regle) {
            if (preg_match('/^(\w+)\.\*\.(\w+)$/', $regle, $parties) === 1) {
                $champs[$parties[1]][] = $parties[2];
            }
        }

        return $champs;
    }

    public static function webFields(): array
    {
        return array_merge(
            ['mode', 'salaire_base', 'net_cible'],
            static::commonFields(),
            [
                'cimr_taux_employeur_inconnu',
                'rc_part_employeur_inconnu',
                'mutuelle_patronale_inconnu',
                'assurance_at_taux_inconnu',
                'assurance_rc_pro_inconnu',
            ],
        );
    }
}
