<?php

namespace Tests\Feature\Api\V1;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlafondsCotisationsOpenApiTest extends TestCase
{
    // Unités par défaut de #512, fixées indépendamment de la validation du serveur.
    private const COTISATIONS = [
        'assurance_at_taux' => ['assurance_at_unite', 'pct'],
        'prevoyance_salarie' => ['prevoyance_salarie_unite', 'pct'],
        'mutuelle_salarie' => ['mutuelle_salarie_unite', 'mad'],
        'assurance_rc_pro' => ['assurance_rc_pro_unite', 'mad'],
    ];

    public static function simulations(): iterable
    {
        yield 'brut vers net' => ['/simuler/brut-vers-net', 'BrutVersNetInput', 'salaire_base'];
        yield 'net vers brut' => ['/simuler/net-vers-brut', 'NetVersBrutInput', 'net_cible'];
    }

    #[DataProvider('simulations')]
    public function test_le_schema_plafonne_independamment_les_quatre_pourcentages(string $chemin, string $nom, string $principal): void
    {
        $schema = $this->schema($chemin, $nom, $principal);
        $amo = [
            ['not' => [
                'required' => ['amo_mode'],
                'properties' => ['amo_mode' => ['type' => 'string', 'enum' => ['personnalise']]],
            ]],
            ['required' => ['amo_taux_salarie'], 'properties' => ['amo_taux_salarie' => ['type' => 'number']]],
        ];
        $this->assertSame(self::ordonner($amo), self::ordonner($schema['anyOf']), "Condition AMO de {$nom}");

        $mad = ['type' => 'number', 'nullable' => true, 'minimum' => 0, 'maximum' => 10_000_000];
        foreach (['prime_bilan', ...array_keys(self::COTISATIONS)] as $champ) {
            $propriete = $schema['properties'][$champ];
            unset($propriete['description']);
            $this->assertSame(self::ordonner($mad), self::ordonner($propriete), "{$nom}.{$champ}");
        }

        $conditions = [];
        foreach (self::COTISATIONS as $montant => [$unite, $defaut]) {
            // Avec pct par défaut, seul mad explicite lève le plafond.
            // Avec mad par défaut, seul pct explicite l'impose.
            $explicite = [
                'required' => [$unite],
                'properties' => [$unite => ['type' => 'string', 'enum' => [$defaut === 'pct' ? 'mad' : 'pct']]],
            ];
            $conditions[] = ['anyOf' => [
                $defaut === 'pct' ? $explicite : ['not' => $explicite],
                ['properties' => [$montant => ['type' => 'number', 'nullable' => true, 'maximum' => 100]]],
            ]];
        }

        $this->assertSame(
            self::ordonner($conditions),
            self::ordonner($schema['allOf'] ?? []),
            "{$nom} doit exclure 101 % pour chaque cotisation indépendamment de l'AMO."
        );
    }

    #[DataProvider('simulations')]
    public function test_les_enumerations_acceptent_null_json_et_refusent_la_chaine_null(string $chemin, string $nom, string $principal): void
    {
        $schema = $this->schema($chemin, $nom, $principal);
        $attendues = $declarees = [];
        foreach (self::COTISATIONS as [$unite]) {
            $attendues[$unite] = ['type' => 'string', 'nullable' => true, 'enum' => ['mad', 'pct', null]];
            $declarees[$unite] = $schema['properties'][$unite];
            unset($declarees[$unite]['description']);
        }

        $this->assertSame(self::ordonner($attendues), self::ordonner($declarees), $nom);
    }

    #[DataProvider('simulations')]
    public function test_matrice_http_des_cotisations(string $chemin, string $nom, string $principal): void
    {
        $base = [$principal => 9000, 'type_frais_pro' => 'commun', 'exercice' => 2027, 'prime_bilan' => 101];
        $cas = [
            [[], null],
            [['amo_mode' => 'personnalise'], 'amo_taux_salarie'],
            [['amo_mode' => 'personnalise', 'amo_taux_salarie' => null], 'amo_taux_salarie'],
            [['amo_mode' => 'personnalise', 'amo_taux_salarie' => 2], null],
        ];
        foreach (self::COTISATIONS as $montant => [$unite, $defaut]) {
            $erreurParDefaut = $defaut === 'pct' ? $montant : null;
            array_push(
                $cas,
                [[$montant => 99, $unite => 'pct'], null],
                [[$montant => 100, $unite => 'pct'], null],
                [[$montant => 101, $unite => 'pct'], $montant],
                [[$montant => 101, $unite => 'mad'], null],
                [[$montant => 10_000_000, $unite => 'mad'], null],
                [[$montant => 10_000_001, $unite => 'mad'], $montant],
                [[$montant => 100], null],
                [[$montant => 101], $erreurParDefaut],
                [[$montant => 101, $unite => null], $erreurParDefaut],
                [[$montant => 100, $unite => null], null],
                [[$montant => 101, $unite => 'null'], $unite],
                [[$unite => 'pct'], null],
                [[$montant => null, $unite => 'pct'], null],
            );
        }

        // On vérifie l'acceptation, indépendamment de la convergence du calcul inverse.
        foreach ($cas as [$champs, $erreur]) {
            $reponse = $this->postJson('/api/v1'.$chemin, $base + $champs);
            $contexte = $nom.' '.json_encode($champs, JSON_THROW_ON_ERROR);
            $this->assertSame($erreur === null ? 200 : 422, $reponse->status(), $contexte);
            $this->assertSame($erreur === null ? [] : [$erreur], array_keys($reponse->json('errors') ?? []), $contexte);
        }
    }

    private function schema(string $chemin, string $nom, string $principal): array
    {
        $spec = json_decode(file_get_contents(public_path('api/docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('3.0.3', $spec['openapi']);
        $corps = $spec['paths'][$chemin]['post']['requestBody']['content']['application/json'];
        $this->assertSame(['$ref' => "#/components/schemas/{$nom}"], $corps['schema']);

        $schema = $spec['components']['schemas'][$nom];
        $this->assertSame('object', $schema['type']);
        $this->assertEqualsCanonicalizing([$principal, 'type_frais_pro'], $schema['required']);
        $this->assertSame([], array_diff(array_keys($schema), ['type', 'required', 'properties', 'anyOf', 'allOf']), $nom);

        return $schema;
    }

    // L'ordre des clés, des alternatives et des valeurs d'enum est libre. Les types restent stricts.
    private static function ordonner(array $fragment): array
    {
        foreach ($fragment as $cle => $valeur) {
            if (is_array($valeur)) {
                $fragment[$cle] = self::ordonner($valeur);
            }
        }

        if (array_is_list($fragment)) {
            usort($fragment, static fn ($a, $b) => json_encode($a) <=> json_encode($b));
        } else {
            ksort($fragment);
        }

        return $fragment;
    }
}
