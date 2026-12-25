<?php

namespace Tests\Feature;

use App\Http\Requests\PayrollValidation;
use App\Services\SimulationCodec;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La comparaison nomme, dans la langue active, chaque saisie qui diffère sans
 * figurer parmi les lignes modifiées du tableau.
 */
class ComparaisonSaisiesTest extends TestCase
{
    /** Saisies que l'interface web transmet, sans ligne dans le tableau de comparaison. */
    private const SAISIES_AVANCEES = [
        'prime_bilan' => 100, 'prime_rendement' => 100, 'cimr_taux_employeur' => 5, 'rc_part_employeur' => 100,
        'mutuelle_patronale' => 100, 'assurance_at_taux' => 1, 'assurance_rc_pro' => 100, 'retenues_exonerees_ir' => 100,
        'retenues_imposees_ir' => 100, 'jours_travailles' => 20, 'avantages_cnss' => 100, 'cimr_taux_employeur_inconnu' => 1,
        'rc_part_employeur_inconnu' => 1, 'mutuelle_patronale_inconnu' => 1, 'assurance_at_taux_inconnu' => 1, 'assurance_rc_pro_inconnu' => 1,
    ];

    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    #[DataProvider('langues')]
    public function test_chaque_saisie_avancee_est_nommee_dans_la_langue_active(string $langue): void
    {
        foreach (self::SAISIES_AVANCEES as $champ => $valeur) {
            $texte = $this->autresSaisies([], [$champ => $valeur], $langue);

            $this->assertSame(trans("validation.attributes.{$champ}", [], $langue), $texte, "{$langue} {$champ}");
            $this->assertStringNotContainsString($champ, $texte);
        }
    }

    /** Tout champ transmis par le formulaire peut différer : il lui faut un libellé partout. */
    #[DataProvider('langues')]
    public function test_chaque_champ_du_formulaire_a_un_libelle(string $langue): void
    {
        foreach (PayrollValidation::webFields() as $champ) {
            $libelle = trans('validation.attributes', [], $langue)[$champ] ?? null;

            $this->assertIsString($libelle, "{$langue} : {$champ} sans libellé.");
            $this->assertStringNotContainsString('_', $libelle);
        }
    }

    public function test_une_saisie_avancee_est_signalee_meme_si_une_autre_ligne_change(): void
    {
        $this->assertSame('avantages CNSS exonérés', $this->autresSaisies([], ['salaire_base' => 13000, 'avantages_cnss' => 500]));
    }

    public function test_une_saisie_deja_visible_dans_le_tableau_n_est_pas_repetee(): void
    {
        $this->assertNull($this->autresSaisies([], ['salaire_base' => 13000, 'nb_enfants' => 2, 'conjoint_charge' => 1]));
        $this->assertNull($this->autresSaisies(
            [],
            ['retraite_complementaire_mensuel' => 500, 'rc_mode' => 'paie', 'indemnites' => [['type' => 'transport', 'montant' => 300]]],
        ));
        $this->assertNull($this->autresSaisies([], ['mode' => 'net_to_gross', 'salaire_base' => null, 'net_cible' => 9000]));
    }

    /**
     * Le tableau montre un total : deux indemnités de même montant exonéré y sont
     * identiques alors que la saisie diffère.
     */
    public function test_une_ligne_du_tableau_sans_ecart_visible_laisse_signaler_la_saisie(): void
    {
        $this->assertSame('indemnités', $this->autresSaisies(
            ['indemnites' => [['type' => 'transport', 'montant' => 200]]],
            ['salaire_base' => 13000, 'indemnites' => [['type' => 'salissure', 'montant' => 200]]],
        ));
    }

    /** Un choix par défaut explicite et son absence décrivent la même simulation. */
    public function test_une_valeur_par_defaut_explicite_n_est_pas_un_ecart(): void
    {
        $this->assertNull($this->autresSaisies([], [
            'salaire_base' => 13000, 'amo_mode' => 'standard', 'jours_travailles' => 26, 'rc_mode' => 'paie',
        ]));
    }

    /** Une unité compte si elle change le montant ; une prévoyance non déductible reste signalée (#210). */
    public function test_les_unites_et_la_deduction_ne_sont_signalees_que_si_elles_changent_le_calcul(): void
    {
        $this->assertNull($this->autresSaisies([], [
            'salaire_base' => 13000, 'mutuelle_salarie_unite' => 'pct', 'prevoyance_salarie_unite' => 'mad',
            'prevoyance_deductible' => '0', 'assurance_at_unite' => 'pct', 'assurance_rc_pro_unite' => 'pct',
        ]));
        $this->assertSame('unité de l’assurance accident du travail', $this->autresSaisies(
            ['assurance_at_taux' => 1],
            ['assurance_at_taux' => 1, 'assurance_at_unite' => 'mad'],
        ));
        $this->assertSame('risque couvert par la prévoyance', $this->autresSaisies(
            ['prevoyance_salarie' => 0.3],
            ['prevoyance_salarie' => 0.3, 'prevoyance_deductible' => '0'],
        ));
    }

    /** Texte des saisies signalées sous le tableau, null si la page n'en signale aucune. */
    private function autresSaisies(array $a, array $b, string $langue = 'fr'): ?string
    {
        $codec = app(SimulationCodec::class);
        $commun = ['mode' => 'gross_to_net', 'salaire_base' => 12000, 'type_frais_pro' => 'commun'];
        $html = $this->withSession(['locale' => $langue])->get(route('calculator.comparer', [
            'a' => $codec->encode(array_merge($commun, $a)),
            'b' => $codec->encode(array_merge($commun, $b)),
        ]))->assertOk()->getContent();

        if (preg_match('~<span[^>]*data-autres-saisies[^>]*>(.*?)</span>~s', $html, $trouve) !== 1) {
            $this->assertStringNotContainsString(e(trans('ui.comparison.inputs_advanced_diff', [], $langue)), $html);

            return null;
        }

        return html_entity_decode(trim($trouve[1]), ENT_QUOTES);
    }
}
