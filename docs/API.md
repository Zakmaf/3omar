# API REST - 3omar Simulateur de paie marocaine

## Vue d'ensemble

L'API REST v1 permet d'intégrer le simulateur de salaire net marocain dans des applications tierces. Tous les endpoints sont préfixés par `/api/v1`.

Spécification OpenAPI disponible : `/api/docs/openapi.json`

Documentation interactive avec essai en direct : page `/api-documentation` de l'application.

## Authentification

Aucune authentification requise. L'API est publique.

## Exercice fiscal appliqué

- Les deux routes de simulation appliquent **2027** : sans `exercice`, avec `exercice: null` ou avec `exercice: 2027`. Une chaîne vide ou blanche est tolérée comme `null` hors schéma. Le champ de réponse `exercice` indique le profil appliqué.
- Un exercice antérieur, dont `2026`, est refusé : 422 sur `exercice`. Il n'est jamais remplacé en silence.
- 2028 à 2031 : déclarés (trajectoire du barème seule), non calculables : 422 sur `exercice`.
- Statut : `publie`. Source : loi de finances n° 60-26, promulguée par le dahir n° 1.26.95 du 10 décembre 2026 et publiée au [Bulletin officiel n° 7568 bis du 11 décembre 2026](https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf). Elle s'applique aux revenus acquis à compter du 1er janvier 2027. Cotisations sociales, SMIG et indemnités gardent les derniers paramètres publiés.
- Assurance retraite 2027 (#350) : une `rc_part_employeur` au-delà de 18 % du net imposable (CGI 57-11°) ajoute un avertissement dans `avertissements`, sans changer les montants. L'option de 18 % du revenu global (CGI 28-III-A) n'est pas calculée.

### Rupture de contrat (#297)

Jusqu'à la version 3.10, une requête sans `exercice` était calculée en 2026 et `2026` était accepté. Pour migrer :

- un client qui omet `exercice` reçoit désormais des montants 2027, sans modification de sa requête ;
- un client qui envoie `2026` reçoit un 422 : retirer le champ ou envoyer `2027` ;
- `regime_fp` vaut toujours `commun_unique` ; `commun_bas`, `commun_haut`, `journaliste` et `artiste` ne sont plus renvoyés ;
- dans les réponses de simulation, `reference_fiscale.statut` vaut `publie` et `reference_fiscale.source` décrit le Bulletin officiel : `dahir` et `date_publication` sont ajoutés, `date_texte_transmis`, `date_adoption`, `url_adoption` et `url_rapport_adoption` disparaissent. Les profils de `/parametres` suivent la même forme ;
- dans `/parametres`, `frais_pro` et `charges_famille` prennent la forme annuelle du profil 2027 et la clé `exercice_nouvelles_simulations` disparaît.

## Endpoints

### POST /api/v1/simuler/brut-vers-net

Calcule le bulletin de paie complet à partir du salaire de base brut.

**Requête :**

```json
{
  "salaire_base": 15000,
  "type_frais_pro": "commun",
  "nb_enfants": 2,
  "conjoint_charge": true,
  "exercice": 2027
}
```

**Réponse (200) :**

```json
{
  "mode": "gross_to_net",
  "exercice": 2027,
  "sbi": 15000,
  "salaire_net": 12998.85,
  "ir_net": 1393.35,
  "cotisation_cnss": 268.80,
  "cotisation_amo": 339.00,
  "frais_pro": 2916.67,
  "rni": 11475.53,
  "repartition": { "..." : "..." },
  "avertissements": []
}
```

**Champs requis :** `salaire_base`, `type_frais_pro`

### POST /api/v1/simuler/net-vers-brut

Recherche le salaire de base brut qui produit le net cible souhaité (résolution par dichotomie).

**Requête :**

```json
{
  "net_cible": 8000,
  "type_frais_pro": "commun",
  "exercice": 2027
}
```

**Réponse (200) :**

```json
{
  "mode": "net_to_gross",
  "exercice": 2027,
  "sbi": 8469.47,
  "salaire_net": 8000.00,
  "resolution_net": {
    "net_cible": 8000.00,
    "net_obtenu": 8000.00,
    "ecart": 0.00,
    "iterations": 20,
    "converge": true
  },
  "avertissements": []
}
```

**Champs requis :** `net_cible`, `type_frais_pro`

### GET /api/v1/parametres

Retourne la configuration complète du simulateur (taux CNSS, AMO, barème IR, plafonds, indemnités, etc.). Les clés `year`, `regulation`, `ir`, `frais_pro` et `charges_famille` reprennent les valeurs de l'exercice courant, `exercice_defaut` (2027). La clé `exercices` liste les profils 2027 à 2031 (`publie`, `validation_legale` null). `portee` vaut `complet` (2027) ou `bareme_seul` (2028 à 2031 : trajectoire du barème, non calculable). Dans un profil, `ir_baremes`, `frais_pro` et `charges_famille` valent un tableau de valeurs ou `null` (paramètre non modélisé : exercice non calculable). `frais_pro` porte `taux`, `plafond_annuel` (mensualisé par le moteur), `categories` et `reference`. `charges_famille` porte des montants annuels (`par_personne_annuel` 700, `plafond_annuel` 4 200). `reformes_non_modelisees` (indemnités au 1er janvier 2030) et `limites_non_modelisees` (retraite 2027) ne sont jamais appliquées par le moteur.

**Réponse (200) :**

```json
{
  "year": 2027,
  "cnss": { "taux": 0.0448, "plafond": 6000 },
  "amo": { "taux": 0.0226 },
  "ir": { "baremes": ["..."] },
  "indemnites": { "..." : "..." }
}
```

### GET /api/v1/health

Vérification de l'état du service.

**Réponse (200) :**

```json
{
  "status": "ok",
  "version": "vX.Y.Z",
  "timestamp": "2026-06-22T12:00:00+00:00"
}
```

Le champ `version` reflète toujours la version de l'application actuellement déployée (`config('app.version')`), pas une valeur figée.

## Paramètres optionnels des simulations

| Champ | Type | Description |
|-------|------|-------------|
| `nb_annees_anciennete` | integer (0-50) | Nombre d'années d'ancienneté |
| `prime_bilan` | number (0-10000000) | Prime de bilan mensuelle (MAD) |
| `prime_rendement` | number (0-10000000) | Prime de rendement mensuelle (MAD) |
| `autres_primes` | number (0-10000000) | Autres primes imposables (MAD) |
| `nb_enfants` | integer (0-20) | Nombre d'enfants à charge |
| `conjoint_charge` | boolean | Conjoint à charge |
| `cimr_taux` | number (0-100) | Taux CIMR salarié en pourcentage |
| `cimr_taux_employeur` | number (0-100) | Taux CIMR employeur en pourcentage |
| `amo_mode` | string ou null | `standard`, `sans_prelevement` ou `personnalise`. Un mode explicite prime sur l’ancien booléen. |
| `amo_taux_salarie_personnalise` | boolean | Compatibilité sans mode ou avec mode nul. Si vrai, active le taux saisi, nul par défaut. Sinon, le taux standard reste actif. |
| `amo_taux_salarie` | number (0-100) | Pourcentage obligatoire en mode `personnalise`. Les modes `standard` et `sans_prelevement` ignorent sa valeur. |
| `amo_exoneration_partielle` | boolean ou null | Exonération partielle de l’employeur. Avec le mode `sans_prelevement`, limite la part patronale à la solidarité de 1,85 %. Sans effet dans les autres modes. |
| `retraite_complementaire_mensuel` | number (0-10000000) | Retraite complémentaire (MAD) |
| `rc_mode` | string ou null | `paie` prélève la totalité et applique la déduction admissible. `paie_sans_deduction` prélève sans avantage fiscal. `hors_paie` ne modifie ni la paie ni son IR. Absent ou null conserve le calcul historique. |
| `rc_part_employeur` | number (0-10000000) | Part employeur retraite complémentaire (MAD) |
| `mutuelle_salarie` | number (0-10000000) | Mutuelle, part salarié. MAD par mois par défaut |
| `prevoyance_salarie` | number (0-10000000) | Prévoyance, part salarié. Pourcentage par défaut |
| `prevoyance_deductible` | boolean ou null | Vrai par défaut : la prévoyance réduit la base IR et le net (CGI, art. 59-IV). Faux : elle réduit seulement le net |
| `mutuelle_salarie_unite` | string ou null | `mad` (défaut) ou `pct`, pourcentage de `assiette_sociale` |
| `prevoyance_salarie_unite` | string ou null | `pct` (défaut), pourcentage de `assiette_sociale`, ou `mad` |
| `assurance_at_unite` | string ou null | `pct` (défaut), pourcentage du `sbi`, ou `mad` |
| `assurance_rc_pro_unite` | string ou null | `mad` (défaut) ou `pct`, pourcentage du `sbi` |
| `mutuelle_patronale` | number (0-10000000) | Cotisation mutuelle patronale (MAD) |
| `assurance_at_taux` | number (0-10000000) | Assurance accident du travail, à la charge de l’employeur. Pourcentage par défaut, 100 au plus |
| `assurance_rc_pro` | number (0-10000000) | Assurance RC professionnelle, à la charge de l’employeur. MAD par mois par défaut |
| `retenues_exonerees_ir` | number (0-10000000) | Retenues exonérées d'IR (MAD) : prélevées sur la paie et déduites du revenu net imposable avant le barème IR. Incluses dans `total_retenues`, donc retirées de `salaire_net`. |
| `retenues_imposees_ir` | number (0-10000000) | Retenues imposées à l'IR (MAD) : retirées de `salaire_net` sans effet sur l'IR. Incluses dans `total_retenues`. |
| `autres_retenues` | number (0-10000000) | Alias historique de `retenues_imposees_ir` (MAD), utilisé si `retenues_imposees_ir` est absent ou `null` |
| `jours_travailles` | integer (1-31) | Jours travaillés dans le mois |
| `exercice` | integer (2027-2031), nullable | Exercice fiscal. Absent, `null` ou vide : 2027. Un exercice antérieur, dont 2026, renvoie un 422 sur `exercice`. 2028 à 2031 (trajectoire du barème seule) renvoient un 422 sur `exercice`, jamais un calcul complété par d'autres paramètres. Une valeur non entière renvoie un 422. Une `type_frais_pro` que le profil de l'exercice ne rattache pas à son régime renvoie un 422 sur `type_frais_pro` |
| `heures_sup` | array | Heures supplémentaires (max 10) |
| `indemnites` | array | Indemnités et avantages du mois, 10 au plus. Voir [Indemnités et avantages](#indemnités-et-avantages) |
| `aides_sociales_deja_versees` | number (0-10000000) | Aides sociales ponctuelles déjà versées dans l’année (MAD). Lu avec une ligne `aide_sociale`, 0 par défaut |
| `avantages_cnss` | number (0-10000000) | Avantages exclus de l'assiette CNSS et AMO mais imposables à l'IR (MAD) |

En mode `personnalise`, le taux `amo_taux_salarie` doit être présent et non nul au sens JSON (la valeur numérique 0 est admise). En dehors de cette condition, les champs du tableau sont facultatifs et acceptent aussi `null` explicite (`nullable: true` dans `openapi.json`, vérifié contre la validation par `OpenApiContractTest`). Pour la plupart, `null` équivaut à l'omission : le moteur applique la même valeur par défaut. Cela vaut aussi pour `heures_sup` et `indemnites` à `null`, et pour les membres `nb_heures` et `montant` à `null` (la ligne est ignorée).

Exception : pour les champs patronaux `cimr_taux_employeur`, `rc_part_employeur`, `mutuelle_patronale`, `assurance_at_taux` et `assurance_rc_pro`, `null` signifie « inconnu », pas « absent ». Le montant correspondant n'est pas compté, l'indicateur de la réponse (`cimr_taux_employeur_inconnu`, `rc_part_employeur_inconnu`, `mutuelle_patronale_inconnue`, `assurance_at_inconnue` ou `assurance_rc_pro_inconnue`) vaut `true`, ainsi que `cout_employeur_partiel`. Omettre le champ ne lève aucun de ces indicateurs.

La réponse des deux simulations porte aussi `champs_employeur_inconnus` (#208) : le tableau des noms de ces champs d'entrée envoyés à `null`, sans doublon et sans ordre garanti, par exemple `["mutuelle_patronale", "assurance_rc_pro"]`. Il vaut `[]` quand aucun champ patronal n'est inconnu, y compris quand ils sont omis ou à `0`. Il est non vide si et seulement si `cout_employeur_partiel` vaut `true` ; `cout_total_employeur` et `total_patronal` sont alors un minimum. Les indicateurs, montants et `avertissements` existants sont inchangés.

Restent refusés à `null` (422 sur le champ) : `salaire_base`, `net_cible` et `type_frais_pro`, ainsi que le membre `type` d'une ligne de `heures_sup` ou d'`indemnites` dont la valeur est renseignée.

Dans les deux modes, chaque ligne de `heures_sup` ou d'`indemnites` exige `type` dès que sa quantité (`nb_heures` ou `montant`) est un nombre, y compris `0` : sans `type`, la réponse est un 422 sur `heures_sup.N.type` ou `indemnites.N.type`. Une ligne sans `type` reste acceptée si la quantité est omise ou `null`. `openapi.json` exprime cette condition dans le schéma de chaque ligne, sans modifier les types, les valeurs permises ni les bornes.

#### Indemnités et avantages

Types acceptés : `transport`, `transport_hors_urbain`, `panier`, `titres_restaurant`, `representation`, `salissure`, `outillage`, `vestimentaire`, `logement`, `logement_nature`, `voiture_fonction` et `aide_sociale`.

- L’IR et le social ont chacun leur plafond. Dans `detail_indemnites`, `plafond`, `retenu` et `excedent` décrivent l’IR ; `plafond_social` et `excedent_social` décrivent la CNSS et l’AMO.
- `titres_restaurant`, `logement_nature` et `voiture_fonction` sont en nature : leur valeur entre dans les bases, puis `salaire_net` la retire. `total_avantages_nature` en donne la somme.
- Deux couples sont refusés avec un 422 sur la seconde ligne : `transport` avec `transport_hors_urbain`, et `panier` avec `titres_restaurant`.
- `GET /api/v1/parametres` publie `plafond_ir`, `plafond_social`, `versement` et `source` pour chaque type. `base_salaire`, `montant`, `pct` et `par_jour` décrivent toujours le plafond IR.

Par défaut, tout autre champ est ignoré, sans erreur ni avertissement. Le [mode strict](#rejeter-les-champs-inconnus-301), recommandé à tout nouveau client, le refuse. Les exemples de requête et de réponse de ce document et de `openapi.json` sont vérifiés contre le moteur par `tests/Feature/Api/V1/OpenApiContractTest.php`.

Chaque montant est borné à 10 000 000 MAD, sauf `indemnites[].montant`, borné à 1 000 000 MAD par ligne, et chaque taux à 100. Ces bornes de saisie sont techniques : ce ne sont ni des limites réglementaires, ni les plafonds d'exonération des indemnités. Une valeur au-delà renvoie un 422 qui nomme le champ, par exemple `indemnites.0.montant`. Des valeurs toutes valides peuvent encore donner un `salaire_net` négatif (retenues supérieures à la rémunération) : la réponse reste un 200 et `avertissements` le signale.

### Rejeter les champs inconnus (#301)

Une faute de frappe dans un nom de champ facultatif passe inaperçue par défaut : la simulation répond 200 sans tenir compte de la valeur. Pour la détecter, envoyer sur les deux routes l'en-tête standard `Prefer: handling=strict` ([RFC 7240, section 4.4](https://www.rfc-editor.org/rfc/rfc7240#section-4.4)).

```bash
curl -X POST https://3omar.ma/api/v1/simuler/brut-vers-net \
  -H 'Content-Type: application/json' -H 'Prefer: handling=strict' \
  -d '{"salaire_base": 9000, "type_frais_pro": "commun", "nb_enfant": 2}'
```

La réponse est alors un 422 au [format d'erreur habituel](#erreur-de-validation-422), sans simulation. Ici, `errors` contient la clé `nb_enfant`.

- Sont refusés : un champ absent du tableau ci-dessus, le champ propre à l'autre sens du calcul (`net_cible` ou `salaire_base`), une clé inconnue dans une ligne (`heures_sup.1.taux`) et une ligne qui n'est pas un objet (`heures_sup.1`).
- `errors` nomme chaque champ par son chemin JSON. Sa valeur n'est jamais reprise.
- Les réponses 200 et 422 portent `Preference-Applied: handling=strict`. Si cet en-tête manque, le mode strict n'a pas été appliqué.
- Sans cette préférence, ou avec `handling=lenient`, le contrat v1 ne change pas. Le rejet par défaut est réservé à une prochaine version majeure de l'API.

Sur les deux routes, le mode strict distingue la collection de ses lignes dans le corps JSON. Pour `heures_sup` et `indemnites`, une collection vide (`[]`) et une collection contenant un objet vide (`[{}]`) restent acceptées. Avec `[[]]`, la première ligne est un tableau vide et la réponse indique un 422 sur `heures_sup.0` ou `indemnites.0`. Pour un tableau non vide, l’erreur reste sur chaque clé inconnue. Par exemple, `"heures_sup":[[1]]` donne `heures_sup.0.0`.

Les collections à clés nommées restent acceptées si leurs lignes sont valides. En cas d’erreur, le chemin conserve la clé. Par exemple, `"indemnites":{"trajet":[]}` donne `indemnites.trajet` en mode strict. Sans préférence ou avec `handling=lenient`, une ligne `[]` reste sans effet sur le calcul.

### AMO sur le bulletin

Les deux routes permettent de reproduire une absence de retenue avec `"amo_mode": "sans_prelevement"`. La réponse renvoie `amo_mode`, les taux appliqués en fractions (`amo_taux_salarie`, `amo_taux_patronal`) et les montants en MAD (`cotisation_amo`, `cout_amo_patronal`). Sur 10 000 MAD soumis, ce choix donne 0 et 411 MAD. Le taux patronal standard reste une hypothèse. Le message dans `avertissements` invite à vérifier les deux parts. Avec `"amo_exoneration_partielle": true`, la part employeur passe à 185 MAD et la réponse renvoie `amo_exoneration_partielle: true`. Voir [les hypothèses de paie](CALCUL.md#amo-sur-le-bulletin).

### Provenance fiscale

Chaque résultat de simulation indique sa provenance fiscale, indépendamment de la version de l'application (`/api/v1/health`) :

- `exercice` (integer) : exercice réellement appliqué, 2027 quand la requête n'en précise pas ;
- `reference_fiscale` (objet) : métadonnées du profil de cet exercice lues dans la configuration, à savoir `statut` (`publie`, `adopte` ou `projet` : statut de la source), `source` (texte, version, `dahir`, `bulletin_officiel`, `date_publication`, `url` et `sha256` du PDF officiel), `reference_ir`, `periode`, `date_effet_projetee` (date d'effet de l'exercice ; nom de clé conservé pour la compatibilité, distinct du statut et de la date du texte) et `validation_legale` (null : le rapprochement avec le Bulletin officiel n'est pas un avis professionnel). Ni barème ni frais professionnels n'y figurent.
- `charges_famille` : réduction mensuelle pour charges de famille, calculée sur l'année puis mensualisée une seule fois et imputée sur l'IR borné à zéro. 700 MAD/an par personne, plafond 4 200 (2 personnes : 116,67 ; 6 ou 7 : 350,00).

Le détail des frais professionnels est exposé sous forme de données, pas de phrase : `regime_fp` (`commun_unique` : taux unique sans seuil appliqué à toutes les catégories rattachées), `taux_fp` (fraction, par exemple `0.45`), `plafond_fp` (plafond mensuel appliqué : plafond annuel de 35 000 MAD divisé par 12 et arrondi au centime) et `fp_plafonne` (vrai uniquement si le montant, assiette x `taux_fp` arrondi au centime avant plafonnement, dépasse strictement `plafond_fp` ; `frais_pro` est alors égal à `plafond_fp`. À l'égalité exacte, `fp_plafonne` est faux). Le client construit le libellé dans sa langue.

### Assurance retraite hors CIMR (#209)

Sur les deux routes, préciser `rc_mode` pour toute nouvelle saisie. Les modes explicites arrondissent la mensualité au centime avant annualisation. Le résultat sépare la cotisation déclarée sur l’année (`rc_annuel`), la déduction fiscale annuelle (`rc_deduite`) et le prélèvement mensuel (`rc_prelevee`, déjà compris dans `total_retenues`). Exemple fictif, avec 20 000 MAD de base, catégorie `commun` et 1 000 MAD par mois. Le net vaut 15 378,40 en mode `paie`, 15 008,40 en `paie_sans_deduction` et 16 008,40 en `hors_paie`.

Une requête sans mode garde le circuit historique (16 378,40 dans cet exemple). Le calcul historique déduit fiscalement dans la limite de la moitié du brut imposable sans retenir le versement. Un avertissement le signale en présence d’une cotisation. Voir les conditions et limites dans [le guide de calcul](CALCUL.md#assurance-retraite-hors-cimr).

## Limitation de débit (rate limiting)

Les endpoints de simulation (`/simuler/brut-vers-net` et `/simuler/net-vers-brut`) sont limités à **60 requêtes par minute** par adresse IP.

Les endpoints GET (`/parametres`, `/health`) ne sont pas soumis à cette limite.

En cas de dépassement, l'API retourne un statut **429** :

```json
{
  "type": "about:blank",
  "title": "Too Many Requests",
  "status": 429,
  "detail": "Rate limit exceeded. Try again later."
}
```

## Format d'erreur (RFC 7807)

Toutes les erreurs API suivent le format RFC 7807 (Problem Details for HTTP APIs).

### Corps JSON illisible (400)

Un corps envoyé avec `Content-Type: application/json` mais mal formé n'est pas simulé :

```json
{
  "type": "about:blank",
  "title": "Bad Request",
  "status": 400,
  "detail": "The request body is not valid JSON."
}
```

Un corps vide ou un JSON valide auquel il manque un champ obligatoire donne un 422.

### Erreur de validation (422)

Les messages de validation sont toujours en anglais, quel que soit l'en-tête `Accept-Language`, et nomment chaque champ par sa clé JSON (`salaire_base`, `heures_sup.0.type`). L'objet `errors` liste tous les messages par champ ; `detail` reprend le premier. Exemple réel pour une requête sans `salaire_base` :

```json
{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "detail": "The salaire_base field is required.",
  "errors": {
    "salaire_base": ["The salaire_base field is required."]
  }
}
```

### Ressource non trouvée (404)

```json
{
  "type": "about:blank",
  "title": "Not Found",
  "status": 404,
  "detail": "The requested resource was not found."
}
```

### Méthode non autorisée (405)

```json
{
  "type": "about:blank",
  "title": "Method Not Allowed",
  "status": 405,
  "detail": "The HTTP method is not allowed for this endpoint."
}
```

## CORS

L'API accepte les requêtes cross-origin depuis toute origine (`*`).

Méthodes autorisées : `GET`, `POST`, `OPTIONS`

En-têtes autorisés : `Content-Type`, `Accept`, `X-Requested-With`, `Prefer`

En-tête de réponse lisible par un navigateur : `Preference-Applied`

Les credentials ne sont pas pris en charge (`supports_credentials: false`).
