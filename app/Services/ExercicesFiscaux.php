<?php

namespace App\Services;

/**
 * Résolution des exercices fiscaux déclarés dans config('payroll.exercices')
 * (issue #281). Lecture seule : la configuration n'est jamais modifiée.
 *
 * Partagé par la validation (API, formulaire, liens partagés) et par le
 * moteur, pour qu'un exercice soit accepté ou refusé selon la même règle.
 *
 * - Sans exercice (absent, null ou vide), config('payroll.exercice_defaut') :
 *   formulaire web, API v1 et moteur appliquent la même règle.
 * - Un exercice retiré est antérieur au premier exercice déclaré. Le moteur et
 *   l'API le refusent ; un lien partagé qui le porte est recalculé sous
 *   l'exercice par défaut, avec un avis (SimulationCodec, #297).
 * - Un exercice n'est calculable que si son profil déclare un barème IR, des
 *   frais professionnels complets (fraisProComplets) et une réduction pour
 *   charges de famille (chargesFamille). Un profil de trajectoire (2028 à
 *   2031, barème seul) est refusé, jamais complété par d'autres valeurs.
 * - Seules les catégories de frais professionnels rattachées par le profil
 *   sont calculables (#282).
 */
class ExercicesFiscaux
{
    /** Métadonnées de provenance exposées dans chaque résultat (reference_fiscale). */
    private const METADONNEES = ['statut', 'source', 'reference_ir', 'periode', 'date_effet_projetee', 'validation_legale'];

    /** Catégories de frais professionnels saisissables (champ type_frais_pro). */
    public const CATEGORIES = ['commun', 'journaliste', 'artiste'];

    /** Exercice appliqué sans exercice explicite. */
    public function defaut(): int
    {
        return (int) config('payroll.exercice_defaut');
    }

    /**
     * Vrai si la valeur ne désigne aucun exercice : absente, null ou chaîne
     * blanche. Une valeur malformée (« abc », 2027.5) n'est pas absente : elle
     * reste soumise à la validation, qui la refuse.
     */
    public function estAbsent(mixed $exercice): bool
    {
        return $exercice === null || (is_string($exercice) && trim($exercice) === '');
    }

    /**
     * Vrai si la valeur désigne un exercice retiré : une année antérieure au
     * premier exercice déclaré.
     */
    public function estRetire(mixed $exercice): bool
    {
        $annee = $this->estAbsent($exercice) ? null : $this->resoudre($exercice);

        return $annee !== null && $annee < min($this->declares());
    }

    /**
     * Saisie dont l'exercice absent est remplacé par l'exercice par défaut ; un
     * exercice présent, même invalide, est conservé tel quel pour être validé.
     */
    public function avecExercice(array $saisie): array
    {
        if ($this->estAbsent($saisie['exercice'] ?? null)) {
            $saisie['exercice'] = $this->defaut();
        }

        return $saisie;
    }

    /**
     * Exercice demandé, ou l'exercice par défaut. Une valeur non
     * entière est rendue telle quelle à la validation, qui la refuse.
     */
    public function resoudre(mixed $exercice): ?int
    {
        // Une chaîne entièrement blanche vaut absence, comme pour TrimStrings et
        // la validation Laravel, qui n'applique pas ses règles à cette valeur.
        if ($this->estAbsent($exercice)) {
            return $this->defaut();
        }

        if (is_int($exercice)) {
            return $exercice;
        }

        if (is_string($exercice) && preg_match('/^\d{4}$/', $exercice) === 1) {
            return (int) $exercice;
        }

        return null;
    }

    /**
     * @return list<int>
     */
    public function declares(): array
    {
        return array_map('intval', array_keys(config('payroll.exercices', [])));
    }

    /** Dernière année dont le barème est voté. */
    public function derniereAnnee(): int
    {
        return max($this->declares());
    }

    /**
     * Limites de l'assurance retraite de l'exercice par défaut, en pourcentage,
     * pour les textes qui les citent.
     *
     * @return array{plafond: string, part: string}
     */
    public function limitesRetraite(): array
    {
        $part = $this->parametre($this->defaut(), 'retraite_patronale')['exoneration_max_pct'] ?? 0;

        return [
            'plafond' => (string) round(config('payroll.retraite_complementaire.deduction_ir_max_pct') * 100, 2),
            'part' => (string) round($part * 100, 2),
        ];
    }

    public function existe(int $exercice): bool
    {
        return is_array(config("payroll.exercices.{$exercice}"));
    }

    public function calculable(int $exercice): bool
    {
        return $this->existe($exercice)
            && is_array($this->parametre($exercice, 'ir_baremes'))
            && $this->fraisProComplets($this->parametre($exercice, 'frais_pro'))
            && $this->chargesFamille($exercice) !== null;
    }

    /**
     * Réduction pour charges de famille (CGI 74-I) d'un exercice existant, en
     * montants annuels canoniques, ou null si le profil ne la déclare pas.
     *
     * @return array{par_personne_annuel: float, plafond_annuel: float, reference: ?string}|null
     */
    public function chargesFamille(int $exercice): ?array
    {
        $charges = $this->parametre($exercice, 'charges_famille');

        if (! is_array($charges)
            || ! is_numeric($charges['par_personne_annuel'] ?? null)
            || ! is_numeric($charges['plafond_annuel'] ?? null)) {
            return null;
        }

        return [
            'par_personne_annuel' => (float) $charges['par_personne_annuel'],
            'plafond_annuel' => (float) $charges['plafond_annuel'],
            'reference' => isset($charges['reference']) ? (string) $charges['reference'] : null,
        ];
    }

    /**
     * Plafond mensuel des frais professionnels d'un exercice calculable :
     * plafond annuel ÷ nb_mois, arrondi comme le moteur.
     */
    public function plafondFraisProMensuel(int $exercice): float
    {
        return round($this->parametre($exercice, 'frais_pro')['plafond_annuel'] / config('payroll.ir.nb_mois'), 2);
    }

    /**
     * Trajectoire des barèmes IR déclarés, lue dans les profils (aucun montant
     * recopié) : pour chaque exercice doté d'un barème, sa portée (bulletin
     * complet ou barème seul), sa date d'effet, le seuil exonéré exprimé en
     * revenu net imposable annuel, ses tranches et les réformes datées non
     * modélisées.
     *
     * @return list<array{exercice: int, statut: string, portee: string, calculable: bool, date_effet: ?string, seuil_exonere: ?float, tranches: list<array{min: float, max: ?float, taux: float}>, reference_ir: ?string, reformes_non_modelisees: list<array{cle: string, date_effet: string, reference: string}>}>
     */
    public function trajectoire(): array
    {
        $lignes = [];

        foreach ($this->declares() as $annee) {
            $baremes = $this->parametre($annee, 'ir_baremes');

            if (! is_array($baremes) || $baremes === []) {
                continue;
            }

            $profil = config("payroll.exercices.{$annee}");
            $premiere = $baremes[0];
            $exonere = (float) ($premiere['taux'] ?? 1) === 0.0;

            $lignes[] = [
                'exercice' => $annee,
                'statut' => (string) ($profil['statut'] ?? ''),
                'portee' => (string) ($profil['portee'] ?? ($this->calculable($annee) ? 'complet' : 'bareme_seul')),
                'calculable' => $this->calculable($annee),
                'date_effet' => $profil['date_effet_projetee'] ?? ($profil['periode']['debut'] ?? null),
                'seuil_exonere' => $exonere && isset($premiere['max']) ? (float) $premiere['max'] : null,
                'tranches' => array_map(fn (array $t): array => [
                    'min' => (float) $t['min'],
                    'max' => isset($t['max']) ? (float) $t['max'] : null,
                    'taux' => (float) $t['taux'],
                ], $baremes),
                'reference_ir' => isset($profil['reference_ir']) ? (string) $profil['reference_ir'] : null,
                'reformes_non_modelisees' => array_values($profil['reformes_non_modelisees'] ?? []),
            ];
        }

        return $lignes;
    }

    /**
     * Frais professionnels exploitables par le moteur (#282) : taux unique,
     * plafond annuel canonique et liste explicite des catégories rattachées.
     * Un profil partiel n'est jamais calculable : il n'est pas complété.
     */
    public function fraisProComplets(mixed $fraisPro): bool
    {
        return is_array($fraisPro)
            && is_numeric($fraisPro['taux'] ?? null)
            && is_numeric($fraisPro['plafond_annuel'] ?? null)
            && is_array($fraisPro['categories'] ?? null)
            && $fraisPro['categories'] !== [];
    }

    /**
     * Catégories de frais professionnels calculables pour un exercice
     * calculable : uniquement celles que le profil rattache explicitement à
     * son régime.
     *
     * @return list<string>
     */
    public function categoriesFraisPro(int $exercice): array
    {
        $fraisPro = $this->parametre($exercice, 'frais_pro');

        if (! $this->fraisProComplets($fraisPro)) {
            return [];
        }

        return array_values(array_map('strval', $fraisPro['categories']));
    }

    /**
     * Message traduit si la catégorie demandée n'est pas calculable dans
     * l'exercice demandé, null sinon. Un exercice lui-même invalide ou non
     * calculable n'est pas jugé ici : son erreur est portée par le champ
     * exercice (erreur()). Une catégorie inconnue de l'application est
     * refusée par la règle `in` du champ.
     */
    public function erreurCategorie(mixed $exercice, mixed $categorie): ?string
    {
        if ($this->erreur($exercice) !== null || ! in_array($categorie, self::CATEGORIES, true)) {
            return null;
        }

        $annee = $this->resoudre($exercice);

        if (in_array($categorie, $this->categoriesFraisPro($annee), true)) {
            return null;
        }

        return $this->messageCategorie($annee);
    }

    public function messageCategorie(int $exercice): string
    {
        return __('ui.validation.category_not_supported', ['exercice' => $exercice]);
    }

    /**
     * Paramètre d'un profil existant, ou null si le profil ne le déclare pas.
     */
    public function parametre(int $exercice, string $cle): mixed
    {
        if (! $this->existe($exercice)) {
            throw new \InvalidArgumentException(__('ui.validation.exercise_unknown', ['exercice' => $exercice]));
        }

        return config("payroll.exercices.{$exercice}.{$cle}");
    }

    /**
     * Métadonnées juridiques d'un profil existant, lues brutes.
     * Ni barème ni frais professionnels, et aucun lien avec la version
     * applicative ni avec la date du jour.
     *
     * @return array{statut: mixed, source: mixed, reference_ir: mixed, periode: mixed, date_effet_projetee: mixed, validation_legale: mixed}
     */
    public function referenceFiscale(int $exercice): array
    {
        if (! $this->existe($exercice)) {
            throw new \InvalidArgumentException(__('ui.validation.exercise_unknown', ['exercice' => $exercice]));
        }

        $profil = config("payroll.exercices.{$exercice}");
        $reference = [];

        foreach (self::METADONNEES as $cle) {
            $reference[$cle] = $profil[$cle] ?? null;
        }

        return $reference;
    }

    /**
     * Message d'erreur traduit si l'exercice demandé ne peut pas servir à un
     * calcul complet, null s'il est calculable.
     */
    public function erreur(mixed $exercice): ?string
    {
        $annee = $this->resoudre($exercice);

        if ($annee === null || ! $this->existe($annee)) {
            return __('ui.validation.exercise_unknown', ['exercice' => is_scalar($exercice) ? (string) $exercice : '']);
        }

        if (! $this->calculable($annee)) {
            return __('ui.validation.exercise_not_calculable', ['exercice' => $annee]);
        }

        return null;
    }

    /**
     * Paramètres d'un exercice calculable, ou exception explicite avant tout
     * calcul.
     *
     * @return array{exercice: int, ir_baremes: array, frais_pro: array, charges_famille: array, retraite_patronale: array|null, reference_fiscale: array}
     */
    public function profilCalculable(mixed $exercice): array
    {
        $erreur = $this->erreur($exercice);

        if ($erreur !== null) {
            throw new \InvalidArgumentException($erreur);
        }

        $annee = $this->resoudre($exercice);

        return [
            'exercice' => $annee,
            'ir_baremes' => $this->parametre($annee, 'ir_baremes'),
            'frais_pro' => $this->parametre($annee, 'frais_pro'),
            'charges_famille' => $this->chargesFamille($annee),
            // Limite de la part employeur de retraite (#350) : le moteur n'en
            // tire qu'un avertissement, jamais un calcul.
            'retraite_patronale' => config("payroll.exercices.{$annee}.retraite_patronale"),
            'reference_fiscale' => $this->referenceFiscale($annee),
        ];
    }
}
