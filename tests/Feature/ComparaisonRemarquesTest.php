<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** La comparaison dit quel scénario est concerné par chaque remarque (#462). */
class ComparaisonRemarquesTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    #[DataProvider('langues')]
    public function test_chaque_remarque_nomme_son_scenario(string $langue): void
    {
        // A : sous le SMIG et 8 personnes à charge. B : 8 personnes à charge et retenues supérieures au brut.
        $html = $this->comparer(
            ['salaire_base' => 3000, 'nb_enfants' => 8],
            ['salaire_base' => 9000, 'nb_enfants' => 8, 'retenues_imposees_ir' => 20000],
            $langue,
        );

        $this->assertSame(1, $this->remarques($html, 'scenario_both'));
        $this->assertSame(1, $this->remarques($html, 'scenario_a'));
        $this->assertSame(1, $this->remarques($html, 'scenario_b'));
        $this->assertStringContainsString(e(trans('ui.comparison.scenario_both', [], $langue)), $html);
    }

    public function test_un_groupe_sans_remarque_n_est_pas_affiche(): void
    {
        $html = $this->comparer(['salaire_base' => 9000], ['salaire_base' => 3000], 'fr');

        $this->assertSame(0, $this->remarques($html, 'scenario_both'));
        $this->assertSame(0, $this->remarques($html, 'scenario_a'));
        $this->assertSame(1, $this->remarques($html, 'scenario_b'));
        $this->assertStringNotContainsString('cmp-warnings-title', $this->comparer(['salaire_base' => 9000], ['salaire_base' => 9500], 'fr'));
    }

    /** Nombre de remarques du groupe, zéro s'il est absent. */
    private function remarques(string $html, string $portee): int
    {
        preg_match('/data-remarques="'.$portee.'">(.*?)<\/ul>/s', $html, $liste);

        return substr_count($liste[1] ?? '', '<li>');
    }

    private function comparer(array $a, array $b, string $langue): string
    {
        $codec = app(SimulationCodec::class);
        $lien = fn (array $saisie): string => $codec->encode(['mode' => 'gross_to_net', 'type_frais_pro' => 'commun', 'exercice' => 2027] + $saisie);

        return $this->withSession(['locale' => $langue])
            ->get(route('calculator.comparer', ['a' => $lien($a), 'b' => $lien($b)]))
            ->assertOk()
            ->getContent();
    }
}
