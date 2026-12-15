# Règles de calcul

Ce document décrit le comportement réellement implémenté. `config/payroll.php` reste la source des paramètres chiffrés ; toute évolution réglementaire doit être validée avant modification.

La [revue des hypothèses de paie 2026](PAIE_2026.md) relie chaque règle suivie aux sources, aux tests et à ce qui reste à faire confirmer.

## Séquence brut → net

1. Le **SBI** (salaire brut imposable) additionne salaire de base, primes imposables, ancienneté, heures supplémentaires, excédents d'indemnités dépassant leur plafond exonéré et avantages CNSS exonérés (imposables IR mais exclus de l'assiette CNSS/AMO).
2. **CNSS et AMO** sont calculées sur l'**assiette sociale** (SBI hors avantages CNSS exonérés). La **CIMR** comporte une part salarié et une part employeur, chacune selon son propre taux ; seule la part salarié est déduite du SNC.
3. Le **RNI** (revenu net imposable) déduit les cotisations sociales, la mutuelle salariale, les frais professionnels et les retenues exonérées d'IR (`retenues_exonerees_ir`) du SBI.
4. L'**IR** est calculé sur le RNI annualisé avec le barème de l'exercice, puis diminué de la réduction pour charges de famille de l'exercice (montant annuel mensualisé une seule fois, IR borné à zéro).
5. Le **net à payer** ajoute les parts d'indemnités traitées comme exonérées et retire toutes les retenues salariales (`total_retenues`) : retenues exonérées d'IR, retenues imposées à l’IR, mutuelle salariale et retraite prélevée sur paie. La mutuelle salariale et les retenues exonérées d'IR réduisent aussi l'assiette IR, sans être agrégées aux cotisations sociales CNSS/AMO/CIMR.
6. Le **coût total employeur** additionne le salaire brut total versé (indemnités comprises) et les charges patronales (CNSS, AMO, AF, TFP, mutuelle patronale, CIMR part employeur, retraite complémentaire part employeur, assurance accident du travail `SBI × assurance_at_taux`, assurance RC professionnelle `assurance_rc_pro`). Le formulaire accepte les taux d’assurance accident du travail à trois décimales de point de pourcentage (par exemple `0,347 %`). Le taux est transmis sans arrondi préalable ; seul le montant de la cotisation est arrondi au centime.

## Hypothèses explicites

- Les montants sont mensualisés sur 12 mois.
- Une nouvelle simulation web est calculée sous l'exercice 2027 (PLF n° 60-26, texte adopté ; publication au Bulletin officiel non vérifiée) ; un lien sans exercice reste une archive 2026. Seules les règles d'IR changent en 2027 ; cotisations sociales, SMIG, indemnités et règles hors IR restent les paramètres 2026, par hypothèse (voir « Exercices fiscaux »).
- La retraite hors CIMR distingue le prélèvement effectif et la déduction fiscale selon le mode de paiement.
- Les indemnités configurées sont traitées comme exonérées dans leurs plafonds. Leur éligibilité CNSS et IR réelle dépend de la nature, des justificatifs et de la situation contractuelle.
- Les déclarations d'une même indemnité sont agrégées avant application d'un plafond unique.
- Les frais professionnels utilisent le SBI et le plafond mensuel configuré.
- La mutuelle salariale est traitée comme une cotisation salariale pré-fiscale pour le calcul de l'IR, puis retirée du net à payer.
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
- **Exclus** de l'assiette sociale : CNSS et AMO sont calculées sur `assiette_sociale = SBI − total_avantages_cnss_exoneres`.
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

La [note DGI 737, p. 12 et 13](https://tax.gov.ma/wps/wcm/connect/e48c5c9d-ae80-4b30-a1b3-80af7ec09be1/NC%2B737%2BLF%2B2026.pdf?MOD=AJPERES#page=12) décrit certains contrats collectifs CIMR. Le simulateur ne sait pas qualifier le contrat ni agréger plusieurs contrats admissibles au plafond. Il signale les combinaisons avec la CIMR salariale ou des éléments potentiellement irréguliers. Vérifier le cumul et la base régulière dans #15. Les nouveautés 2027 restent hors périmètre (#350).

### Part employeur

Le champ `rc_part_employeur` permet de distinguer la part employeur de la cotisation bancassurance. Ce montant est ajouté au `total_patronal` sans affecter le net salarié ni l'assiette IR.

## AMO sur le bulletin

Le [barème du secteur privé publié par l’ACAPS](https://www.acaps.ma/fr/grand-public/sante/couverture-medicale-de-base-amo) a été vérifié le 13 décembre 2026. Les 4,52 % se partagent à parts égales. La majoration de 1,85 % entre déjà dans les 4,11 % de l’employeur. Voir aussi la [loi 65-00, art. 106 et 114](https://www.acaps.ma/sites/default/files/loi-65-00.pdf#page=41) et la [discussion de la #159](https://github.com/Zakmaf/3omar/issues/159#issuecomment-7660882469).

Les deux sens du calcul utilisent la même assiette sociale sans plafond CNSS. Exemple fictif sur une assiette mensuelle de 10 000 MAD.

| Choix du salarié | Retenue AMO | Part employeur estimée |
|---|---:|---:|
| Standard, par défaut | 226 MAD | 411 MAD |
| Aucun prélèvement observé | 0 MAD | 411 MAD par hypothèse |
| Taux saisi de 1,5 % | 150 MAD | 411 MAD par hypothèse |

Une mutuelle ne change aucun des deux taux. Le simulateur traite la prime privée séparément. Si la retenue salariale diffère du barème, il faut vérifier le régime réel auprès de l’employeur. Le modèle conserve le taux patronal standard, y compris pour une ancienne simulation à zéro. Il ne déduit aucune exonération patronale de l’absence de retenue.

Le régime partiel documenté et les transitions de 2027 restent à traiter dans #128. Aucun changement automatique selon le mois ne s’applique. Les lignes patronales AMO, allocations familiales et taxe de formation indiquent l’assiette sociale utilisée par le moteur. La qualification des exclusions reste à vérifier dans #158.

## Solver net → brut (V1.1)

### Principe

La méthode `PayrollCalculatorService::resoudreDepuisNet()` réutilise `calculer()` sans dupliquer les formules. Elle résout par **recherche dichotomique** la valeur de `salaire_base` qui produit le `net_cible` demandé, toutes autres entrées fixes.

### Algorithme

1. **Borne basse** : `salaire_base = 0`.
2. **Borne haute** : `min(max(net_cible × 2, SMIG mensuel, 1 000), plafond technique)`. Si le net calculé est encore inférieur au cible, on double la borne haute, chaque doublement étant ramené au plafond technique, jusqu'à l'encadrer ou atteindre ce plafond. Le plafond technique est la borne de saisie de `salaire_base` (`PayrollValidation::MONTANT_MAX`, #167) : aucune borne explorée ni base rendue ne la dépasse, de sorte que la base retournée reste acceptée par une simulation brut vers net (#315). Si le net au plafond reste inférieur au cible, la résolution s'arrête sans convergence (`converge = false`), avec l'avertissement de cible inatteignable et le meilleur candidat exploré dans la plage.
3. **Bisection** : à chaque itération, candidat = `(borneBasse + borneHaute) / 2`. On rétrécit l'intervalle selon le signe de l'écart.
4. **Arrêt** : `écart ≤ 0,01 MAD` ou 80 itérations maximum.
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
| Non-convergence en 80 itérations | Retourne le meilleur candidat, `converge = false` + avertissement |

### Hypothèses du solver

- La variable résolue est toujours `salaire_base`. Primes, indemnités, heures supplémentaires et retenues fixes restent constants.
- Le net ciblé est le **net à payer** (`salaire_net` dans le moteur), pas le net comptable.
- La relation brut/net est monotone dans les cas courants. Des retenues post-fiscales fixes peuvent créer des zones plates à faible salaire ; le solver retourne alors le candidat à écart minimal.
- Toute évolution des formules de `calculer()` est automatiquement répercutée sur le solver.
- L'exercice fiscal est vérifié une fois avant la première itération, puis chaque itération reprend la même entrée : le même exercice (ou le même repli 2026) s'applique à tous les candidats, et le résultat retenu expose cet exercice.

## Exercices fiscaux (#281)

Les paramètres qui changent d'une année à l'autre sont regroupés par exercice dans `config('payroll.exercices')`. Les barèmes et dates ne sont pas recopiés ici : la configuration reste la source.

- **Deux replis distincts (#349).** `exercice_defaut` (2026) s'applique à l'API v1, au moteur, aux liens et aux scénarios historiques sans exercice, avec `null` ou une chaîne blanche. `exercice_nouvelles_simulations` (2027) s'applique au formulaire web neuf, qui transmet 2027 explicitement ; un POST web sans exercice reçoit ce même profil avant la validation. Les valeurs explicites gardent leur sens et une valeur malformée reste refusée. `SimulationCodec::encode()` reste neutre ; les contrôleurs épinglent l'exercice des liens réémis, y compris pour chaque scénario d'une comparaison. Aucune bascule liée au calendrier.
- **Profil 2026.** Statut `en_vigueur` (référence historique du simulateur, pas une nouvelle validation juridique). `ir_baremes`, `frais_pro` et `charges_famille` sont des chaînes qui renvoient aux clés historiques `ir.baremes`, `frais_pro` et `charges_famille`. Les clés `year` et `regulation` restent les archives 2026.
- **Profils 2027 à 2031.** Statut `adopte` : texte de travail décidé par le propriétaire le 7 décembre 2026, PLF n° 60-26 (texte adopté). Deux faits distincts, chacun avec sa source :
  - **Texte transmis (PDF haché).** Le [PDF](https://www.chambredesrepresentants.ma/sites/default/files/loi/Projet_loi_Lec_2_60.26_2.pdf) (sha256 `94a03c84e617210ce7950e253c897c2de8001a855ebe6a8ddfe76ac03b4bd88f`, version arabe) est la copie conforme du texte approuvé par la Chambre des conseillers le 3 décembre 2026 puis transmis à la Chambre des représentants (couverture et cachet de chaque folio) : `date_texte_transmis` 2026-12-03.
  - **Vote final.** La Chambre des représentants a adopté ce texte transmis en deuxième lecture le 7 décembre 2026 (191 pour, 128 contre, 8 abstentions) : `date_adoption` 2026-12-07. Sources distinctes du PDF, vérifiées par le coordinateur de la revue de la PR 352 : [communiqué officiel du ministère](https://www.finances.gov.ma/fr/pages/detail-actualite.aspx?fiche=7909) (`url_adoption`) et [rapport de commission](https://www.chambredesrepresentants.ma/sites/default/files/RapportL2-PLF2027.pdf) (`url_rapport_adoption`, folios 7 et 9-11), qui établit l'adoption en deuxième lecture du texte transmis. Leur absence du paquet de revue initial ne contredit pas l'adoption.
  - **Bulletin officiel.** Publication **non vérifiée** : aucun numéro ni date de BO n'est retenu ni affiché (`bulletin_officiel` `null`, ce qui n'est pas une absence constatée), `validation_legale` reste `null`, le profil n'est présenté ni comme loi promulguée ni comme loi en vigueur, et le contrôle après publication (#297) est non bloquant. Les références des profils citent le « PLF n° 60-26 (texte adopté) », jamais une LF promulguée. Le statut décrit la source ; la date d'effet de l'exercice (clé publique conservée `date_effet_projetee`, affichée « date d'effet ») en est distincte.
- **Folios cités** (numérotation imprimée ; page du PDF = folio + 1, page de couverture) : début de l'art. 7, folio 11 ; CGI 57-1° (indemnités), folio 13 ; CGI 28-III-A et 57-11° (retraite), folios 12-13 ; CGI 59-I (frais professionnels) et 73-I (barème 2031), folio 14 ; CGI 74-I (charges de famille), folio 15 ; CGI 247-XXXXVII (barèmes transitoires 2027 à 2030), folios 24-25 ; dates d'effet art. 7-IV-4, 7-IV-6 et 7-IV-7, folio 36 ; art. 7-IV-11, 7-IV-13 et 7-IV-14, folio 37. Le rapprochement des valeurs chiffrées avec ces folios est celui consigné dans #297 (7 décembre 2026) ; il est borné aux articles cités.
- **Portée.** `complet` (2026, 2027 : bulletin calculable) ou `bareme_seul` (2028 à 2031 : trajectoire du barème). Les profils 2028 à 2031 n'ont ni frais professionnels ni charges de famille : la validation renvoie une erreur sur `exercice` et le moteur lève une exception avant tout calcul. Aucun paramètre d'un autre exercice ne complète un profil.
- **Barèmes.** Chaque barème est décrit par ses seuils et ses taux marginaux ; la déduction de chaque tranche est dérivée par continuité au seuil précédent, `déduction(i) = déduction(i-1) + max(i-1) x (taux(i) - taux(i-1))`.
- **Calculabilité.** Un exercice n'est calculable que si son profil déclare un barème IR, des frais professionnels complets et une réduction pour charges de famille.
- **Provenance.** Chaque résultat expose `exercice` (entier) et `reference_fiscale` (statut, source, référence IR, période, date d'effet, validation légale du profil appliqué), distincts de la version applicative.
- **Interface.** Le formulaire ne propose plus de liste d'années : il porte une seule année, fixe et visible (champ caché `exercice`). Formulaire neuf ou profil prêt à l'emploi : 2027. Lien ou saisie renvoyée d'un exercice calculable antérieur (2026) : archive reproduite telle quelle, avec un bandeau et un lien « Simuler la même saisie en 2027 » (même saisie réémise avec l'exercice 2027 si elle y reste valide). Quand la saisie ne peut pas être reprise (retour d'une erreur de validation, ou saisie invalide en 2027), le lien devient « Nouvelle simulation en 2027 » vers le formulaire vide et le bandeau précise que la saisie n'est pas reprise : aucun lien n'est reconstruit à partir de l'ancien input brut. Exercice renvoyé non calculable (2028) ou inconnu : message d'erreur traduit, et l'exercice de la prochaine soumission est annoncé explicitement (2027), jamais 2026 en silence. Les années 2028 à 2031 n'apparaissent que dans la trajectoire. Le résultat, chaque scénario d'une comparaison, la page de gain et la page Fiabilité portent le même bloc de provenance (statut, texte source, version, date du texte transmis, date du vote final avec ses liens officiels, date d'effet, référence IR, réserve).
- **Indexation.** Le calculateur reçu avec `s`, `a` ou `b` dans l'URL (saisie ou scénario non chiffré, lisible ou non) et la comparaison A/B portent `noindex, nofollow` ; le calculateur neuf reste indexable. La politique `no-referrer` du calculateur est inchangée.
- **Paramètres propres au profil.** Le détail des frais professionnels et des charges de famille du bulletin, l'aide du formulaire et la matrice de la page Fiabilité lisent le profil de l'exercice concerné. Dans la matrice, les lignes IR, frais professionnels et charges de famille affichent chacune l'exercice (2027) et son statut (« texte adopté, non rapproché du Bulletin officiel ») ; les lignes de prélèvements sociaux sont inchangées. Les cotisations sociales, le SMIG, les indemnités exonérées et les règles hors IR ne sont **pas** versionnés par exercice : ils restent les paramètres 2026 en 2027, **par hypothèse** délibérée.
- **Comparaison.** L'exercice absent, `null` ou blanc vaut le repli 2026 pour la détection des écarts d'entrée. Les liens de comparaison réémis portent l'exercice explicite de chaque scénario.
- **Guides éditoriaux.** Les quatre guides restent des pages 2026 : leur exemple est calculé en 2026 explicite et le bouton « reproduire » rouvre cette archive (bandeau et retour vers 2027). Leur migration éditoriale vers 2027 est hors de ce lot.

## Charges de famille par exercice (#349)

CGI art. 74-I. Les montants sont annuels et lus dans le profil de l'exercice (`ExercicesFiscaux::chargesFamille()`), jamais dans le code :

| Exercice | Par personne | Plafond | Source |
|---|---|---|---|
| 2026 (archive) | 600 MAD/an (clé historique : 50 MAD/mois) | 3 600 MAD/an (300 MAD/mois) | CGI 2026, art. 74-I |
| 2027 | 700 MAD/an | 4 200 MAD/an | PLF n° 60-26 (texte adopté), art. 7-I, folio 15 ; revenus acquis à compter du 1er janvier 2027, art. 7-IV-14, folio 37 |

- **Formule.** `charges_famille = round(min(personnes x par_personne_annuel, plafond_annuel) / nb_mois, 2)` : la réduction est déterminée sur l'année puis mensualisée **une seule fois**. Elle n'est jamais obtenue en multipliant un montant individuel déjà arrondi : 3 personnes donnent 175,00 MAD/mois en 2027 (pas 3 x 58,33 = 174,99), 5 personnes 291,67 (pas 291,65).
- **Imputation.** Sur l'IR mensuel brut, après le barème : `ir_net = round(max(0, ir_mensuel_brut - charges_famille), 2)`. L'IR final est borné à zéro ; ni l'assiette, ni les cotisations, ni le coût employeur ne changent.
- **Cas du ticket (20 000 MAD brut, commun).** 2027 : 116,67 / 350,00 / 350,00 MAD pour 2 / 6 / 7 personnes ; 2026 : 100,00 / 300,00 / 300,00.
- **Avertissement.** Au-delà de `floor(plafond / par_personne)` personnes (6 dans les deux exercices), le moteur signale le plafond mensuel de l'exercice (350,00 MAD en 2027, 300,00 en 2026).
- **Admissibilité.** L'art. 74-II (conditions des personnes à charge, renvoi au seuil exonéré) n'est pas contrôlée : le simulateur compte les personnes déclarées. Aucun contrôle du revenu des enfants n'est inventé.
- **Tests.** `tests/Unit/ChargesFamille2027Test.php` (0 à 8 personnes, pièges d'arrondi, IR borné à zéro, aller-retour net vers brut), `tests/Unit/ChargesFamilleTest.php` (archive 2026), `tests/Feature/Api/V1/ExercicesApiV1Test.php`.

## Trajectoire des barèmes 2028 à 2031 (#349)

Les barèmes votés pour 2028, 2029 et 2030 (CGI 247-XXXXVII, folios 24-25) et le barème cible 2031 (CGI 73-I modifié, folio 14 ; date d'effet art. 7-IV-13, folio 37) sont une **trajectoire du barème**, pas des bulletins complets. Le composant réutilisable `x-trajectoire-ir` les affiche depuis les profils (`ExercicesFiscaux::trajectoire()`, aucune table chiffrée en code) sur la page publique Fiabilité (ancre `#trajectoire-ir`, sans saisie ni donnée de salaire dans l'URL) et sur la page de gain ; le formulaire et le résultat y renvoient par un lien. Il distingue :

- le **barème seul** (2028 à 2031) du bulletin complet (2026, 2027) ;
- le **seuil exonéré**, exprimé en revenu net imposable annuel (après cotisations et frais professionnels), pas en salaire brut ;
- la **réforme des indemnités** (CGI 57-1°, folio 13), avancée au **1er janvier 2030** par l'art. 7-IV-6 (folio 36) : le régime au 31/12/2026 reste applicable aux revenus acquis jusqu'au 31/12/2029. Affichée pour information, **non appliquée** par le moteur (suivi #158) ;
- les autres paramètres (frais professionnels, charges de famille, cotisations) inconnus ou non modélisés pour ces années, et la possibilité qu'une loi de finances ultérieure modifie la trajectoire.

Tableau accessible : légende, en-têtes de colonnes et de lignes, zone défilante focalisable au clavier (`tabindex="0"`, `role="region"` nommée) pour les écrans étroits, nombres et dates isolés en LTR dans les pages RTL.

## Frontière avec #350 : contrats d'assurance retraite 2027

Le PLF n° 60-26 (texte adopté) modifie les art. 28-III-A (déduction des cotisations aux contrats d'assurance retraite : parts individuelle et collective, limites et cumul) et 57-11° (exonération conditionnelle de la part employeur des contrats collectifs), folios 12-13, effets art. 7-IV-4 et 7-IV-7 (folio 36). **Ces règles ne sont pas modélisées dans ce lot ; #350 reste ouvert.**

- Les modes de paiement et la base retenue pour la simulation décrits en #209 sont communs aux deux exercices. Les changements propres aux contrats individuels ou collectifs de 2027 restent hors périmètre.
- En 2027, dès qu'une saisie de retraite est présente (CIMR salarié ou employeur, retraite complémentaire salarié ou employeur), le résultat porte l'avertissement `ui.result.warning_retirement_rules_not_modelled` avec la référence lue dans le profil (`limites_non_modelisees.retraite`). Le formulaire 2027, la page de gain et la page Fiabilité affichent la même limite.
- Les anciennes saisies sans mode de paiement gardent leur plafond historique sur le SBI avec un avertissement. Cette compatibilité ne décrit pas la règle 2027. Le simulateur ne qualifie pas les versements patronaux et ne calcule pas la déduction sur le revenu global.
- Interfaces à adapter par #350 : saisie distinguant assurance retraite et CIMR, parts individuelle et collective (`PayrollValidation`, formulaire, API, OpenAPI) ; paramètres de limites dans le profil 2027 ; étape supplémentaire dans `PayrollCalculatorService::ETAPES_DECOMPOSITION` et `GainFiscal2027::ORDRE` si la règle change entre exercices ; retrait de l'avertissement une fois la règle modélisée.

## Frais professionnels 2027 (#282)

**Source.** PLF n° 60-26 (texte adopté) : texte approuvé par la Chambre des conseillers le 3 décembre 2026 et transmis, adopté en deuxième lecture le 7 décembre 2026 (voir la section Exercices fiscaux), art. 7-I modifiant l'art. 59-I du CGI (folio 14) ; application aux revenus acquis à compter du 1er janvier 2027 (art. 7-IV-11, folio 37). Taux et plafond inchangés par rapport au texte déposé le 23/10/2026 (rapprochement consigné dans #297). Publication au Bulletin officiel non vérifiée : `validation_legale` reste `null`.

Texte déposé, cité (traduction française du texte initial ; la version de travail adoptée est la version arabe) : « A. – 45% pour les personnes ne relevant pas de la catégorie professionnelle visée au C ci-après, sans que cette déduction puisse excéder trente-cinq mille (35 000) dirhams ; B. – (abrogé) ; C. – ... maritime. »

| Élément | 2026 (archive) | 2027 (texte adopté) |
|---|---|---|
| Régime commun | 35 % jusqu'au seuil mensuel, 25 % au-delà | 45 %, sans seuil de salaire |
| Plafond | 35 000 MAD/an, configuré mensualisé | `plafond_annuel` 35 000 MAD, seule valeur configurée |
| Journaliste, artiste | Taux propres de `config('payroll.frais_pro')` | Régime A du projet (B abrogé), rattachement explicite |
| `regime_fp` | `commun_bas`, `commun_haut`, `journaliste`, `artiste` | `commun_unique` |

- **Plafond mensuel.** Le moteur dérive le plafond mensuel du plafond annuel canonique : `round(plafond_annuel / nb_mois, 2)`, soit 2 916,67 MAD, même méthode et même montant qu'en 2026. Sur douze mois, l'arrondi au centime donne 35 000,04 MAD, comme en 2026 ; l'écart de 0,04 MAD est une conséquence connue de la mensualisation.
- **Assiette.** Inchangée : le taux s'applique au SBI, comme en 2026. Le projet conserve pour le A la règle d'assiette hors avantages en argent ou en nature ; le simulateur n'isole pas ces avantages dans l'assiette des frais professionnels, ni en 2026 ni en 2027.
- **Catégories.** Le profil 2027 déclare explicitement `categories` : `commun`, `journaliste`, `artiste`. Le B (où figuraient en 2026 les journalistes, à 45 %, et les artistes, à 35 % selon le CGI) est abrogé par le projet : ces personnes relèvent du A. Une catégorie que le profil ne rattache pas est refusée (erreur sur `type_frais_pro` à la validation, exception du moteur), jamais calculée par repli. Le C (personnel navigant de la marine marchande et de la pêche maritime, 40 % en 2026) n'est pas modélisé : aucune catégorie de saisie n'y correspond, ni en 2026 ni en 2027.
- **Indemnités.** Inchangées en 2027 : la modification de l'art. 57-1° (indemnités de frais, folio 13) s'applique aux revenus acquis à compter du **1er janvier 2030** selon l'art. 7-IV-6 du texte adopté (folio 36 ; le texte déposé prévoyait 2031), le régime au 31/12/2026 restant applicable jusqu'au 31/12/2029. Non appliquée par le moteur ; affichée dans la trajectoire. Suivi dans #158 et #15.
- **Nature.** Les frais professionnels réduisent l'assiette IR ; ils ne sont pas versés au salarié et n'apparaissent pas dans le net.
- **Net vers brut et API.** Le solveur et l'API appliquent les frais professionnels de l'exercice demandé, avec la même règle de catégorie que la validation.
- **Artistes en 2026 (#15, #238).** Le [CGI 2026, article 59-I-B, p. 97](https://www.finances.gov.ma/Publication/dgi/2025/CGI-2026-FR.pdf#page=97), relu le 13 décembre 2026, prévoit 35 % pour les artistes dramatiques, lyriques, cinématographiques, chorégraphiques, musiciens et chefs d’orchestre. Le profil `artiste` suppose cette éligibilité. Pour 6 000 MAD de salaire mensuel sans autre élément, le forfait vaut 2 100 MAD en 2026 et 2 700 MAD dans le scénario 2027. Un ancien lien 2026 conserve son exercice et sa catégorie, mais un nouveau calcul corrige l’ancien taux de 40 %. Le comparateur recalcule aussi cette référence.

## Gain de salaire net en janvier 2027 face à 2026 (#283)

Page `GET /calculateur/gain-2027?s=<payload>` (route `calculator.gain2027`, limitée comme le calcul), ouverte depuis le lien « Mon gain fiscal en janvier 2027 » de la page résultat. Le payload est celui du lien de partage, décodé et revalidé par `SimulationCodec` ; le lien de la page rejoue la même comparaison, sans base de données. Comme tout lien de partage, l'URL expose les montants de la saisie : la page le rappelle.

- **Comparaison à brut constant.** Une seule saisie est calculée par le moteur sous l'exercice 2026 (archive de référence) et sous l'exercice 2027 (texte adopté). Toutes les autres entrées (famille, CIMR, AMO, mutuelle, retenues, parts patronales inconnues, indemnités, jours travaillés) sont transmises telles quelles aux calculs. Cotisations sociales, SMIG et indemnités ne sont pas versionnés par exercice : seuls le barème IR, les frais professionnels et la réduction pour charges de famille changent. Ce n'est pas une prévision de paie réelle.
- **Écarts.** Les montants sont ceux du moteur ; les écarts viennent de `SimulationComparator`. `gain = net 2027 - net 2026`, au centime ; le pourcentage est l'écart relatif du comparateur, rapporté au net 2026. Un écart nul ou négatif est affiché tel quel.
- **Décomposition, ordre fixe (#349).** `PayrollCalculatorService::decomposerChangementExercice()` change une règle à la fois, dans l'ordre `ETAPES_DECOMPOSITION` : barème IR, frais professionnels, charges de famille. Deux calculs complets intermédiaires, contre-factuels et sans exercice, sont produits par le moteur réel avec des profils composés localement (aucune écriture dans `config('payroll')`) : (1) barème 2027, frais professionnels et charges de famille 2026 ; (2) barème et frais professionnels 2027, charges de famille 2026. Part barème = net (1) - net 2026 ; part frais professionnels = net (2) - net (1) ; part charges de famille = net 2027 - net (2). Le calcul initial et le calcul final sont exactement ceux de 2026 et de 2027. Chaque part est arrondie au centime et leur somme vaut le gain au centime, sans double comptage ; quand l'IR 2027 est trop faible pour absorber toute la réduction, seule la part d'IR effectivement annulée est attribuée aux charges de famille. Aucune autre règle fiscale n'est modélisée comme changeant (la retraite 2027, #350, n'est pas modélisée). Les intermédiaires n'appartiennent à aucun exercice (`exercice` et `reference_fiscale` à `null`, `composition` indique l'origine de chaque règle) ; seuls leurs nets sont affichés.
- **IR déjà nul.** Si l'IR 2026 de la saisie est nul, la page affiche « Aucun gain d'IR calculé » plutôt qu'un gain fictif.
- **Projection annuelle indicative.** Gain mensuel x `config('payroll.ir.nb_mois')`, en supposant douze mois identiques : aucune prime ponctuelle, aucune régularisation annuelle, aucune année réelle n'est calculée (#44).
- **Saisie d'origine 2027.** Une simulation faite en 2027 est recalculée en 2026 et en 2027 à partir de la même saisie ; la page le signale (exercice source exposé, jamais écrasé en silence). Un exercice non calculable (2028 à 2031) est refusé par le codec.
- **Net cible.** Le net cible est résolu **une seule fois**, dans l'exercice dont provient la cible. Une simulation net vers brut d'archive (2026 explicite, ou lien sans exercice) est résolue en 2026 ; le salaire de base trouvé est ensuite figé pour les deux exercices. La page l'indique : « brut déterminé pour atteindre le net cible en 2026 ». Un net cible 2027 (cas des nouvelles simulations) n'est **jamais** résolu avec les règles 2026 : la page de gain le refuse. Si sa résolution 2027 a convergé, la page résultat propose une comparaison explicite à partir du salaire de base déjà résolu en 2027 (`GainFiscal2027::saisieBrutFige()` : même saisie, mode brut vers net, exercice 2027, aucune donnée ajoutée) ; sinon elle garde l'explication du refus.
- **Statut juridique.** Le profil 2027 a le statut `adopte` : la page porte le badge « Texte adopté / estimation », la source et la date d'adoption (lues dans `config/payroll.php`) et la réserve correspondante. Aucune bascule vers « loi applicable » n'a lieu ici : elle suppose la référence au Bulletin officiel et l'accord du propriétaire (#297).
- **Net garanti.** Pour un contrat en net garanti, le bénéficiaire de la baisse d'IR dépend du contrat et du droit applicable. Aucune obligation de transférer le gain n'a été identifiée dans les dispositions relues ; aucune hausse réelle du net n'est promise.
- **Trajectoire 2028 à 2031.** Affichée sous la décomposition par le composant de trajectoire (barème seul, non calculable).
- **Net cible non atteint.** Si la résolution 2026 n'atteint pas la cible (`resolution_net.converge = false` : cible hors de la borne de recherche du solveur, cible déjà dépassée avec un salaire de base nul par des primes ou des indemnités, ou non-convergence), la comparaison est **refusée avant tout calcul de gain**, avec le message traduit `ui.gain2027.net_target_not_reached`. Aucun gain n'est présenté comme obtenu « à net cible » alors que ce net n'est pas atteint. La page résultat d'une telle simulation, comme celle d'un net cible 2027, ne propose pas le lien vers la page de gain : elle affiche le motif et un lien vers le formulaire prérempli.
- **Refus et saisie.** Tout refus d'un payload valide (net cible 2027, net cible non atteint, catégorie non calculable en 2027) renvoie au formulaire prérempli par `?s=<même saisie>` : rien n'est à ressaisir. Un payload absent, illisible ou d'un exercice non calculable renvoie au formulaire vide avec une notice.
- **Précision du brut figé (net cible).** Le salaire de base figé est le candidat de la bissection du solveur, non arrondi : les deux exercices le reçoivent tel quel, et la page l'affiche arrondi au centime. Ressaisir ce montant arrondi en brut vers net peut donc donner un net qui diffère d'un centime du net 2026 de la page. Le modèle numérique du solveur n'est pas modifié par #283.
- **Confidentialité.** Les routes `calculator.*` (formulaire, résultat, comparaison, page de gain) portent des montants de salaire, dans la page ou dans l'URL. Le site ne charge plus aucune publicité (AdSense retiré, #300). La page de gain porte `<meta name="robots" content="noindex, nofollow">` : un lien partagé publiquement ne doit être ni indexé ni suivi. Ces routes répondent aussi avec `Referrer-Policy: no-referrer` : la page éditoriale ouverte ensuite ne reçoit pas l'URL et son payload dans `document.referrer`. Le formulaire et les liens de langue transmettent la cible de leur onglet dans `retour`. Le serveur la vérifie et la reconstruit selon les [règles de navigation](UX.md#retours-de-navigation-sans-référent-295).

## Contrôles de cohérence

- Les vues et les tests qui vérifient l’application des paramètres lisent les taux dans `config/payroll.php`. Un test indépendant peut fixer des barèmes ou des résultats de référence en citant sa source, comme le [test des tranches d’IR](../tests/Unit/BaremeIrOracleTest.php).
- Toute nouvelle règle doit préciser sa source légale ou son statut d'hypothèse dans `config/payroll.php`.
- Toute modification de formule doit inclure un test de limite et mettre à jour ce document.
- Les références légales affichées sont informatives et doivent être revérifiées à chaque changement d'exercice.

## Points à valider par un spécialiste

Avant un usage opérationnel, faire confirmer :

- Le montant et le plafond applicables aux charges de famille après publication de la LF 2027 au Bulletin officiel (#297), et les conditions d'admissibilité de l'art. 74-II.
- Les règles 2027 des contrats d'assurance retraite (CGI 28-III-A et 57-11°), non modélisées (#350).
- L'éligibilité CNSS et IR de chaque type d'indemnité et avantage.
- Les règles d'assiette et de déductibilité CIMR et bancassurance.
- Les assiettes exactes des contributions patronales.
- La légitimité d'une AMO salariale nulle ou variable observée sur un bulletin de paie réel (issue #128).
