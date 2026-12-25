<?php

namespace Tests\Feature\Api\V1;

use App\Http\Requests\PayrollValidation;
use Tests\TestCase;

/**
 * Verrouille le contrat public de l'API (issue #168) : la specification
 * public/api/docs/openapi.json et la reference docs/API.md doivent rester
 * alignees sur la validation reelle et sur la sortie reelle du moteur.
 */
class OpenApiContractTest extends TestCase
{
    private const ENDPOINTS = [
        'gross_to_net' => [
            'path' => '/simuler/brut-vers-net',
            'schema' => 'BrutVersNetInput',
            'heading' => '### POST /api/v1/simuler/brut-vers-net',
        ],
        'net_to_gross' => [
            'path' => '/simuler/net-vers-brut',
            'schema' => 'NetVersBrutInput',
            'heading' => '### POST /api/v1/simuler/net-vers-brut',
        ],
    ];

    /**
     * Collections dont l'item porte `type` requis avec sa quantite (#345,
     * required_with), avec un type valide pour les cas de controle.
     */
    private const ITEM_COLLECTIONS = [
        'heures_sup' => ['quantite' => 'nb_heures', 'type' => 'semaine_diurne'],
        'indemnites' => ['quantite' => 'montant', 'type' => 'transport'],
    ];

    private const BASE_PAYLOADS = [
        'gross_to_net' => ['salaire_base' => 5000, 'type_frais_pro' => 'commun'],
        'net_to_gross' => ['net_cible' => 5000, 'type_frais_pro' => 'commun'],
    ];

    public function test_input_schemas_declare_exactly_the_fields_accepted_by_the_api(): void
    {
        $spec = $this->spec();

        foreach (self::ENDPOINTS as $mode => $endpoint) {
            $declared = array_keys($spec['components']['schemas'][$endpoint['schema']]['properties']);
            $accepted = PayrollValidation::apiFields($mode);

            $this->assertSame(
                [],
                array_values(array_diff($accepted, $declared)),
                "{$endpoint['schema']} : champs acceptes par l'API mais absents du schema OpenAPI."
            );
            $this->assertSame(
                [],
                array_values(array_diff($declared, $accepted)),
                "{$endpoint['schema']} : champs declares dans le schema OpenAPI mais ignores par l'API."
            );
        }
    }

    public function test_input_schemas_match_validation_types_bounds_and_required_fields(): void
    {
        $spec = $this->spec();
        $errors = [];

        foreach (self::ENDPOINTS as $mode => $endpoint) {
            $schema = $spec['components']['schemas'][$endpoint['schema']];
            $rules = $this->rulesFor($mode);

            $required = [];
            foreach ($rules as $field => $fieldRules) {
                if (str_contains($field, '.')) {
                    continue;
                }
                if (in_array('required', $fieldRules, true)) {
                    $required[] = $field;
                }
                $property = $schema['properties'][$field] ?? null;
                if ($property === null) {
                    continue; // couvert par le test de parite des champs
                }
                $this->compareProperty("{$endpoint['schema']}.{$field}", $fieldRules, $property, $errors);
            }

            foreach ($rules as $field => $fieldRules) {
                if (! preg_match('/^([a-z_]+)\.\*\.([a-z_]+)$/', $field, $m)) {
                    continue;
                }
                $property = $schema['properties'][$m[1]]['items']['properties'][$m[2]] ?? null;
                if ($property === null) {
                    $errors[] = "{$endpoint['schema']}.{$m[1]}[].{$m[2]} : absent du schema.";

                    continue;
                }
                $this->compareProperty("{$endpoint['schema']}.{$m[1]}[].{$m[2]}", $fieldRules, $property, $errors);
            }

            $indemnites = $schema['properties']['indemnites']['items']['properties']['type']['enum'] ?? [];
            $attendues = array_keys(config('payroll.indemnites'));
            sort($indemnites);
            sort($attendues);
            if ($indemnites !== $attendues) {
                $errors[] = "{$endpoint['schema']}.indemnites[].type : enum ".json_encode($indemnites).' au lieu de '.json_encode($attendues).'.';
            }

            $declaredRequired = $schema['required'] ?? [];
            sort($declaredRequired);
            sort($required);
            if ($declaredRequired !== $required) {
                $errors[] = "{$endpoint['schema']} : required ".json_encode($declaredRequired).' au lieu de '.json_encode($required).'.';
            }
        }

        $this->assertSame([], $errors, "Ecarts entre openapi.json et PayrollValidation :\n".implode("\n", $errors));
    }

    /**
     * Nullabilite (#284) : en OpenAPI 3.0.3, une propriete sans `nullable: true`
     * refuse null, meme facultative. Le schema doit donc declarer `nullable: true`
     * exactement pour les champs dont la regle Laravel contient `nullable`, au
     * premier niveau comme dans les membres des tableaux. Facultatif (absent de
     * `required`) ne vaut pas nullable : les champs obligatoires restent non
     * nullables.
     */
    public function test_input_schemas_match_validation_nullability(): void
    {
        $spec = $this->spec();
        $errors = [];

        foreach (self::ENDPOINTS as $mode => $endpoint) {
            $schema = $spec['components']['schemas'][$endpoint['schema']];

            foreach ($this->rulesFor($mode) as $field => $fieldRules) {
                if (! str_contains($field, '.')) {
                    $label = "{$endpoint['schema']}.{$field}";
                    $property = $schema['properties'][$field] ?? null;
                } elseif (preg_match('/^([a-z_]+)\.\*\.([a-z_]+)$/', $field, $m)) {
                    $label = "{$endpoint['schema']}.{$m[1]}[].{$m[2]}";
                    $property = $schema['properties'][$m[1]]['items']['properties'][$m[2]] ?? null;
                } else {
                    continue;
                }

                if ($property === null) {
                    continue; // couvert par les tests de parite des champs et des types
                }

                $attendu = in_array('nullable', $fieldRules, true);
                $declare = ($property['nullable'] ?? false) === true;

                if ($attendu !== $declare) {
                    $errors[] = "{$label} : nullable ".json_encode($declare).' au lieu de '.json_encode($attendu).'.';
                }
            }
        }

        $this->assertSame([], $errors, "Nullabilite d'openapi.json differente de PayrollValidation :\n".implode("\n", $errors));
    }

    /**
     * Obligation conditionnelle de `type` (#345). Laravel exige `type` des que la
     * quantite de la ligne est presente et non nulle (required_with, 0 compris).
     * Contrat d'item attendu en OpenAPI 3.0.3, proprietes d'item inchangees :
     *
     *   anyOf: [{required: [type]}, {not: {required: [q], properties: {q: {type: number}}}}]
     *
     * La seconde branche nie « q present et numerique » : elle couvre q omis et
     * q null (null n'est pas un number dans un schema sans nullable). La premiere
     * exige type, dont la propriete reste string/enum non nullable, donc type null
     * reste refuse. Les tests precedents ne lisent que items.properties ; celui-ci
     * lit le fragment d'item complet. Comparaison insensible a l'ordre des cles.
     */
    public function test_item_schemas_require_type_when_the_quantity_is_a_number(): void
    {
        $spec = $this->spec();
        $errors = [];

        foreach (self::ENDPOINTS as $endpoint) {
            foreach (self::ITEM_COLLECTIONS as $collection => ['quantite' => $quantite]) {
                $label = "{$endpoint['schema']}.{$collection}[]";
                $item = $spec['components']['schemas'][$endpoint['schema']]['properties'][$collection]['items'] ?? [];
                $attendu = [
                    ['required' => ['type']],
                    ['not' => ['required' => [$quantite], 'properties' => [$quantite => ['type' => 'number']]]],
                ];

                if (($item['anyOf'] ?? null) != $attendu) {
                    $errors[] = "{$label} : anyOf ".json_encode($item['anyOf'] ?? null).' au lieu de '.json_encode($attendu).'.';
                }

                // Premisses de la semantique ci-dessus, hors perimetre de la correction.
                $autres = array_values(array_diff(array_keys($item), ['type', 'properties', 'anyOf']));
                $type = $item['properties']['type'] ?? [];
                $quantiteSchema = $item['properties'][$quantite] ?? [];
                if ($autres !== []) {
                    $errors[] = "{$label} : mots-cles inattendus ".json_encode($autres).' (type ne doit pas etre requis partout).';
                }
                if (($type['type'] ?? null) !== 'string' || ($type['nullable'] ?? false) === true) {
                    $errors[] = "{$label}.type : doit rester string non nullable.";
                }
                if (($quantiteSchema['type'] ?? null) !== 'number' || ($quantiteSchema['nullable'] ?? false) !== true) {
                    $errors[] = "{$label}.{$quantite} : doit rester number nullable.";
                }
            }
        }

        $this->assertSame([], $errors, "Obligation conditionnelle de type absente ou differente dans openapi.json :\n".implode("\n", $errors));
    }

    /**
     * Matrice HTTP independante du schema (#345), item unique a l'index 0, envoye
     * comme objet JSON (l'item vide part en {} et non en []) : quantite 1 ou 0
     * sans type donne 422 sur {collection}.0.type seul ; quantite null, objet vide
     * et type valide donnent 200 ; type null avec quantite reste un 422.
     */
    public function test_item_type_requirement_matrix_over_http(): void
    {
        foreach (self::ENDPOINTS as $mode => $endpoint) {
            foreach (self::ITEM_COLLECTIONS as $collection => ['quantite' => $quantite, 'type' => $type]) {
                $chemin = "{$collection}.0.type";
                $cas = [
                    "{$quantite} 1 sans type" => [[$quantite => 1], $chemin],
                    "{$quantite} 0 sans type" => [[$quantite => 0], $chemin],
                    "{$quantite} null sans type" => [[$quantite => null], null],
                    'objet vide' => [[], null],
                    "type {$type}, {$quantite} 1" => [['type' => $type, $quantite => 1], null],
                    "type null, {$quantite} 1" => [['type' => null, $quantite => 1], $chemin],
                ];

                foreach ($cas as $libelle => [$item, $erreur]) {
                    $label = "{$mode} {$collection}[0] {$libelle}";
                    $response = $this->postJson('/api/v1'.$endpoint['path'], self::BASE_PAYLOADS[$mode] + [$collection => [(object) $item]]);
                    $errors = array_keys($response->json('errors') ?? []);

                    $this->assertSame($erreur === null ? 200 : 422, $response->status(), "{$label} : statut, erreurs ".json_encode($errors).'.');
                    $this->assertSame($erreur === null ? [] : [$erreur], $errors, "{$label} : chemin d'erreur.");
                }
            }
        }
    }

    public function test_required_input_fields_stay_non_nullable_in_validation_and_schema(): void
    {
        $spec = $this->spec();

        foreach (self::ENDPOINTS as $mode => $endpoint) {
            $schema = $spec['components']['schemas'][$endpoint['schema']];
            $rules = $this->rulesFor($mode);
            $primary = $mode === 'net_to_gross' ? 'net_cible' : 'salaire_base';

            foreach ([$primary, 'type_frais_pro'] as $field) {
                $this->assertContains('required', $rules[$field], "{$field} doit rester obligatoire ({$mode}).");
                $this->assertNotContains('nullable', $rules[$field], "{$field} ne doit pas devenir nullable dans la validation ({$mode}).");
                $this->assertContains($field, $schema['required'] ?? [], "{$endpoint['schema']}.{$field} doit rester dans required.");
                $this->assertNotTrue(
                    $schema['properties'][$field]['nullable'] ?? false,
                    "{$endpoint['schema']}.{$field} ne doit pas etre nullable dans openapi.json."
                );
            }
        }
    }

    public function test_spec_version_equals_the_application_version(): void
    {
        $this->assertSame(
            config('app.version'),
            $this->spec()['info']['version'],
            "info.version d'openapi.json doit suivre config('app.version') : a mettre a jour a chaque release."
        );
    }

    public function test_openapi_request_examples_are_accepted_and_response_examples_match_the_engine(): void
    {
        $spec = $this->spec();
        $errors = [];

        foreach (self::ENDPOINTS as $mode => $endpoint) {
            $operation = $spec['paths'][$endpoint['path']]['post'];
            $request = $operation['requestBody']['content']['application/json']['example'];
            $documented = $operation['responses']['200']['content']['application/json']['example'] ?? null;

            $response = $this->postJson('/api/v1'.$endpoint['path'], $request);
            $response->assertOk();

            if ($documented !== null) {
                $this->compareDocumented("openapi.json {$endpoint['path']}", $documented, $response->json(), $errors);
            }
        }

        $this->assertSame([], $errors, "Exemples de reponse d'openapi.json differents du moteur :\n".implode("\n", $errors));
    }

    /** Un champ ajouté au moteur se documente dans la même PR (#477). */
    public function test_le_schema_decrit_exactement_les_champs_de_la_reponse(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $documentes = $schemas['SimulationResult']['properties'];
        $types = ['integer' => 'integer', 'double' => 'number', 'boolean' => 'boolean', 'string' => 'string'];

        foreach (self::ENDPOINTS as $mode => $endpoint) {
            $requete = $this->spec()['paths'][$endpoint['path']]['post']['requestBody']['content']['application/json']['example'];
            $reponse = $this->postJson('/api/v1'.$endpoint['path'], $requete)->assertOk()->json();
            unset($reponse['resolution_net']);

            $this->assertEqualsCanonicalizing(array_keys($documentes), array_keys($reponse), $mode);
            foreach ($reponse as $champ => $valeur) {
                $type = $documentes[$champ]['type'] ?? null;
                $this->assertNotSame('', $documentes[$champ]['description'] ?? '', "{$champ} : description absente");
                $this->assertContains($type, match (true) {
                    is_array($valeur) => ['array', 'object'],
                    // JSON écrit 5000.0 comme 5000 : un nombre entier peut être un `number`.
                    is_int($valeur) => ['integer', 'number'],
                    default => [$types[gettype($valeur)] ?? null],
                }, "{$champ} : type");
            }
        }
    }

    public function test_validation_error_examples_reproduce_a_real_422(): void
    {
        $actual = $this->postJson('/api/v1/simuler/brut-vers-net', ['type_frais_pro' => 'commun'])
            ->assertStatus(422)
            ->json();

        $spec = $this->spec();
        $this->assertSame(
            $actual,
            $spec['paths']['/simuler/brut-vers-net']['post']['responses']['422']['content']['application/json']['example'],
            "L'exemple 422 d'openapi.json doit etre la reponse reelle a une requete sans salaire_base."
        );
        $this->assertSame(
            $actual['detail'],
            $spec['components']['schemas']['RFC7807Error']['properties']['detail']['example'],
            'RFC7807Error.detail doit montrer un message reellement produit.'
        );

        $blocks = $this->jsonBlocksUnder(file_get_contents(base_path('docs/API.md')), '### Erreur de validation (422)');
        $this->assertCount(1, $blocks, 'docs/API.md : un exemple 422 attendu.');
        $this->assertSame($actual, $blocks[0], "L'exemple 422 de docs/API.md doit etre la reponse reelle a une requete sans salaire_base.");
    }

    public function test_api_markdown_examples_reproduce_an_engine_run(): void
    {
        $markdown = file_get_contents(base_path('docs/API.md'));
        $errors = [];

        foreach (self::ENDPOINTS as $endpoint) {
            $blocks = $this->jsonBlocksUnder($markdown, $endpoint['heading']);
            $this->assertCount(2, $blocks, "docs/API.md {$endpoint['heading']} : un exemple de requete puis un exemple de reponse attendus.");

            [$request, $documented] = $blocks;
            $response = $this->postJson('/api/v1'.$endpoint['path'], $request);
            $response->assertOk();

            $this->compareDocumented("docs/API.md {$endpoint['path']}", $documented, $response->json(), $errors);
        }

        $this->assertSame([], $errors, "Exemples de docs/API.md differents du moteur :\n".implode("\n", $errors));
    }

    public function test_api_markdown_optional_fields_table_lists_exactly_the_accepted_fields(): void
    {
        $markdown = file_get_contents(base_path('docs/API.md'));
        $start = strpos($markdown, '## Paramètres optionnels des simulations');
        $this->assertNotFalse($start, 'Section des parametres optionnels introuvable dans docs/API.md.');
        $section = substr($markdown, $start);
        $next = strpos($section, "\n## ", 3);
        if ($next !== false) {
            $section = substr($section, 0, $next);
        }

        preg_match_all('/^\| `([a-z_]+)` \|/m', $section, $m);
        $documented = $m[1];
        sort($documented);

        $accepted = array_values(array_diff(
            array_unique(array_merge(PayrollValidation::apiFields('gross_to_net'), PayrollValidation::apiFields('net_to_gross'))),
            ['salaire_base', 'net_cible', 'type_frais_pro'],
        ));
        sort($accepted);

        $this->assertSame($accepted, $documented, 'Le tableau des parametres optionnels de docs/API.md doit lister exactement les champs acceptes par l\'API.');
    }

    public function test_documentation_page_shows_the_spec_response_examples(): void
    {
        $html = $this->get('/api-documentation')->assertOk()->getContent();

        $this->assertStringContainsString('12998.85', $html);
        $this->assertStringContainsString('8469.47', $html);
        $this->assertStringNotContainsString('8234.56', $html);
        $this->assertStringNotContainsString('9723.45', $html);
    }

    private function spec(): array
    {
        return json_decode(file_get_contents(public_path('api/docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, list<string>>
     */
    private function rulesFor(string $mode): array
    {
        $raw = $mode === 'net_to_gross'
            ? PayrollValidation::netVersBrutRules()
            : PayrollValidation::brutVersNetRules();

        $rules = [];
        foreach ($raw as $field => $fieldRules) {
            $list = is_string($fieldRules) ? explode('|', $fieldRules) : $fieldRules;
            $rules[$field] = array_values(array_filter($list, 'is_string'));
        }

        return $rules;
    }

    private function compareProperty(string $label, array $rules, array $property, array &$errors): void
    {
        $type = match (true) {
            in_array('integer', $rules, true) => 'integer',
            in_array('numeric', $rules, true) => 'number',
            in_array('boolean', $rules, true) => 'boolean',
            in_array('array', $rules, true) => 'array',
            default => 'string',
        };
        if (($property['type'] ?? null) !== $type) {
            $errors[] = "{$label} : type ".json_encode($property['type'] ?? null)." au lieu de \"{$type}\".";
        }

        $bounds = [];
        foreach ($rules as $rule) {
            if (preg_match('/^(min|max):(.+)$/', $rule, $m)) {
                $bounds[$m[1]] = (float) $m[2];
            }
            if (str_starts_with($rule, 'in:')) {
                $enum = explode(',', substr($rule, 3));
                $declared = $property['enum'] ?? [];
                sort($enum);
                sort($declared);
                if ($enum !== $declared) {
                    $errors[] = "{$label} : enum ".json_encode($declared).' au lieu de '.json_encode($enum).'.';
                }
            }
        }

        $keys = $type === 'array'
            ? ['min' => 'minItems', 'max' => 'maxItems']
            : ['min' => 'minimum', 'max' => 'maximum'];

        foreach ($keys as $bound => $key) {
            $expected = $bounds[$bound] ?? null;
            $declared = isset($property[$key]) ? (float) $property[$key] : null;
            if ($expected !== $declared) {
                $errors[] = "{$label} : {$key} ".json_encode($declared).' au lieu de '.json_encode($expected).'.';
            }
        }
    }

    /**
     * Compare recursivement les valeurs documentees a la reponse reelle.
     * Un objet de remplissage {"...": "..."} signale un contenu volontairement elide.
     */
    private function compareDocumented(string $label, mixed $documented, mixed $actual, array &$errors, string $path = ''): void
    {
        if ($documented === ['...' => '...']) {
            return;
        }

        if (is_array($documented) && $documented !== [] && ! array_is_list($documented)) {
            if (! is_array($actual)) {
                $errors[] = "{$label} {$path} : objet documente, recu ".json_encode($actual).'.';

                return;
            }
            foreach ($documented as $key => $value) {
                if (! array_key_exists($key, $actual)) {
                    $errors[] = "{$label} {$path}.{$key} : champ documente absent de la reponse.";

                    continue;
                }
                $this->compareDocumented($label, $value, $actual[$key], $errors, "{$path}.{$key}");
            }

            return;
        }

        if (is_int($documented) || is_float($documented)) {
            if (! (is_int($actual) || is_float($actual)) || abs($documented - $actual) > 0.005) {
                $errors[] = "{$label} {$path} : documente ".json_encode($documented).', moteur '.json_encode($actual).'.';
            }

            return;
        }

        if ($documented !== $actual) {
            $errors[] = "{$label} {$path} : documente ".json_encode($documented).', moteur '.json_encode($actual).'.';
        }
    }

    /**
     * @return list<array<mixed>>
     */
    private function jsonBlocksUnder(string $markdown, string $heading): array
    {
        $start = strpos($markdown, $heading);
        $this->assertNotFalse($start, "Section {$heading} introuvable dans docs/API.md.");

        $section = substr($markdown, $start + strlen($heading));
        $next = preg_match('/^#{2,3} /m', $section, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($section);
        $section = substr($section, 0, $next);

        preg_match_all('/```json\n(.*?)```/s', $section, $blocks);

        return array_map(
            fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR),
            $blocks[1],
        );
    }
}
