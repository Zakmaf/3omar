<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Classes communes de l'interface (#59) : aucune couleur partagée en ligne dans une vue. */
class StylesCommunsTest extends TestCase
{
    public function test_aucune_vue_ne_reecrit_en_ligne_une_couleur_commune(): void
    {
        preg_match_all('/\.(?:text-tone|bg-tone|bg-soft)-[a-z-]+ \{ (color|background): var\((--[a-z0-9-]+)\)/', File::get(resource_path('views/layouts/app.blade.php')), $communes, PREG_SET_ORDER);
        $this->assertGreaterThan(20, count($communes));
        $interdites = array_map(fn (array $c): string => preg_quote("{$c[1]}:var({$c[2]})", '/'), $communes);
        $trouvees = [];

        foreach (File::allFiles(resource_path('views')) as $vue) {
            preg_match_all('/style="[^"]*(?<![a-z-])(?:'.implode('|', $interdites).')[^"]*"/', str_replace(': var(', ':var(', $vue->getContents()), $lignes);
            foreach ($lignes[0] as $style) {
                $trouvees[] = $vue->getRelativePathname().' : '.$style;
            }
        }

        $this->assertSame([], $trouvees, 'Utiliser les classes communes de docs/UX.md.');
    }

    public function test_une_balise_ne_porte_pas_deux_attributs_de_classe(): void
    {
        // Le navigateur ignore le second attribut : la moitié des classes disparaîtrait.
        foreach (File::allFiles(resource_path('views')) as $vue) {
            $this->assertDoesNotMatchRegularExpression('/@class\(\[[^\]]*(?:\[[^\]]*\][^\]]*)*\]\)[^<>]*\sclass="/', $vue->getContents(), $vue->getRelativePathname());
        }
    }
}
