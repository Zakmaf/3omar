<?php

namespace App\Services;

/** Noms des heures supplémentaires dans la langue active (#17), taux lus dans la configuration. */
class PresentationHeures
{
    /** @return array<string, string> */
    public function toutes(): array
    {
        $types = [];

        foreach (config('payroll.heures_sup.majorations') as $type => $taux) {
            $types[$type] = __("ui.overtime.types.{$type}", ['pct' => (string) round($taux * 100, 2)]);
        }

        return $types;
    }
}
