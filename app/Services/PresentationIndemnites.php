<?php

namespace App\Services;

/**
 * Texte des indemnités et avantages dans la langue active (#158, #17). Les
 * règles viennent de config('payroll.indemnites') ; rien n'est calculé ici.
 */
class PresentationIndemnites
{
    /**
     * @return array<string, array{label: string, ir: string, social: string, aide: string, nature: bool, plafond_ir: array, exclut: list<string>}>
     */
    public function toutes(): array
    {
        $types = [];

        foreach (config('payroll.indemnites') as $type => $cfg) {
            $ir = $this->plafond($cfg['plafond_ir']);
            $social = $this->plafond($cfg['plafond_social']);
            $nature = $cfg['versement'] === 'nature';

            $types[$type] = [
                'label' => __("ui.allowances.types.{$type}.label"),
                'ir' => $ir,
                'social' => $social,
                'aide' => implode(' ', [
                    $cfg['plafond_ir'] === [] && $cfg['plafond_social'] === []
                        ? __('ui.allowances.fully_subject')
                        : __('ui.allowances.help_line', ['ir' => $ir, 'social' => $social]),
                    __('ui.allowances.'.($nature ? 'in_kind' : 'cash')),
                    __("ui.allowances.types.{$type}.condition"),
                    ...($cfg['plafond_ir'] === [] ? [] : [__('ui.allowances.hypothesis')]),
                ]),
                'nature' => $nature,
                'plafond_ir' => $cfg['plafond_ir'],
                'exclut' => $cfg['exclut'] ?? [],
            ];
        }

        return $types;
    }

    /** @param  array<string, float|int>  $regle */
    private function plafond(array $regle): string
    {
        if ($regle === []) {
            return __('ui.allowances.cap_none');
        }

        $pct = $regle['pct_base'] ?? $regle['pct_brut'] ?? 0;

        return __('ui.allowances.cap_'.implode('_', array_keys($regle)), [
            'amount' => $this->nombre((float) reset($regle)),
            'pct' => $this->nombre($pct * 100),
        ]);
    }

    /** Mêmes séparateurs que le script du formulaire (toLocaleString). */
    private function nombre(float $valeur): string
    {
        [$decimale, $milliers] = match (app()->getLocale()) {
            'en' => ['.', ','],
            'ar' => [',', '.'],
            default => [',', "\u{00A0}"],
        };

        return number_format($valeur, round($valeur, 2) === round($valeur) ? 0 : 2, $decimale, $milliers);
    }
}
