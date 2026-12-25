<?php

/*
 * Registre des règles de paie (#477) : la seule liste des règles publiées, de
 * leurs sources et de leur date de vérification. La page « Règles de calcul »
 * en découle. Les taux et les plafonds restent dans config/payroll.php.
 *
 * Par règle, dans l'ordre d'affichage :
 * - `parametres`  : clés de config/payroll.php que la règle publie. `*` vaut un
 *                   segment. Chaque paramètre appartient à une seule règle.
 * - `sources`     : textes officiels. `titre` se lit tel quel dans toutes les
 *                   langues. `profil` lit la référence dans l'exercice par
 *                   défaut, avec l'adresse de sa loi : rien n'est recopié.
 * - `verifiee_le` : date de la dernière lecture de ces sources.
 * - `empreinte`   : résumé des valeurs vérifiées ce jour-là.
 * - `rubrique`    : étape du calculateur ouverte depuis la règle.
 *
 * Les textes vivent dans lang/{fr,en,ar,es}/ui.php, sous ui.documentation.rules.<ancre>.
 *
 * Changer un paramètre change l'empreinte et fait échouer ReglesDePaieTest.
 * Marche à suivre : docs/DEVELOPPEMENT.md#modifier-une-règle-de-paie.
 */
return [
    'cotisations' => [
        'icone' => 'bi-building',
        'ton' => 'info',
        'rubrique' => 'step-remuneration',
        'parametres' => ['cnss'],
        'sources' => [
            ['titre' => 'Dahir portant loi n° 1-72-184 du 27 juillet 1972'],
            ['titre' => 'Décret n° 2-01-2723, art. 2 à 4', 'url' => 'https://www.acaps.ma/sites/default/files/publication_documents/decret_ndeg_2-01-2723.pdf'],
            ['titre' => 'ACAPS, fiche du régime CNSS', 'url' => 'https://www.acaps.ma/fr/files/fichesynthetiquecnsspdf'],
        ],
        'verifiee_le' => '2026-12-25',
        'empreinte' => '4356e8ff210d',
    ],
    'amo' => [
        'icone' => 'bi-heart-pulse',
        'ton' => 'cot',
        'rubrique' => 'step-remuneration',
        'parametres' => ['amo'],
        'sources' => [
            ['titre' => 'Loi n° 65-00, art. 106', 'url' => 'https://www.acaps.ma/sites/default/files/loi-65-00.pdf#page=41'],
            ['titre' => 'ACAPS, taux de l’AMO du secteur privé', 'url' => 'https://www.acaps.ma/fr/grand-public/sante/couverture-medicale-de-base-amo'],
        ],
        'verifiee_le' => '2026-12-25',
        'empreinte' => '083990b511bb',
    ],
    'charges-patronales' => [
        'icone' => 'bi-building-up',
        'ton' => 'warn',
        'rubrique' => 'step-employeur',
        'parametres' => ['allocations_familiales', 'taxe_formation'],
        'sources' => [
            ['titre' => 'Décret n° 2-01-2723, art. 1', 'url' => 'https://www.acaps.ma/sites/default/files/publication_documents/decret_ndeg_2-01-2723.pdf'],
            ['titre' => 'Décret n° 2-73-633, art. 3 et 4', 'url' => 'https://www.acaps.ma/sites/default/files/publication_documents/decret_ndeg_2-73-633.pdf'],
        ],
        'verifiee_le' => '2026-12-25',
        'empreinte' => '2bc2f878c506',
    ],
    'cimr' => [
        'icone' => 'bi-piggy-bank',
        'ton' => 'succ',
        'rubrique' => 'step-cimr',
        'parametres' => ['cimr'],
        'sources' => [
            ['titre' => 'CGI, art. 59-II-A', 'url' => 'https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=98'],
        ],
        'verifiee_le' => '2026-12-15',
        'empreinte' => '2b787cac1dc6',
    ],
    'impot' => [
        'icone' => 'bi-percent',
        'ton' => 'tax',
        'rubrique' => 'step-remuneration',
        'parametres' => [
            'year', 'regulation', 'exercice_defaut', 'ir',
            'exercices.*.statut', 'exercices.*.source', 'exercices.*.reference_ir', 'exercices.*.periode',
            'exercices.*.date_effet_projetee', 'exercices.*.validation_legale', 'exercices.*.portee',
            'exercices.*.ir_baremes', 'exercices.*.reformes_non_modelisees',
        ],
        'sources' => [['profil' => 'reference_ir']],
        'verifiee_le' => '2026-12-22',
        'empreinte' => 'a663ffe08ea6',
    ],
    'charges-famille' => [
        'icone' => 'bi-people',
        'ton' => 'succ',
        'rubrique' => 'step-charges-famille',
        'parametres' => ['charges_famille', 'exercices.*.charges_famille'],
        'sources' => [['profil' => 'charges_famille.reference']],
        'verifiee_le' => '2026-12-22',
        'empreinte' => 'b010c6d126ab',
    ],
    'frais-professionnels' => [
        'icone' => 'bi-briefcase',
        'ton' => 'warn',
        'rubrique' => 'step-remuneration',
        'parametres' => ['frais_pro', 'exercices.*.frais_pro'],
        'sources' => [['profil' => 'frais_pro.reference']],
        'verifiee_le' => '2026-12-22',
        'empreinte' => 'edd9cc640790',
    ],
    'remuneration' => [
        'icone' => 'bi-hourglass-split',
        'ton' => 'info',
        'rubrique' => 'step-primes',
        'parametres' => ['anciennete'],
        'sources' => [
            ['titre' => 'Code du travail, art. 350', 'url' => 'https://adala.justice.gov.ma/api/uploads/2024/04/30/code%20du%20travail-1714463246806.pdf'],
        ],
        'verifiee_le' => '2026-12-25',
        'empreinte' => '16d13c9a6af7',
    ],
    'retraite-complementaire' => [
        'icone' => 'bi-bank',
        'ton' => 'info',
        'rubrique' => 'step-cimr',
        'parametres' => ['retraite_complementaire', 'exercices.*.retraite_patronale', 'exercices.*.limites_non_modelisees'],
        'sources' => [['profil' => 'limites_non_modelisees.retraite']],
        'verifiee_le' => '2026-12-25',
        'empreinte' => '0e3eb69a2657',
    ],
    'indemnites' => [
        'icone' => 'bi-gift',
        'ton' => 'succ',
        'rubrique' => 'step-indemnites',
        'parametres' => ['indemnites', 'jours_travailles_defaut'],
        'sources' => [
            ['titre' => 'Arrêté n° 1314-25 (BO n° 7443)', 'url' => 'https://www.sgg.gov.ma/BO/AR/3111/2025/BO_7443_Ar.pdf#page=4'],
            ['titre' => 'Note de service de la DGI du 13 mars 2017'],
            ['titre' => 'CGI, art. 56 à 58', 'url' => 'https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=88'],
        ],
        'verifiee_le' => '2026-12-15',
        'empreinte' => '7640df20cf5f',
    ],
    'heures-sup' => [
        'icone' => 'bi-clock-history',
        'ton' => 'info',
        'rubrique' => 'step-heures-sup',
        'parametres' => ['smig', 'heures_sup'],
        'sources' => [
            ['titre' => 'Décret n° 2.25.983 (BO n° 7469)', 'url' => 'https://www.sgg.gov.ma/BO/AR/3111/2025/BO_7469_Ar.pdf'],
            ['titre' => 'Code du travail, art. 184, 196 et 201', 'url' => 'https://adala.justice.gov.ma/api/uploads/2024/04/30/code%20du%20travail-1714463246806.pdf'],
        ],
        'verifiee_le' => '2026-12-25',
        'empreinte' => '5fa678bca103',
    ],
];
