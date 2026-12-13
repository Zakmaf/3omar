# API REST - 3omar Simulateur de paie marocaine

## Vue d'ensemble

L'API REST v1 permet d'integrer le simulateur de salaire net marocain dans des applications tierces. Tous les endpoints sont prefixes par `/api/v1`.

Specification OpenAPI disponible : `/api/docs/openapi.json`

Documentation interactive avec essai en direct : page `/api-documentation` de l'application.

## Authentification

Aucune authentification requise. L'API est publique.

## Exercice fiscal applique (#349)

- Sans `exercice`, ou avec `exercice: null`, les deux routes de simulation v1 conservent **2026**. Une chaine vide ou blanche est toleree comme `null` hors schema. Ce repli est distinct du formulaire web neuf, qui preselectionne et envoie 2027.
- `exercice: 2026` est equivalent pour le calcul. Pour calculer sous le profil 2027, envoyer `"exercice": 2027` explicitement dans les deux sens. Le champ de reponse `exercice` indique le profil applique.
- 2028 a 2031 : declares (trajectoire du bareme seule), non calculables : 422 sur `exercice`.
- Statut 2027 : `adopte`. Source : PLF n° 60-26 (texte adopte). Deux faits distincts : le [PDF](https://www.chambredesrepresentants.ma/sites/default/files/loi/Projet_loi_Lec_2_60.26_2.pdf) (sha256 `94a03c84e617210ce7950e253c897c2de8001a855ebe6a8ddfe76ac03b4bd88f`) est la copie conforme du texte approuve par la Chambre des conseillers le 3 decembre 2026 puis transmis (`date_texte_transmis` 2026-12-03) ; le vote final en deuxieme lecture par la Chambre des representants a eu lieu le 7 decembre 2026 (`date_adoption` 2026-12-07), etabli par le [communique officiel du ministere](https://www.finances.gov.ma/fr/pages/detail-actualite.aspx?fiche=7909) (`url_adoption`). Le [rapport de commission](https://www.chambredesrepresentants.ma/sites/default/files/RapportL2-PLF2027.pdf) (`url_rapport_adoption`, folios 7 et 9-11) documente le vote en commission sur le texte transmis. Publication au Bulletin officiel non verifiee : aucun numero ni date de BO n'est retenu (`bulletin_officiel` null, ce n'est pas une absence constatee ni une activation legale) ; controle suivi par #297. Seules les regles d'IR (bareme, frais professionnels, charges de famille) changent ; cotisations sociales, SMIG et indemnites restent les parametres 2026, par hypothese.
- Limite (frontiere #350) : les regles 2027 des contrats d'assurance retraite (CGI 28-III-A et 57-11°) ne sont pas modelisees. Toute saisie de retraite en 2027 ajoute un avertissement dans `avertissements` ; les modes de paiement décrits ci-dessous reprennent les hypothèses 2026.
- Le chemin `/api/v1` reste identique ; aucune migration du defaut API.

Les clients qui omettent `exercice` n'ont rien a changer. Pour rejouer un net cible sous un profil choisi, envoyer l'exercice d'origine explicitement. Les anciens liens web sans annee restent en 2026.

## Endpoints

### POST /api/v1/simuler/brut-vers-net

Calcule le bulletin de paie complet a partir du salaire de base brut.

**Requete :**

```json
{
  "salaire_base": 10000,
  "type_frais_pro": "commun",
  "nb_enfants": 2,
  "conjoint_charge": true,
  "exercice": 2026
}
```

**Reponse (200) :**

```json
{
  "mode": "gross_to_net",
  "exercice": 2026,
  "sbi": 10000,
  "salaire_net": 9053.64,
  "ir_net": 451.56,
  "cotisation_cnss": 268.80,
  "cotisation_amo": 226.00,
  "frais_pro": 2500.00,
  "rni": 7005.20,
  "repartition": { "..." : "..." },
  "avertissements": []
}
```

**Champs requis :** `salaire_base`, `type_frais_pro`

### POST /api/v1/simuler/net-vers-brut

Recherche le salaire de base brut qui produit le net cible souhaite (resolution par dichotomie).

**Requete :**

```json
{
  "net_cible": 8000,
  "type_frais_pro": "commun",
  "exercice": 2026
}
```

**Reponse (200) :**

```json
{
  "mode": "net_to_gross",
  "exercice": 2026,
  "sbi": 8873.10,
  "salaire_net": 8000.00,
  "resolution_net": {
    "net_cible": 8000.00,
    "net_obtenu": 8000.00,
    "ecart": 0.00,
    "iterations": 21,
    "converge": true
  },
  "avertissements": []
}
```

**Champs requis :** `net_cible`, `type_frais_pro`

### GET /api/v1/parametres

Retourne la configuration complete du simulateur (taux CNSS, AMO, bareme IR, plafonds, indemnites, etc.). Les cles historiques (`year`, `ir`, `frais_pro`, `charges_famille`...) decrivent l'archive 2026. `exercice_defaut` (2026) est le repli de l'API v1 sans exercice et des liens deja emis ; `exercice_nouvelles_simulations` (2027) concerne seulement le formulaire web neuf. La cle `exercices` liste les profils : 2026 (`en_vigueur`, reference historique) et 2027 a 2031 (`adopte`, `validation_legale` null). `portee` vaut `complet` (2026, 2027) ou `bareme_seul` (2028 a 2031 : trajectoire du bareme, non calculable). Dans un profil, `ir_baremes`, `frais_pro` et `charges_famille` valent soit une chaine qui designe une cle historique de la meme reponse (profil 2026), soit un tableau de valeurs, soit `null` (parametre non modelise : exercice non calculable). Les `frais_pro` 2027 ont la forme a taux unique : `taux`, `plafond_annuel` (mensualise par le moteur), `categories` et `reference`. `charges_famille` 2027 porte des montants annuels (`par_personne_annuel` 700, `plafond_annuel` 4 200) ; la cle historique porte des montants mensuels (50 et 300). `reformes_non_modelisees` (indemnites au 1er janvier 2030) et `limites_non_modelisees` (retraite 2027) ne sont jamais appliquees par le moteur.

**Reponse (200) :**

```json
{
  "year": 2026,
  "cnss": { "taux": 0.0448, "plafond": 6000 },
  "amo": { "taux": 0.0226 },
  "ir": { "baremes": ["..."] },
  "indemnites": { "..." : "..." }
}
```

### GET /api/v1/health

Verification de l'etat du service.

**Reponse (200) :**

```json
{
  "status": "ok",
  "version": "v3.0.1",
  "timestamp": "2026-06-22T12:00:00+00:00"
}
```

Le champ `version` reflete toujours la version de l'application actuellement deployee (`config('app.version')`), pas une valeur figee.

## Parametres optionnels des simulations

| Champ | Type | Description |
|-------|------|-------------|
| `nb_annees_anciennete` | integer (0-50) | Nombre d'annees d'anciennete |
| `prime_bilan` | number (0-10000000) | Prime de bilan mensuelle (MAD) |
| `prime_rendement` | number (0-10000000) | Prime de rendement mensuelle (MAD) |
| `autres_primes` | number (0-10000000) | Autres primes imposables (MAD) |
| `nb_enfants` | integer (0-20) | Nombre d'enfants a charge |
| `conjoint_charge` | boolean | Conjoint a charge |
| `cimr_taux` | number (0-100) | Taux CIMR salarie en pourcentage |
| `cimr_taux_employeur` | number (0-100) | Taux CIMR employeur en pourcentage |
| `amo_mode` | string ou null | `standard`, `sans_prelevement` ou `personnalise`. Un mode explicite prime sur l’ancien booléen. |
| `amo_taux_salarie_personnalise` | boolean | Compatibilité sans mode ou avec mode nul. Si vrai, active le taux saisi, nul par défaut. Sinon, le taux standard reste actif. |
| `amo_taux_salarie` | number (0-100) | Pourcentage obligatoire en mode `personnalise`. Les modes `standard` et `sans_prelevement` ignorent sa valeur. |
| `retraite_complementaire_mensuel` | number (0-10000000) | Retraite complementaire (MAD) |
| `rc_mode` | string ou null | `paie` prélève la totalité et applique la déduction admissible. `paie_sans_deduction` prélève sans avantage fiscal. `hors_paie` ne modifie ni la paie ni son IR. Absent ou null conserve le calcul historique. |
| `rc_part_employeur` | number (0-10000000) | Part employeur retraite complementaire (MAD) |
| `mutuelle_salarie` | number (0-10000000) | Cotisation mutuelle salarie (MAD) |
| `mutuelle_patronale` | number (0-10000000) | Cotisation mutuelle patronale (MAD) |
| `assurance_at_taux` | number (0-100) | Taux d'assurance accident du travail en pourcentage, a la charge de l'employeur |
| `assurance_rc_pro` | number (0-10000000) | Assurance RC professionnelle mensuelle a la charge de l'employeur (MAD) |
| `retenues_exonerees_ir` | number (0-10000000) | Retenues exonerees d'IR (MAD) : prelevees sur la paie et deduites du revenu net imposable avant le bareme IR. Incluses dans `total_retenues`, donc retirees de `salaire_net`. |
| `retenues_imposees_ir` | number (0-10000000) | Retenues imposees a l'IR (MAD) : retirees de `salaire_net` sans effet sur l'IR. Incluses dans `total_retenues`. |
| `autres_retenues` | number (0-10000000) | Alias historique de `retenues_imposees_ir` (MAD), utilise si `retenues_imposees_ir` est absent ou `null` |
| `jours_travailles` | integer (1-31) | Jours travailles dans le mois |
| `exercice` | integer (2026-2031), nullable | Exercice fiscal. Absent, `null` ou vide : calcul 2026, comme avec `2026` explicite. Envoyer `2027` explicitement pour le profil 2027. 2028 a 2031 (trajectoire du bareme seule) renvoient un 422 sur `exercice`, jamais un calcul complete par d'autres parametres. Une valeur non entiere renvoie un 422. Une `type_frais_pro` que le profil de l'exercice ne rattache pas a son regime renvoie un 422 sur `type_frais_pro` |
| `heures_sup` | array | Heures supplementaires (max 10) |
| `indemnites` | array | Indemnites exonerees (max 10) |
| `avantages_cnss` | number (0-10000000) | Avantages exclus de l'assiette CNSS et AMO mais imposables a l'IR (MAD) |

En mode `personnalise`, le taux `amo_taux_salarie` doit être présent et non nul au sens JSON (la valeur numérique 0 est admise). En dehors de cette condition, les champs du tableau sont facultatifs et acceptent aussi `null` explicite (`nullable: true` dans `openapi.json`, verifie contre la validation par `OpenApiContractTest`). Pour la plupart, `null` equivaut a l'omission : le moteur applique la meme valeur par defaut. Cela vaut aussi pour `heures_sup` et `indemnites` a `null`, et pour les membres `nb_heures` et `montant` a `null` (la ligne est ignoree).

Exception : pour les champs patronaux `cimr_taux_employeur`, `rc_part_employeur`, `mutuelle_patronale`, `assurance_at_taux` et `assurance_rc_pro`, `null` signifie « inconnu », pas « absent ». Le montant correspondant n'est pas compte, l'indicateur de la reponse (`cimr_taux_employeur_inconnu`, `rc_part_employeur_inconnu`, `mutuelle_patronale_inconnue`, `assurance_at_inconnue` ou `assurance_rc_pro_inconnue`) vaut `true`, ainsi que `cout_employeur_partiel`. Omettre le champ ne leve aucun de ces indicateurs.

La reponse des deux simulations porte aussi `champs_employeur_inconnus` (#208) : le tableau des noms de ces champs d'entree envoyes a `null`, sans doublon et sans ordre garanti, par exemple `["mutuelle_patronale", "assurance_rc_pro"]`. Il vaut `[]` quand aucun champ patronal n'est inconnu, y compris quand ils sont omis ou a `0`. Il est non vide si et seulement si `cout_employeur_partiel` vaut `true` ; `cout_total_employeur` et `total_patronal` sont alors un minimum. Les indicateurs, montants et `avertissements` existants sont inchanges.

Restent refuses a `null` (422 sur le champ) : `salaire_base`, `net_cible` et `type_frais_pro`, ainsi que le membre `type` d'une ligne de `heures_sup` ou d'`indemnites` dont la valeur est renseignee.

Dans les deux modes, chaque ligne de `heures_sup` ou d'`indemnites` exige `type` des que sa quantite (`nb_heures` ou `montant`) est un nombre, y compris `0` : sans `type`, la reponse est un 422 sur `heures_sup.N.type` ou `indemnites.N.type`. Une ligne sans `type` reste acceptee si la quantite est omise ou `null`. `openapi.json` exprime cette condition dans le schema de chaque ligne, sans modifier les types, les valeurs permises ni les bornes.

Tout autre champ est ignore par l'API, sans erreur ni avertissement. Les exemples de requete et de reponse de ce document et de `openapi.json` sont verifies contre le moteur par `tests/Feature/Api/V1/OpenApiContractTest.php`.

Chaque montant est borne a 10 000 000 MAD et chaque taux a 100 (bornes techniques, pas reglementaires) : une valeur au-dela renvoie un 422 qui nomme le champ. Des valeurs toutes valides peuvent encore donner un `salaire_net` negatif (retenues superieures a la remuneration) : la reponse reste un 200 et `avertissements` le signale.

### AMO sur le bulletin

Les deux routes permettent de reproduire une absence de retenue avec `"amo_mode": "sans_prelevement"`. La réponse renvoie `amo_mode`, les taux appliqués en fractions (`amo_taux_salarie`, `amo_taux_patronal`) et les montants en MAD (`cotisation_amo`, `cout_amo_patronal`). Sur 10 000 MAD soumis, ce choix donne 0 et 411 MAD. Le taux patronal standard reste une hypothèse. Le message dans `avertissements` invite à vérifier les deux parts. Voir [les hypothèses de paie](CALCUL.md#amo-sur-le-bulletin).

### Provenance fiscale

Chaque resultat de simulation indique sa provenance fiscale, independamment de la version de l'application (`/api/v1/health`) :

- `exercice` (integer) : exercice reellement applique, 2026 quand la requete n'en precise pas ;
- `reference_fiscale` (objet) : metadonnees du profil de cet exercice lues dans la configuration, a savoir `statut` (`en_vigueur`, `adopte` ou `projet` : statut de la source), `source` (texte, version, `url` et `sha256` du PDF source, `date_publication` pour un texte depose ou, pour un texte adopte, `date_texte_transmis`, `date_adoption`, `url_adoption` et `url_rapport_adoption`, et `bulletin_officiel` null tant qu'aucune publication n'est verifiee), `reference_ir`, `periode`, `date_effet_projetee` (date d'effet de l'exercice ; nom de cle conserve pour la compatibilite, distinct du statut et de la date du texte) et `validation_legale` (null tant que la loi publiee au Bulletin officiel n'a pas ete verifiee). Ni bareme ni frais professionnels n'y figurent.
- `charges_famille` : reduction mensuelle pour charges de famille, calculee sur l'annee puis mensualisee une seule fois et imputee sur l'IR borne a zero. 2027 : 700 MAD/an par personne, plafond 4 200 (2 personnes : 116,67 ; 6 ou 7 : 350,00). 2026 : 600 et 3 600 (100,00 ; 300,00).

Le detail des frais professionnels est expose sous forme de donnees, pas de phrase : `regime_fp` (`commun_bas`, `commun_haut`, `journaliste` ou `artiste` en 2026 ; `commun_unique` en 2027, taux unique sans seuil applique a toutes les categories rattachees), `taux_fp` (fraction, par exemple `0.35`), `plafond_fp` (plafond mensuel applique ; en 2027, plafond annuel de 35 000 MAD divise par 12 et arrondi au centime) et `fp_plafonne` (vrai uniquement si le montant, assiette x `taux_fp` arrondi au centime avant plafonnement, depasse strictement `plafond_fp` ; `frais_pro` est alors egal a `plafond_fp`. A l'egalite exacte, `fp_plafonne` est faux). Le client construit le libelle dans sa langue.

### Assurance retraite hors CIMR (#209)

Sur les deux routes, préciser `rc_mode` pour toute nouvelle saisie. Les modes explicites arrondissent la mensualité au centime avant annualisation. Le résultat sépare la cotisation déclarée sur l’année (`rc_annuel`), la déduction fiscale annuelle (`rc_deduite`) et le prélèvement mensuel (`rc_prelevee`, déjà compris dans `total_retenues`). Exemple fictif 2026, avec 20 000 MAD de base, catégorie `commun` et 1 000 MAD par mois. Le net vaut 14 878,40 en mode `paie`, 14 508,40 en `paie_sans_deduction` et 15 508,40 en `hors_paie`.

Une ancienne requête sans mode conserve ses montants (15 878,40 dans cet exemple). Le calcul historique déduit fiscalement dans la limite de la moitié du brut imposable sans retenir le versement. Un avertissement le signale en présence d’une cotisation. Voir les conditions et limites dans [le guide de calcul](CALCUL.md#assurance-retraite-hors-cimr).

## Limitation de debit (rate limiting)

Les endpoints de simulation (`/simuler/brut-vers-net` et `/simuler/net-vers-brut`) sont limites a **60 requetes par minute** par adresse IP.

Les endpoints GET (`/parametres`, `/health`) ne sont pas soumis a cette limite.

En cas de depassement, l'API retourne un statut **429** :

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

### Ressource non trouvee (404)

```json
{
  "type": "about:blank",
  "title": "Not Found",
  "status": 404,
  "detail": "The requested resource was not found."
}
```

### Methode non autorisee (405)

```json
{
  "type": "about:blank",
  "title": "Method Not Allowed",
  "status": 405,
  "detail": "The HTTP method is not allowed for this endpoint."
}
```

## CORS

L'API accepte les requetes cross-origin depuis toute origine (`*`).

Methodes autorisees : `GET`, `POST`, `OPTIONS`

En-tetes autorises : `Content-Type`, `Accept`, `X-Requested-With`

Les credentials ne sont pas pris en charge (`supports_credentials: false`).
