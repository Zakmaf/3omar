<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProjectionIrTest extends TestCase
{
    // Oracle synthétique de l'issue #526. Brut et retraite en MAD par mois, RNI net annuel
    // puis triplets [IR mensuel, gain mensuel, gain annuel] en centimes de 2027 à 2031.
    public static function casBrut(): array
    {
        return [
            'témoin' => [20000, 0, 0, 19635036, [
                [327080, 0, 0], [234063, 93017, 1116204], [168917, 158163, 1897956],
                [152251, 174829, 2097956], [152251, 174829, 2097956],
            ]],
            'retraite prélevée sur la paie et deux enfants' => [20000, 1000, 2, 18435036, [
                [278413, 0, 0], [197396, 81017, 972204], [137250, 141163, 1693956],
                [120584, 157829, 1893956], [120584, 157829, 1893956],
            ]],
            'aucun impôt' => [8000, 0, 0, 5560476, [
                [0, 0, 0], [0, 0, 0], [0, 0, 0], [0, 0, 0], [0, 0, 0],
            ]],
            // En 2028, le gain annuel vaut 222 680 centimes, contre 222 684 pour 12 × 18 557.
            'arrondi annuel et plateau dès 2029' => [12000, 0, 0, 10251996, [
                [57140, 0, 0], [38583, 18557, 222680], [35433, 21707, 260479],
                [35433, 21707, 260479], [35433, 21707, 260479],
            ]],
            'impôt absorbé par la réduction de famille dès 2028' => [11500, 0, 6, 9665556, [
                [9426, 0, 0], [0, 9426, 113111], [0, 9426, 113111],
                [0, 9426, 113111], [0, 9426, 113111],
            ]],
            'nouvelle baisse en 2031' => [25000, 0, 0, 25499436, [
                [507899, 0, 0], [411233, 96666, 1160000], [335400, 172499, 2069988],
                [295819, 212080, 2544960], [249991, 257908, 3094904],
            ]],
        ];
    }

    #[DataProvider('casBrut')]
    public function test_la_projection_conserve_le_rni_net_et_la_reduction_de_famille(
        int $brut,
        int $retraite,
        int $enfants,
        int $base,
        array $attendus,
    ): void {
        [$r, $page] = $this->calculer([
            'mode' => 'gross_to_net',
            'salaire_base' => $brut,
            'rc_mode' => 'paie',
            'retraite_complementaire_mensuel' => $retraite,
            'nb_enfants' => $enfants,
        ]);

        $this->assertSame($base, (int) round($r['rni_annuel_net'] * 100));
        $this->assertSame(array_combine(range(2027, 2031), $attendus), $this->projection($page, $r));
    }

    public function test_apres_convergence_la_projection_utilise_le_rni_obtenu(): void
    {
        [$r, $page] = $this->calculer(['mode' => 'net_to_gross', 'net_cible' => 16008.40]);
        $this->assertTrue($r['resolution_net']['converge']);
        $projection = $this->projection($page, $r);

        $resumes = $page->query('//*[@data-projection-resume]');
        $this->assertCount(1, $resumes);
        $resume = $resumes->item(0);
        $this->assertStringContainsString(__('projection.baisse', [
            'annee' => 2028,
            'gain' => number_format($projection[2028][1] / 100, 2, ',', ' '),
            'reference' => 2027,
        ], 'fr'), $resume->textContent);
        $avertissement = __('projection.net_garanti', [], 'fr');
        $this->assertNotSame('projection.net_garanti', $avertissement);
        $this->assertStringContainsString($avertissement, $resume->textContent);
        $liens = $page->query('.//a[@href="#projection-ir"]', $resume);
        $this->assertCount(1, $liens);
        $this->assertSame(__('projection.lien', [], 'fr'), trim($liens->item(0)->textContent));

        $sections = $page->query('//section[@id="projection-ir"]');
        $this->assertCount(1, $sections);
        foreach ($projection as $annee => [, $gainMensuel]) {
            $montants = $page->query(".//*[@id='projection-net-{$annee}']//strong/bdi", $sections->item(0));
            $this->assertCount(1, $montants, (string) $annee);
            $netIndicatif = number_format($r['salaire_net'] + $gainMensuel / 100, 2, ',', ' ');
            $this->assertSame($netIndicatif, trim($montants->item(0)->textContent), (string) $annee);
        }

        // LF 60-26, art. 247-XXXXVII et 73-I du CGI. Tranches du RNI obtenu, sans enfant.
        $this->assertGreaterThan(150000, $r['rni_annuel_net']);
        $this->assertLessThan(200000, $r['rni_annuel_net']);
        $annuel = (int) round($r['ir_annuel_brut'] * 100);
        $tranches = [
            2028 => [0.25, 21000],
            2029 => [0.20, 19000],
            2030 => [0.20, 21000],
            2031 => [0.20, 21000],
        ];
        foreach ($tranches as $annee => [$taux, $deduction]) {
            $ir = (int) round(($r['rni_annuel_net'] * $taux - $deduction) * 100);
            $mensuel = (int) round($ir / 12);
            $attendu = [$mensuel, $projection[2027][0] - $mensuel, $annuel - $ir];
            $this->assertSame($attendu, $projection[$annee], (string) $annee);
        }
    }

    public function test_un_net_non_atteint_ne_produit_aucune_projection(): void
    {
        // Saut du net lié au taux horaire arrondi, comme dans NetVersBrutApiTest.
        [$r, $page] = $this->calculer([
            'mode' => 'net_to_gross',
            'net_cible' => 13485.68,
            'heures_sup' => [['type' => 'semaine_diurne', 'nb_heures' => 100]],
        ]);

        $this->assertFalse($r['resolution_net']['converge']);
        $this->assertCount(0, $page->query('//*[@data-projection-resume]'));
        $this->assertCount(0, $page->query('//a[@href="#projection-ir"]'));
        $this->assertCount(0, $page->query('//*[@id="projection-ir" or @data-result-section="projection-ir"]'));
        $this->assertCount(0, $page->query('//input[@type="radio" and @name="projection-annee"]'));
        $this->assertCount(0, $page->query(
            '//*[@data-projection-ir-annee or @data-ir-mensuel or @data-gain-mensuel or @data-gain-annuel]'
        ));
    }

    /** @return array{array, DOMXPath} */
    private function calculer(array $saisie): array
    {
        $reponse = $this->withoutMiddleware(ValidateCsrfToken::class)
            ->withSession(['locale' => 'fr'])
            ->post('/calculateur/calculer', $saisie + ['exercice' => 2027, 'type_frais_pro' => 'commun'])
            ->assertOk()->assertViewIs('calculator.result');

        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$reponse->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return [$reponse->viewData('r'), new DOMXPath($document)];
    }

    /** @return array<int, array{int, int, int}> */
    private function projection(DOMXPath $page, array $r): array
    {
        $tables = $page->query('//table[.//tr[@data-projection-ir-annee]]');
        $this->assertCount(1, $tables);
        $table = $tables->item(0);
        $this->assertCount(2, $page->query('.//th[contains(., "MAD/mois")]', $table));
        $this->assertCount(1, $page->query('.//th[contains(., "MAD/an")]', $table));

        $lignes = $page->query('.//tr[@data-projection-ir-annee]', $table);
        $this->assertCount(5, $lignes);
        $projection = [];
        foreach ($lignes as $index => $ligne) {
            $annee = 2027 + $index;
            $this->assertSame((string) $annee, $ligne->getAttribute('data-projection-ir-annee'));
            foreach (['ir-mensuel', 'gain-mensuel', 'gain-annuel'] as $colonne) {
                $cellules = $page->query("./td[@data-{$colonne}]", $ligne);
                $this->assertCount(1, $cellules, "{$annee} {$colonne}");
                $cellule = $cellules->item(0);
                $this->assertSame('', $cellule->getAttribute("data-{$colonne}"));
                $this->assertCount(0, $page->query('ancestor-or-self::*[@hidden] | .//*[@hidden]', $cellule));
                $texte = trim(preg_replace('/\s+/u', ' ', $cellule->textContent));
                $this->assertMatchesRegularExpression('/^(?:\d+|\d{1,3}(?: \d{3})+),\d{2}$/', $texte, "{$annee} {$colonne}");
                $projection[$annee][] = (int) str_replace([' ', ','], '', $texte);
            }
        }

        $this->assertSame([(int) round($r['ir_net'] * 100), 0, 0], $projection[2027]);

        return $projection;
    }
}
