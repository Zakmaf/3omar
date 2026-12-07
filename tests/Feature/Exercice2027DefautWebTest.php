<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Exercice d'une nouvelle simulation web et reproductibilité des liens déjà
 * émis (décision du propriétaire, issues #349 et #297).
 *
 * Contrat attendu, en FR, EN, AR et ES :
 * - un formulaire neuf (/calculateur sans paramètre) présélectionne 2027 ;
 * - un lien partagé déjà émis SANS exercice (?s=) reste une simulation 2026 :
 *   le formulaire prérempli présélectionne 2026, jamais le nouveau défaut, pour
 *   qu'une nouvelle soumission ne change pas le résultat en silence ;
 * - une comparaison d'anciens liens sans exercice reste 2026 de part et
 *   d'autre ;
 * - la page de gain ouverte depuis un ancien lien sans exercice garde une
 *   source 2026 ;
 * - un résultat 2027 soumis depuis le formulaire affiche la réduction 2027
 *   (116,67 MAD pour 2 personnes à 20 000 MAD) et conserve l'exercice dans
 *   son lien de partage.
 *
 * Aucun symbole de production nouveau n'est supposé : le défaut se lit dans le
 * HTML rendu. Données synthétiques uniquement.
 *
 * Statut attendu au prochain run : ROUGE pour la présélection 2027 du
 * formulaire neuf et la réduction 2027 ; VERT (gardes de non-régression) pour
 * les liens, comparaisons et gains historiques sans exercice.
 */
class Exercice2027DefautWebTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ar', 'es'];

    private const SCENARIO = ['mode' => 'gross_to_net', 'salaire_base' => 20000, 'type_frais_pro' => 'commun'];

    private SimulationCodec $codec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->codec = app(SimulationCodec::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        $cas = [];
        foreach (self::LOCALES as $locale) {
            $cas[$locale] = [$locale];
        }

        return $cas;
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $precedent = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($precedent);

        return new \DOMXPath($document);
    }

    private function exerciceSelectionne(string $html, string $contexte): ?string
    {
        $selects = $this->xpath($html)->query('//select[@name="exercice"]');
        $this->assertSame(1, $selects->length, "{$contexte} : champ exercice");

        foreach ($selects->item(0)->getElementsByTagName('option') as $option) {
            if ($option->hasAttribute('selected')) {
                return $option->getAttribute('value');
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function exercicesAppliques(string $html): array
    {
        $annees = [];
        foreach ($this->xpath($html)->query('//*[@data-fiscal-year]') as $bloc) {
            $annees[] = $bloc->getAttribute('data-fiscal-year');
        }

        return $annees;
    }

    #[DataProvider('locales')]
    public function test_un_formulaire_neuf_preselectionne_2027(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/calculateur')->assertOk()->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, $locale), "{$locale} : nouvelle simulation en 2027");
    }

    #[DataProvider('locales')]
    public function test_un_ancien_lien_sans_exercice_reste_2026_dans_le_formulaire(string $locale): void
    {
        $lien = $this->codec->encode(self::SCENARIO);

        $html = $this->withSession(['locale' => $locale])->get('/calculateur?s='.$lien)->assertOk()->getContent();

        $this->assertSame('2026', $this->exerciceSelectionne($html, $locale), "{$locale} : lien historique, jamais le nouveau défaut");
    }

    public function test_une_comparaison_d_anciens_liens_sans_exercice_reste_2026(): void
    {
        $a = $this->codec->encode(self::SCENARIO);
        $b = $this->codec->encode(array_merge(self::SCENARIO, ['nb_enfants' => 2]));

        $response = $this->get('/calculateur/comparer?a='.$a.'&b='.$b)->assertOk();

        $this->assertSame(['2026', '2026'], $this->exercicesAppliques($response->getContent()));
        $this->assertSame(100.0, $response->viewData('b')['charges_famille'], 'Réduction 2026 historique conservée.');
    }

    public function test_la_page_de_gain_d_un_ancien_lien_sans_exercice_garde_une_source_2026(): void
    {
        $lien = $this->codec->encode(self::SCENARIO);

        $html = $this->get('/calculateur/gain-2027?s='.$lien)->assertOk()->getContent();
        $page = $this->xpath($html)->query('//*[@data-gain2027-page]');

        $this->assertSame(1, $page->length);
        $this->assertSame('2026', $page->item(0)->getAttribute('data-source-exercice'));
    }

    public function test_un_resultat_2027_soumis_applique_la_reduction_2027_et_garde_l_exercice(): void
    {
        $response = $this->post('/calculateur/calculer', self::SCENARIO + [
            'exercice' => '2027',
            'nb_enfants' => 1,
            'conjoint_charge' => 1,
        ])->assertOk();

        $this->assertSame(['2027'], $this->exercicesAppliques($response->getContent()));
        $this->assertSame(116.67, $response->viewData('r')['charges_famille']);

        $partage = $this->codec->decode($response->viewData('share_payload'));
        $this->assertNotNull($partage);
        $this->assertEquals(2027, $partage['exercice'] ?? null, 'Le lien émis porte l\'exercice explicite.');
    }
}
