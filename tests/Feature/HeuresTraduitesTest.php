<?php

namespace Tests\Feature;

use App\Services\PresentationHeures;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Heures supplémentaires dans la langue active : saisie, bulletin, impression et documentation (#17). */
class HeuresTraduitesTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    #[DataProvider('langues')]
    public function test_chaque_type_suit_la_langue_sur_toutes_les_pages(string $langue): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        app()->setLocale($langue);
        $types = app(PresentationHeures::class)->toutes();
        $this->assertSame(array_keys(config('payroll.heures_sup.majorations')), array_keys($types));
        $this->assertCount(4, array_unique($types));

        $lignes = array_map(fn (string $type): array => ['type' => $type, 'nb_heures' => 2], array_keys($types));
        $resultat = $this->withSession(['locale' => $langue])->post('/calculateur/calculer', [
            'salaire_base' => 10000, 'type_frais_pro' => 'commun', 'heures_sup' => $lignes,
        ])->assertOk();
        $documentation = $this->withSession(['locale' => $langue])->get('/documentation')->assertOk();
        $formulaire = $this->withSession(['locale' => $langue])->get('/calculateur')->assertOk()
            ->assertSee(trans('ui.overtime.public_holiday', [], $langue));

        foreach ($types as $type => $nom) {
            $this->assertStringContainsString((string) round(config("payroll.heures_sup.majorations.{$type}") * 100), $nom);
            // Bulletin à l'écran et gabarit d'impression.
            $this->assertSame(2, substr_count($resultat->getContent(), e($nom)), "{$langue} {$type}");
            $documentation->assertSee($nom);
            foreach ([$resultat, $documentation, $formulaire] as $page) {
                $page->assertDontSee(config("payroll.heures_sup.labels.{$type}"));
            }
        }
    }

    public function test_la_duree_imprimee_suit_la_langue_et_la_virgule(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        foreach (['fr' => '(6,5 h)', 'ar' => '(عدد الساعات: 6,5)'] as $langue => $duree) {
            $this->withSession(['locale' => $langue])->post('/calculateur/calculer', [
                'salaire_base' => 10000, 'type_frais_pro' => 'commun', 'heures_sup' => [['type' => 'semaine_diurne', 'nb_heures' => 6.5]],
            ])->assertOk()->assertSee($duree);
        }
    }

    public function test_l_api_garde_son_libelle(): void
    {
        $this->postJson('/api/v1/simuler/brut-vers-net', ['salaire_base' => 10000, 'type_frais_pro' => 'commun', 'heures_sup' => [['type' => 'repos_diurne', 'nb_heures' => 1]]])
            ->assertOk()->assertJsonPath('detail_hs.0.label', config('payroll.heures_sup.labels.repos_diurne'));
    }
}
