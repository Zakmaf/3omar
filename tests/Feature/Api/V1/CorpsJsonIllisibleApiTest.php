<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Un corps JSON illisible est annoncé comme tel, pas comme un champ oublié (#462). */
class CorpsJsonIllisibleApiTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function routes(): array
    {
        return [
            'brut vers net' => ['/api/v1/simuler/brut-vers-net'],
            'net vers brut' => ['/api/v1/simuler/net-vers-brut'],
        ];
    }

    private function envoyer(string $url, string $corps, string $type = 'application/json'): TestResponse
    {
        return $this->call('POST', $url, server: ['CONTENT_TYPE' => $type, 'HTTP_ACCEPT' => 'application/json'], content: $corps);
    }

    #[DataProvider('routes')]
    public function test_un_json_mal_forme_donne_un_400_sans_reprendre_le_corps(string $url): void
    {
        foreach (['{"salaire_base": 12345,}', '{"salaire_base": 12345', "{\"type_frais_pro\": \"\xB1\"}"] as $corps) {
            $reponse = $this->envoyer($url, $corps)->assertStatus(400)->assertExactJson([
                'type' => 'about:blank',
                'title' => 'Bad Request',
                'status' => 400,
                'detail' => 'The request body is not valid JSON.',
            ]);

            $this->assertStringNotContainsString('12345', $reponse->getContent());
        }
    }

    #[DataProvider('routes')]
    public function test_un_corps_lisible_ou_vide_garde_la_validation_habituelle(string $url): void
    {
        foreach (['', '{}', '[]'] as $corps) {
            $this->envoyer($url, $corps)->assertStatus(422)->assertJsonStructure(['errors' => ['type_frais_pro']]);
        }

        $this->envoyer($url, '{"salaire_base": 12345,}', 'application/x-www-form-urlencoded')->assertStatus(422);
    }
}
