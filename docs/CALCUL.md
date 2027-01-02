# Règles de calcul

Ce document décrit le comportement réellement implémenté. `config/payroll.php` reste la source des paramètres chiffrés ; toute évolution réglementaire doit être validée avant modification.

La [revue des hypothèses de paie](PAIE.md) relie chaque règle suivie aux sources, aux tests et à ce qui reste à faire confirmer.

## Séquence brut → net

1. Le **SBI** (salaire brut imposable) additionne salaire de base, primes imposables, ancienneté, heures supplémentaires, part des indemnités et avantages soumise à l'IR et avantages CNSS exonérés (imposables IR mais exclus de l'assiette CNSS/AMO).
2. **CNSS et AMO** sont calculées sur l'**assiette sociale** (SBI hors avantages CNSS exonérés). La **CIMR** comporte une part salarié et une part employeur, chacune selon son propre taux ; seule la part salarié est déduite du SNC.
3. Le **RNI** (revenu net imposable) déduit les cotisations sociales, la mutuelle salariale, la prévoyance déductible, les frais professionnels et les retenues exonérées d'IR (`retenues_exonerees_ir`) du SBI.
4. L'**IR** est calculé sur le RNI annualisé avec le barème de l'exercice, puis diminué de la réduction pour charges de famille de l'exercice (montant annuel mensualisé une seule fois, IR borné à zéro).
5. Le **net à payer** ajoute les parts d'indemnités traitées comme exonérées, retire la valeur des avantages en nature et retire toutes les retenues salariales (`total_retenues`) : retenues exonérées d'IR, retenues imposées à l’IR, mutuelle salariale, prévoyance et retraite prélevée sur paie. La mutuelle salariale et les retenues exonérées d'IR réduisent aussi l'assiette IR, sans être agrégées aux cotisations sociales CNSS/AMO/CIMR.
6. Le **coût total employeur** additionne le salaire brut total versé (indemnités comprises) et les charges patronales (CNSS, AMO, AF, TFP, mutuelle patronale, CIMR part employeur, retraite complémentaire part employeur, assurance accident du travail `SBI × assurance_at_taux`, assurance RC professionnelle `assurance_rc_pro`). Le formulaire accepte les taux d’assurance accident du travail à trois décimales de point de pourcentage (par exemple `0,347 %`). Le taux est transmis sans arrondi préalable ; seul le montant de la cotisation est arrondi au centime.

## Hypothèses explicites

- Les montants sont mensualisés sur 12 mois.
- Chaque montant est arrondi au centime dès son calcul, le demi-centime vers le haut : 3 525 MAD × 2,26 % = 79,665 donne une AMO de 79,67 MAD. [Les tests](../tests/Unit/ArrondiCentimeTest.php) comparent les cotisations à un calcul en nombres entiers.
- Toute simulation est calculée sous l'exercice 2027 (loi de finances n° 60-26, publiée au Bulletin officiel). Cotisations sociales, SMIG, indemnités et règles hors IR gardent les derniers paramètres publiés : aucun texte les modifiant pour 2027 n'avait été identifié au 22 décembre 2026 (voir « Exercices fiscaux »).
- La retraite hors CIMR distingue le prélèvement effectif et la déduction fiscale selon le mode de paiement.
- Les indemnités sont supposées remplir leurs conditions. L'éligibilité réelle dépend de la nature, des justificatifs et du contrat. Voir [Indemnités et avantages](#indemnités-et-avantages-158).
- Les déclarations d'une même indemnité sont agrégées avant application d'un plafond unique.
- Les frais professionnels utilisent le SBI et le plafond mensuel configuré.
- La mutuelle salariale est traitée comme une cotisation salariale pré-fiscale pour le calcul de l'IR, puis retirée du net à payer. La prévoyance suit la même règle si elle est déductible : voir [Santé, prévoyance et assurances](#santé-prévoyance-et-assurances-210).
- Les retenues exonérées d'IR (`retenues_exonerees_ir`) sont des retenues réellement prélevées sur la paie et déductibles de l'IR : elles réduisent le RNI avant le barème, puis sont retirées du net à payer (décision Product owner, #165 question 3, #166). Le net baisse donc du montant saisi moins l'économie d'IR.
- Les retenues imposées à l'IR (`retenues_imposees_ir`, alias API `autres_retenues`) sont retirées du net à payer sans effet sur l'IR.
- L'avertissement SMIG compare le SMIG mensuel au **salaire de base** saisi, pas au SBI total.
- Un net à payer négatif, possible quand des retenues toutes valides dépassent la rémunération, est servi tel quel avec un avertissement traduit dans `avertissements` (#167).

## CIMR : part salarié et part employeur (V1.2)

Deux taux indépendants sont saisis, chacun librement entre 0 et 100 % (borne technique de saisie, #167). Il n'existe pas de mode de répartition : chaque part est calculée dès que son taux est positif.

| Champ | Montant | Traitement |
|-------|---------|------------|
| `cimr_taux` | `SBI × cimr_taux` | Part salarié : déduite du SNC et de l'assiette IR, retirée du net à payer |
| `cimr_taux_employeur` | `SBI × cimr_taux_employeur` | Part employeur : intégrée au `total_patronal` et au `cout_total_employeur`, sans effet sur le net salarié |

Un avertissement est émis pour chaque taux qui dépasse `config('payroll.cimr.taux_max')` (actuellement 50 %, seuil d’alerte technique distinct du plafond de déduction fiscale). Aucun avertissement n'est émis sous un plancher : la fourchette réglementaire des taux CIMR reste à valider (#165 question 2, #15).

## Avantages CNSS exonérés (V1.2)

Pour le total déclaré via `avantages_cnss` (sans choix de nature ni contrôle des plafonds légaux), le simulateur applique les hypothèses suivantes :

- **Inclus** dans le SBI (soumis à l'IR).
- **Exclus** de l'assiette sociale : `assiette_sociale` ne les contient pas.
- Les cotisations patronales (CNSS, AMO, AF, TFP) utilisent également cette assiette réduite dans le moteur. Cela ne vaut pas équivalence juridique des assiettes, notamment pour la TFP.

## Assurance retraite hors CIMR

Le [CGI 2026, art. 28-III-A](https://www.finances.gov.ma/Publication/dgi/2025/CGI-2026-FR.pdf#page=62), relu le 13 décembre 2026, vise notamment les contrats admissibles d’au moins huit ans auprès d’un assureur établi au Maroc, avec prestations à partir de 45 ans révolus. Pour #209, le scénario suppose un revenu exclusivement salarial stable et **un contrat admissible**. Le simulateur ne vérifie pas le contrat, les justificatifs ni la déclaration annuelle.

| Mode | Virement mensuel | Déduction de la base annuelle de l’IR |
|---|---|---|
| `paie` (formulaire neuf) | Retenue intégrale, une fois | Minimum entre versement annualisé et 50 % du salaire net imposable régulier avant cette assurance, borné à zéro |
| `paie_sans_deduction` | Retenue intégrale | Aucune |
| `hors_paie` | Aucun prélèvement | Aucune sur le bulletin |
| Mode absent ou nul (compatibilité v1 et anciens liens) | Aucun prélèvement | Ancien plafond sur le brut imposable. Avertissement pour toute cotisation positive. Sélectionner un mode pour recalculer. |

L’[article 59-II-A du CGI](https://www.finances.gov.ma/Publication/dgi/2025/CGI-2026-FR.pdf#page=98) précise les conditions de retenue et de versement par l’employeur pour les organismes qu’il vise. Les trois modes explicites annualisent la mensualité arrondie au centime. Pour les deux sens du calcul, le montant annuel `rc_deduite` reste distinct de la retenue mensuelle `rc_prelevee`, incluse une fois dans `total_retenues`. Le champ `rni` reste le net imposable mensuel avant cette déduction. Exemple fictif, 26 136,53 MAD réguliers × 12 × 50 % donnent **156 819,18 MAD** de plafond, sans arrondir chaque demi-mensualité. La retenue de 14 000 MAD reste intégrale au-delà du plafond.

La [note DGI 737, p. 12 et 13](https://tax.gov.ma/wps/wcm/connect/e48c5c9d-ae80-4b30-a1b3-80af7ec09be1/NC%2B737%2BLF%2B2026.pdf?MOD=AJPERES#page=12) décrit certains contrats collectifs CIMR. Le simulateur ne sait pas qualifier le contrat ni agréger plusieurs contrats admissibles au plafond. Il signale les combinaisons avec la CIMR salariale ou des éléments potentiellement irréguliers. Vérifier le cumul et la base régulière dans #15. La [règle 2027](#contrats-dassurance-retraite-en-2027-350) confirme ce plafond commun.

### Part employeur

Le champ `rc_part_employeur` permet de distinguer la part employeur de la cotisation bancassurance. Ce montant est ajouté au `total_patronal` sans affecter le net salarié ni l'assiette IR.

## AMO sur le bulletin

Le [barème du secteur privé publié par l’ACAPS](https://www.acaps.ma/fr/grand-public/sante/couverture-medicale-de-base-amo) a été vérifié le 13 décembre 2026. Les 4,52 % se partagent à parts égales. La majoration de 1,85 % entre déjà dans les 4,11 % de l’employeur. Voir aussi la [loi 65-00, art. 106 et 114](https://www.acaps.ma/sites/default/files/loi-65-00.pdf#page=41) et la [discussion de la #159](https://github.com/Zakmaf/3omar/issues/159#issuecomment-7660882469).

Les deux sens du calcul utilisent la même assiette sociale sans plafond CNSS. Exemple fictif sur une assiette mensuelle de 10 000 MAD.

| Choix du salarié | Retenue AMO | Part employeur estimée |
|---|---:|---:|
| Standard, par défaut | 226 MAD | 411 MAD |
| Aucun prélèvement observé | 0 MAD | 411 MAD par hypothèse |
| Aucun prélèvement, exonération partielle de l’employeur déclarée | 0 MAD | 185 MAD |
| Taux saisi de 1,5 % | 150 MAD | 411 MAD par hypothèse |

Une mutuelle ne change aucun des deux taux. Le simulateur traite la prime privée séparément. Si la retenue salariale diffère du barème, il faut vérifier le régime réel auprès de l’employeur. Le modèle conserve le taux patronal standard, y compris pour une ancienne simulation à zéro. Il ne déduit aucune exonération patronale de la seule absence de retenue.

**Exonération partielle.** Une entreprise qui maintient une couverture de groupe antérieure à l’AMO reste redevable de la seule [cotisation de solidarité de 1,85 %](https://www.cnss.ma/fr/employeur/affilie/demarches-et-procedures/paiement-des-cotisations), justifiée chaque année par le formulaire 325-1-03 (loi 65-00, art. 114). Le simulateur l’applique uniquement si l’utilisateur la déclare avec `amo_exoneration_partielle` et si aucune retenue salariale n’est prélevée. Il ne vérifie pas les justificatifs.

**Réforme.** La [loi 54.23](https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7478_Ar.pdf#page=79) entre en vigueur le 1er février 2027. Elle renvoie à un texte réglementaire la durée de transition des contrats de groupe. Ce texte n’était pas identifié au 24 décembre 2026 : l’exonération n’a donc aucune date de fin dans le simulateur, et le calcul ne dépend pas du mois.

Les lignes patronales AMO, allocations familiales et taxe de formation indiquent l’assiette sociale utilisée par le moteur. La qualification des exclusions reste à vérifier dans #158.

## Solver net → brut (V1.1)

### Principe

La méthode `PayrollCalculatorService::resoudreDepuisNet()` réutilise `calculer()` sans dupliquer les formules. Elle résout par **recherche dichotomique** la valeur de `salaire_base` qui produit le `net_cible` demandé, toutes autres entrées fixes.

### Algorithme

1. **Borne basse** : `salaire_base = 0`.
2. **Borne haute** : `min(max(net_cible × 2, SMIG mensuel, 1 000), plafond technique)`. Si le net calculé est encore inférieur au cible, on double la borne haute, chaque doublement étant ramené au plafond technique, jusqu'à l'encadrer ou atteindre ce plafond. Le plafond technique est la borne de saisie de `salaire_base` (`PayrollValidation::MONTANT_MAX`, #167) : aucune borne explorée ni base rendue ne la dépasse, de sorte que la base retournée reste acceptée par une simulation brut vers net (#315). Si le net au plafond reste inférieur au cible, la résolution s'arrête sans convergence (`converge = false`), avec l'avertissement de cible inatteignable et le meilleur candidat exploré dans la plage.
3. **Bisection** : à chaque itération, candidat = `(borneBasse + borneHaute) / 2`. On rétrécit l'intervalle selon le signe de l'écart.
4. **Arrêt** : net demandé atteint au centime, ou 80 itérations maximum. Un écart final d'un centime respecte la précision et vaut convergence.
5. **Résultat** : le candidat ayant produit le plus faible écart est retourné, enrichi de `resolution_net`.

### Résultat enrichi

Le tableau retourné est celui de `calculer()`, avec `mode = 'net_to_gross'` et le sous-tableau `resolution_net` :

| Clé | Description |
|-----|-------------|
| `net_cible` | Net à payer demandé (arrondi 2 décimales) |
| `net_obtenu` | Net à payer du résultat retenu |
| `ecart` | `abs(net_obtenu − net_cible)` en MAD |
| `iterations` | Nombre d'itérations de bisection |
| `precision` | Précision cible : `0.01` MAD |
| `borne_basse` / `borne_haute` | Bornes finales de l'intervalle |
| `converge` | `true` si `ecart ≤ precision` |

### Cas limites

| Situation | Comportement |
|-----------|-------------|
| `net_cible ≤ 0` | `InvalidArgumentException` |
| Net déjà dépassé avec `salaire_base = 0` (indemnités fixes importantes) | Retourne `salaire_base = 0` + avertissement |
| Net impossible à atteindre (plafond technique) | Retourne le meilleur candidat + avertissement |
| Non-convergence en 80 itérations | Retourne le meilleur candidat, `converge = false` + avertissement. Cas courant avec des heures supplémentaires : leur taux horaire, arrondi au centime, fait varier le net par paliers de plusieurs centimes |

### Hypothèses du solver

- La variable résolue est toujours `salaire_base`. Primes, indemnités, heures supplémentaires et retenues fixes restent constants.
- Le net ciblé est le **net à payer** (`salaire_net` dans le moteur), pas le net comptable.
- La relation brut/net est monotone dans les cas courants. Des retenues post-fiscales fixes peuvent créer des zones plates à faible salaire ; le solver retourne alors le candidat à écart minimal.
- Toute évolution des formules de `calculer()` est automatiquement répercutée sur le solver.
- L'exercice fiscal est vérifié une fois avant la première itération, puis chaque itération reprend la même entrée : le même exercice s'applique à tous les candidats, et le résultat retenu expose cet exercice.

## Exercices fiscaux (#281)

Les paramètres qui changent d'une année à l'autre sont regroupés par exercice dans `config('payroll.exercices')`. Les barèmes et dates ne sont pas recopiés ici : la configuration reste la source.

- **Un seul exercice courant (#297).** `exercice_defaut` (2027) s'applique au formulaire, à l'API v1 et au moteur quand aucun exercice n'est fourni, avec `null` ou une chaîne blanche. Une valeur malformée reste refusée. Aucune bascule liée au calendrier.
- **Exercice retiré.** Une année antérieure au premier exercice déclaré est retirée. L'API, le formulaire et le moteur la refusent. Un lien déjà partagé qui la porte, ou qui ne porte aucun exercice, est décodé avec la même saisie sous l'exercice courant : `SimulationCodec::decode()` remplace l'exercice et `estRecalcule()` déclenche un avis, car les montants peuvent différer de ceux partagés. Les liens réémis portent 2027. La même règle vaut pour chaque scénario d'une comparaison et pour un net cible, résolu sous 2027.
- **Profils 2027 à 2031.** Statut `publie` : loi de finances n° 60-26 pour l'année budgétaire 2027, promulguée par le dahir n° 1.26.95 du 10 décembre 2026 et publiée au [Bulletin officiel n° 7568 bis du 11 décembre 2026](https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf), édition générale en langue arabe, p. 9530 (sha256 `4f6f50ac15c783bbe062c6ce9792c6ea0e9e8ca315c8981382781a208c070246`). Les statuts `adopte` et `projet` restent disponibles pour un futur texte. Le statut décrit la source ; la date d'effet de l'exercice (clé publique conservée `date_effet_projetee`) en est distincte. `validation_legale` reste `null` : le rapprochement n'est pas un avis professionnel.
- **Rapprochement avec le Bulletin officiel (22 décembre 2026, #297).** Aucun écart sur les valeurs modélisées. Pages imprimées du Bulletin officiel (page du PDF = page imprimée moins 9528) :

| Règle | Article | Page | Date d'effet |
|---|---|---|---|
| Barème 2027 | CGI 247-XXXXVII-1 | 9554 | 1er janvier 2027 |
| Barèmes 2028 à 2030 | CGI 247-XXXXVII-2 à 4 | 9555 | 1er janvier de chaque année |
| Barème 2031 | CGI 73-I | 9544 | art. 7-IV-13, p. 9567 : 1er janvier 2031 |
| Frais professionnels, 45 %, 35 000 MAD | CGI 59-I | 9544 | art. 7-IV-11, p. 9567 : 1er janvier 2027 |
| Charges de famille, 700 et 4 200 MAD | CGI 74-I | 9545 | art. 7-IV-14, p. 9567 : 1er janvier 2027 |
| Assurance retraite, en partie modélisée (#350) | CGI 28-III-A et 57-11° | 9542-9543 | art. 7-IV-4 et 7-IV-7, p. 9566 : 1er janvier 2027 |
| Indemnités, non appliquée | CGI 57-1° | 9543 | art. 7-IV-6, p. 9566 : 1er janvier 2030 |

- **Portée.** `complet` (2027 : bulletin calculable) ou `bareme_seul` (2028 à 2031 : trajectoire du barème). Les profils 2028 à 2031 n'ont ni frais professionnels ni charges de famille : la validation renvoie une erreur sur `exercice` et le moteur lève une exception avant tout calcul. Aucun paramètre d'un autre exercice ne complète un profil.
- **Barèmes.** Chaque barème est décrit par ses seuils et ses taux marginaux ; la déduction de chaque tranche est dérivée par continuité au seuil précédent, `déduction(i) = déduction(i-1) + max(i-1) x (taux(i) - taux(i-1))`.
- **Calculabilité.** Un exercice n'est calculable que si son profil déclare un barème IR, des frais professionnels complets et une réduction pour charges de famille.
- **Provenance.** Chaque résultat expose `exercice` (entier) et `reference_fiscale` (statut, source, référence IR, période, date d'effet, validation légale du profil appliqué), distincts de la version applicative.
- **Interface.** Le formulaire ne propose pas de liste d'années : il porte une seule année, fixe et visible (champ caché `exercice`), avec sa date d'effet. Un exercice renvoyé non calculable (2028), retiré ou inconnu affiche une erreur traduite et annonce l'exercice de la prochaine soumission. Les barèmes de 2028 à 2031 servent à la trajectoire publique et à la projection personnalisée de l’IR. Le résultat et chaque scénario d'une comparaison portent le même bloc de provenance (statut, texte source, numéro et date de publication, date d'effet, référence IR). L'ancienne page de comparaison entre deux exercices (#283) est retirée : ses liens redirigent vers le calculateur avec la même saisie.
- **Indexation.** Le calculateur neuf reste indexable. Le calculateur reçu avec `s`, `a` ou `b` dans l'URL (saisie ou scénario non chiffré, lisible ou non) et la comparaison A/B portent `noindex, nofollow`. Le bulletin et la comparaison rendus par `POST /calculateur/calculer` envoient l'en-tête `X-Robots-Tag: noindex, nofollow`. Le calculateur applique la politique `no-referrer`.
- **Paramètres propres au profil.** Le détail des frais professionnels et des charges de famille du bulletin, l'aide du formulaire et la page Règles de calcul lisent le profil de l'exercice concerné. Sur cette page, les règles d'IR, de frais professionnels et de charges de famille citent l'article et le Bulletin officiel lus dans ce profil. Les cotisations sociales, le SMIG, les indemnités exonérées et les règles hors IR ne sont **pas** versionnés par exercice : ils gardent les derniers paramètres publiés.
- **Comparaison.** L'exercice absent, `null` ou blanc vaut l'exercice courant pour la détection des écarts d'entrée.
- **Guides éditoriaux.** Leur exemple est calculé sous l'exercice courant et le bouton « reproduire » rouvre la même saisie, donc les mêmes montants.

## Charges de famille (#349)

CGI art. 74-I (Bulletin officiel n° 7568 bis, p. 9545) : 700 MAD par an et par personne, plafond de 4 200 MAD par an, pour les revenus acquis à compter du 1er janvier 2027. Les montants sont annuels et lus dans le profil de l'exercice (`ExercicesFiscaux::chargesFamille()`), jamais dans le code.

- **Formule.** `charges_famille = round(min(personnes x par_personne_annuel, plafond_annuel) / nb_mois, 2)` : la réduction est déterminée sur l'année puis mensualisée **une seule fois**. Elle n'est jamais obtenue en multipliant un montant individuel déjà arrondi : 3 personnes donnent 175,00 MAD/mois (pas 3 x 58,33 = 174,99), 5 personnes 291,67 (pas 291,65).
- **Imputation.** Sur l'IR mensuel brut, après le barème : `ir_net = round(max(0, ir_mensuel_brut - charges_famille), 2)`. L'IR final est borné à zéro ; ni l'assiette, ni les cotisations, ni le coût employeur ne changent.
- **Cas du ticket (20 000 MAD brut, commun).** 116,67 / 350,00 / 350,00 MAD pour 2 / 6 / 7 personnes.
- **Avertissement.** Au-delà de `floor(plafond / par_personne)` personnes (6), le moteur signale le plafond mensuel (350,00 MAD).
- **Admissibilité.** L'art. 74-II (conditions des personnes à charge, renvoi au seuil exonéré) n'est pas contrôlée : le simulateur compte les personnes déclarées. Aucun contrôle du revenu des enfants n'est inventé.
- **Tests.** `tests/Unit/ChargesFamilleTest.php` (0 à 8 personnes, pièges d'arrondi, IR borné à zéro, aller-retour net vers brut), `tests/Feature/Api/V1/ExercicesApiV1Test.php`.

## Trajectoire des barèmes 2028 à 2031 (#349)

Les barèmes votés pour 2028, 2029 et 2030 (CGI 247-XXXXVII) et le barème cible 2031 (CGI 73-I modifié) sont une **trajectoire du barème**, pas des bulletins complets. Le composant réutilisable `x-trajectoire-ir` les affiche depuis les profils (`ExercicesFiscaux::trajectoire()`, aucune table chiffrée en code) sur la page publique Règles de calcul (ancre `#trajectoire-ir`, sans saisie ni donnée de salaire dans l'URL) ; le formulaire et le résultat y renvoient par un lien. Il distingue :

- le **barème seul** (2028 à 2031) du bulletin complet (2027) ;
- le **seuil exonéré**, exprimé en revenu net imposable annuel (après cotisations et frais professionnels), pas en salaire brut ;
- la **réforme des indemnités** (CGI 57-1°), applicable au **1er janvier 2030** selon l'art. 7-IV-6 : le régime antérieur à la loi reste applicable aux revenus acquis jusqu'au 31/12/2029. Affichée pour information, **non appliquée** par le moteur (suivi #158) ;
- les autres paramètres (frais professionnels, charges de famille, cotisations) inconnus ou non modélisés pour ces années, et la possibilité qu'une loi de finances ultérieure modifie la trajectoire.

Tableau accessible : légende, en-têtes de colonnes et de lignes, zone défilante focalisable au clavier (`tabindex="0"`, `role="region"` nommée) pour les écrans étroits, nombres et dates isolés en LTR dans les pages RTL.

## Projection personnalisée de l’IR (#526)

Sur le résultat web simple, `PayrollCalculatorService::projectionIr()` prend pour
référence l’exercice réellement calculé. En net vers brut, la projection utilise
le résultat obtenu après convergence. Elle reste absente si la cible est manquée.
Elle ne relance jamais le calcul du brut et laisse inchangés le bulletin, la
comparaison, les liens partagés et les réponses de l’API.

Seul le barème varie. Pour chaque année suivante déclarée avec le statut
`publie` et un barème, le moteur applique ce barème au même `rni_annuel_net`,
après déduction éventuelle de la retraite complémentaire. Les sources sont les
articles 247-XXXXVII, 73-I et 74-I du CGI, déjà rapprochés du Bulletin officiel
dans la section [Exercices fiscaux](#exercices-fiscaux-281). Le registre
`config/regles.php` les couvre sous `impot` et `charges-famille`. Garder la base
et la réduction de référence est une hypothèse de comparaison.

- Pour le mois, le moteur arrondit l’IR brut annuel au centime, le divise par
  `nb_mois`, arrondit au centime puis retranche `charges_famille` du résultat.
- Pour l’année, il retranche directement de l’IR brut annuel la réduction
  `min(nb_personnes × par_personne_annuel, plafond_annuel)` de la référence.
  La mensualité arrondie ne sert jamais à reconstituer ce montant.
- Dans les deux cas, l’IR net a pour plancher zéro. Chaque économie est la
  différence entre l’IR net de référence et celui de l’année considérée, sur
  la même durée. Ainsi, pour le cas synthétique à 12 000 MAD de brut sans
  enfant, l’écart de 2028 atteint 185,57 MAD par mois et 2 226,80 MAD par an.
  Multiplier l’écart mensuel par douze donnerait 2 226,84 MAD.

Le net indicatif ajoute l’économie mensuelle à `salaire_net` à brut constant.
Un net garanti peut rester inchangé. Ces estimations ne prédisent aucun bulletin
futur ni aucune régularisation. Elles excluent la réforme des indemnités de 2030
et peuvent évoluer avec les lois de finances ultérieures.

Les tests [unitaires](../tests/Unit/ProjectionBaremeTest.php) couvrent les seuils,
le plafond familial et les arrondis. Le [contrat web](../tests/Feature/ProjectionIrTest.php)
vérifie le tableau dans les deux sens du calcul et l’absence de projection en cas
de non-convergence.

## Indemnités et avantages (#158)

Chaque ligne a deux plafonds, un pour l'IR et un pour la CNSS et l'AMO. Le moteur en tire deux parts soumises, `excedent` et `excedent_social`, qui n'entrent pas dans la même base :

- `sbi` = base, primes, heures supplémentaires, parts soumises à l'IR et `avantages_cnss` ;
- `assiette_sociale` = base, primes, heures supplémentaires et parts soumises au social.

| Type | Plafond IR | Plafond social |
|---|---|---|
| `transport` | 500 MAD par mois | 500 MAD par mois |
| `transport_hors_urbain` | 750 MAD par mois | 750 MAD par mois |
| `panier` | 2 x SMIG horaire par jour travaillé | identique |
| `titres_restaurant`, en nature | 40 MAD par jour travaillé, et 20 % du SBI au plus | 2 x SMIG horaire par jour travaillé |
| `representation` | 10 % du salaire de base | 10 % du salaire de base |
| `outillage` | 100 MAD par mois | 7 x SMIG horaire pour 26 jours |
| `salissure` et `vestimentaire`, une seule enveloppe | 210 MAD par mois | 14 x SMIG horaire pour 26 jours |
| `logement`, `logement_nature`, `voiture_fonction` | aucune exonération | aucune exonération |
| `aide_sociale` | 2 500 MAD par an | 5 000 MAD par an |

Les sources sont dans `config/payroll.php` et [PAIE.md](PAIE.md#indemnités-et-avantages).

- **Avantage en nature.** Sa valeur entre dans les bases et dans le coût employeur, puis elle est retirée du net, car elle n'est pas versée. À bases égales, seul un versement augmente les espèces.
- **Titres-restaurant.** La limite de 20 % utilise le SBI avant l'excédent des titres, ce qui évite un calcul circulaire. Exemple : 20 titres de 40 MAD pour 8 000 MAD de brut ajoutent 0 à la base IR et 83,20 MAD à la base sociale.
- **Plafonds pour 26 jours.** En dessous de 26 jours travaillés, le simulateur applique un prorata. C'est une convention. Au-delà, le plafond ne monte pas.
- **Montants de la note DGI.** Les 100 et 210 MAD sont indexés selon la note du 13 mars 2017. Aucune valeur plus récente n'a été trouvée.
- **Non-cumuls.** `transport` avec `transport_hors_urbain`, et `panier` avec `titres_restaurant`, sont refusés à la validation.
- **CIMR.** Elle reste calculée sur le SBI. L'assiette réelle dépend du produit souscrit.

### Aides sociales ponctuelles (#54)

Les aides de l'Aïd, de la rentrée ou d'autres occasions partagent un plafond annuel par régime. L'aide se saisit le mois du versement, avec le cumul déjà versé dans l'année (`aides_sociales_deja_versees`). Le plafond du mois est la part annuelle restante. Pour trois aides de 2 000 MAD :

| Cumul déjà versé | Ajout à la base IR | Ajout à la base sociale |
|---:|---:|---:|
| 0 | 0 | 0 |
| 2 000 | 1 500 | 0 |
| 4 000 | 2 000 | 1 000 |

Le moteur annualise le mois simulé, comme pour une prime de bilan. L'IR sur la part imposable d'une aide ponctuelle peut donc être surestimé ; un avertissement le dit.

## Santé, prévoyance et assurances (#210)

Le payeur et le risque couvert déterminent l'effet. Exemple pour 30 MAD par mois :

| Qui paie ? | Net versé | Base IR | Coût employeur |
|---|---:|---:|---:|
| Salarié, assurance de groupe maladie, maternité, invalidité ou décès | -30, plus l'IR économisé | -30 | 0 |
| Salarié, autre contrat ou incapacité seule | -30 | 0 | 0 |
| Employeur | 0 | 0 | +30 |

- **Fondement.** Le [CGI, art. 59-IV](https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=99) déduit la part salariale des assurances de groupe citées. L'[art. 57-12°](https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=90) exonère la part patronale correspondante. Le mot « incapacité » n'y figure pas : l'utilisateur choisit le cas de son contrat avec `prevoyance_deductible`.
- **Unités.** La mutuelle, la prévoyance, l'assurance accident du travail et la RC professionnelle se saisissent en pourcentage ou en MAD par mois. Une valeur en pourcentage est arrondie au centime après multiplication.
- **Assiette d'un pourcentage.** Assiette sociale non plafonnée pour les parts salariales, SBI pour les assurances employeur. C'est une convention du simulateur, car le contrat peut en fixer une autre.
- **Anciennes saisies.** Sans unité, la mutuelle et la RC professionnelle restent en MAD, l'assurance accident du travail en pourcentage. Les montants ne changent pas.

## Contrats d'assurance retraite en 2027 (#350)

Articles relus au Bulletin officiel n° 7568 bis le 25 décembre 2026.

| Règle | Page | Simulateur |
|---|---|---|
| CGI 28-III-A : les contrats individuels et collectifs partagent un plafond de 50 % du salaire net imposable régulier | 9542 | Appliqué en mode `paie`, si l'utilisateur saisit la somme de ses contrats |
| CGI 28-III-A : option de 18 % du revenu global imposable | 9542 | Non calculée : le bulletin ne connaît pas ce revenu |
| CGI 57-11° : part employeur d'un contrat collectif exonérée jusqu'à 18 % du salaire net imposable régulier | 9543 | Avertissement au-delà, sans nouveau calcul |

Ces règles visent les cotisations versées à compter du 1er janvier 2027 (art. 7-IV-4 et 7-IV-7, p. 9566). Les deux limites de 18 % n'ont pas la même base.

- **Limite employeur.** `round(max(0, rni) x 18 %, 2)`, avec le `rni` du mois avant la déduction de l'assurance retraite. Exemple : un net imposable annuel de 240 000 MAD donne une limite de 43 200 MAD. Une part de 45 000 MAD la dépasse de 1 800 MAD.
- **Excédent.** Il n'est pas ajouté à la base de l'IR. Le message prévient que l'impôt affiché peut être trop bas.
- **CIMR.** La CIMR employeur n'entre pas dans la comparaison, car son libellé ne dit pas si le contrat relève de l'art. 28-III. Si elle s'ajoute à une part employeur trop élevée, le message demande de cumuler les contrats collectifs CIMR concernés.
- **Anciennes saisies.** Sans mode de paiement, elles gardent leur plafond historique sur le SBI avec un avertissement. Cette compatibilité ne décrit pas la règle 2027.

## Frais professionnels (#282)

**Source.** Loi de finances n° 60-26, art. 7-I modifiant l'art. 59-I du CGI (Bulletin officiel n° 7568 bis, p. 9544) ; revenus acquis à compter du 1er janvier 2027 (art. 7-IV-11, p. 9567). Le A fixe 45 % dans la limite de 35 000 MAD par an pour les personnes hors catégorie C. Le B est abrogé.

- **Taux et plafond.** 45 %, sans seuil de salaire. `plafond_annuel` (35 000 MAD) est la seule valeur configurée. `regime_fp` vaut `commun_unique`.
- **Plafond mensuel.** Le moteur le dérive du plafond annuel : `round(plafond_annuel / nb_mois, 2)`, soit 2 916,67 MAD. Sur douze mois, l'arrondi au centime donne 35 000,04 MAD ; l'écart de 0,04 MAD est une conséquence connue de la mensualisation.
- **Assiette.** Le taux s'applique à `assiette_frais_pro`, le SBI sans la part imposable des avantages en nature (art. 59-I). Les avantages en argent ne sont pas isolés : leur qualification dépend du contrat.
- **Catégories.** Le profil déclare explicitement `categories` : `commun`, `journaliste`, `artiste`. Les journalistes et les artistes relevaient du B abrogé : ils relèvent désormais du A. Une catégorie que le profil ne rattache pas est refusée (erreur sur `type_frais_pro` à la validation, exception du moteur), jamais calculée par repli. Le C (personnel navigant de la marine marchande et de la pêche maritime) n'est pas modélisé.
- **Indemnités.** La modification de l'art. 57-1° s'applique aux revenus acquis à compter du **1er janvier 2030**. Non appliquée par le moteur ; affichée dans la trajectoire. Suivi dans #158.
- **Nature.** Les frais professionnels réduisent l'assiette IR ; ils ne sont pas versés au salarié et n'apparaissent pas dans le net.
- **Net vers brut et API.** Le solveur et l'API appliquent la même règle de catégorie que la validation.

## Confidentialité des liens

Les routes `calculator.*` portent des montants de salaire, dans la page ou dans l'URL. Le site ne charge aucune publicité (AdSense retiré, #300). Ces routes répondent avec `Referrer-Policy: no-referrer` : la page ouverte ensuite ne reçoit pas l'URL et son payload dans `document.referrer`. Le formulaire et les liens de langue transmettent la cible de leur onglet dans `retour`. Le serveur la vérifie et la reconstruit selon les [règles de navigation](UX.md#retours-de-navigation-sans-référent-295).

## Contrôles de cohérence

- Les vues et les tests qui vérifient l’application des paramètres lisent les taux dans `config/payroll.php`. Un test indépendant peut fixer des barèmes ou des résultats de référence en citant sa source, comme le [test des tranches d’IR](../tests/Unit/BaremeIrOracleTest.php).
- Toute nouvelle règle doit préciser sa source légale ou son statut d'hypothèse dans `config/payroll.php`.
- Toute modification de formule doit inclure un test de limite et mettre à jour ce document.
- Les références légales affichées sont informatives et doivent être revérifiées à chaque changement d'exercice.

## Points à valider par un spécialiste

Avant un usage opérationnel, faire confirmer :

- Les conditions d'admissibilité des personnes à charge (art. 74-II).
- La qualification des contrats de retraite et le traitement de l'excédent employeur (CGI 57-11°).
- L'éligibilité CNSS et IR de chaque type d'indemnité et avantage.
- Les règles d'assiette et de déductibilité CIMR et bancassurance.
- Les assiettes exactes des contributions patronales.
