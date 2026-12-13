<?php

namespace App\Http\Controllers;

use App\Services\ExercicesFiscaux;

class TrustController extends Controller
{
    public function index(ExercicesFiscaux $exercicesFiscaux)
    {
        $money = fn ($amount, $suffix = ' MAD/mois') => number_format($amount, 0, ',', ' ').$suffix;
        $pct = fn ($taux) => rtrim(rtrim(number_format($taux * 100, 2, ',', ' '), '0'), ',').'%';

        // Règles IR des nouvelles simulations (#349) : barème, frais
        // professionnels et charges de famille lus dans le profil 2027, jamais
        // recopiés dans les traductions. Les valeurs 2026 restent décrites par
        // la provenance de chaque exercice et la trajectoire.
        $nouvelles = $exercicesFiscaux->nouvellesSimulations();
        $bareme = $exercicesFiscaux->parametre($nouvelles, 'ir_baremes');
        $tauxBareme = array_column($bareme, 'taux');
        $fraisPro = $exercicesFiscaux->parametre($nouvelles, 'frais_pro');
        $charges = $exercicesFiscaux->chargesFamille($nouvelles);
        $referenceNouvelles = $exercicesFiscaux->referenceFiscale($nouvelles);
        $referenceIr = (string) $referenceNouvelles['reference_ir'];
        $verificationLf = '2026-12';

        // Lignes IR datées (revue de la PR 352) : l'exercice et le statut de
        // sa source figurent sur chacune, pour qu'aucune valeur 2027 ne soit
        // lue comme la loi en vigueur. Les autres lignes restent inchangées.
        $statutNouvelles = (string) $referenceNouvelles['statut'];
        $ligneDatee = fn (string $ligne): array => [
            'ligne' => $ligne,
            'exercice' => $nouvelles,
            'statut' => $statutNouvelles,
            'statut_libelle' => __('ui.trust.matrix_year_status.'.$statutNouvelles, ['exercice' => $nouvelles]),
        ];

        $matrix = [
            [
                'rule' => __('ui.trust.matrix_rows.cnss_employee.rule'),
                'taux' => config('payroll.cnss.taux') * 100 .'%',
                'plafond' => $money(config('payroll.cnss.plafond')),
                'source' => 'Dahir 1-72-184',
                'derniere_verification' => '2025-10',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.cnss_employer.rule'),
                'taux' => config('payroll.cnss.taux_patronal') * 100 .'%',
                'plafond' => $money(config('payroll.cnss.plafond')),
                'source' => 'Dahir 1-72-184',
                'derniere_verification' => '2025-10',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.amo_employee.rule'),
                'taux' => config('payroll.amo.taux') * 100 .'%',
                'plafond' => __('ui.trust.matrix_rows.no_ceiling'),
                'source' => 'Loi 65-00',
                'derniere_verification' => '2025-10',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.amo_employer.rule'),
                'taux' => config('payroll.amo.taux_patronal') * 100 .'%',
                'plafond' => __('ui.trust.matrix_rows.no_ceiling'),
                'source' => 'Loi 65-00',
                'derniere_verification' => '2025-10',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            $ligneDatee('ir') + [
                'rule' => __('ui.trust.matrix_rows.ir_progressive.rule', ['exercice' => $nouvelles]),
                'taux' => __('ui.trust.matrix_rows.ir_progressive.value', ['min' => $pct(min($tauxBareme)), 'max' => $pct(max($tauxBareme))]),
                'plafond' => __('ui.trust.matrix_rows.ir_progressive.ceiling', ['count' => count($bareme)]),
                'source' => $referenceIr,
                'derniere_verification' => $verificationLf,
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            $ligneDatee('frais_pro') + [
                'rule' => __('ui.trust.matrix_rows.professional_expenses.rule', ['exercice' => $nouvelles]),
                'taux' => __('ui.trust.matrix_rows.professional_expenses.value', ['rate' => $pct($fraisPro['taux'] ?? 0)]),
                'plafond' => $money($exercicesFiscaux->plafondFraisProMensuel($nouvelles)),
                'source' => (string) ($fraisPro['reference'] ?? 'Art. 59-I CGI'),
                'derniere_verification' => $verificationLf,
                'confiance' => 'high',
                'couverture' => 'partial',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.seniority_bonus.rule'),
                'taux' => __('ui.trust.matrix_rows.seniority_bonus.value'),
                'plafond' => __('ui.trust.matrix_rows.seniority_bonus.ceiling'),
                'source' => 'Art. 350 Code du Travail',
                'derniere_verification' => '2025-09',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.family_allowances.rule'),
                'taux' => config('payroll.allocations_familiales.taux_patronal') * 100 .'%',
                'plafond' => __('ui.trust.matrix_rows.no_ceiling'),
                'source' => 'Code du Travail',
                'derniere_verification' => '2025-09',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.tfp.rule'),
                'taux' => config('payroll.taxe_formation.taux_patronal') * 100 .'%',
                'plafond' => __('ui.trust.matrix_rows.no_ceiling'),
                'source' => 'Code du Travail',
                'derniere_verification' => '2025-09',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.cimr_employee.rule'),
                'taux' => __('ui.trust.matrix_rows.cimr_employee.value'),
                'plafond' => __('ui.trust.matrix_rows.no_ceiling'),
                'source' => 'Art. 28-III CGI',
                'derniere_verification' => '2025-09',
                'confiance' => 'medium',
                'couverture' => 'partial',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.exempt_allowances.rule'),
                'taux' => __('ui.trust.matrix_rows.exempt_allowances.value'),
                'plafond' => 'Arrêté 1314-25',
                'source' => 'BO n° 7443 (29/09/2025)',
                'derniere_verification' => '2025-10',
                'confiance' => 'medium',
                'couverture' => 'partial',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.smig.rule'),
                'taux' => number_format(config('payroll.smig.horaire'), 2, ',', ' ').' MAD/h',
                'plafond' => $money(config('payroll.smig.mensuel')),
                'source' => 'Décret 2.25.983',
                'derniere_verification' => '2026-01',
                'confiance' => 'high',
                'couverture' => 'full',
            ],
            $ligneDatee('charges_famille') + [
                'rule' => __('ui.trust.matrix_rows.family_charges.rule', ['exercice' => $nouvelles]),
                'taux' => number_format($charges['par_personne_annuel'], 0, ',', ' ').' MAD/pers./an',
                'plafond' => number_format($charges['plafond_annuel'], 0, ',', ' ').' MAD/an max',
                'source' => (string) ($charges['reference'] ?? 'Art. 74-I CGI'),
                'derniere_verification' => $verificationLf,
                'confiance' => 'high',
                // L'admissibilité des personnes à charge (art. 74-II) n'est pas contrôlée.
                'couverture' => 'partial',
            ],
            [
                'rule' => __('ui.trust.matrix_rows.complementary_retirement.rule'),
                'taux' => __('ui.trust.matrix_rows.complementary_retirement.value'),
                'plafond' => __('ui.trust.matrix_rows.complementary_retirement.ceiling', [
                    'pct' => config('payroll.retraite_complementaire.deduction_ir_max_pct') * 100,
                ]),
                'source' => config('payroll.retraite_complementaire.article'),
                'derniere_verification' => '2026-12',
                'confiance' => 'medium',
                'couverture' => 'partial',
            ],
        ];

        // Exercices fiscaux déclarés (#281), métadonnées brutes du profil : le
        // profil en vigueur et les projets datés, sans aucun barème.
        $exercices = array_map(fn (int $annee): array => [
            'exercice' => $annee,
            'reference' => $exercicesFiscaux->referenceFiscale($annee),
            'calculable' => $exercicesFiscaux->calculable($annee),
            'frais_pro_projet' => $this->fraisProProjet($exercicesFiscaux, $annee),
        ], $exercicesFiscaux->declares());

        // Trajectoire des barèmes (#349) : composant public, sans saisie.
        $trajectoire = $exercicesFiscaux->trajectoire();

        return view('trust.index', compact('matrix', 'exercices', 'trajectoire'));
    }

    /**
     * Frais professionnels à taux unique d'un exercice calculable (#282) :
     * taux, plafond annuel et référence lus dans config/payroll.php. Null pour
     * la forme par seuil de 2026 (déjà décrite par l'archive) et pour un profil
     * sans frais professionnels complets.
     *
     * @return array{rate: string, cap: string, reference: string}|null
     */
    private function fraisProProjet(ExercicesFiscaux $exercicesFiscaux, int $annee): ?array
    {
        $fraisPro = $exercicesFiscaux->parametre($annee, 'frais_pro');

        if (! $exercicesFiscaux->fraisProComplets($fraisPro)
            || ! $exercicesFiscaux->fraisProTauxUnique($fraisPro)) {
            return null;
        }

        return [
            'rate' => rtrim(rtrim(number_format($fraisPro['taux'] * 100, 2, ',', ' '), '0'), ','),
            'cap' => number_format($fraisPro['plafond_annuel'], 0, ',', ' '),
            'reference' => (string) ($fraisPro['reference'] ?? ''),
        ];
    }
}
