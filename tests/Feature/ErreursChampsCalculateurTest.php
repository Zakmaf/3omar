<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Après un refus du serveur, chaque champ en erreur est identifiable par un
 * lecteur d'écran et accessible depuis le résumé (#442, suite de #324).
 */
class ErreursChampsCalculateurTest extends TestCase
{
    /** Valeur refusée par champ. Les identifiants viennent du formulaire rendu. */
    private const REFUS = [
        'salaire_base' => 10000001, 'autres_primes' => -5, 'jours_travailles' => 45, 'avantages_cnss' => -1,
        'cimr_taux' => 101, 'cimr_taux_employeur' => 101, 'retraite_complementaire_mensuel' => -1, 'rc_part_employeur' => -1,
        'mutuelle_salarie' => -1, 'mutuelle_patronale' => -1, 'assurance_at_taux' => 101, 'assurance_rc_pro' => -1,
        'retenues_exonerees_ir' => -1, 'retenues_imposees_ir' => -1, 'amo_mode' => 'inconnu', 'rc_mode' => 'inconnu',
    ];

    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    #[DataProvider('langues')]
    public function test_chaque_champ_refuse_porte_son_message_et_son_lien(string $langue): void
    {
        $page = $this->refus(self::REFUS, $langue);

        foreach (array_keys(self::REFUS) as $champ) {
            $this->assertChampEnErreur($page, $champ, $champ, $langue);
        }

        $this->assertChampEnErreur($this->refus(['mode' => 'net_to_gross', 'net_cible' => -1], $langue), 'net_cible', 'net_cible', $langue);
        $this->assertChampEnErreur($this->refus(['amo_mode' => 'personnalise', 'amo_taux_salarie' => 101], $langue), 'amo_taux_salarie', 'amo_taux_salarie', $langue);
    }

    #[DataProvider('langues')]
    public function test_les_lignes_repetables_suivent_la_meme_regle(string $langue): void
    {
        $page = $this->refus([
            'indemnites' => [0 => ['type' => 'transport', 'montant' => 100], 2 => ['type' => 'transport', 'montant' => 2000000]],
            'heures_sup' => [1 => ['type' => 'inconnu', 'nb_heures' => 1]],
        ], $langue);

        $this->assertChampEnErreur($page, 'indemnites[2][type]', 'indemnites.2.type', $langue);
        $this->assertChampEnErreur($page, 'indemnites[2][montant]', 'indemnites.2.montant', $langue);
        $this->assertChampEnErreur($page, 'heures_sup[1][type]', 'heures_sup.1.type', $langue);
        $this->assertSame('', $this->champ($page, 'indemnites[0][montant]')->getAttribute('aria-invalid'));
    }

    public function test_un_champ_valide_n_herite_d_aucune_erreur(): void
    {
        $page = $this->refus(['mutuelle_salarie' => -1]);
        $marques = $page->query('//*[@aria-invalid="true"]');

        $this->assertSame(1, $marques->length);
        $this->assertSame('mutuelle_salarie', $marques->item(0)->getAttribute('name'));
        $this->assertSame(1, $page->query('//*[@id="formErrors"]//a')->length);

        $neuf = $this->xpath($this->get('/calculateur')->assertOk()->getContent());
        $this->assertSame(0, $neuf->query('//*[@aria-invalid]')->length);
        $this->assertSame('salaireBaseHelp', $this->champ($neuf, 'salaire_base')->getAttribute('aria-describedby'));
    }

    private function refus(array $saisie, string $langue = 'fr'): DOMXPath
    {
        return $this->xpath($this->withoutMiddleware(ValidateCsrfToken::class)
            ->withSession(['locale' => $langue])
            ->from('/calculateur')
            ->followingRedirects()
            ->post('/calculateur/calculer', $saisie + ['mode' => 'gross_to_net', 'salaire_base' => 10000, 'type_frais_pro' => 'commun'])
            ->assertOk()
            ->getContent());
    }

    private function assertChampEnErreur(DOMXPath $page, string $nom, string $cle, string $langue): void
    {
        $contexte = "{$langue} {$cle}";
        $champ = $this->champ($page, $nom);
        $this->assertSame('true', $champ->getAttribute('aria-invalid'), "{$contexte} : aria-invalid.");

        // Chaque description citée existe, aide d'origine comprise, et une seule porte l'erreur.
        $descriptions = preg_split('/\s+/', trim($champ->getAttribute('aria-describedby')), -1, PREG_SPLIT_NO_EMPTY);
        $textes = [];
        foreach ($descriptions as $id) {
            $element = $page->query("//*[@id='{$id}']")->item(0);
            $this->assertNotNull($element, "{$contexte} : description {$id} introuvable.");
            $textes[] = trim($element->textContent);
        }

        $lien = $page->query("//*[@id='formErrors']//a[@href='#{$champ->getAttribute('id')}']")->item(0);
        $this->assertInstanceOf(DOMElement::class, $lien, "{$contexte} : lien du résumé.");
        $message = trim($lien->textContent);
        $this->assertNotSame('', $message);
        $this->assertStringNotContainsString('validation.', $message);
        $this->assertCount(1, array_keys($textes, $message, true), "{$contexte} : message associé au champ.");
    }

    private function champ(DOMXPath $page, string $nom): DOMElement
    {
        $champ = $page->query("//form[@id='payrollForm']//*[@name='{$nom}' and not(@type='hidden')]")->item(0);
        $this->assertInstanceOf(DOMElement::class, $champ, "Champ {$nom} absent.");

        return $champ;
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }
}
