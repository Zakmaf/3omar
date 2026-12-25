<?php

namespace Tests\Unit;

use App\Services\ExercicesFiscaux;
use Tests\TestCase;

/**
 * Structure, statuts et sources des profils d'exercice (issues #281, #349).
 *
 * Caractérise la configuration : 2027 est l'exercice par défaut ; 2027 à 2031
 * sont sourcés par la loi de finances n° 60-26 publiée au Bulletin officiel
 * n° 7568 bis du 11 décembre 2026 ; seul 2027 est un bulletin complet, 2028 à
 * 2031 une trajectoire du barème. Aucune date du jour n'intervient.
 */
class ExercicesProfilsTest extends TestCase
{
    private const CLES_COMMUNES = [
        'statut', 'source', 'reference_ir', 'periode',
        'date_effet_projetee', 'validation_legale', 'portee', 'ir_baremes', 'frais_pro', 'charges_famille',
    ];

    public function test_les_exercices_declares_et_l_exercice_par_defaut(): void
    {
        $exercices = app(ExercicesFiscaux::class);

        $this->assertSame([2027, 2028, 2029, 2030, 2031], $exercices->declares());
        $this->assertSame(2027, $exercices->defaut());
        $this->assertSame(2027, $exercices->resoudre(null));
        $this->assertSame(2027, $exercices->resoudre('  '));
        $this->assertNull($exercices->resoudre('abc'), 'Une valeur malformée n\'est jamais un repli.');
    }

    public function test_un_exercice_anterieur_au_premier_declare_est_retire_et_refuse(): void
    {
        $exercices = app(ExercicesFiscaux::class);

        foreach ([2026, '2026', 2025] as $annee) {
            $this->assertTrue($exercices->estRetire($annee), "{$annee} : retiré");
            $this->assertNotNull($exercices->erreur($annee), "{$annee} : refusé");
        }
        foreach ([null, '', '  ', 'abc', 2027, '2027', 2028, 2099] as $valeur) {
            $this->assertFalse($exercices->estRetire($valeur), json_encode($valeur));
        }
    }

    public function test_les_cles_de_premier_niveau_reprennent_l_exercice_par_defaut(): void
    {
        $profil = config('payroll.exercices.'.config('payroll.exercice_defaut'));

        $this->assertSame(config('payroll.exercice_defaut'), config('payroll.year'));
        $this->assertStringContainsString(config('payroll.regulation'), $profil['source']['texte']);
        $this->assertSame($profil['ir_baremes'], config('payroll.ir.baremes'));
        $this->assertSame($profil['frais_pro'], config('payroll.frais_pro'));
        $this->assertSame($profil['charges_famille'], config('payroll.charges_famille'));
    }

    public function test_avec_exercice_ne_remplit_que_l_absence(): void
    {
        $exercices = app(ExercicesFiscaux::class);

        $this->assertSame(['exercice' => 2027], $exercices->avecExercice([]));
        $this->assertSame(['exercice' => 2027], $exercices->avecExercice(['exercice' => null]));
        $this->assertSame(['exercice' => 2027], $exercices->avecExercice(['exercice' => ' ']));
        $this->assertSame(['exercice' => 2028], $exercices->avecExercice(['exercice' => 2028]), 'Exercice explicite préservé.');
        $this->assertSame(['exercice' => 'abc'], $exercices->avecExercice(['exercice' => 'abc']), 'Valeur malformée laissée à la validation.');
    }

    public function test_chaque_profil_declare_les_cles_communes(): void
    {
        foreach (config('payroll.exercices') as $annee => $profil) {
            foreach (self::CLES_COMMUNES as $cle) {
                $this->assertArrayHasKey($cle, $profil, "{$annee} : clé {$cle}");
            }
        }
    }

    /**
     * Références relevées sur le PDF officiel du Bulletin officiel (#297).
     */
    public function test_les_profils_2027_a_2031_citent_la_loi_publiee(): void
    {
        $source = config('payroll.exercices.2027.source');

        $this->assertSame('n° 7568 bis', $source['bulletin_officiel']);
        $this->assertSame('2026-12-11', $source['date_publication']);
        $this->assertStringContainsString('1.26.95', $source['dahir']);
        $this->assertSame('https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf', $source['url']);
        $this->assertSame('4f6f50ac15c783bbe062c6ce9792c6ea0e9e8ca315c8981382781a208c070246', $source['sha256']);
        $this->assertStringContainsString('60-26', $source['texte']);

        foreach ([2027, 2028, 2029, 2030, 2031] as $annee) {
            $profil = config("payroll.exercices.{$annee}");

            $this->assertSame('publie', $profil['statut'], "{$annee} : statut");
            $this->assertNull($profil['validation_legale'], "{$annee} : pas d'avis professionnel");
            $this->assertSame($source, $profil['source'], "{$annee} : même source");
            $this->assertSame(['debut' => "{$annee}-01-01", 'fin' => "{$annee}-12-31"], $profil['periode']);
            $this->assertSame("{$annee}-01-01", $profil['date_effet_projetee'], "{$annee} : date d'effet");
            $this->assertStringContainsString('BO n° 7568 bis', $profil['reference_ir']);
            $this->assertIsArray($profil['ir_baremes'], "{$annee} : barème en valeurs");

            if ($annee === 2027) {
                $this->assertSame('complet', $profil['portee']);
                $this->assertIsArray($profil['frais_pro']);
                $this->assertSame(['par_personne_annuel' => 700, 'plafond_annuel' => 4200], array_intersect_key($profil['charges_famille'], ['par_personne_annuel' => true, 'plafond_annuel' => true]));
                $this->assertTrue(app(ExercicesFiscaux::class)->calculable($annee), '2027 : calculable');
                $this->assertSame(0.18, $profil['retraite_patronale']['exoneration_max_pct'], '2027 : CGI 57-11°, BO p. 9543');
                $this->assertArrayHasKey('retraite', $profil['limites_non_modelisees'], '2027 : reste hors calcul');
            } else {
                $this->assertSame('bareme_seul', $profil['portee'], "{$annee} : trajectoire");
                $this->assertNull($profil['frais_pro'], "{$annee} : frais professionnels non modélisés");
                $this->assertNull($profil['charges_famille'], "{$annee} : charges de famille non modélisées");
                $this->assertFalse(app(ExercicesFiscaux::class)->calculable($annee), "{$annee} : non calculable");
            }
        }
    }

    public function test_la_reforme_des_indemnites_2030_est_declaree_sans_etre_appliquee(): void
    {
        $reformes = config('payroll.exercices.2030.reformes_non_modelisees');

        $this->assertSame('indemnites', $reformes[0]['cle']);
        $this->assertSame('2030-01-01', $reformes[0]['date_effet']);
        $this->assertStringContainsString('57-1°', $reformes[0]['reference']);

        // Le moteur ne lit pas cette clé : les indemnités restent celles de config('payroll.indemnites').
        $this->assertFalse(app(ExercicesFiscaux::class)->calculable(2030));
    }

    public function test_la_trajectoire_est_lue_dans_les_profils(): void
    {
        $exercices = app(ExercicesFiscaux::class);
        $trajectoire = $exercices->trajectoire();

        $this->assertSame([2027, 2028, 2029, 2030, 2031], array_column($trajectoire, 'exercice'));

        foreach ($trajectoire as $ligne) {
            $bareme = $exercices->parametre($ligne['exercice'], 'ir_baremes');
            $this->assertSame((float) $bareme[0]['max'], $ligne['seuil_exonere'], "{$ligne['exercice']} : seuil lu dans le profil");
            $this->assertCount(count($bareme), $ligne['tranches']);
            $this->assertSame($exercices->calculable($ligne['exercice']), $ligne['calculable']);
        }

        $parAnnee = array_column($trajectoire, null, 'exercice');
        $this->assertSame('bareme_seul', $parAnnee[2028]['portee']);
        $this->assertSame('indemnites', $parAnnee[2030]['reformes_non_modelisees'][0]['cle']);
        $this->assertSame([], $parAnnee[2027]['reformes_non_modelisees']);
    }
}
