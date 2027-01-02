<?php

namespace Tests\Unit;

use App\Http\Requests\PayrollValidation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    public function test_all_supported_locales_have_the_same_interface_keys(): void
    {
        foreach (['ui', 'projection'] as $catalog) {
            $reference = $this->flattenKeys(require lang_path("fr/{$catalog}.php"));

            foreach (array_keys(config('app.supported_locales')) as $locale) {
                $keys = $this->flattenKeys(require lang_path("{$locale}/{$catalog}.php"));
                $this->assertSame($reference, $keys, "{$locale}/{$catalog}.php");
            }
        }
    }

    public function test_all_supported_locales_have_the_same_projection_parameters(): void
    {
        $reference = Arr::dot(require lang_path('fr/projection.php'));

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $messages = Arr::dot(require lang_path("{$locale}/projection.php"));

            foreach ($reference as $key => $message) {
                $this->assertArrayHasKey($key, $messages, $locale);
                $this->assertSame(
                    $this->parameters($message),
                    $this->parameters($messages[$key]),
                    "{$locale} : projection.{$key}",
                );
            }
        }
    }

    public function test_all_supported_locales_have_the_same_validation_keys(): void
    {
        $reference = $this->flattenKeys(require lang_path('fr/validation.php'));

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $this->assertSame($reference, $this->flattenKeys(require lang_path("{$locale}/validation.php")), $locale);
        }
    }

    public function test_validation_catalogs_cover_every_rule_and_field_used_by_the_payroll_forms(): void
    {
        $rules = ['required', 'required_with', 'numeric', 'integer', 'boolean', 'array', 'in', 'distinct', 'min.numeric', 'max.numeric', 'max.array'];
        $fields = array_keys(array_merge(
            PayrollValidation::webRules('gross_to_net'),
            PayrollValidation::webRules('net_to_gross'),
            PayrollValidation::brutVersNetRules(),
            PayrollValidation::netVersBrutRules(),
        ));

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $catalog = require lang_path("{$locale}/validation.php");

            foreach ($rules as $rule) {
                $this->assertTrue(Arr::has($catalog, $rule), "{$locale} : message manquant pour la regle {$rule}.");
            }

            foreach ($fields as $field) {
                $this->assertArrayHasKey($field, $catalog['attributes'], "{$locale} : nom lisible manquant pour {$field}.");
            }
        }
    }

    /**
     * Une clé absente des catalogues s'affiche telle quelle sur la page (#443).
     * Les clés assemblées à l'exécution restent couvertes par les tests de rendu.
     */
    public function test_every_literal_interface_key_used_by_views_and_app_exists(): void
    {
        $catalog = [
            'ui' => require lang_path('fr/ui.php'),
            'projection' => require lang_path('fr/projection.php'),
        ];
        $used = array_fill_keys(array_keys($catalog), 0);
        $missing = [];

        foreach ([resource_path('views'), app_path()] as $directory) {
            foreach (File::allFiles($directory) as $file) {
                preg_match_all('/([\'"])((?:ui|projection)\.[\w.]*\w)\1(?!\s*\.)/', $file->getContents(), $matches);

                foreach ($matches[2] as $key) {
                    $used[explode('.', $key, 2)[0]]++;

                    if (! Arr::has($catalog, $key)) {
                        $missing[] = "{$file->getRelativePathname()} : {$key}";
                    }
                }
            }
        }

        foreach ($used as $name => $count) {
            $this->assertGreaterThan(0, $count, "Aucune clé littérale de {$name} relevée dans les vues ou l’application.");
        }

        $this->assertSame([], $missing);
    }

    private function parameters(string $message): array
    {
        preg_match_all('/:[\p{L}\p{M}\p{N}_]+/u', $message, $matches);
        sort($matches[0]);

        return $matches[0];
    }

    private function flattenKeys(array $messages, string $prefix = ''): array
    {
        $keys = [];

        foreach ($messages as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            $keys = is_array($value)
                ? [...$keys, ...$this->flattenKeys($value, $path)]
                : [...$keys, $path];
        }

        sort($keys);

        return $keys;
    }

    public function test_l_arabe_nomme_le_bulletin_d_un_seul_terme(): void
    {
        foreach (glob(dirname(__DIR__, 2).'/lang/ar/*.php') as $fichier) {
            $this->assertDoesNotMatchRegularExpression(
                '/(كشف|كشوف|بيان|بيانات|ورقة|أوراق) (ال)?(أجر|أجور)/u',
                (string) file_get_contents($fichier),
                basename($fichier),
            );
        }
    }
}
