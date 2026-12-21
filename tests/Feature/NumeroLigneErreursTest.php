<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Numéro de ligne des erreurs du formulaire web (#57).
 *
 * Après la suppression d'une ligne, les clés envoyées gardent un trou (0 et 2)
 * pour que chaque erreur reste rattachée à sa ligne (#411). Le message désigne
 * pourtant la ligne par sa position à l'écran : la deuxième ligne visible est
 * la ligne 2, quelle que soit sa clé.
 */
class NumeroLigneErreursTest extends TestCase
{
    public static function langues(): array
    {
        return [
            'fr' => ['fr', 'ligne 2', 'ligne 3'],
            'en' => ['en', 'line 2', 'line 3'],
            'ar' => ['ar', 'السطر 2', 'السطر 3'],
            'es' => ['es', 'línea 2', 'línea 3'],
        ];
    }

    #[DataProvider('langues')]
    public function test_le_message_suit_la_position_affichee_et_garde_la_cle(string $locale, string $position, string $cle): void
    {
        $this->withSession(['locale' => $locale])
            ->from('/calculateur')
            ->post('/calculateur/calculer', [
                'salaire_base' => 10000,
                'type_frais_pro' => 'commun',
                'heures_sup' => [
                    0 => ['type' => 'semaine_diurne', 'nb_heures' => 2],
                    2 => ['type' => 'semaine_diurne', 'nb_heures' => 745],
                ],
                'indemnites' => [
                    0 => ['type' => 'transport', 'montant' => 100],
                    2 => ['type' => 'outillage', 'montant' => -5],
                ],
            ])
            ->assertRedirect('/calculateur')
            ->assertSessionHasErrors(['heures_sup.2.nb_heures', 'indemnites.2.montant']);

        $erreurs = session('errors');
        foreach (['heures_sup.2.nb_heures', 'indemnites.2.montant'] as $champ) {
            $message = $erreurs->first($champ);
            $this->assertStringContainsString($position, $message, "{$champ} ({$locale}) : {$message}");
            $this->assertStringNotContainsString($cle, $message, "{$champ} ({$locale}) : {$message}");
        }
    }

    public function test_une_ligne_sans_trou_garde_son_numero(): void
    {
        $this->withSession(['locale' => 'fr'])
            ->from('/calculateur')
            ->post('/calculateur/calculer', [
                'salaire_base' => 10000,
                'type_frais_pro' => 'commun',
                'heures_sup' => [
                    ['type' => 'semaine_diurne', 'nb_heures' => 2],
                    ['type' => 'semaine_diurne', 'nb_heures' => 745],
                ],
            ])
            ->assertRedirect('/calculateur')
            ->assertSessionHasErrors('heures_sup.1.nb_heures');

        $this->assertStringContainsString('ligne 2', session('errors')->first('heures_sup.1.nb_heures'));
    }
}
