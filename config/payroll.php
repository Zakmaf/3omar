<?php

/*
 * Barème annuel construit depuis ses seuils et ses taux marginaux, la
 * déduction de chaque tranche étant dérivée par continuité au seuil précédent :
 *   déduction(i) = déduction(i-1) + max(i-1) x (taux(i) - taux(i-1)).
 * Chaque palier est [max inclus en MAD de RNI annuel, taux] ; le dernier a un
 * max null. Le minimum entier suit la convention historique : max précédent + 1.
 * Fonction anonyme locale : rien n'est déclaré globalement, le fichier peut être
 * rechargé (tests) et mis en cache (config:cache ne voit que le tableau produit).
 */
$baremeParContinuite = static function (array $paliers): array {
    $tranches = [];
    $min = 0;
    $deduction = 0.0;
    $maxPrecedent = null;
    $tauxPrecedent = null;

    foreach ($paliers as [$max, $taux]) {
        if ($tauxPrecedent !== null) {
            $deduction = round($deduction + $maxPrecedent * ($taux - $tauxPrecedent), 2);
        }

        $tranches[] = ['min' => $min, 'max' => $max, 'taux' => $taux, 'deduction' => $deduction];

        $min = $max === null ? null : $max + 1;
        $maxPrecedent = $max;
        $tauxPrecedent = $taux;
    }

    return $tranches;
};

// Loi de finances n° 60-26, promulguée par le dahir n° 1.26.95 du 10 décembre
// 2026 et publiée au Bulletin officiel n° 7568 bis du 11 décembre 2026, édition
// générale en langue arabe, pages 9530 et suivantes. Les paramètres d'IR
// ci-dessous ont été rapprochés de ce texte le 22 décembre 2026 (#297), sans
// écart. Pages citées : numérotation imprimée du Bulletin officiel ; la page du
// PDF vaut la page imprimée moins 9528. Les modifications du CGI figurent à
// l'art. 7-I de la loi et leurs dates d'effet à l'art. 7-IV.
$sourceLf2027 = [
    'texte' => 'Loi de finances n° 60-26 pour l\'année budgétaire 2027',
    'version' => 'Bulletin officiel n° 7568 bis, édition générale en langue arabe, p. 9530',
    'dahir' => 'Dahir n° 1.26.95 du 10 décembre 2026',
    'bulletin_officiel' => 'n° 7568 bis',
    'date_publication' => '2026-12-11',
    'url' => 'https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf',
    'sha256' => '4f6f50ac15c783bbe062c6ce9792c6ea0e9e8ca315c8981382781a208c070246',
];

// Barème IR 2027 : art. 247-XXXXVII-1 CGI (p. 9554).
$bareme2027 = $baremeParContinuite([
    [60000, 0.00], [80000, 0.10], [100000, 0.20], [180000, 0.34], [null, 0.37],
]);

// Frais professionnels (issue #282) : art. 59-I du CGI modifié (p. 9544),
// revenus acquis à compter du 1er janvier 2027 (art. 7-IV-11, p. 9567).
// - Taux unique de 45 %, sans seuil de salaire.
// - Plafond canonique annuel de 35 000 MAD ; le moteur le mensualise
//   (÷ nb_mois, arrondi au centime : 2 916,67 MAD).
// - Catégories : le B (journalistes, artistes, etc.) est abrogé. Les
//   catégories modélisées journaliste et artiste relèvent donc du A et y sont
//   rattachées explicitement. Le C (personnel navigant de la marine marchande
//   et de la pêche maritime) n'est pas modélisé. Une catégorie absente de
//   `categories` est refusée, jamais calculée par repli.
// - Limite connue (#158) : l'exclusion des avantages en argent ou en nature de
//   l'assiette n'est pas isolée par le simulateur.
$fraisPro2027 = [
    'taux' => 0.45,
    'plafond_annuel' => 35000,
    'categories' => ['commun', 'journaliste', 'artiste'],
    'reference' => 'Art. 59-I-A CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9544)',
];

// Réduction pour charges de famille (issue #349) : art. 74-I du CGI modifié
// (p. 9545), revenus acquis à compter du 1er janvier 2027 (art. 7-IV-14,
// p. 9567). Montants annuels canoniques : la réduction est calculée sur
// l'année puis mensualisée une seule fois par le moteur. L'admissibilité des
// personnes (art. 74-II) n'est pas contrôlée.
$chargesFamille2027 = [
    'par_personne_annuel' => 700,
    'plafond_annuel' => 4200,
    'reference' => 'Art. 74-I CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9545)',
];

// SMIG horaire non agricole, base des plafonds sociaux des indemnités.
$smigHoraire = 17.92;

// Règle d'une indemnité ou d'un avantage (#158). Le plafond IR et le plafond
// social sont distincts ; un tableau vide signifie « aucune exonération ». Clés
// d'un plafond : mois, jour (par jour travaillé), mois_26j (pour 26 jours, au
// prorata), pct_base (salaire de base), pct_brut (brut imposable), an. Plusieurs
// clés : la plus basse s'applique. base_salaire, montant, pct et par_jour
// restent publiés par l'API et décrivent le plafond IR.
$indemnite = static fn (string $label, string $versement, array $ir, array $social, string $source, array $options = []): array => [
    'label' => $label,
    'base_salaire' => isset($ir['pct_base']),
    'montant' => isset($ir['pct_base']) ? null : ($ir['mois'] ?? $ir['jour'] ?? $ir['an'] ?? 0),
    'pct' => $ir['pct_base'] ?? null,
    'par_jour' => isset($ir['jour']),
    'versement' => $versement,
    'plafond_ir' => $ir,
    'plafond_social' => $social,
    'source' => $source,
] + $options;

return [

    // Exercice courant : `year`, `regulation`, `ir.baremes`, `frais_pro` et
    // `charges_famille` reprennent les valeurs du profil `exercice_defaut`.
    'year' => 2027,
    'regulation' => 'Loi de finances n° 60-26',

    // =========================================================================
    // Exercices fiscaux (issues #281, #297, #349)
    // `exercice_defaut` : exercice appliqué à toute simulation qui n'en précise
    // pas (formulaire, API v1, moteur) et à tout lien partagé sous un exercice
    // retiré, c'est-à-dire antérieur au premier exercice déclaré ci-dessous.
    // Aucune bascule calendaire.
    // `statut` : `publie` (loi publiée au Bulletin officiel), `adopte` (texte
    // adopté par le Parlement, pas encore publié) ou `projet`.
    // `validation_legale` reste null : le rapprochement avec le Bulletin
    // officiel n'est pas un avis professionnel.
    // `date_effet_projetee` : clé publique conservée pour la compatibilité de
    // l'API ; elle porte la date d'effet de l'exercice.
    // `portee` : `complet` (bulletin calculable) ou `bareme_seul` (trajectoire
    // du barème IR, sans bulletin complet ni autres paramètres connus).
    // `frais_pro` / `charges_famille` null : paramètres non modélisés pour
    // l'exercice. Aucun calcul complet ne les reprend d'un autre exercice.
    // `reformes_non_modelisees` : dispositions datées du texte, affichées pour
    // information et jamais appliquées par le moteur.
    // =========================================================================
    'exercice_defaut' => 2027,

    'exercices' => [
        2027 => [
            'statut' => 'publie',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-1 CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9554)',
            'periode' => ['debut' => '2027-01-01', 'fin' => '2027-12-31'],
            'date_effet_projetee' => '2027-01-01',
            'validation_legale' => null,
            'portee' => 'complet',
            'ir_baremes' => $bareme2027,
            'frais_pro' => $fraisPro2027,
            'charges_famille' => $chargesFamille2027,
            // Part employeur des contrats collectifs d'assurance retraite :
            // exonérée d'IR jusqu'à 18 % du salaire net imposable régulier,
            // cotisations versées dès le 1er janvier 2027 (art. 7-IV-7, p. 9566).
            // Le moteur avertit au-delà, sans réintégrer l'excédent (#350).
            'retraite_patronale' => [
                'exoneration_max_pct' => 0.18,
                'reference' => 'Art. 57-11° CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9543)',
            ],
            // Restent hors calcul : l'option de 18 % du revenu global imposable,
            // inconnu du bulletin (art. 28-III-A, p. 9542), et la réintégration
            // de l'excédent patronal (art. 57-11°).
            'limites_non_modelisees' => [
                'retraite' => 'Art. 28-III-A et 57-11° CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9542-9543)',
            ],
        ],
        // 2028 à 2030 : barèmes transitoires de l'art. 247-XXXXVII
        // (p. 9555). Trajectoire du barème seulement : ni frais professionnels ni
        // autres paramètres de bulletin ne sont modélisés pour ces années.
        2028 => [
            'statut' => 'publie',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-2 CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9555)',
            'periode' => ['debut' => '2028-01-01', 'fin' => '2028-12-31'],
            'date_effet_projetee' => '2028-01-01',
            'validation_legale' => null,
            'portee' => 'bareme_seul',
            'ir_baremes' => $baremeParContinuite([
                [60000, 0.00], [100000, 0.10], [200000, 0.25], [null, 0.37],
            ]),
            'frais_pro' => null,
            'charges_famille' => null,
        ],
        2029 => [
            'statut' => 'publie',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-3 CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9555)',
            'periode' => ['debut' => '2029-01-01', 'fin' => '2029-12-31'],
            'date_effet_projetee' => '2029-01-01',
            'validation_legale' => null,
            'portee' => 'bareme_seul',
            'ir_baremes' => $baremeParContinuite([
                [60000, 0.00], [130000, 0.10], [200000, 0.20], [null, 0.35],
            ]),
            'frais_pro' => null,
            'charges_famille' => null,
        ],
        2030 => [
            'statut' => 'publie',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-4 CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9555)',
            'periode' => ['debut' => '2030-01-01', 'fin' => '2030-12-31'],
            'date_effet_projetee' => '2030-01-01',
            'validation_legale' => null,
            'portee' => 'bareme_seul',
            'ir_baremes' => $baremeParContinuite([
                [60000, 0.00], [150000, 0.10], [200000, 0.20], [null, 0.30],
            ]),
            'frais_pro' => null,
            'charges_famille' => null,
            // Réforme des indemnités (art. 57-1° modifié, p. 9543), applicable au
            // 1er janvier 2030 selon l'art. 7-IV-6 (p. 9566) : le régime antérieur
            // à la loi reste applicable aux revenus acquis jusqu'au
            // 31/12/2029. Non appliquée par le moteur (suivi #158).
            'reformes_non_modelisees' => [
                [
                    'cle' => 'indemnites',
                    'date_effet' => '2030-01-01',
                    'reference' => 'Art. 57-1° CGI (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9543)',
                ],
            ],
        ],
        // Barème cible : art. 73-I modifié (p. 9544), applicable à compter du
        // 1er janvier 2031 (art. 7-IV-13, p. 9567).
        2031 => [
            'statut' => 'publie',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 73-I CGI modifié (LF n° 60-26, art. 7 ; BO n° 7568 bis, p. 9544)',
            'periode' => ['debut' => '2031-01-01', 'fin' => '2031-12-31'],
            'date_effet_projetee' => '2031-01-01',
            'validation_legale' => null,
            'portee' => 'bareme_seul',
            'ir_baremes' => $baremeParContinuite([
                [60000, 0.00], [150000, 0.10], [500000, 0.20], [null, 0.30],
            ]),
            'frais_pro' => null,
            'charges_famille' => null,
        ],
    ],

    // =========================================================================
    // SMIG : Décret n° 2.25.983
    // =========================================================================
    'smig' => [
        'horaire' => $smigHoraire,
        'mensuel' => 3422.72,
        'heures_legales' => 191,
    ],

    // =========================================================================
    // CNSS — Dahir n° 1-72-184 du 27 juillet 1972
    // Plafond mensuel de 6 000 MAD pour le court et le long terme.
    // Sources et réserves pour les assiettes patronales : docs/PAIE.md.
    // =========================================================================
    'cnss' => [
        'taux' => 0.0448,   // Salarié (CT 0,52% + LT 3,96%)
        'taux_patronal' => 0.0898,   // Employeur (CT 1,05% + LT 7,93%)
        'plafond' => 6000,
    ],

    // =========================================================================
    // AMO — Loi n° 65-00 (couverture médicale de base)
    // Sans plafond d'assiette
    // =========================================================================
    'amo' => [
        'taux' => 0.0226,   // Salarié
        'taux_patronal' => 0.0411,   // Employeur, solidarité de 1,85 % comprise
        // Exonération partielle : l'entreprise qui maintient une couverture de
        // groupe antérieure à la loi 65-00 (art. 114) reste redevable de la seule
        // cotisation de solidarité. Source : CNSS, paiement des cotisations,
        // https://www.cnss.ma/fr/employeur/affilie/demarches-et-procedures/paiement-des-cotisations
        'taux_solidarite' => 0.0185,
    ],

    // =========================================================================
    // Allocations familiales — Part patronale uniquement
    // =========================================================================
    'allocations_familiales' => [
        'taux_patronal' => 0.0640,
    ],

    // =========================================================================
    // Taxe de Formation Professionnelle (TFP) — Part patronale uniquement
    // =========================================================================
    'taxe_formation' => [
        'taux_patronal' => 0.0160,
    ],

    // =========================================================================
    // CIMR : le simulateur applique les deux taux saisis au SBI et déduit
    // la part salariale. Seuil technique, pas un plafond fiscal.
    // Contrat, assiette et déductibilité à confirmer : docs/PAIE.md.
    // =========================================================================
    'cimr' => [
        'taux_min' => 0,
        'taux_max' => 0.50,
    ],

    // =========================================================================
    // Frais professionnels (art. 59-I-A CGI)
    // Déduits de l'assiette IR (non remboursés au salarié)
    // =========================================================================
    // Valeurs de l'exercice courant, partagées avec exercices.2027.frais_pro.
    'frais_pro' => $fraisPro2027,

    // =========================================================================
    // Barème IR annuel de l'exercice courant
    // Formule : IR annuel = RNI_annuel × taux − deduction
    // Méthode d'annualisation : RNI mensuel × 12 → IR annuel → ÷ 12
    // =========================================================================
    // Valeurs partagées avec exercices.2027.ir_baremes.
    'ir' => [
        'nb_mois' => 12,
        'baremes' => $bareme2027,
    ],

    // =========================================================================
    // Charges de famille de l'exercice courant : art. 74-I CGI, montants
    // annuels partagés avec exercices.2027.charges_famille. Réserves sur
    // l'admissibilité et le mois d'effet : docs/PAIE.md.
    // =========================================================================
    'charges_famille' => $chargesFamille2027,

    // =========================================================================
    // Heures supplémentaires — Art. 201 Code du Travail (Loi n° 65-99)
    // Taux horaire de référence = salaire_base / 191 h
    // =========================================================================
    'heures_sup' => [
        'majorations' => [
            'semaine_diurne' => 0.25,
            'semaine_nocturne' => 0.50,
            'repos_diurne' => 0.50,
            'repos_nocturne' => 1.00,
        ],
        'labels' => [
            'semaine_diurne' => 'Jour ouvrable — diurne (6h–21h) +25%',
            'semaine_nocturne' => 'Jour ouvrable — nocturne (21h–6h) +50%',
            'repos_diurne' => 'Repos/Férié — diurne +50%',
            'repos_nocturne' => 'Repos/Férié — nocturne +100%',
        ],
    ],

    // =========================================================================
    // Indemnités traitées comme exonérées par le simulateur
    // Plafonds de simulation distincts des règles d’exonération IR et sociale.
    // Sources, conditions et écarts par rubrique : docs/PAIE.md.
    // `par_jour => true` : le plafond est journalier (× jours travaillés du mois)
    // =========================================================================
    'jours_travailles_defaut' => 26,

    // « Note DGI » : note de service du 13 mars 2017. Ses montants de 100 et
    // 210 MAD sont indexés ; aucune valeur plus récente n'a été trouvée.
    // « Annexe » : annexe de l'arrêté n° 1314-25 (BO n° 7443), points cités.
    'indemnites' => [
        'transport' => $indemnite('Indemnité de transport', 'especes', ['mois' => 500], ['mois' => 500],
            'IR : note DGI, p. 5. Social : annexe, point 3', ['exclut' => ['transport_hors_urbain']]),
        'transport_hors_urbain' => $indemnite('Indemnité de transport hors zone urbaine', 'especes', ['mois' => 750], ['mois' => 750],
            'IR : note DGI, p. 5. Social : annexe, point 3', ['exclut' => ['transport']]),
        // Panier et titres-restaurant : 2 x SMIG horaire par jour travaillé.
        'panier' => $indemnite('Indemnité de panier/repas', 'especes', ['jour' => round(2 * $smigHoraire, 2)], ['jour' => round(2 * $smigHoraire, 2)],
            'IR : note DGI, p. 8. Social : annexe, point 12', ['exclut' => ['titres_restaurant']]),
        'titres_restaurant' => $indemnite('Titres-restaurant', 'nature', ['jour' => 40, 'pct_brut' => 0.20], ['jour' => round(2 * $smigHoraire, 2)],
            'IR : art. 57-13° CGI. Social : annexe, point 13', ['exclut' => ['panier']]),
        'representation' => $indemnite('Indemnité de représentation', 'especes', ['pct_base' => 0.10], ['pct_base' => 0.10],
            'IR : note DGI, p. 7. Social : annexe, point 9'),
        // Outillage : 7 x SMIG horaire pour 26 jours. Salissure et usure des
        // vêtements : 14 x, une seule enveloppe pour les deux lignes.
        'salissure' => $indemnite('Indemnité de salissure', 'especes', ['mois' => 210], ['mois_26j' => round(14 * $smigHoraire, 2)],
            'IR : note DGI, p. 7 et 11. Social : annexe, point 30', ['enveloppe' => 'salissure']),
        'outillage' => $indemnite("Indemnité d'outillage", 'especes', ['mois' => 100], ['mois_26j' => round(7 * $smigHoraire, 2)],
            'IR : note DGI, p. 7 et 11. Social : annexe, point 29'),
        'vestimentaire' => $indemnite('Indemnité vestimentaire', 'especes', ['mois' => 210], ['mois_26j' => round(14 * $smigHoraire, 2)],
            'IR : note DGI, p. 7 et 11. Social : annexe, point 30', ['enveloppe' => 'salissure']),
        'logement' => $indemnite('Indemnité de logement', 'especes', [], [], 'Art. 56 CGI ; aucune exonération forfaitaire établie'),
        'logement_nature' => $indemnite('Logement fourni', 'nature', [], [], 'Art. 56 et 58-I CGI : valeur réelle, participation du salarié déduite'),
        'voiture_fonction' => $indemnite('Avantage voiture de fonction', 'nature', [], [], 'Art. 56 et 58-I CGI ; annexe, point 5'),
        'aide_sociale' => $indemnite('Aide sociale ponctuelle', 'especes', ['an' => 2500], ['an' => 5000],
            'IR : note DGI, p. 9. Social : annexe, point 17'),
    ],

    // =========================================================================
    // Prime d'ancienneté — Art. 350 Code du Travail (Loi n° 65-99)
    // Calculée sur le salaire de base mensuel brut
    // =========================================================================
    'anciennete' => [
        'tranches' => [
            ['min_annees' => 2, 'max_annees' => 4, 'taux' => 0.05],
            ['min_annees' => 5, 'max_annees' => 11, 'taux' => 0.10],
            ['min_annees' => 12, 'max_annees' => 19, 'taux' => 0.15],
            ['min_annees' => 20, 'max_annees' => 24, 'taux' => 0.20],
            ['min_annees' => 25, 'max_annees' => null, 'taux' => 0.25],
        ],
    ],

    // =========================================================================
    // Assurance retraite hors CIMR, revenus exclusivement salariaux.
    // Plafond sur le net imposable régulier avant cette déduction (#209).
    // =========================================================================
    'retraite_complementaire' => [
        'deduction_ir_max_pct' => 0.50,
        'article' => 'Art. 28-III-A CGI',
    ],

];
