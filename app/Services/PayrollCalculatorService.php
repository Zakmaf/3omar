<?php

namespace App\Services;

use App\Http\Requests\PayrollValidation;

/**
 * Service de calcul du bulletin de paie marocain — Exercice 2026
 *
 * Séquence réglementaire :
 *  0. Ancienneté = salaire_base × taux (Art. 350 Code du Travail)
 *  1. SBI = salaire_base + primes + heures_sup
 *         + excédent des indemnités au-delà des plafonds (part imposable)
 *  2. CNSS salarié = min(SBI, plafond) × 4,48%      (Dahir 1-72-184)
 *  3. AMO salarié  = SBI × 2,26%                    (Loi 65-00)
 *  4. CIMR salarié = SBI × taux_choisi               (Art. 28-III CGI)
 *     CIMR employeur = SBI × taux_employeur          (charge patronale)
 *  5. SNC  = SBI − CNSS − AMO − CIMR_salarié
 *  6. FP   = min(SBI × taux_fp, plafond_fp)          (Art. 59 I-A CGI — assiette = revenu brut imposable)
 *  7. RNI mensuel = SNC − FP
 *  8. IR   = barème(RNI × 12 − retraite_comp)       (Art. 73 CGI)
 *          − déduction charges de famille             (Art. 74 CGI)
 *  9. Indemnités exonérées (dans la limite des plafonds — Arrêté 1314-25)
 * 10. Avantages CNSS exonérés : imposables IR, exclus de CNSS/AMO
 * 11. Net  = SBI − CNSS − AMO − CIMR_salarié − IR + Indemnités exonérées − Retenues
 * 12. Coût employeur = brut total versé + cotisations patronales + CIMR employeur
 */
class PayrollCalculatorService
{
    private const NET_RESOLUTION_PRECISION = 0.01;

    private const NET_RESOLUTION_MAX_ITERATIONS = 80;

    /**
     * Plafond technique du solveur net vers brut (#315) : la borne de saisie de
     * salaire_base, pour qu'aucune base explorée ou rendue ne soit refusée par
     * une simulation brut vers net. Borne technique, pas une valeur réglementaire.
     */
    private const NET_RESOLUTION_MAX_BASE = PayrollValidation::MONTANT_MAX;

    /*
     * Catégorie de chaque avertissement (#208), réservée au rendu web : la
     * liste publique `avertissements` reste inchangée (contenu, ordre,
     * traductions) ; la clé ci-dessous lui est alignée index par index et
     * n'est jamais publiée par l'API (voir sansDonneesWeb()).
     *  - réglementaire : règle ou plafond légal (SMIG, plafonds CIMR, charges
     *    de famille, déduction retraite, indemnités) ;
     *  - hypothèse : choix de saisie de l'utilisateur (AMO personnalisée,
     *    charges patronales inconnues) ;
     *  - vérification : cohérence du résultat (net négatif, résolution du net
     *    cible), ni légale ni simple hypothèse.
     */
    public const CLE_CATEGORIES_AVERTISSEMENTS = 'avertissements_categories';

    public const AVERTISSEMENT_REGLEMENTAIRE = 'reglementaire';

    public const AVERTISSEMENT_HYPOTHESE = 'hypothese';

    public const AVERTISSEMENT_VERIFICATION = 'verification';

    public function __construct(private ExercicesFiscaux $exercices = new ExercicesFiscaux) {}

    /** Résultat publié par l'API : sans les données propres au rendu web. */
    public static function sansDonneesWeb(array $resultat): array
    {
        unset($resultat[self::CLE_CATEGORIES_AVERTISSEMENTS]);

        return $resultat;
    }

    private function r2(float $v): float
    {
        return round($v, 2);
    }

    /** Montant d'un avertissement, au format de la page résultat : 3 422,72. */
    private function formaterMontant(float $montant): string
    {
        return number_format($montant, 2, ',', ' ');
    }

    /** Taux d'un avertissement en pourcentage, sans zéros inutiles : 0.0226 donne 2,26. */
    private function formaterTaux(float $taux): string
    {
        return rtrim(rtrim(number_format($taux * 100, 2, ',', ' '), '0'), ',');
    }

    /**
     * Barème de l'exercice demandé (repli 2026 sans exercice). Seul le barème
     * est requis ici : un exercice prospectif sans frais professionnels reste
     * refusé par calculer() et resoudreDepuisNet().
     *
     * Sans appelant de production depuis #283 (le calcul passe par
     * appliquerBareme() avec le barème du profil résolu) : point d'entrée
     * conservé pour les tests de barème par exercice, même résultat.
     */
    private function calculerIRAnnuelBrut(float $rniAnnuel, ?int $exercice = null): array
    {
        return $this->appliquerBareme(
            $rniAnnuel,
            $this->exercices->parametre($exercice ?? $this->exercices->defaut(), 'ir_baremes'),
        );
    }

    /** Barème progressif annuel (Art. 73 CGI) appliqué aux tranches données. */
    private function appliquerBareme(float $rniAnnuel, array $baremes): array
    {
        if ($rniAnnuel <= 0) {
            return ['montant' => 0.0, 'tranche' => $baremes[0]];
        }

        $tranche = $baremes[count($baremes) - 1];

        foreach ($baremes as $t) {
            if ($t['max'] === null || $rniAnnuel <= $t['max']) {
                $tranche = $t;
                break;
            }
        }

        $ir = max(0.0, $rniAnnuel * $tranche['taux'] - $tranche['deduction']);

        return ['montant' => $this->r2($ir), 'tranche' => $tranche];
    }

    private function plafondIndemnite(string $type, float $salaireBase, int $joursTravailles): float
    {
        $config = config("payroll.indemnites.{$type}");
        if (! $config) {
            return 0.0;
        }
        if ($config['base_salaire']) {
            return $this->r2($salaireBase * $config['pct']);
        }
        if (! empty($config['par_jour'])) {
            return $this->r2($config['montant'] * $joursTravailles);
        }

        return (float) $config['montant'];
    }

    public function resoudreDepuisNet(array $input): array
    {
        // Exercice vérifié une fois, avant toute itération. Chaque itération
        // reprend $input, donc le même exercice (ou le même repli 2026).
        $this->exercices->profilCalculable($input['exercice'] ?? null);

        $netCible = (float) ($input['net_cible'] ?? 0);

        if ($netCible <= 0) {
            throw new \InvalidArgumentException('Le net cible doit être strictement positif.');
        }

        $solverInput = $input;
        $borneBasse = 0.0;
        $resultatBas = $this->calculer(array_merge($solverInput, ['salaire_base' => $borneBasse]));
        $meilleurResultat = $resultatBas;
        $meilleurEcart = abs($resultatBas['salaire_net'] - $netCible);
        $iterations = 0;

        if ($resultatBas['salaire_net'] >= $netCible) {
            return $this->avecResolutionNet(
                $meilleurResultat,
                $netCible,
                $meilleurEcart,
                $iterations,
                $borneBasse,
                $borneBasse,
                $meilleurEcart <= self::NET_RESOLUTION_PRECISION,
                __('ui.result.warning_net_already_reached')
            );
        }

        // Premier candidat haut et chaque doublement bornés au plafond (#315).
        $plafondBase = (float) self::NET_RESOLUTION_MAX_BASE;
        $borneHaute = min(max($netCible * 2, (float) config('payroll.smig.mensuel'), 1000.0), $plafondBase);
        $resultatHaut = $this->calculer(array_merge($solverInput, ['salaire_base' => $borneHaute]));

        while ($resultatHaut['salaire_net'] < $netCible && $borneHaute < $plafondBase) {
            $ecartHaut = abs($resultatHaut['salaire_net'] - $netCible);
            if ($ecartHaut < $meilleurEcart) {
                $meilleurEcart = $ecartHaut;
                $meilleurResultat = $resultatHaut;
            }

            $borneBasse = $borneHaute;
            $borneHaute = min($borneHaute * 2, $plafondBase);
            $resultatHaut = $this->calculer(array_merge($solverInput, ['salaire_base' => $borneHaute]));
        }

        $ecartHaut = abs($resultatHaut['salaire_net'] - $netCible);
        if ($ecartHaut < $meilleurEcart) {
            $meilleurEcart = $ecartHaut;
            $meilleurResultat = $resultatHaut;
        }

        if ($resultatHaut['salaire_net'] < $netCible) {
            return $this->avecResolutionNet(
                $meilleurResultat,
                $netCible,
                $meilleurEcart,
                $iterations,
                $borneBasse,
                $borneHaute,
                false,
                __('ui.result.warning_net_unreachable')
            );
        }

        while ($iterations < self::NET_RESOLUTION_MAX_ITERATIONS) {
            $iterations++;
            $candidat = ($borneBasse + $borneHaute) / 2;
            $resultat = $this->calculer(array_merge($solverInput, ['salaire_base' => $candidat]));
            $ecart = abs($resultat['salaire_net'] - $netCible);

            if ($ecart < $meilleurEcart) {
                $meilleurEcart = $ecart;
                $meilleurResultat = $resultat;
            }

            if ($ecart <= self::NET_RESOLUTION_PRECISION) {
                break;
            }

            if ($resultat['salaire_net'] < $netCible) {
                $borneBasse = $candidat;
            } else {
                $borneHaute = $candidat;
            }
        }

        return $this->avecResolutionNet(
            $meilleurResultat,
            $netCible,
            $meilleurEcart,
            $iterations,
            $borneBasse,
            $borneHaute,
            $meilleurEcart <= self::NET_RESOLUTION_PRECISION,
            null
        );
    }

    private function avecResolutionNet(
        array $resultat,
        float $netCible,
        float $ecart,
        int $iterations,
        float $borneBasse,
        float $borneHaute,
        bool $converge,
        ?string $avertissement
    ): array {
        $ecartArrondi = $this->r2($ecart);

        $resultat['mode'] = 'net_to_gross';
        $resultat['resolution_net'] = [
            'net_cible' => $this->r2($netCible),
            'net_obtenu' => $resultat['salaire_net'],
            'ecart' => $ecartArrondi,
            'iterations' => $iterations,
            'precision' => self::NET_RESOLUTION_PRECISION,
            'borne_basse' => $this->r2($borneBasse),
            'borne_haute' => $this->r2($borneHaute),
            'converge' => $converge,
        ];

        if (! $converge && $avertissement === null) {
            $avertissement = __('ui.result.warning_net_not_converged', [
                'precision' => $this->formaterMontant(self::NET_RESOLUTION_PRECISION),
            ]);
        }

        if ($avertissement !== null) {
            $resultat['avertissements'][] = $avertissement;
            $resultat[self::CLE_CATEGORIES_AVERTISSEMENTS][] = self::AVERTISSEMENT_VERIFICATION;
        }

        return $resultat;
    }

    public function calculer(array $input): array
    {
        // Exercice fiscal (#281) : résolu avant tout calcul. Un exercice inconnu
        // ou sans frais professionnels paramétrés lève une exception explicite ;
        // aucun paramètre 2026 ne le complète.
        return $this->calculerSelonProfil($input, $this->profilMoteur($input['exercice'] ?? null));
    }

    /**
     * Règles changées une à une par decomposerChangementExercice(), dans cet
     * ordre fixe : barème IR (art. 73 / 247-XXXXVII), frais professionnels
     * (art. 59-I), réduction pour charges de famille (art. 74-I). Aucune autre
     * règle fiscale n'est modélisée comme changeant entre deux exercices.
     */
    public const ETAPES_DECOMPOSITION = ['ir_baremes', 'frais_pro', 'charges_famille'];

    /**
     * Décomposition d'un changement d'exercice pour une même saisie (#283,
     * #349).
     *
     * Calculs complets par le même chemin moteur, sans mutation de la
     * configuration :
     * - reference : la saisie sous l'exercice de référence ;
     * - intermediaires : un calcul contre-factuel par étape intermédiaire. Le
     *   premier applique le barème projeté avec les frais professionnels et
     *   les charges de famille de référence ; le second ajoute les frais
     *   professionnels projetés, charges de famille de référence conservées ;
     * - projete : la saisie sous l'exercice projeté.
     * L'ordre est fixe (ETAPES_DECOMPOSITION) : chaque écart entre deux calculs
     * successifs relève d'une seule règle, et leur somme vaut l'écart total
     * sans double comptage (au centime, après arrondi). Saisie, jours
     * travaillés, cotisations et autres éléments hors impôt sont identiques à
     * chaque étape.
     *
     * Les résultats intermédiaires sont des calculs pédagogiques sans
     * exercice : ils ne doivent jamais être rendus par les vues
     * réglementaires ordinaires (résultat, comparaison, provenance). Ils ne
     * portent ni exercice ni référence fiscale, seulement la composition de
     * leurs paramètres (exercice d'origine de chaque règle).
     *
     * `intermediaire` reste le premier intermédiaire (barème seul changé).
     *
     * @return array{reference: array, intermediaire: array, intermediaires: list<array>, projete: array}
     */
    public function decomposerChangementExercice(array $input, int $exerciceReference, int $exerciceProjete): array
    {
        $profilReference = $this->profilMoteur($exerciceReference);
        $profilProjete = $this->profilMoteur($exerciceProjete);

        $reference = $this->calculerSelonProfil(array_merge($input, ['exercice' => $exerciceReference]), $profilReference);
        $projete = $this->calculerSelonProfil(array_merge($input, ['exercice' => $exerciceProjete]), $profilProjete);

        $saisieSansExercice = array_diff_key($input, ['exercice' => true]);
        $composition = array_fill_keys(self::ETAPES_DECOMPOSITION, $exerciceReference);
        $parametres = [
            'ir_baremes' => $profilReference['ir_baremes'],
            'frais_pro' => $profilReference['frais_pro'],
            'charges_famille' => $profilReference['charges_famille'],
        ];
        $exerciceFraisPro = $profilReference['exercice_frais_pro'];
        $intermediaires = [];

        // La dernière étape mène au résultat projeté : seules les étapes
        // précédentes produisent un calcul contre-factuel.
        foreach (array_slice(self::ETAPES_DECOMPOSITION, 0, -1) as $etape) {
            $parametres[$etape] = $profilProjete[$etape];
            $composition[$etape] = $exerciceProjete;

            if ($etape === 'frais_pro') {
                $exerciceFraisPro = $profilProjete['exercice_frais_pro'];
            }

            $intermediaires[] = $this->calculerSelonProfil($saisieSansExercice, $parametres + [
                'exercice_frais_pro' => $exerciceFraisPro,
                'provenance' => [
                    'exercice' => null,
                    'reference_fiscale' => null,
                    'composition' => $composition,
                ],
            ]);
        }

        return [
            'reference' => $reference,
            'intermediaire' => $intermediaires[0],
            'intermediaires' => $intermediaires,
            'projete' => $projete,
        ];
    }

    /**
     * Paramètres du moteur pour un exercice calculable, lus une fois depuis
     * ExercicesFiscaux (exception explicite sinon). Tableau local en valeur :
     * aucune écriture dans la configuration.
     *
     * @return array{ir_baremes: array, frais_pro: array, charges_famille: array, exercice_frais_pro: int, provenance: array{exercice: int, reference_fiscale: array}}
     */
    private function profilMoteur(mixed $exercice): array
    {
        $profil = $this->exercices->profilCalculable($exercice);

        return [
            'ir_baremes' => $profil['ir_baremes'],
            'frais_pro' => $profil['frais_pro'],
            'charges_famille' => $profil['charges_famille'],
            'limites_non_modelisees' => $profil['limites_non_modelisees'],
            'exercice_frais_pro' => $profil['exercice'],
            'provenance' => [
                'exercice' => $profil['exercice'],
                'reference_fiscale' => $profil['reference_fiscale'],
            ],
        ];
    }

    /**
     * Calcul complet du bulletin avec des paramètres déjà résolus par
     * profilMoteur() ou composés par decomposerChangementExercice().
     *
     * @param  array{ir_baremes: array, frais_pro: array, charges_famille: array{par_personne_annuel: float, plafond_annuel: float}, exercice_frais_pro: int, provenance: array{exercice: int|null, reference_fiscale: array|null, composition?: array<string, int>}}  $profil
     */
    private function calculerSelonProfil(array $input, array $profil): array
    {
        $fraisProProfil = $profil['frais_pro'];
        $exerciceFraisPro = $profil['exercice_frais_pro'];

        // --- Extraction des entrées ---
        $salaireBase = (float) ($input['salaire_base'] ?? 0);
        $nbAnneesAnciennete = (int) ($input['nb_annees_anciennete'] ?? 0);
        $primeBilan = (float) ($input['prime_bilan'] ?? 0);
        $primeRendement = (float) ($input['prime_rendement'] ?? 0);
        $autresPrimes = (float) ($input['autres_primes'] ?? 0);
        $heuresSup = $input['heures_sup'] ?? [];
        $indemnites = $input['indemnites'] ?? [];
        // Ne pas arrondir le ratio : round(0.035, 2) donnerait 0.04 (3,5% → 4%).
        // Seul le montant de la cotisation est arrondi.
        $cimrTaux = ((float) ($input['cimr_taux'] ?? 0)) / 100;
        $nbEnfants = (int) ($input['nb_enfants'] ?? 0);
        $conjointCharge = ! empty($input['conjoint_charge']);
        $typeFraisPro = $input['type_frais_pro'] ?? 'commun';

        // Catégorie calculable dans l'exercice (#282), même règle que la
        // validation : avec un profil à taux unique, une catégorie qu'il ne
        // rattache pas explicitement est refusée, jamais calculée par repli.
        // La forme par seuil (2026) garde son comportement historique.
        if ($this->exercices->fraisProTauxUnique($fraisProProfil)
            && ! in_array($typeFraisPro, $this->exercices->categoriesFraisPro($exerciceFraisPro), true)) {
            throw new \InvalidArgumentException($this->exercices->messageCategorie($exerciceFraisPro));
        }
        // Retenues scindées, toutes prélevées sur le net : exonérées d'IR (déduites
        // aussi du RNI avant le barème) et imposées à l'IR (sans effet sur l'IR).
        // Compatibilité ascendante : l'ancien champ autres_retenues mappe sur retenues_imposees_ir.
        $retenuesExonereesIr = (float) ($input['retenues_exonerees_ir'] ?? 0);
        $retenuesImposeesIr = (float) ($input['retenues_imposees_ir'] ?? $input['autres_retenues'] ?? 0);
        $joursTravailles = (int) ($input['jours_travailles'] ?? config('payroll.jours_travailles_defaut'));
        $mutuelleSalarie = (float) ($input['mutuelle_salarie'] ?? 0);
        $retraiteComplementaireMensuel = (float) ($input['retraite_complementaire_mensuel'] ?? 0);

        // #159. Une retenue absente sur le bulletin ne qualifie pas le régime employeur.
        $amoMode = ModeAmo::depuisSaisie($input);
        $amoTauxSalarieLegal = config('payroll.amo.taux');
        $amoTauxSalariePersonnalise = $amoMode !== ModeAmo::Standard;
        $amoTauxSalarie = match ($amoMode) {
            ModeAmo::Standard => $amoTauxSalarieLegal,
            ModeAmo::SansPrelevement => 0.0,
            ModeAmo::Personnalise => (float) $input['amo_taux_salarie'] / 100,
        };
        $amoTauxPatronal = config('payroll.amo.taux_patronal');

        // Champs patronaux pouvant être « inconnus » (null) plutôt que 0.
        // Un drapeau _inconnu = 1 (ou une valeur null explicite) signifie « non renseigné ».
        // Chaque champ inconnu est retenu sous son nom canonique d'entrée (#208).
        $champsEmployeurInconnus = [];
        $champInconnu = function (string $champ) use ($input, &$champsEmployeurInconnus): bool {
            $inconnu = ! empty($input[$champ.'_inconnu']) || (array_key_exists($champ, $input) && $input[$champ] === null);
            if ($inconnu && ! in_array($champ, $champsEmployeurInconnus, true)) {
                $champsEmployeurInconnus[] = $champ;
            }

            return $inconnu;
        };

        $mutuellePatronaleInconnue = $champInconnu('mutuelle_patronale');
        $mutuellePatronale = $mutuellePatronaleInconnue ? 0.0 : (float) ($input['mutuelle_patronale'] ?? 0);

        $rcPartEmployeurInconnu = $champInconnu('rc_part_employeur');
        $rcPartEmployeur = $rcPartEmployeurInconnu ? 0.0 : (float) ($input['rc_part_employeur'] ?? 0);

        $cimrTauxEmployeurInconnu = $champInconnu('cimr_taux_employeur');
        // Ne pas arrondir le ratio : seul le montant de la cotisation est arrondi.
        $cimrTauxEmployeur = $cimrTauxEmployeurInconnu ? 0.0 : ((float) ($input['cimr_taux_employeur'] ?? 0)) / 100;

        $assuranceAtInconnue = $champInconnu('assurance_at_taux');
        $tauxAT = $assuranceAtInconnue ? 0.0 : ((float) ($input['assurance_at_taux'] ?? 0)) / 100;

        $assuranceRcProInconnue = $champInconnu('assurance_rc_pro');
        $assuranceRCPro = $assuranceRcProInconnue ? 0.0 : (float) ($input['assurance_rc_pro'] ?? 0);

        $coutEmployeurPartiel = $champsEmployeurInconnus !== [];

        $avantagesCnss = (float) ($input['avantages_cnss'] ?? 0);

        // Point d'émission unique : message public et catégorie web alignés.
        $avertissements = [];
        $categoriesAvertissements = [];
        $avertir = function (string $message, string $categorie) use (&$avertissements, &$categoriesAvertissements): void {
            $avertissements[] = $message;
            $categoriesAvertissements[] = $categorie;
        };

        // =====================================================================
        // ÉTAPE 0 — Prime d'ancienneté (Art. 350 Code du Travail)
        // =====================================================================
        $tauxAnciennete = 0.0;
        $primeAnciennete = 0.0;

        if ($nbAnneesAnciennete > 0) {
            foreach (config('payroll.anciennete.tranches') as $tranche) {
                if ($nbAnneesAnciennete >= $tranche['min_annees'] &&
                    ($tranche['max_annees'] === null || $nbAnneesAnciennete <= $tranche['max_annees'])) {
                    $tauxAnciennete = $tranche['taux'];
                    break;
                }
            }
            $primeAnciennete = $this->r2($salaireBase * $tauxAnciennete);
        }

        $totalPrimesImposables = $this->r2($primeAnciennete + $primeBilan + $primeRendement + $autresPrimes);

        // =====================================================================
        // ÉTAPE 1 — Salaire Brut Imposable (SBI)
        // =====================================================================
        $heuresLegales = config('payroll.smig.heures_legales');
        $tauxHoraire = $salaireBase > 0 ? $this->r2($salaireBase / $heuresLegales) : 0.0;

        $detailHS = [];
        $totalHS = 0.0;
        $majorations = config('payroll.heures_sup.majorations');
        $hsLabels = config('payroll.heures_sup.labels');

        foreach ($heuresSup as $hs) {
            $type = $hs['type'] ?? 'semaine_diurne';
            $nbH = (float) ($hs['nb_heures'] ?? 0);
            if ($nbH <= 0 || ! isset($majorations[$type])) {
                continue;
            }
            $majoPct = $majorations[$type];
            $montant = $this->r2($nbH * $tauxHoraire * (1 + $majoPct));
            $detailHS[] = [
                'type' => $type,
                'label' => $hsLabels[$type] ?? $type,
                'nb_heures' => $nbH,
                'taux_horaire' => $tauxHoraire,
                'majoration' => $majoPct,
                'montant' => $montant,
            ];
            $totalHS = $this->r2($totalHS + $montant);
        }

        // ---------------------------------------------------------------------
        // Indemnités (Arrêté n° 1314-25) — traitées avant le SBI car l'excédent
        // au-delà du plafond légal est imposable : il est réintégré dans le SBI
        // (soumis à CNSS/AMO/IR), seule la part plafonnée reste exonérée.
        // ---------------------------------------------------------------------
        $indemnitesConfig = config('payroll.indemnites');
        $detailIndemnites = [];
        $totalIndemnites = 0.0;
        $excedentIndemnites = 0.0;
        $indemnitesParType = [];

        foreach ($indemnites as $ind) {
            $type = $ind['type'] ?? '';
            $montantDeclare = (float) ($ind['montant'] ?? 0);
            if ($montantDeclare <= 0 || ! isset($indemnitesConfig[$type])) {
                continue;
            }
            $indemnitesParType[$type] = $this->r2(($indemnitesParType[$type] ?? 0.0) + $montantDeclare);
        }

        foreach ($indemnitesParType as $type => $montantDeclare) {
            $plafond = $this->plafondIndemnite($type, $salaireBase, $joursTravailles);
            $montantExo = $this->r2(min($montantDeclare, $plafond));
            $excedent = $this->r2(max(0.0, $montantDeclare - $plafond));
            $cfg = $indemnitesConfig[$type];

            $detailIndemnites[] = [
                'type' => $type,
                'label' => $cfg['label'],
                'declare' => $montantDeclare,
                'plafond' => $plafond,
                'retenu' => $montantExo,
                'excedent' => $excedent,
                'depasse' => $excedent > 0,
            ];
            $totalIndemnites = $this->r2($totalIndemnites + $montantExo);
            $excedentIndemnites = $this->r2($excedentIndemnites + $excedent);

            if ($excedent > 0) {
                $avertir(__('ui.result.warning_allowance_excess', [
                    'label' => $cfg['label'],
                    'declare' => $this->formaterMontant($montantDeclare),
                    'plafond' => $this->formaterMontant($plafond),
                    'excedent' => $this->formaterMontant($excedent),
                ]), self::AVERTISSEMENT_REGLEMENTAIRE);
            }
        }

        // Avantages CNSS exonérés : imposables IR, exclus de l'assiette CNSS/AMO
        $totalAvantagesCnssExoneres = $this->r2($avantagesCnss);

        $sbi = $this->r2($salaireBase + $totalPrimesImposables + $totalHS + $excedentIndemnites + $totalAvantagesCnssExoneres);

        // Assiette CNSS/AMO : SBI hors avantages CNSS exonérés
        $assietteSociale = $this->r2($sbi - $totalAvantagesCnssExoneres);

        // =====================================================================
        // ÉTAPE 2 — CNSS salarié (Dahir n° 1-72-184)
        // =====================================================================
        $assietteCNSS = min($assietteSociale, config('payroll.cnss.plafond'));
        $cotisationCNSS = $this->r2($assietteCNSS * config('payroll.cnss.taux'));

        // =====================================================================
        // ÉTAPE 3 — AMO salarié (Loi n° 65-00)
        // =====================================================================
        $cotisationAMO = $this->r2($assietteSociale * $amoTauxSalarie);

        // =====================================================================
        // ÉTAPE 4 — CIMR (Art. 28-III CGI)
        // Répartition : salarié seul, employeur seul, ou partagé
        // =====================================================================
        $cotisationCIMR = $cimrTaux > 0 ? $this->r2($sbi * $cimrTaux) : 0.0;
        $cotisationCIMRPatronale = $cimrTauxEmployeur > 0 ? $this->r2($sbi * $cimrTauxEmployeur) : 0.0;

        $totalSociales = $this->r2($cotisationCNSS + $cotisationAMO + $cotisationCIMR);

        // =====================================================================
        // ÉTAPE 5 — Salaire Net Comptable (SNC)
        // =====================================================================
        $snc = $this->r2($sbi - $totalSociales);

        // =====================================================================
        // ÉTAPE 6 — Frais Professionnels (Art. 59 I-A CGI)
        // Assiette = revenu brut imposable (SBI), pas le SNC.
        // Le moteur expose le régime retenu (regime_fp) ; le texte affiché est
        // construit par la vue dans la langue active (issue #241).
        // =====================================================================
        // Paramètres lus dans le profil de l'exercice ; en 2026, la clé
        // historique config('payroll.frais_pro').
        if ($this->exercices->fraisProTauxUnique($fraisProProfil)) {
            // Forme à taux unique (projet 2027, art. 59-I-A modifié, #282) :
            // aucun seuil de salaire ; plafond canonique annuel mensualisé
            // comme en 2026 (÷ nb_mois, arrondi au centime). Les catégories
            // rattachées (vérifiées ci-dessus) relèvent toutes de ce régime.
            $tauxFP = (float) $fraisProProfil['taux'];
            $plafondFP = $this->r2($fraisProProfil['plafond_annuel'] / config('payroll.ir.nb_mois'));
            $regimeFP = 'commun_unique';
        } elseif ($typeFraisPro === 'journaliste') {
            $fpConfig = $fraisProProfil['journaliste'];
            $tauxFP = $fpConfig['taux'];
            $plafondFP = $fpConfig['plafond'];
            $regimeFP = 'journaliste';
        } elseif ($typeFraisPro === 'artiste') {
            $fpConfig = $fraisProProfil['artiste'];
            $tauxFP = $fpConfig['taux'];
            $plafondFP = $fpConfig['plafond'];
            $regimeFP = 'artiste';
        } else {
            if ($sbi <= $fraisProProfil['seuil_mensuel']) {
                $fpConfig = $fraisProProfil['commun']['bas'];
                $regimeFP = 'commun_bas';
            } else {
                $fpConfig = $fraisProProfil['commun']['haut'];
                $regimeFP = 'commun_haut';
            }
            $tauxFP = $fpConfig['taux'];
            $plafondFP = $fpConfig['plafond'];
        }

        $fpCalc = $this->r2($sbi * $tauxFP);
        $fraisPro = $this->r2(min($fpCalc, $plafondFP));
        $fpPlaf = $fpCalc > $plafondFP;

        // =====================================================================
        // ÉTAPE 7 — RNI mensuel
        // Les retenues exonérées d'IR (pré-fiscales) réduisent le RNI avant le barème.
        // =====================================================================
        $rni = $this->r2($snc - $fraisPro - $retenuesExonereesIr - $mutuelleSalarie);

        // =====================================================================
        // ÉTAPE 8 — IR (Art. 73 CGI) avec déduction retraite complémentaire
        // =====================================================================
        $nbMois = config('payroll.ir.nb_mois');
        $rniAnnuel = $this->r2($rni * $nbMois);

        // Le paiement et la déduction fiscale sont indépendants (#209).
        // Sans mode, une ancienne simulation conserve ses montants et signale sa limite.
        $rcMode = $input['rc_mode'] ?? null;
        // Les nouveaux modes annualisent la mensualité effectivement payée au centime.
        $rcMensuel = $rcMode === null ? $retraiteComplementaireMensuel : $this->r2($retraiteComplementaireMensuel);
        $rcAnnuel = $this->r2($rcMensuel * $nbMois);
        $rcPrelevee = match ($rcMode) {
            'paie', 'paie_sans_deduction' => $rcMensuel,
            'hors_paie', null => 0.0,
            default => throw new \InvalidArgumentException('rc_mode'),
        };

        // CGI 28-III-A. Salaire stable, un seul contrat admissible.
        // Plafonner une fois par an, avant tout arrondi du demi-salaire mensuel.
        $rcBase = $rcMode === null ? $sbi * $nbMois : max(0.0, $rniAnnuel);
        $rcPlafond = $this->r2($rcBase * config('payroll.retraite_complementaire.deduction_ir_max_pct'));
        $rcDeduite = $rcMode === 'paie' || $rcMode === null ? min($rcAnnuel, $rcPlafond) : 0.0;
        $rniAnnuelNet = $this->r2(max(0.0, $rniAnnuel - $rcDeduite));

        $irResult = $this->appliquerBareme($rniAnnuelNet, $profil['ir_baremes']);
        $irAnnuelBrut = $irResult['montant'];
        $trancheIR = $irResult['tranche'];
        $irMensuelBrut = $this->r2($irAnnuelBrut / $nbMois);

        // Réduction pour charges de famille (Art. 74-I CGI), paramètres du
        // profil appliqué (#349) : montant annuel déterminé sur l'année,
        // min(personnes x montant annuel, plafond annuel), puis mensualisé une
        // seule fois. Jamais un montant individuel déjà arrondi multiplié
        // (3 x 58,33 donnerait 174,99 au lieu de 175,00). Imputée sur l'IR,
        // borné à zéro.
        $nbPersonnes = $nbEnfants + ($conjointCharge ? 1 : 0);
        $chargesProfil = $profil['charges_famille'];
        $chargesAnnuelles = min($nbPersonnes * $chargesProfil['par_personne_annuel'], $chargesProfil['plafond_annuel']);
        $chargesFamille = $this->r2($chargesAnnuelles / $nbMois);
        $irNet = $this->r2(max(0.0, $irMensuelBrut - $chargesFamille));

        // =====================================================================
        // ÉTAPE 9 — Indemnités exonérées : déjà calculées avant le SBI
        // ($totalIndemnites = parts exonérées, $excedentIndemnites dans le SBI)
        // =====================================================================

        // =====================================================================
        // ÉTAPE 10 — Net à payer
        // =====================================================================
        // Net : toutes les retenues salariales sont prélevées sur la paie (#166).
        // Les retenues exonérées d'IR et la mutuelle salarié ont en plus réduit le RNI
        // (étape 7) ; les retenues imposées à l'IR n'agissent que sur le net.
        $totalRetenues = $this->r2($retenuesExonereesIr + $retenuesImposeesIr + $mutuelleSalarie + $rcPrelevee);
        $salaireNet = $this->r2($sbi - $cotisationCNSS - $cotisationAMO - $cotisationCIMR - $irNet + $totalIndemnites - $totalRetenues);
        $salaireBrutTotal = $this->r2($sbi + $totalIndemnites);

        // =====================================================================
        // COTISATIONS PATRONALES — Coût total employeur
        // =====================================================================
        $assietteCNSSPatronal = min($assietteSociale, config('payroll.cnss.plafond'));
        $coutCNSSPatronal = $this->r2($assietteCNSSPatronal * config('payroll.cnss.taux_patronal'));
        $coutAMOPatronal = $this->r2($assietteSociale * $amoTauxPatronal);
        $coutAFPatronal = $this->r2($assietteSociale * config('payroll.allocations_familiales.taux_patronal'));
        $coutTFPPatronal = $this->r2($assietteSociale * config('payroll.taxe_formation.taux_patronal'));

        // Assurances employeur (taux variable par contrat, hors config)
        $assuranceAT = $tauxAT > 0 ? $this->r2($sbi * $tauxAT) : 0.0;

        $totalPatronal = $this->r2($coutCNSSPatronal + $coutAMOPatronal + $coutAFPatronal + $coutTFPPatronal + $mutuellePatronale + $cotisationCIMRPatronale + $rcPartEmployeur + $assuranceAT + $assuranceRCPro);
        $coutTotalEmployeur = $this->r2($salaireBrutTotal + $totalPatronal);

        // =====================================================================
        // Avertissements (réglementaires, hypothèses, vérifications)
        // =====================================================================
        // Textes dans lang/{fr,en,ar,es}/ui.php (#207) : seuls les paramètres
        // chiffrés, issus de la configuration, sont injectés ici. La catégorie
        // de chaque message est fixée ici, à la source (#208).
        if ($amoTauxSalariePersonnalise) {
            $avertir(__('ui.result.warning_amo_override', [
                'saisi' => $this->formaterTaux($amoTauxSalarie),
                'legal' => $this->formaterTaux($amoTauxSalarieLegal),
            ]), self::AVERTISSEMENT_HYPOTHESE);
        }

        $smig = config('payroll.smig.mensuel');
        if ($salaireBase < $smig && $salaireBase > 0) {
            $avertir(__('ui.result.warning_below_smig', [
                'salaire' => $this->formaterMontant($salaireBase),
                'smig' => $this->formaterMontant($smig),
            ]), self::AVERTISSEMENT_REGLEMENTAIRE);
        }

        $cimrMax = config('payroll.cimr.taux_max');
        if ($cimrTaux > $cimrMax) {
            $avertir(__('ui.result.warning_cimr_employee_cap', [
                'taux' => $this->formaterTaux($cimrTaux),
                'plafond' => $this->formaterTaux($cimrMax),
            ]), self::AVERTISSEMENT_REGLEMENTAIRE);
        }
        if ($cimrTauxEmployeur > $cimrMax) {
            $avertir(__('ui.result.warning_cimr_employer_cap', [
                'taux' => $this->formaterTaux($cimrTauxEmployeur),
                'plafond' => $this->formaterTaux($cimrMax),
            ]), self::AVERTISSEMENT_REGLEMENTAIRE);
        }

        $maxPersonnes = (int) floor($chargesProfil['plafond_annuel'] / $chargesProfil['par_personne_annuel']);
        if ($nbPersonnes > $maxPersonnes) {
            $avertir(__('ui.result.warning_dependents_cap', [
                'nombre' => (string) $nbPersonnes,
                'max' => (string) $maxPersonnes,
                'plafond' => $this->formaterMontant($this->r2($chargesProfil['plafond_annuel'] / $nbMois)),
            ]), self::AVERTISSEMENT_REGLEMENTAIRE);
        }

        if ($rcAnnuel > 0 && $rcMode === null) {
            $avertir(__('ui.result.warning_rc_legacy'), self::AVERTISSEMENT_HYPOTHESE);
        }
        if ($rcMode === 'paie' && $rcAnnuel > 0 && ($cotisationCIMR > 0 || $totalPrimesImposables > 0 || $totalHS > 0 || $excedentIndemnites > 0 || $avantagesCnss > 0)) {
            $avertir(__('ui.result.warning_rc_regular'), self::AVERTISSEMENT_VERIFICATION);
        }
        if ($rcMode === 'paie' && $rcAnnuel > $rcPlafond) {
            $avertir(__('ui.result.warning_retirement_cap', [
                'declare' => $this->formaterMontant($rcAnnuel),
                'plafond' => $this->formaterMontant($rcPlafond),
                'taux' => $this->formaterTaux(config('payroll.retraite_complementaire.deduction_ir_max_pct')),
            ]), self::AVERTISSEMENT_REGLEMENTAIRE);
        }

        if ($coutEmployeurPartiel) {
            $avertir(__('ui.result.warning_partial_employer_cost'), self::AVERTISSEMENT_HYPOTHESE);
        }

        // Frontière #350 : règles de retraite du profil connues mais non
        // modélisées (2027, CGI 28-III-A et 57-11°). Signaler la limite
        // même si le mode de paiement est explicite.
        $limiteRetraite = $profil['limites_non_modelisees']['retraite'] ?? null;
        if ($limiteRetraite !== null
            && ($cimrTaux > 0 || $cimrTauxEmployeur > 0 || $retraiteComplementaireMensuel > 0 || $rcPartEmployeur > 0)) {
            $avertir(__('ui.result.warning_retirement_rules_not_modelled', [
                'exercice' => (string) ($profil['provenance']['exercice'] ?? ''),
                'reference' => $limiteRetraite,
            ]), self::AVERTISSEMENT_VERIFICATION);
        }

        // Chaque saisie est bornée (#167), mais leur somme peut encore dépasser la
        // rémunération : le net négatif est signalé plutôt que servi en silence.
        if ($salaireNet < 0) {
            $avertir(__('ui.result.warning_negative_net', [
                'montant' => $this->formaterMontant($salaireNet),
            ]), self::AVERTISSEMENT_VERIFICATION);
        }

        // =====================================================================
        // Données graphique (Chart.js)
        // =====================================================================
        $base = $salaireBrutTotal > 0 ? $salaireBrutTotal : 1;
        $repartition = [
            'net' => ['montant' => $salaireNet,      'pct' => $this->r2($salaireNet / $base * 100),      'color' => '#1B7A4A'],
            'cnss' => ['montant' => $cotisationCNSS,  'pct' => $this->r2($cotisationCNSS / $base * 100),  'color' => '#1B5FD9'],
            'amo' => ['montant' => $cotisationAMO,   'pct' => $this->r2($cotisationAMO / $base * 100),   'color' => '#6F42C1'],
            'cimr' => ['montant' => $cotisationCIMR,  'pct' => $this->r2($cotisationCIMR / $base * 100),  'color' => '#4D9376'],
            'ir' => ['montant' => $irNet,           'pct' => $this->r2($irNet / $base * 100),           'color' => '#C1272D'],
            'retenues' => ['montant' => $totalRetenues,   'pct' => $this->r2($totalRetenues / $base * 100),   'color' => '#6C757D'],
        ];

        // =====================================================================
        // Retour structuré complet
        // =====================================================================
        return [
            // — Masses salariales —
            'sbi' => $sbi,
            'salaire_brut_total' => $salaireBrutTotal,
            'total_indemnites' => $totalIndemnites,
            'excedent_indemnites' => $excedentIndemnites,
            'jours_travailles' => $joursTravailles,

            // — Primes détaillées —
            'prime_anciennete' => $primeAnciennete,
            'taux_anciennete' => $tauxAnciennete,
            'nb_annees_anciennete' => $nbAnneesAnciennete,
            'prime_bilan' => $primeBilan,
            'prime_rendement' => $primeRendement,
            'autres_primes' => $autresPrimes,
            'total_primes' => $totalPrimesImposables,

            // — Avantages CNSS exonérés —
            'avantages_cnss' => $this->r2($avantagesCnss),
            'total_avantages_cnss_exoneres' => $totalAvantagesCnssExoneres,
            'assiette_sociale' => $assietteSociale,

            // — Cotisations salariales —
            'assiette_cnss' => $assietteCNSS,
            'cotisation_cnss' => $cotisationCNSS,
            'cotisation_amo' => $cotisationAMO,
            'amo_mode' => $amoMode->value,
            'amo_taux_patronal' => $amoTauxPatronal,
            'amo_taux_salarie' => $amoTauxSalarie,
            'amo_taux_salarie_legal' => $amoTauxSalarieLegal,
            'amo_taux_salarie_personnalise' => $amoTauxSalariePersonnalise,
            'cimr_taux' => $cimrTaux,
            'cimr_taux_employeur' => $cimrTauxEmployeur,
            'cotisation_cimr' => $cotisationCIMR,
            'cotisation_cimr_patronale' => $cotisationCIMRPatronale,
            'total_sociales' => $totalSociales,

            // — Cotisations patronales —
            'cout_cnss_patronal' => $coutCNSSPatronal,
            'cout_amo_patronal' => $coutAMOPatronal,
            'cout_af_patronal' => $coutAFPatronal,
            'cout_tfp_patronal' => $coutTFPPatronal,
            'mutuelle_patronale' => $mutuellePatronale,
            'mutuelle_patronale_inconnue' => $mutuellePatronaleInconnue,
            'rc_part_employeur' => $rcPartEmployeur,
            'rc_part_employeur_inconnu' => $rcPartEmployeurInconnu,
            'cimr_taux_employeur_inconnu' => $cimrTauxEmployeurInconnu,
            'assurance_at' => $assuranceAT,
            'assurance_at_taux' => $tauxAT,
            'assurance_at_inconnue' => $assuranceAtInconnue,
            'assurance_rc_pro' => $assuranceRCPro,
            'assurance_rc_pro_inconnue' => $assuranceRcProInconnue,
            'cout_employeur_partiel' => $coutEmployeurPartiel,
            'champs_employeur_inconnus' => $champsEmployeurInconnus,
            'total_patronal' => $totalPatronal,
            'cout_total_employeur' => $coutTotalEmployeur,

            // — Frais pro & RNI —
            'snc' => $snc,
            'taux_fp' => $tauxFP,
            'plafond_fp' => $plafondFP,
            'regime_fp' => $regimeFP,
            'frais_pro' => $fraisPro,
            'fp_plafonne' => $fpPlaf,
            'rni' => $rni,

            // — IR —
            'rni_annuel' => $rniAnnuel,
            'rc_prelevee' => $rcPrelevee,
            'rc_annuel' => $rcAnnuel,
            'rc_deduite' => $rcDeduite,
            'rni_annuel_net' => $rniAnnuelNet,
            'ir_annuel_brut' => $irAnnuelBrut,
            'ir_mensuel_brut' => $irMensuelBrut,
            'tranche_ir' => $trancheIR,
            'nb_personnes' => $nbPersonnes,
            'charges_famille' => $chargesFamille,
            'ir_net' => $irNet,

            // — Net —
            'mutuelle_salarie' => $mutuelleSalarie,
            'retenues_exonerees_ir' => $this->r2($retenuesExonereesIr),
            'retenues_imposees_ir' => $this->r2($retenuesImposeesIr),
            'total_retenues' => $totalRetenues,
            'salaire_net' => $salaireNet,

            // — Détails pédagogiques —
            'detail_hs' => $detailHS,
            'detail_indemnites' => $detailIndemnites,
            'repartition' => $repartition,
            'avertissements' => $avertissements,
            // Catégorie web de chaque avertissement, même index (#208). Retirée
            // de la réponse de l'API par sansDonneesWeb().
            self::CLE_CATEGORIES_AVERTISSEMENTS => $categoriesAvertissements,

            // Provenance fiscale (#281) : exercice réellement appliqué et
            // métadonnées de son profil, distinctes de la version applicative.
            // Calcul intermédiaire d'une décomposition (#283) : ni exercice ni
            // référence, mais la composition de ses paramètres.
            ...$profil['provenance'],

            // — Entrées (ré-affichage) —
            'input' => $input,
        ];
    }
}
