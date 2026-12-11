<?php

namespace Tests\Unit;

use App\Services\ExercicesFiscaux;
use Tests\TestCase;

/**
 * Structure, statuts et sources des profils d'exercice (issues #281, #349).
 *
 * Caractérise la configuration : 2026 en vigueur et repli d'archive
 * permanent ; 2027 exercice des nouvelles simulations ; 2027 à 2031 au statut
 * `adopte`, sourcés par le texte adopté en deuxième lecture le 7 décembre 2026,
 * sans Bulletin officiel ni validation légale ; seuls 2026 et 2027 sont des
 * bulletins complets, 2028 à 2031 une trajectoire du barème. Aucune date du
 * jour n'intervient.
 */
class ExercicesProfilsTest extends TestCase
{
    private const CLES_COMMUNES = [
        'statut', 'source', 'reference_ir', 'periode',
        'date_effet_projetee', 'validation_legale', 'portee', 'ir_baremes', 'frais_pro', 'charges_famille',
    ];

    public function test_les_exercices_declares_et_les_deux_replis(): void
    {
        $exercices = app(ExercicesFiscaux::class);

        $this->assertSame([2026, 2027, 2028, 2029, 2030, 2031], $exercices->declares());
        $this->assertSame(2026, config('payroll.exercice_defaut'), 'Repli d\'archive permanent.');
        $this->assertSame(2026, $exercices->resoudre(null));
        $this->assertSame(2026, $exercices->resoudre('  '));
        $this->assertNull($exercices->resoudre('abc'), 'Une valeur malformée n\'est jamais un repli.');
        $this->assertSame(2027, config('payroll.exercice_nouvelles_simulations'));
        $this->assertSame(2027, $exercices->nouvellesSimulations());
        $this->assertSame(config('payroll.year'), config('payroll.exercice_defaut'), 'Les clés historiques restent les archives 2026.');
    }

    public function test_avec_exercice_ne_remplit_que_l_absence(): void
    {
        $exercices = app(ExercicesFiscaux::class);

        $this->assertSame(['exercice' => 2027], $exercices->avecExercice([], 2027));
        $this->assertSame(['exercice' => 2027], $exercices->avecExercice(['exercice' => null], 2027));
        $this->assertSame(['exercice' => 2026], $exercices->avecExercice(['exercice' => ' '], 2026));
        $this->assertSame(['exercice' => 2026], $exercices->avecExercice(['exercice' => 2026], 2027), '2026 explicite préservé.');
        $this->assertSame(['exercice' => 'abc'], $exercices->avecExercice(['exercice' => 'abc'], 2027), 'Valeur malformée laissée à la validation.');
    }

    public function test_chaque_profil_declare_les_cles_communes(): void
    {
        foreach (config('payroll.exercices') as $annee => $profil) {
            foreach (self::CLES_COMMUNES as $cle) {
                $this->assertArrayHasKey($cle, $profil, "{$annee} : clé {$cle}");
            }
        }
    }

    public function test_le_profil_2026_est_en_vigueur_et_renvoie_aux_cles_historiques(): void
    {
        $profil = config('payroll.exercices.2026');

        $this->assertSame('en_vigueur', $profil['statut']);
        $this->assertSame(config('payroll.regulation'), $profil['source']['texte']);
        $this->assertSame('ir.baremes', $profil['ir_baremes']);
        $this->assertSame('frais_pro', $profil['frais_pro']);
        $this->assertSame('charges_famille', $profil['charges_famille']);
        $this->assertSame('complet', $profil['portee']);
        $this->assertSame(['debut' => '2026-01-01', 'fin' => '2026-12-31'], $profil['periode']);
        $this->assertNull($profil['date_effet_projetee']);

        $exercices = app(ExercicesFiscaux::class);
        $this->assertSame(config('payroll.ir.baremes'), $exercices->parametre(2026, 'ir_baremes'));
        $this->assertSame(config('payroll.frais_pro'), $exercices->parametre(2026, 'frais_pro'));
        $this->assertSame(['par_personne_annuel' => 600.0, 'plafond_annuel' => 3600.0, 'reference' => 'Art. 74 CGI'], $exercices->chargesFamille(2026));
        $this->assertTrue($exercices->calculable(2026));
    }

    /**
     * Source de travail 2027 à 2031 : texte adopté en deuxième lecture, PDF et
     * empreinte transmis par le propriétaire ; aucun Bulletin officiel.
     */
    public function test_les_profils_2027_a_2031_sont_adoptes_et_sources(): void
    {
        $source = config('payroll.exercices.2027.source');

        $this->assertSame('2026-12-07', $source['date_adoption']);
        $this->assertSame('https://www.chambredesrepresentants.ma/sites/default/files/loi/Projet_loi_Lec_2_60.26_2.pdf', $source['url']);
        $this->assertSame('94a03c84e617210ce7950e253c897c2de8001a855ebe6a8ddfe76ac03b4bd88f', $source['sha256']);
        $this->assertStringContainsString('60-26', $source['texte']);
        $this->assertStringContainsString('deuxième lecture', $source['version']);
        $this->assertNull($source['bulletin_officiel'], 'Aucun numéro ni date de BO inventé.');
        $this->assertArrayNotHasKey('date_publication', $source, 'Pas de date de publication fictive.');

        foreach ([2027, 2028, 2029, 2030, 2031] as $annee) {
            $profil = config("payroll.exercices.{$annee}");

            $this->assertSame('adopte', $profil['statut'], "{$annee} : statut");
            $this->assertNull($profil['validation_legale'], "{$annee} : aucune validation légale");
            $this->assertSame($source, $profil['source'], "{$annee} : même source");
            $this->assertSame(['debut' => "{$annee}-01-01", 'fin' => "{$annee}-12-31"], $profil['periode']);
            $this->assertSame("{$annee}-01-01", $profil['date_effet_projetee'], "{$annee} : date d'effet");
            $this->assertIsString($profil['reference_ir']);
            $this->assertIsArray($profil['ir_baremes'], "{$annee} : barème en valeurs");

            if ($annee === 2027) {
                $this->assertSame('complet', $profil['portee']);
                $this->assertIsArray($profil['frais_pro']);
                $this->assertSame(['par_personne_annuel' => 700, 'plafond_annuel' => 4200], array_intersect_key($profil['charges_famille'], ['par_personne_annuel' => true, 'plafond_annuel' => true]));
                $this->assertTrue(app(ExercicesFiscaux::class)->calculable($annee), '2027 : calculable');
                $this->assertArrayHasKey('retraite', $profil['limites_non_modelisees'], '2027 : frontière #350 déclarée');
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

    public function test_aucun_exercice_autre_que_le_repli_n_est_en_vigueur(): void
    {
        foreach (config('payroll.exercices') as $annee => $profil) {
            if ($annee === config('payroll.exercice_defaut')) {
                continue;
            }

            $this->assertNotSame('en_vigueur', $profil['statut'], "{$annee} ne peut pas être en vigueur sans validation légale");
        }
    }

    public function test_la_trajectoire_est_lue_dans_les_profils(): void
    {
        $exercices = app(ExercicesFiscaux::class);
        $trajectoire = $exercices->trajectoire();

        $this->assertSame([2026, 2027, 2028, 2029, 2030, 2031], array_column($trajectoire, 'exercice'));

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
