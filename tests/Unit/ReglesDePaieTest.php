<?php

namespace Tests\Unit;

use App\Services\ExercicesFiscaux;
use App\Services\ReglesDePaie;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le registre des règles suit les paramètres du moteur (#477). Chaque échec dit
 * quoi faire : revoir la source, relire les textes, puis dater la vérification.
 */
class ReglesDePaieTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function ancres(): array
    {
        $ancres = array_keys(require __DIR__.'/../../config/regles.php');

        return array_combine($ancres, array_map(fn (string $ancre): array => [$ancre], $ancres));
    }

    public function test_chaque_parametre_du_moteur_appartient_a_une_seule_regle(): void
    {
        $regles = app(ReglesDePaie::class);
        $proprietaires = array_fill_keys(array_keys(Arr::dot(config('payroll'))), []);
        $this->assertNotEmpty($proprietaires);

        foreach (array_keys(config('regles')) as $ancre) {
            foreach (array_keys($regles->parametres($ancre)) as $parametre) {
                $proprietaires[$parametre][] = $ancre;
            }
        }

        $this->assertSame([], array_keys(array_filter($proprietaires, fn (array $noms): bool => $noms === [])),
            'Paramètres sans règle publiée : les rattacher à une règle de config/regles.php.');
        $this->assertSame([], array_filter($proprietaires, fn (array $noms): bool => count($noms) > 1),
            'Paramètres rattachés à plusieurs règles : une seule doit les publier.');
    }

    #[DataProvider('ancres')]
    public function test_les_parametres_n_ont_pas_change_depuis_la_verification(string $ancre): void
    {
        $regles = app(ReglesDePaie::class);
        $this->assertNotEmpty($regles->parametres($ancre), "{$ancre} : aucun paramètre trouvé.");

        $actuelle = $regles->empreinte($ancre);

        $this->assertSame(config("regles.{$ancre}.empreinte"), $actuelle, implode("\n", [
            "Les paramètres de la règle « {$ancre} » ont changé depuis leur vérification.",
            '1. Relire les sources officielles de la règle et les corriger si besoin.',
            "2. Relire ui.documentation.rules.{$ancre} dans les quatre langues.",
            "3. Dans config/regles.php, mettre `verifiee_le` à la date de cette lecture et `empreinte` à '{$actuelle}'.",
        ]));
    }

    public function test_modifier_un_taux_ne_perime_que_sa_regle(): void
    {
        config(['payroll.cnss.taux' => 0.05]);

        $regles = app(ReglesDePaie::class);
        $perimees = array_filter(
            array_keys(config('regles')),
            fn (string $ancre): bool => $regles->empreinte($ancre) !== config("regles.{$ancre}.empreinte"),
        );

        $this->assertSame(['cotisations'], array_values($perimees));
    }

    /** Ouvrir un exercice oblige à revoir toutes les règles dans la même PR. */
    #[DataProvider('ancres')]
    public function test_la_verification_suit_la_loi_de_l_exercice_courant(string $ancre): void
    {
        $exercices = app(ExercicesFiscaux::class);
        $publication = $exercices->referenceFiscale($exercices->defaut())['source']['date_publication'];
        $verification = config("regles.{$ancre}.verifiee_le");

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $verification);
        [$an, $mois, $jour] = array_map(intval(...), explode('-', $verification));
        $this->assertTrue(checkdate($mois, $jour, $an), "Règle « {$ancre} » : date impossible.");
        $this->assertLessThanOrEqual(date('Y-m-d'), $verification, "Règle « {$ancre} » : vérification datée du futur.");
        $this->assertGreaterThanOrEqual($publication, $verification,
            "Règle « {$ancre} » : sources à relire depuis la loi publiée le {$publication}.");
    }

    #[DataProvider('ancres')]
    public function test_chaque_regle_cite_une_source_et_son_texte_dans_les_quatre_langues(string $ancre): void
    {
        foreach (array_keys(config('app.supported_locales')) as $langue) {
            app()->setLocale($langue);
            $regle = app(ReglesDePaie::class)->toutes()[$ancre];

            $this->assertNotEmpty($regle['sources'], $ancre);
            foreach ($regle['sources'] as $source) {
                $this->assertNotSame('', $source['titre'], "{$ancre} : source sans titre");
                $this->assertTrue($source['url'] === null || str_starts_with($source['url'], 'https://'), "{$ancre} : adresse de la source");
            }
            foreach (['nav', 'effet', 'note'] as $texte) {
                $this->assertNotSame('', $regle[$texte], "{$langue} {$ancre} {$texte}");
                $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $regle[$texte], "{$langue} {$ancre} {$texte}");
            }
        }

        $this->assertSame(array_keys(config('regles')), array_keys(__('ui.documentation.rules')));
    }

    /**
     * Un taux, un montant ou un exercice recopié dans un texte ne suit pas la
     * configuration : il passe par un paramètre (:rate, :exercice...).
     */
    public function test_aucun_catalogue_ne_recopie_un_taux_un_montant_ou_un_exercice(): void
    {
        $recopies = [];

        foreach (array_keys(config('app.supported_locales')) as $langue) {
            foreach (Arr::dot(require lang_path("{$langue}/ui.php")) as $cle => $texte) {
                // 0 % : seuil d'ancienneté non atteint, vrai quel que soit le barème.
                $texte = is_string($texte) ? preg_replace('/(?<![\d.,])0 ?%/u', '', $texte) : '';

                if (preg_match('/(?<!\d)20[2-9]\d(?!\d)|\d\s?(?:%|٪|pour ?cent|per ?cent|por ciento|في المائة|MAD|DH|dirham|dírham|درهم)/iu', $texte) === 1) {
                    $recopies[] = "{$langue}.{$cle}";
                }
            }
        }

        $this->assertSame([], $recopies);
    }

    /** « Le barème s'allège chaque année » : vrai pour tout revenu, ou à réécrire. */
    public function test_le_bareme_vote_n_augmente_jamais_l_impot(): void
    {
        $impot = function (array $tranches, int $revenu): float {
            $total = 0.0;
            $plancher = 0.0;
            foreach ($tranches as $tranche) {
                $total += max(0, min($revenu, $tranche['max'] ?? INF) - $plancher) * $tranche['taux'];
                $plancher = $tranche['max'] ?? INF;
            }

            return $total;
        };

        $trajectoire = app(ExercicesFiscaux::class)->trajectoire();
        $this->assertGreaterThan(1, count($trajectoire));

        foreach (array_slice($trajectoire, 1) as $i => $annee) {
            $avant = $trajectoire[$i]['tranches'];
            $apres = $annee['tranches'];

            // L'impôt est linéaire entre deux seuils : comparer aux seuils des deux
            // barèmes, puis les derniers taux, couvre tous les revenus.
            $gain = 0.0;
            foreach (array_filter([...array_column($avant, 'max'), ...array_column($apres, 'max')]) as $revenu) {
                $ecart = $impot($avant, (int) $revenu) - $impot($apres, (int) $revenu);
                $this->assertGreaterThanOrEqual(-0.001, $ecart, "{$annee['exercice']} : {$revenu} MAD");
                $gain = max($gain, $ecart);
            }
            $this->assertLessThanOrEqual(end($avant)['taux'], end($apres)['taux'], "{$annee['exercice']} : dernier taux");
            $this->assertGreaterThan(0, $gain, "{$annee['exercice']} : barème inchangé");
        }
    }
}
