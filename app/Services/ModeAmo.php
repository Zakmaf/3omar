<?php

namespace App\Services;

/** Constat sur le bulletin salarié, sans déduction sur le statut juridique de l'employeur. */
enum ModeAmo: string
{
    case Standard = 'standard';
    case SansPrelevement = 'sans_prelevement';
    case Personnalise = 'personnalise';

    public static function depuisSaisie(array $input): self
    {
        if (isset($input['amo_mode'])) {
            return self::from($input['amo_mode']);
        }

        // V1 et liens historiques. Le booléen seul activait un taux nul.
        if (empty($input['amo_taux_salarie_personnalise'])) {
            return self::Standard;
        }

        return (float) ($input['amo_taux_salarie'] ?? 0) > 0 ? self::Personnalise : self::SansPrelevement;
    }
}
