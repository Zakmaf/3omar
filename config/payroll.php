<?php

// =========================================================================
// Valeurs 2026 des clés historiques ir.baremes et frais_pro, auxquelles le
// profil d'exercice 2026 (exercices.2026) renvoie par référence.
// =========================================================================

// Barème IR annuel 2026 : Art. 73 CGI (Loi de Finances 50-25)
$bareme2026 = [
    ['min' => 0, 'max' => 40000, 'taux' => 0.00, 'deduction' => 0],
    ['min' => 40001, 'max' => 60000, 'taux' => 0.10, 'deduction' => 4000],
    ['min' => 60001, 'max' => 80000, 'taux' => 0.20, 'deduction' => 10000],
    ['min' => 80001, 'max' => 100000, 'taux' => 0.30, 'deduction' => 18000],
    ['min' => 100001, 'max' => 180000, 'taux' => 0.34, 'deduction' => 22000],
    ['min' => 180001, 'max' => null, 'taux' => 0.37, 'deduction' => 27400],
];

// Frais professionnels 2026 : Art. 59-I-A et B CGI
// Plafond annuel unique : 35 000 MAD/an ≈ 2 916,67 MAD/mois (LF 2023, reconduit en 2026)
$fraisPro2026 = [
    'seuil_mensuel' => 6500,
    'commun' => [
        'bas' => ['taux' => 0.35, 'plafond' => 2916.67],
        'haut' => ['taux' => 0.25, 'plafond' => 2916.67],
    ],
    'journaliste' => ['taux' => 0.45, 'plafond' => 2916.67],
    'artiste' => ['taux' => 0.35, 'plafond' => 2916.67],
];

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

// Texte de travail des exercices 2027 à 2031 (décision du propriétaire du
// 7 décembre 2026, issues #349 et #351) : projet de loi de finances n° 60-26.
// Deux faits distincts, chacun avec sa propre source :
// - le PDF haché (`url`, `sha256`) est la version arabe, copie conforme du
//   texte approuvé par la Chambre des conseillers le 3 décembre 2026
//   (couverture et cachet de chaque folio), puis transmis à la Chambre des
//   représentants : `date_texte_transmis` ;
// - le vote final en deuxième lecture par la Chambre des représentants le
//   7 décembre 2026 (191 pour, 128 contre, 8 abstentions) : `date_adoption`,
//   établi par le communiqué officiel du ministère (`url_adoption`). Le
//   rapport de commission (`url_rapport_adoption`, folios 7 et 9-11) établit
//   l'adoption en commission du texte transmis. Sources
//   vérifiées par le coordinateur de la revue de la PR 352.
// La publication au Bulletin officiel n'est pas vérifiée : aucun numéro ni
// date de BO n'est retenu, `bulletin_officiel` reste null (ce n'est pas une
// absence constatée) et le contrôle après publication est suivi par #297,
// sans bloquer ce profil ni valoir activation légale.
// Folios cités : numérotation imprimée du texte ; la page du PDF vaut le folio
// plus un (page de couverture). Début de l'art. 7 : folio 11.
$sourceLf2027 = [
    'texte' => 'Projet de loi de finances n° 60-26 pour l\'année budgétaire 2027',
    'version' => 'version arabe, copie conforme du texte approuvé par la Chambre des conseillers et transmis à la Chambre des représentants, qui l\'a adopté en deuxième lecture (vote final)',
    'date_texte_transmis' => '2026-12-03',
    'date_adoption' => '2026-12-07',
    'url' => 'https://www.chambredesrepresentants.ma/sites/default/files/loi/Projet_loi_Lec_2_60.26_2.pdf',
    'sha256' => '94a03c84e617210ce7950e253c897c2de8001a855ebe6a8ddfe76ac03b4bd88f',
    'url_adoption' => 'https://www.finances.gov.ma/fr/pages/detail-actualite.aspx?fiche=7909',
    'url_rapport_adoption' => 'https://www.chambredesrepresentants.ma/sites/default/files/RapportL2-PLF2027.pdf',
    'bulletin_officiel' => null,
];

// Frais professionnels 2027 (issue #282) : art. 59-I du CGI modifié par
// l'art. 7-I (folio 14), applicable aux revenus acquis à compter du
// 1er janvier 2027 (art. 7-IV-11, folio 37). Taux et plafond inchangés par
// rapport au texte déposé (rapprochement du 7 décembre 2026, #297).
// - Taux unique de 45 %, sans le seuil de 78 000 MAD annuels (6 500 MAD
//   mensuels) de 2026.
// - Plafond canonique annuel de 35 000 MAD ; le moteur le mensualise
//   (÷ nb_mois, arrondi au centime : 2 916,67 MAD, même méthode qu'en 2026).
// - Catégories : le B (journalistes, artistes, etc.) est abrogé. Les
//   catégories modélisées journaliste et artiste relèvent donc du A et y sont
//   rattachées explicitement. Le C (personnel navigant de la marine marchande
//   et de la pêche maritime) n'est pas modélisé. Une catégorie absente de
//   `categories` est refusée, jamais calculée par repli.
// - Limite connue (#158, #15) : l'exclusion des avantages en argent ou en
//   nature de l'assiette n'est pas isolée par le simulateur.
$fraisPro2027 = [
    'taux' => 0.45,
    'plafond_annuel' => 35000,
    'categories' => ['commun', 'journaliste', 'artiste'],
    'reference' => 'Art. 59-I-A CGI (art. 7-I du PLF n° 60-26 (texte adopté), folio 14 ; effet art. 7-IV-11, folio 37)',
];

// Réduction pour charges de famille 2027 (issue #349) : art. 74-I du CGI
// modifié par l'art. 7-I (folio 15), revenus acquis à compter du 1er janvier
// 2027 (art. 7-IV-14, folio 37). Montants annuels canoniques : la réduction
// est calculée sur l'année puis mensualisée une seule fois par le moteur.
// L'admissibilité des personnes (art. 74-II) n'est pas contrôlée.
$chargesFamille2027 = [
    'par_personne_annuel' => 700,
    'plafond_annuel' => 4200,
    'reference' => 'Art. 74-I CGI (art. 7-I du PLF n° 60-26 (texte adopté), folio 15 ; effet art. 7-IV-14, folio 37)',
];

return [

    // Clés historiques (ir.baremes, frais_pro, charges_famille, year,
    // regulation) : archives 2026, conservées telles quelles pour l'API
    // /parametres, la documentation et les liens historiques. Elles ne
    // désignent pas l'exercice des nouvelles simulations.
    'year' => 2026,
    'regulation' => 'Loi de Finances 50-25',

    // =========================================================================
    // Exercices fiscaux (issues #281, #349)
    // `exercice_defaut` : repli d'archive sans exercice explicite (moteur,
    // API v1 et liens partagés existants). Il reste 2026 définitivement.
    // `exercice_nouvelles_simulations` : exercice d'une nouvelle simulation
    // web. Le formulaire le transmet explicitement ; un POST web sans
    // exercice le renseigne avant la validation. Aucune bascule calendaire.
    // `statut` : `en_vigueur` (2026, référence historique du simulateur),
    // `adopte` (texte adopté par le Parlement, publication au BO non vérifiée) ou `projet`.
    // `validation_legale` reste null : la publication au BO et ses références
    // ne sont pas vérifiées (#297).
    // `date_effet_projetee` : clé publique conservée pour la compatibilité de
    // l'API ; elle porte la date d'effet de l'exercice annoncée par le texte,
    // distincte du statut de la source et de toute validation légale.
    // `portee` : `complet` (bulletin calculable) ou `bareme_seul` (trajectoire
    // du barème IR, sans bulletin complet ni autres paramètres connus).
    // `frais_pro` / `charges_famille` null : paramètres non modélisés pour
    // l'exercice. Aucun calcul complet ne les reprend d'un autre exercice.
    // `reformes_non_modelisees` : dispositions datées du texte, affichées pour
    // information et jamais appliquées par le moteur.
    // =========================================================================
    'exercice_defaut' => 2026,

    'exercice_nouvelles_simulations' => 2027,

    'exercices' => [
        2026 => [
            'statut' => 'en_vigueur',
            'source' => ['texte' => 'Loi de Finances 50-25'],
            'reference_ir' => 'Art. 73-I CGI',
            'periode' => ['debut' => '2026-01-01', 'fin' => '2026-12-31'],
            'date_effet_projetee' => null,
            'validation_legale' => null,
            'portee' => 'complet',
            // Références vers les clés historiques archivées (ir.baremes,
            // frais_pro, charges_famille) : une seule source pour 2026, lue par
            // le moteur comme par la documentation et l'API.
            'ir_baremes' => 'ir.baremes',
            'frais_pro' => 'frais_pro',
            'charges_famille' => 'charges_famille',
        ],
        2027 => [
            'statut' => 'adopte',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-1 CGI (art. 7-I du PLF n° 60-26 (texte adopté), folios 24-25)',
            'periode' => ['debut' => '2027-01-01', 'fin' => '2027-12-31'],
            'date_effet_projetee' => '2027-01-01',
            'validation_legale' => null,
            'portee' => 'complet',
            'ir_baremes' => $baremeParContinuite([
                [60000, 0.00], [80000, 0.10], [100000, 0.20], [180000, 0.34], [null, 0.37],
            ]),
            'frais_pro' => $fraisPro2027,
            'charges_famille' => $chargesFamille2027,
            // Frontière #350 : l'art. 28-III-A (déduction des cotisations aux
            // contrats d'assurance retraite, parts individuelle et collective)
            // et l'art. 57-11° (exonération conditionnelle de la part employeur
            // des contrats collectifs), modifiés par l'art. 7-I (folios 12-13 ;
            // effet art. 7-IV-4 et 7-IV-7, folio 36), ne sont PAS modélisés.
            // Les modes de paiement de #209 restent communs aux deux profils.
            // Un avertissement signale les règles spécifiques non couvertes.
            'limites_non_modelisees' => [
                'retraite' => 'Art. 28-III-A et 57-11° CGI (art. 7-I du PLF n° 60-26 (texte adopté), folios 12-13 ; effet art. 7-IV-4 et 7-IV-7, folio 36)',
            ],
        ],
        // 2028 à 2030 : barèmes transitoires de l'art. 247-XXXXVII (folios
        // 24-25). Trajectoire du barème seulement : ni frais professionnels ni
        // autres paramètres de bulletin ne sont modélisés pour ces années.
        2028 => [
            'statut' => 'adopte',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-2 CGI (art. 7-I du PLF n° 60-26 (texte adopté), folios 24-25)',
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
            'statut' => 'adopte',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-3 CGI (art. 7-I du PLF n° 60-26 (texte adopté), folios 24-25)',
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
            'statut' => 'adopte',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 247-XXXXVII-4 CGI (art. 7-I du PLF n° 60-26 (texte adopté), folios 24-25)',
            'periode' => ['debut' => '2030-01-01', 'fin' => '2030-12-31'],
            'date_effet_projetee' => '2030-01-01',
            'validation_legale' => null,
            'portee' => 'bareme_seul',
            'ir_baremes' => $baremeParContinuite([
                [60000, 0.00], [150000, 0.10], [200000, 0.20], [null, 0.30],
            ]),
            'frais_pro' => null,
            'charges_famille' => null,
            // Réforme des indemnités (art. 57-1° modifié, folio 13), avancée au
            // 1er janvier 2030 par l'art. 7-IV-6 (folio 36) : le régime au
            // 31/12/2026 reste applicable aux revenus acquis jusqu'au
            // 31/12/2029. Non appliquée par le moteur (suivi #158).
            'reformes_non_modelisees' => [
                [
                    'cle' => 'indemnites',
                    'date_effet' => '2030-01-01',
                    'reference' => 'Art. 57-1° CGI (art. 7-I du PLF n° 60-26 (texte adopté), folio 13 ; effet art. 7-IV-6, folio 36)',
                ],
            ],
        ],
        // Barème cible : art. 73-I modifié (folio 14), applicable à compter du
        // 1er janvier 2031 (art. 7-IV-13, folio 37).
        2031 => [
            'statut' => 'adopte',
            'source' => $sourceLf2027,
            'reference_ir' => 'Art. 73-I CGI modifié (art. 7-I du PLF n° 60-26 (texte adopté), folio 14 ; effet art. 7-IV-13, folio 37)',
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
    // SMIG 2026 — Décret n° 2.25.983
    // =========================================================================
    'smig' => [
        'horaire' => 17.92,
        'mensuel' => 3422.72,
        'heures_legales' => 191,
    ],

    // =========================================================================
    // CNSS — Dahir n° 1-72-184 du 27 juillet 1972
    // Plafond mensuel de 6 000 MAD pour le court et le long terme.
    // Sources et réserves pour les assiettes patronales : docs/PAIE_2026.md.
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
        'taux_patronal' => 0.0411,   // Employeur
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
    // Contrat, assiette et déductibilité à confirmer : docs/PAIE_2026.md.
    // =========================================================================
    'cimr' => [
        'taux_min' => 0,
        'taux_max' => 0.50,
    ],

    // =========================================================================
    // Frais professionnels (art. 59-I-A et B CGI)
    // Déduits de l'assiette IR (non remboursés au salarié)
    // =========================================================================
    // Valeurs 2026 définies en tête de fichier ($fraisPro2026), référencées par
    // exercices.2026.frais_pro.
    'frais_pro' => $fraisPro2026,

    // =========================================================================
    // Barème IR annuel 2026 — Art. 73 CGI (Loi de Finances 50-25)
    // Formule : IR annuel = RNI_annuel × taux − deduction
    // Méthode d'annualisation : RNI mensuel × 12 → IR annuel → ÷ 12
    // =========================================================================
    // Valeurs 2026 définies en tête de fichier ($bareme2026), référencées par
    // exercices.2026.ir_baremes. Clé conservée pour l'API, la documentation et
    // les tests historiques.
    'ir' => [
        'nb_mois' => 12,
        'baremes' => $bareme2026,
    ],

    // =========================================================================
    // Charges de famille : Art. 74 CGI (archive 2026 : 600 MAD/an par personne,
    // plafond 3 600 MAD/an, exprimés ici par mois). Source et réserves
    // sur l’admissibilité et le mois d’effet : docs/PAIE_2026.md. Référencée par
    // exercices.2026.charges_famille ; 2027 porte ses montants annuels propres.
    // =========================================================================
    'charges_famille' => [
        'par_personne' => 50.00,
        'plafond' => 300.00,
    ],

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
    // Sources, conditions et écarts par rubrique : docs/PAIE_2026.md.
    // `par_jour => true` : le plafond est journalier (× jours travaillés du mois)
    // =========================================================================
    'jours_travailles_defaut' => 26,

    'indemnites' => [
        'transport' => ['label' => 'Indemnité de transport',       'base_salaire' => false, 'montant' => 500, 'pct' => null],
        // Panier : plafond journalier = 2 × SMIG horaire (2 × 17,92 = 35,84 MAD/jour travaillé)
        'panier' => ['label' => 'Indemnité de panier/repas',    'base_salaire' => false, 'montant' => 35.84, 'pct' => null, 'par_jour' => true],
        'representation' => ['label' => 'Indemnité de représentation',  'base_salaire' => true,  'montant' => null, 'pct' => 0.10],
        'salissure' => ['label' => 'Indemnité de salissure',       'base_salaire' => false, 'montant' => 200, 'pct' => null],
        'outillage' => ['label' => "Indemnité d'outillage",        'base_salaire' => false, 'montant' => 200, 'pct' => null],
        'vestimentaire' => ['label' => 'Indemnité vestimentaire',      'base_salaire' => false, 'montant' => 200, 'pct' => null],
        'logement' => ['label' => 'Indemnité de logement',        'base_salaire' => true,  'montant' => null, 'pct' => 0.10],
        'voiture_fonction' => ['label' => 'Avantage voiture de fonction', 'base_salaire' => true,  'montant' => null, 'pct' => 0.10],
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
