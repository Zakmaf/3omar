<?php

namespace Tests\Unit;

use App\Services\GainFiscal2027;
use App\Services\PayrollCalculatorService;
use Tests\TestCase;

/**
 * Comparateur 2026 > 2027 à brut constant : effet des charges de famille
 * (issue #349), en complément de GainFiscal2027Test et GainFiscal2027CasTest.
 *
 * Contrat attendu de GainFiscal2027::comparer() :
 * - decomposition.ordre vaut ['bareme', 'frais_pro', 'charges_famille'] :
 *   chaque étape change une seule règle, dans cet ordre, depuis 2026 jusqu'à
 *   2027 ;
 * - decomposition.charges_famille est la différence de deux nets produits par
 *   le moteur réel (barème et frais professionnels 2027 déjà appliqués,
 *   réduction 2026 puis réduction 2027), via des profils intermédiaires
 *   explicitement contre-factuels, sans exercice ni mutation de
 *   config('payroll') ;
 * - les trois parts et le gain sont arrondis au centime et leur somme vaut le
 *   gain au centime ; l'effet des charges de famille n'est jamais attribué au
 *   barème ni aux frais professionnels ;
 * - net cible : une seule résolution, sous 2026, quel que soit l'exercice par
 *   défaut des nouvelles simulations ; le brut trouvé est figé.
 *
 * Données synthétiques. Chaque hypothèse sur un montant est vérifiée comme
 * prémisse sur le résultat réel du moteur.
 *
 * Statut attendu au prochain run : ROUGE (ordre à deux étapes, part
 * charges_famille absente, réduction 2027 identique à 2026).
 */
class GainFiscal2027ChargesFamilleTest extends TestCase
{
    private const ORDRE = ['bareme', 'frais_pro', 'charges_famille'];

    private function service(): GainFiscal2027
    {
        return app(GainFiscal2027::class);
    }

    private function saisie(float $salaire, int $enfants, bool $conjoint, array $extra = []): array
    {
        return array_merge([
            'mode' => 'gross_to_net',
            'salaire_base' => $salaire,
            'type_frais_pro' => 'commun',
            'nb_enfants' => $enfants,
            'conjoint_charge' => $conjoint ? 1 : 0,
        ], $extra);
    }

    private function assertDecompositionTroisEffets(array $r, string $contexte): void
    {
        $d = $r['decomposition'];

        $this->assertSame(self::ORDRE, $d['ordre'], "{$contexte} : ordre explicite à trois étapes");
        foreach (self::ORDRE as $part) {
            $this->assertArrayHasKey($part, $d, "{$contexte} : part {$part}");
            $this->assertIsFloat($d[$part], "{$contexte} : part {$part} en MAD");
        }

        $this->assertSame(
            round($r['projete']['salaire_net'] - $r['reference']['salaire_net'], 2),
            $r['gain']['net_mensuel'],
            "{$contexte} : gain = net 2027 - net 2026",
        );
        $this->assertSame(
            $r['gain']['net_mensuel'],
            round($d['bareme'] + $d['frais_pro'] + $d['charges_famille'], 2),
            "{$contexte} : somme des trois parts = gain, au centime",
        );
    }

    public function test_trois_effets_non_nuls_dont_charges_de_famille_pleines(): void
    {
        $configAvant = config('payroll');
        $r = $this->service()->comparer($this->saisie(11000, 2, true));

        // Prémisses lues sur le moteur.
        $this->assertSame(3, $r['reference']['nb_personnes']);
        $this->assertSame(150.0, $r['reference']['charges_famille'], 'Prémisse : réduction 2026, 3 x 600 / 12.');
        $this->assertSame(175.0, $r['projete']['charges_famille'], 'Réduction 2027, 3 x 700 / 12.');
        $this->assertFalse($r['reference']['fp_plafonne'], 'Prémisse : FP 2026 sous le plafond à 11 000.');
        $this->assertTrue($r['projete']['fp_plafonne'], 'Prémisse : FP 2027 plafonnés à 11 000.');
        $this->assertGreaterThanOrEqual(175.0, $r['projete']['ir_mensuel_brut'], 'Prémisse : IR brut 2027 couvre la réduction 2027.');

        $this->assertDecompositionTroisEffets($r, '11 000, 3 personnes');
        $d = $r['decomposition'];
        $this->assertGreaterThan(0.0, $d['bareme'], 'Part barème non nulle.');
        $this->assertGreaterThan(0.0, $d['frais_pro'], 'Part frais professionnels non nulle.');
        $this->assertSame(25.0, $d['charges_famille'], 'Part charges de famille : 175,00 - 150,00, entièrement imputée.');

        // Contre-factuels locaux : aucune écriture dans la configuration.
        $this->assertSame($configAvant, config('payroll'));
        $this->assertSame(2026, $r['reference']['exercice']);
        $this->assertSame(2027, $r['projete']['exercice']);
    }

    public function test_la_part_charges_de_famille_est_partiellement_absorbee_par_l_ir_nul(): void
    {
        $r = $this->service()->comparer($this->saisie(10000, 2, true));

        // Prémisses : l'IR brut 2027 se situe entre les deux réductions.
        $this->assertSame(150.0, $r['reference']['charges_famille']);
        $this->assertSame(175.0, $r['projete']['charges_famille']);
        $this->assertGreaterThan(150.0, $r['projete']['ir_mensuel_brut'], 'Prémisse : IR brut 2027 au-dessus de la réduction 2026.');
        $this->assertLessThan(175.0, $r['projete']['ir_mensuel_brut'], 'Prémisse : IR brut 2027 sous la réduction 2027.');
        $this->assertSame(0.0, $r['projete']['ir_net'], 'IR 2027 borné à zéro.');

        $this->assertDecompositionTroisEffets($r, '10 000, 3 personnes');
        $d = $r['decomposition'];

        // Moteur réel, pas une formule : seule la part d'IR effectivement
        // annulée est attribuée à la réduction, jamais les 25 MAD théoriques.
        $this->assertSame(round($r['projete']['ir_mensuel_brut'] - 150.0, 2), $d['charges_famille']);
        $this->assertGreaterThan(0.0, $d['charges_famille']);
        $this->assertLessThan(25.0, $d['charges_famille']);
        $this->assertGreaterThan(0.0, $d['bareme']);
        $this->assertGreaterThan(0.0, $d['frais_pro']);
    }

    public function test_sans_personne_a_charge_la_part_est_nulle_et_les_autres_inchangees(): void
    {
        $r = $this->service()->comparer($this->saisie(20000, 0, false));

        $this->assertDecompositionTroisEffets($r, '20 000 sans personne');
        $this->assertSame(500.0, $r['decomposition']['bareme'], 'Cas d\'acceptation #283 inchangé.');
        $this->assertSame(0.0, $r['decomposition']['frais_pro']);
        $this->assertSame(0.0, $r['decomposition']['charges_famille']);
        $this->assertSame(500.0, $r['gain']['net_mensuel']);
    }

    public function test_aucune_part_n_est_attribuee_quand_l_ir_2026_est_deja_nul(): void
    {
        $r = $this->service()->comparer($this->saisie(4000, 2, true));

        $this->assertSame(0.0, $r['reference']['ir_net'], 'Prémisse : IR 2026 nul à 4 000.');
        $this->assertDecompositionTroisEffets($r, '4 000, 3 personnes');
        $this->assertSame(0.0, $r['decomposition']['charges_famille'], 'Aucun gain fictif de réduction.');
        $this->assertTrue($r['gain']['aucun_gain_ir']);
    }

    /**
     * Net cible : une seule résolution sous 2026, pour une saisie historique
     * sans exercice comme pour une saisie 2026 explicite ; la réduction 2027
     * s'ajoute ensuite à brut figé.
     */
    public function test_net_cible_resolu_une_fois_en_2026_puis_effet_des_charges_a_brut_fige(): void
    {
        $espion = new class extends PayrollCalculatorService
        {
            /** @var list<mixed> */
            public array $exercicesResolus = [];

            public function resoudreDepuisNet(array $input): array
            {
                $this->exercicesResolus[] = $input['exercice'] ?? null;

                return parent::resoudreDepuisNet($input);
            }
        };
        $this->app->instance(PayrollCalculatorService::class, $espion);

        $base = ['mode' => 'net_to_gross', 'net_cible' => 12000, 'type_frais_pro' => 'commun', 'nb_enfants' => 1];

        $historique = app(GainFiscal2027::class)->comparer($base);
        $explicite = app(GainFiscal2027::class)->comparer($base + ['exercice' => 2026]);

        $this->assertSame([2026, 2026], $espion->exercicesResolus, 'Une résolution par comparaison, toujours sous 2026.');
        $this->assertSame(['exercice' => 2026, 'mode' => 'net_to_gross'], $historique['source'], 'Saisie sans exercice : source historique 2026.');
        $this->assertSame($historique['resolution'], $explicite['resolution']);
        $this->assertSame($historique['decomposition'], $explicite['decomposition']);

        $r = $historique;
        $this->assertTrue($r['resolution']['converge']);
        $this->assertSame($r['resolution']['salaire_base'], $r['projete']['input']['salaire_base'], 'Brut figé.');
        $this->assertSame(50.0, $r['reference']['charges_famille']);
        $this->assertSame(58.33, $r['projete']['charges_famille']);
        $this->assertGreaterThanOrEqual(58.33, $r['projete']['ir_mensuel_brut'], 'Prémisse : IR brut 2027 couvre la réduction.');

        $this->assertDecompositionTroisEffets($r, 'net cible 12 000, 1 enfant');
        $this->assertSame(8.33, $r['decomposition']['charges_famille'], '58,33 - 50,00.');
    }
}
