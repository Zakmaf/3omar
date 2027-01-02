<?php

namespace App\Services;

use App\Http\Requests\PayrollValidation;

/**
 * Service de calcul du bulletin de paie marocain
 *
 * Séquence réglementaire :
 *  0. Ancienneté = salaire_base × taux (Art. 350 Code du Travail)
 *  1. SBI = salaire_base + primes + heures_sup
 *         + part des indemnités et avantages soumise à l'IR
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
 * 11. Net  = SBI − CNSS − AMO − CIMR_salarié − IR + Indemnités exonérées − Avantages en nature − Retenues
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

    /**
     * Arrondi au centime, demi-centime vers le haut. Le premier arrondi, au
     * cent-millionième, efface l'erreur de représentation binaire : sans lui,
     * 3 525 x 2,26 % vaut 79,66499999999999 et donne 79,66 au lieu de 79,67.
     */
    private function r2(float $v): float
    {
        return round(round($v, 8), 2);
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

    /**
     * Plafond d'une indemnité pour un régime, IR ou social (#158). Sans clé,
     * aucune exonération ; avec plusieurs clés, la plus basse s'applique.
     *
     * @param  array<string, float|int>  $regle
     */
    private function plafondIndemnite(array $regle, float $salaireBase, int $joursTravailles, float $brutAvant, float $dejaVerse): float
    {
        $plafonds = [];

        foreach ($regle as $cle => $valeur) {
            $plafonds[] = match ($cle) {
                'mois' => $valeur,
                'jour' => $valeur * $joursTravailles,
                // Plafond écrit pour 26 jours : prorata en dessous, jamais au-delà.
                'mois_26j' => $valeur * min($joursTravailles, 26) / 26,
                'pct_base' => $salaireBase * $valeur,
                'pct_brut' => $brutAvant * $valeur,
                // Part annuelle restante : l'excédent déjà réintégré ne l'est pas deux fois.
                'an' => max(0.0, $valeur - $dejaVerse),
                default => throw new \InvalidArgumentException("payroll.indemnites : {$cle}"),
            };
        }

        return $plafonds === [] ? 0.0 : $this->r2(min($plafonds));
    }

    /**
     * Répartit chaque indemnité ou avantage entre part exonérée et part soumise,
     * séparément pour l'IR et pour le social (#158, #127, #54).
     *
     * @param  array<string, float>  $parType  montants déclarés, dans l'ordre de saisie
     * @return list<array<string, mixed>>
     */
    private function detaillerIndemnites(array $parType, float $salaireBase, int $joursTravailles, float $brutHorsIndemnites, float $dejaVerse): array
    {
        $config = config('payroll.indemnites');
        // Les titres-restaurant sont bornés par le brut imposable : calculés en
        // dernier, sur le brut avant leur propre excédent, donc sans circularité.
        $ordre = array_keys($parType);
        usort($ordre, fn (string $a, string $b): int => isset($config[$a]['plafond_ir']['pct_brut']) <=> isset($config[$b]['plafond_ir']['pct_brut']));

        $lignes = [];
        $consomme = [];
        $brutAvant = $brutHorsIndemnites;

        foreach ($ordre as $type) {
            $cfg = $config[$type];
            $montant = $parType[$type];
            $parts = [];

            foreach (['plafond_ir', 'plafond_social'] as $regime) {
                $plafond = $this->plafondIndemnite($cfg[$regime], $salaireBase, $joursTravailles, $brutAvant, $dejaVerse);
                // Salissure et vêtements partagent une enveloppe : la seconde ligne a le reste.
                $enveloppe = $cfg['enveloppe'] ?? $type;
                $plafond = $this->r2(max(0.0, $plafond - ($consomme[$enveloppe][$regime] ?? 0.0)));
                $exonere = $this->r2(min($montant, $plafond));
                $consomme[$enveloppe][$regime] = ($consomme[$enveloppe][$regime] ?? 0.0) + $exonere;
                $parts[$regime] = ['plafond' => $plafond, 'exonere' => $exonere, 'soumis' => $this->r2($montant - $exonere)];
            }

            $brutAvant = $this->r2($brutAvant + $parts['plafond_ir']['soumis']);
            $lignes[$type] = [
                'type' => $type,
                'label' => $cfg['label'],
                'declare' => $montant,
                // Régime IR : clés historiques, sens inchangé.
                'plafond' => $parts['plafond_ir']['plafond'],
                'retenu' => $parts['plafond_ir']['exonere'],
                'excedent' => $parts['plafond_ir']['soumis'],
                'depasse' => $parts['plafond_ir']['soumis'] > 0,
                'nature' => $cfg['versement'] === 'nature',
                'plafond_social' => $parts['plafond_social']['plafond'],
                'excedent_social' => $parts['plafond_social']['soumis'],
            ];
        }

        return array_map(fn (string $type): array => $lignes[$type], array_keys($parType));
    }

    public function resoudreDepuisNet(array $input): array
    {
        // Exercice vérifié une fois, avant toute itération. Chaque itération
        // reprend $input, donc le même exercice.
        $this->exercices->profilCalculable($input['exercice'] ?? null);

        $netCible = (float) ($input['net_cible'] ?? 0);

        if ($netCible <= 0) {
            throw new \InvalidArgumentException('Le net cible doit être strictement positif.');
        }

        $solverInput = $input;
        $borneBasse = 0.0;
        $resultatBas = $this->calculer(array_merge($solverInput, ['salaire_base' => $borneBasse]));
        $meilleurResultat = $resultatBas;
        // Écarts comparés au centime, comme ils sont publiés : un écart affiché de
        // 0,01 respecte une précision de 0,01.
        $meilleurEcart = $this->r2(abs($resultatBas['salaire_net'] - $netCible));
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
            $ecartHaut = $this->r2(abs($resultatHaut['salaire_net'] - $netCible));
            if ($ecartHaut < $meilleurEcart) {
                $meilleurEcart = $ecartHaut;
                $meilleurResultat = $resultatHaut;
            }

            $borneBasse = $borneHaute;
            $borneHaute = min($borneHaute * 2, $plafondBase);
            $resultatHaut = $this->calculer(array_merge($solverInput, ['salaire_base' => $borneHaute]));
        }

        $ecartHaut = $this->r2(abs($resultatHaut['salaire_net'] - $netCible));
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
            $ecart = $this->r2(abs($resultat['salaire_net'] - $netCible));

            if ($ecart < $meilleurEcart) {
                $meilleurEcart = $ecart;
                $meilleurResultat = $resultat;
            }

            // Net exact au centime. À un centime près, la recherche continue :
            // une base plus fine peut encore donner le net demandé.
            if ($ecart < self::NET_RESOLUTION_PRECISION) {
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
        $resultat['mode'] = 'net_to_gross';
        $resultat['resolution_net'] = [
            'net_cible' => $this->r2($netCible),
            'net_obtenu' => $resultat['salaire_net'],
            'ecart' => $ecart,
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
        // aucun autre exercice ne le complète.
        return $this->calculerSelonProfil($input, $this->profilMoteur($input['exercice'] ?? null));
    }

    /**
     * Effet isolé des barèmes publiés sur un résultat web, à brut constant (#526).
     * Les changements signalés dans la synthèse portent sur l'IR mensuel.
     *
     * @return array{}|array{lignes: array<int, array{ir_mensuel: float, ir_annuel: float, gain_mensuel: float, gain_annuel: float, net_indicatif: float}>, premier_changement: ?int, dernier_changement: ?int, reforme_indemnites: ?int}
     */
    public function projectionIr(array $resultat): array
    {
        if (($resultat['resolution_net']['converge'] ?? true) === false) {
            return [];
        }

        $reference = $resultat['exercice'];
        $famille = $this->exercices->chargesFamille($reference);
        // La mensualité arrondie ne permet pas de retrouver la réduction annuelle.
        $reduction = min($resultat['nb_personnes'] * $famille['par_personne_annuel'], $famille['plafond_annuel']);
        $irAnnuel = $this->r2(max(0.0, $resultat['ir_annuel_brut'] - $reduction));
        $irMensuel = $resultat['ir_net'];
        $lignes = [$reference => [
            'ir_mensuel' => $irMensuel,
            'ir_annuel' => $irAnnuel,
            'gain_mensuel' => 0.0,
            'gain_annuel' => 0.0,
            'net_indicatif' => $resultat['salaire_net'],
        ]];

        $premierChangement = null;
        $dernierChangement = null;
        $reformeIndemnites = null;
        $nbMois = config('payroll.ir.nb_mois');
        $annees = $this->exercices->declares();
        sort($annees);
        foreach ($annees as $annee) {
            if ($annee <= $reference || $this->exercices->parametre($annee, 'statut') !== 'publie') {
                continue;
            }

            $bareme = $this->exercices->parametre($annee, 'ir_baremes');
            if (! is_array($bareme) || $bareme === []) {
                continue;
            }

            $brutAnnuel = $this->appliquerBareme($resultat['rni_annuel_net'], $bareme)['montant'];
            $annuel = $this->r2(max(0.0, $brutAnnuel - $reduction));
            $mensuel = $this->r2(max(0.0, $this->r2($brutAnnuel / $nbMois) - $resultat['charges_famille']));
            $gain = $this->r2($irMensuel - $mensuel);

            if ($mensuel !== $lignes[array_key_last($lignes)]['ir_mensuel']) {
                $premierChangement ??= $annee;
                $dernierChangement = $annee;
            }
            $lignes[$annee] = [
                'ir_mensuel' => $mensuel,
                'ir_annuel' => $annuel,
                'gain_mensuel' => $gain,
                'gain_annuel' => $this->r2($irAnnuel - $annuel),
                'net_indicatif' => $this->r2($resultat['salaire_net'] + $gain),
            ];

            foreach ($this->exercices->parametre($annee, 'reformes_non_modelisees') ?? [] as $reforme) {
                if ($reforme['cle'] === 'indemnites') {
                    $reformeIndemnites = $annee;
                }
            }
        }

        if (count($lignes) === 1) {
            return [];
        }

        return [
            'lignes' => $lignes,
            'premier_changement' => $premierChangement,
            'dernier_changement' => $dernierChangement,
            'reforme_indemnites' => $reformeIndemnites,
        ];
    }

    /**
     * Paramètres du moteur pour un exercice calculable, lus une fois depuis
     * ExercicesFiscaux (exception explicite sinon). Tableau local en valeur :
     * aucune écriture dans la configuration.
     *
     * @return array{ir_baremes: array, frais_pro: array, charges_famille: array, retraite_patronale: array|null, provenance: array{exercice: int, reference_fiscale: array}}
     */
    private function profilMoteur(mixed $exercice): array
    {
        $profil = $this->exercices->profilCalculable($exercice);

        return [
            'ir_baremes' => $profil['ir_baremes'],
            'frais_pro' => $profil['frais_pro'],
            'charges_famille' => $profil['charges_famille'],
            'retraite_patronale' => $profil['retraite_patronale'],
            'provenance' => [
                'exercice' => $profil['exercice'],
                'reference_fiscale' => $profil['reference_fiscale'],
            ],
        ];
    }

    /**
     * Calcul complet du bulletin avec des paramètres déjà résolus par
     * profilMoteur().
     *
     * @param  array{ir_baremes: array, frais_pro: array, charges_famille: array{par_personne_annuel: float, plafond_annuel: float}, retraite_patronale: array|null, provenance: array{exercice: int, reference_fiscale: array}}  $profil
     */
    private function calculerSelonProfil(array $input, array $profil): array
    {
        $fraisProProfil = $profil['frais_pro'];
        $exercice = $profil['provenance']['exercice'];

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
        // validation : une catégorie que le profil ne rattache pas explicitement
        // est refusée, jamais calculée par repli.
        if (! in_array($typeFraisPro, $this->exercices->categoriesFraisPro($exercice), true)) {
            throw new \InvalidArgumentException($this->exercices->messageCategorie($exercice));
        }
        // Retenues scindées, toutes prélevées sur le net : exonérées d'IR (déduites
        // aussi du RNI avant le barème) et imposées à l'IR (sans effet sur l'IR).
        // Compatibilité ascendante : l'ancien champ autres_retenues mappe sur retenues_imposees_ir.
        $retenuesExonereesIr = (float) ($input['retenues_exonerees_ir'] ?? 0);
        $retenuesImposeesIr = (float) ($input['retenues_imposees_ir'] ?? $input['autres_retenues'] ?? 0);
        $joursTravailles = (int) ($input['jours_travailles'] ?? config('payroll.jours_travailles_defaut'));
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
        // Seule une exonération partielle déclarée change la part employeur : ni une
        // ligne AMO absente, ni une mutuelle, ni le mois simulé ne suffisent.
        $amoExonerationPartielle = $amoMode === ModeAmo::SansPrelevement
            && filter_var($input['amo_exoneration_partielle'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $amoTauxPatronal = config($amoExonerationPartielle ? 'payroll.amo.taux_solidarite' : 'payroll.amo.taux_patronal');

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
        $assuranceAtEnMad = UniteCotisation::lire($input, 'assurance_at_unite') === UniteCotisation::MAD;
        $assuranceAtSaisie = $assuranceAtInconnue ? 0.0 : (float) ($input['assurance_at_taux'] ?? 0);
        $tauxAT = $assuranceAtEnMad ? 0.0 : $assuranceAtSaisie / 100;

        $assuranceRcProInconnue = $champInconnu('assurance_rc_pro');
        $assuranceRcProSaisie = $assuranceRcProInconnue ? 0.0 : (float) ($input['assurance_rc_pro'] ?? 0);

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

        // Avantages CNSS exonérés : versés, imposables à l'IR, exclus du social.
        $totalAvantagesCnssExoneres = $this->r2($avantagesCnss);

        // ---------------------------------------------------------------------
        // Indemnités et avantages (#158) : pour chaque ligne, la part soumise à
        // l'IR et la part soumise au social sont calculées séparément. Un avantage
        // en nature entre dans les bases sans être versé.
        // ---------------------------------------------------------------------
        $indemnitesParType = [];

        foreach ($indemnites as $ind) {
            $type = $ind['type'] ?? '';
            $montantDeclare = (float) ($ind['montant'] ?? 0);
            if ($montantDeclare <= 0 || config("payroll.indemnites.{$type}") === null) {
                continue;
            }
            $indemnitesParType[$type] = $this->r2(($indemnitesParType[$type] ?? 0.0) + $montantDeclare);
        }

        $aidesDejaVersees = isset($indemnitesParType['aide_sociale']) ? $this->r2((float) ($input['aides_sociales_deja_versees'] ?? 0)) : 0.0;
        $brutHorsIndemnites = $this->r2($salaireBase + $totalPrimesImposables + $totalHS);
        $detailIndemnites = $this->detaillerIndemnites(
            $indemnitesParType,
            $salaireBase,
            $joursTravailles,
            $this->r2($brutHorsIndemnites + $totalAvantagesCnssExoneres),
            $aidesDejaVersees,
        );

        $totalIndemnites = $this->r2(array_sum(array_column($detailIndemnites, 'retenu')));
        $excedentIndemnites = $this->r2(array_sum(array_column($detailIndemnites, 'excedent')));
        $excedentIndemnitesSocial = $this->r2(array_sum(array_column($detailIndemnites, 'excedent_social')));
        $enNature = array_filter($detailIndemnites, fn (array $ligne): bool => $ligne['nature']);
        $totalNature = $this->r2(array_sum(array_column($enNature, 'declare')));
        $natureImposable = $this->r2(array_sum(array_column($enNature, 'excedent')));

        foreach ($detailIndemnites as $ligne) {
            if ($ligne['excedent'] > 0 || $ligne['excedent_social'] > 0) {
                $avertir(__('ui.result.warning_allowance_excess', [
                    'label' => __("ui.allowances.types.{$ligne['type']}.label"),
                    'declare' => $this->formaterMontant($ligne['declare']),
                    'ir' => $this->formaterMontant($ligne['excedent']),
                    'social' => $this->formaterMontant($ligne['excedent_social']),
                ]), self::AVERTISSEMENT_REGLEMENTAIRE);
            }
        }

        if (isset($indemnitesParType['aide_sociale'])) {
            $avertir(__('ui.result.warning_social_aid', [
                'cumul' => $this->formaterMontant($aidesDejaVersees),
            ]), self::AVERTISSEMENT_HYPOTHESE);
        }

        $sbi = $this->r2($brutHorsIndemnites + $excedentIndemnites + $totalAvantagesCnssExoneres);

        // Assiette CNSS/AMO : ses propres excédents, sans les avantages exclus du social.
        $assietteSociale = $this->r2($brutHorsIndemnites + $excedentIndemnitesSocial);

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
        // Taux unique du profil, sans seuil de salaire (#282) ; plafond canonique
        // annuel mensualisé (÷ nb_mois, arrondi au centime). Les catégories
        // rattachées (vérifiées ci-dessus) relèvent toutes de ce régime.
        $tauxFP = (float) $fraisProProfil['taux'];
        $plafondFP = $this->r2($fraisProProfil['plafond_annuel'] / config('payroll.ir.nb_mois'));
        $regimeFP = 'commun_unique';

        // Art. 59-I : les avantages en nature n'entrent pas dans l'assiette du forfait (#158).
        $assietteFP = $this->r2($sbi - $natureImposable);
        $fpCalc = $this->r2($assietteFP * $tauxFP);
        $fraisPro = $this->r2(min($fpCalc, $plafondFP));
        $fpPlaf = $fpCalc > $plafondFP;

        // =====================================================================
        // ÉTAPE 7 — RNI mensuel
        // Les retenues exonérées d'IR (pré-fiscales) réduisent le RNI avant le barème.
        // =====================================================================
        // Un pourcentage salarial s'applique à l'assiette sociale (#210) : convention
        // du simulateur, affichée à côté du champ, à rapprocher du contrat.
        $retenueSalariale = function (string $champ, string $champUnite) use ($input, $assietteSociale): float {
            $valeur = (float) ($input[$champ] ?? 0);

            return UniteCotisation::lire($input, $champUnite) === UniteCotisation::PCT
                ? $this->r2($assietteSociale * $valeur / 100)
                : $valeur;
        };
        $mutuelleSalarie = $retenueSalariale('mutuelle_salarie', 'mutuelle_salarie_unite');
        $prevoyanceSalarie = $this->r2($retenueSalariale('prevoyance_salarie', 'prevoyance_salarie_unite'));
        // CGI 59-IV : part salariale d'une assurance de groupe maladie, maternité,
        // invalidité ou décès. Hors de ce champ, la retenue ne réduit que le net.
        $prevoyanceDeductible = $prevoyanceSalarie > 0
            && filter_var($input['prevoyance_deductible'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $rni = $this->r2($snc - $fraisPro - $retenuesExonereesIr - $mutuelleSalarie - ($prevoyanceDeductible ? $prevoyanceSalarie : 0.0));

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
        // Un avantage en nature a compté dans les bases mais n'est pas versé : sa
        // valeur est reprise ici, comme sur un bulletin (#158).
        // Net : toutes les retenues salariales sont prélevées sur la paie (#166).
        // Les retenues exonérées d'IR, la mutuelle salarié et la prévoyance déductible
        // ont en plus réduit le RNI
        // (étape 7) ; les retenues imposées à l'IR n'agissent que sur le net.
        $totalRetenues = $this->r2($retenuesExonereesIr + $retenuesImposeesIr + $mutuelleSalarie + $prevoyanceSalarie + $rcPrelevee);
        $salaireNet = $this->r2($sbi - $cotisationCNSS - $cotisationAMO - $cotisationCIMR - $irNet + $totalIndemnites - $totalNature - $totalRetenues);
        // Valeur des avantages en nature comprise, comptée une seule fois.
        $salaireBrutTotal = $this->r2($sbi + $totalIndemnites);

        // =====================================================================
        // COTISATIONS PATRONALES — Coût total employeur
        // =====================================================================
        $assietteCNSSPatronal = min($assietteSociale, config('payroll.cnss.plafond'));
        $coutCNSSPatronal = $this->r2($assietteCNSSPatronal * config('payroll.cnss.taux_patronal'));
        $coutAMOPatronal = $this->r2($assietteSociale * $amoTauxPatronal);
        $coutAFPatronal = $this->r2($assietteSociale * config('payroll.allocations_familiales.taux_patronal'));
        $coutTFPPatronal = $this->r2($assietteSociale * config('payroll.taxe_formation.taux_patronal'));

        // Assurances employeur (taux variable par contrat, hors config). Un
        // pourcentage s'applique au SBI.
        $assuranceAT = $assuranceAtEnMad ? $this->r2($assuranceAtSaisie) : ($tauxAT > 0 ? $this->r2($sbi * $tauxAT) : 0.0);
        $assuranceRCPro = UniteCotisation::lire($input, 'assurance_rc_pro_unite') === UniteCotisation::PCT
            ? $this->r2($sbi * $assuranceRcProSaisie / 100)
            : $assuranceRcProSaisie;

        $totalPatronal = $this->r2($coutCNSSPatronal + $coutAMOPatronal + $coutAFPatronal + $coutTFPPatronal + $mutuellePatronale + $cotisationCIMRPatronale + $rcPartEmployeur + $assuranceAT + $assuranceRCPro);
        $coutTotalEmployeur = $this->r2($salaireBrutTotal + $totalPatronal);

        // =====================================================================
        // Avertissements (réglementaires, hypothèses, vérifications)
        // =====================================================================
        // Textes dans lang/{fr,en,ar,es}/ui.php (#207) : seuls les paramètres
        // chiffrés, issus de la configuration, sont injectés ici. La catégorie
        // de chaque message est fixée ici, à la source (#208).
        if ($amoExonerationPartielle) {
            $avertir(__('ui.result.warning_amo_partial_exemption', [
                'taux' => $this->formaterTaux($amoTauxPatronal),
            ]), self::AVERTISSEMENT_HYPOTHESE);
        } elseif ($amoTauxSalariePersonnalise) {
            $avertir(__('ui.result.warning_amo_override', [
                'saisi' => $this->formaterTaux($amoTauxSalarie),
                'legal' => $this->formaterTaux($amoTauxSalarieLegal),
            ]), self::AVERTISSEMENT_HYPOTHESE);
        }

        if ($prevoyanceDeductible) {
            $avertir(__('ui.result.warning_prevoyance_deductible'), self::AVERTISSEMENT_HYPOTHESE);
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

        // Part employeur d'un contrat collectif au-delà de la limite exonérée (#350,
        // CGI 57-11°). Base : net imposable du mois, avant l'assurance retraite.
        // L'excédent n'est pas réintégré : son traitement dépend du contrat. La
        // CIMR n'entre pas dans la comparaison, son libellé ne qualifie rien.
        $limitePatronale = $profil['retraite_patronale'];
        if ($limitePatronale !== null && $rcPartEmployeur > 0) {
            $plafondPatronal = $this->r2(max(0.0, $rni) * $limitePatronale['exoneration_max_pct']);
            if ($this->r2($rcPartEmployeur) > $plafondPatronal) {
                $avertir(__('ui.result.warning_retirement_employer_cap', [
                    'part' => $this->formaterMontant($rcPartEmployeur),
                    'plafond' => $this->formaterMontant($plafondPatronal),
                    'taux' => $this->formaterTaux($limitePatronale['exoneration_max_pct']),
                    'excedent' => $this->formaterMontant($this->r2($rcPartEmployeur - $plafondPatronal)),
                ]).($cotisationCIMRPatronale > 0 ? ' '.__('ui.result.warning_retirement_employer_cimr') : ''), self::AVERTISSEMENT_REGLEMENTAIRE);
            }
        }

        if ($coutEmployeurPartiel) {
            $avertir(__('ui.result.warning_partial_employer_cost'), self::AVERTISSEMENT_HYPOTHESE);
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

        if ($totalNature > 0) {
            $repartition['nature'] = ['montant' => $totalNature, 'pct' => $this->r2($totalNature / $base * 100), 'color' => '#B45309'];
        }

        // =====================================================================
        // Retour structuré complet
        // =====================================================================
        return [
            // — Masses salariales —
            'sbi' => $sbi,
            'salaire_brut_total' => $salaireBrutTotal,
            'total_indemnites' => $totalIndemnites,
            'excedent_indemnites' => $excedentIndemnites,
            'excedent_indemnites_social' => $excedentIndemnitesSocial,
            'total_avantages_nature' => $totalNature,
            'aides_sociales_deja_versees' => $aidesDejaVersees,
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
            'amo_exoneration_partielle' => $amoExonerationPartielle,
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
            'assiette_frais_pro' => $assietteFP,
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
            'prevoyance_salarie' => $prevoyanceSalarie,
            'prevoyance_deductible' => $prevoyanceDeductible,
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
