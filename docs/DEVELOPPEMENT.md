# Développement

## Prérequis

- Docker et Docker Compose
- Git et Bash

## Lancer l'environnement

Pour une première installation, exécuter ce bloc à la racine du dépôt. Il s’arrête si `.env` existe déjà pour préserver la configuration et la clé locales.

```bash
(
  set -eC
  cat .env.example > .env
  docker compose up -d --build
  docker run --rm \
    -v "$PWD":/app \
    -v paie_maroc_vendor:/app/vendor \
    -w /app composer:2 composer install
  docker compose exec app php artisan key:generate
)
```

Si l’installation s’interrompt après la création du fichier, conserver `.env` et reprendre à la commande qui a échoué. Générer la clé uniquement si `APP_KEY` est vide.

Pour relancer une installation prête, utiliser `docker compose up -d`. Ouvrir **http://localhost:49173**. Pour arrêter les services du projet, utiliser `docker compose down` sans supprimer les volumes.

Il n'existe pas d'étape de build frontend : Bootstrap 5, Bootstrap Icons et les polices Google sont chargés par CDN.

## Commandes courantes

```bash
# Vider les caches (config, routes, vues)
docker compose exec app php artisan optimize:clear

# Formater le code (Laravel Pint)
docker compose exec app vendor/bin/pint

# Vérifier le style PHP sans modifier les fichiers, comme en CI
docker compose exec app vendor/bin/pint --test

# Lancer les tests PHP
docker compose exec app vendor/bin/phpunit

# Vérifier le lanceur navigateur hors ligne, sans Docker
bash tests/browser/run-test.sh

# Vérifier la sélection hors ligne avec Node.js et les dépendances npm déjà installées
node --test tests/browser/selection.test.js
```

## Avis npm sur les ressources jsDelivr

Depuis la racine, utiliser Node.js 20 sans installation de dépendances. Les deux premières
commandes fonctionnent hors ligne. Seule la troisième consulte le registre public npm.

```bash
node .github/scripts/audit-cdn.js --inventory
node --test .github/scripts/audit-cdn.test.js
node .github/scripts/audit-cdn.js --check
```

L’inventaire parcourt les fichiers `*.blade.php` sous `resources/views` et déduplique les couples
paquet/version des URL littérales `https://cdn.jsdelivr.net/npm/paquet@X.Y.Z/chemin` (y compris
`@scope/paquet`). Les trois composantes de la version doivent être des entiers compris entre
0 et `Number.MAX_SAFE_INTEGER`. Une référence jsDelivr détectée mais non reconnue arrête
l’inventaire avant toute requête (code 2), même si une autre URL est valide.

Sans guillemets, la lecture s’arrête au premier blanc, guillemet, accent grave, `<` ou `>`.
Les parenthèses font partie de la valeur, donc `pkg@1.2.3(bad)/a.js` est refusé.
Entre guillemets simples, doubles ou accents graves, une URL commençant par `https://`,
`http://` ou `//` doit finir juste avant le délimiteur fermant. Le script ignore les retours
chariot (CR), sauts de ligne (LF) et tabulations uniquement pour repérer le domaine.
Il refuse l’URL d’origine si l’hôte est ainsi scindé. Une mention de jsDelivr en fin de
phrase est ignorée. Cette recherche textuelle ne rend pas Blade, n’analyse pas le HTML
et ne reconstitue pas les URL dynamiques. Elle ne couvre ni les autres CDN ni les dépendances
transitives.

`--check` transmet uniquement ces couples au service groupé d’avis npm, sans identifiants,
redirection ni téléchargement de code. Chaque lot contient une seule version par paquet pour
attribuer les avis filtrés par npm. Le délai global est de 20 secondes. Le code 0 indique qu’aucun avis
n’a été renvoyé, 1 signale tout avis applicable et 2 une vérification incomplète
(inventaire vide ou invalide, registre indisponible ou réponse inexploitable).

Le script compare la version demandée aux plages `vulnerable_versions` réduites à une version
exacte ou à une seule borne (`<`, `<=`, `>` ou `>=`) au format `X.Y.Z`. Une contradiction ou une
plage manifestement invalide comme `???` donne le code 2. Pour les autres plages, il vérifie
la forme de chaque borne, y compris après un espace, un tiret séparé par des espaces ou
`||`. Chaque composante avant un éventuel suffixe contient des chiffres ou un seul joker
(`x`, `X` ou `*`). Ainsi, `1.2.x` est accepté, tandis que `1.2.3x`, `1.2.**` et
`>=1.0.0 <2.0.0X` donnent le code 2. Le script ne valide pas toute la syntaxe SemVer,
notamment celle des suffixes. Il laisse à npm le filtrage des plages partielles ou composées
comme `>=1.0.0 <1.2.4 || >=2.0.0 <2.1.0`.

La CI ne lance pas ce contrôle. Nous proposons un rapport quotidien indépendant de `gate`,
à soumettre au propriétaire avant toute activation. Intégrer la commande au job obligatoire `audit` sans traiter
ses codes de sortie ferait échouer `gate` aussi bien pour un avis que pour une panne du registre.

## Tests navigateur (Playwright + axe)

Les contrats de mise en page et d'accessibilité s'exécutent dans un navigateur réel.
Il n'y a pas d'étape de build front : `node_modules` sert uniquement à l'outillage de test.

Depuis la racine du dépôt, dans l'ordre (c'est celui du job CI) :

```bash
# 1. Préparer les dossiers runtime Laravel (ils doivent exister avant le montage du dépôt)
mkdir -p bootstrap/cache storage/framework/{cache/data,sessions,views} storage/logs

# 2. Construire l'image de développement et la taguer explicitement
docker build -f docker/php/Dockerfile -t 3omar-app:latest .

# 3. Installer les dépendances PHP de ce dépôt dans un volume dédié
docker run --rm -v "$PWD":/app -v 3omar_browser_vendor:/app/vendor -w /app \
  composer:2 composer install --no-interaction --ignore-platform-req=php

# 4. Servir le dépôt sur une instance locale dédiée (boucle locale uniquement).
#    Serveur PHP intégré plutôt que `php artisan serve` : ce dernier ne transmet
#    pas APP_KEY à ses processus. La clé est jetable et n'est écrite nulle part.
docker run -d --name 3omar-browser-app --entrypoint php \
  -v "$PWD":/var/www/html -v 3omar_browser_vendor:/var/www/html/vendor \
  -w /var/www/html/public -p 127.0.0.1:49222:8000 \
  -e APP_ENV=local -e APP_KEY="base64:$(head -c32 /dev/urandom | base64)" \
  -e APP_URL=http://127.0.0.1:49222 -e CACHE_STORE=array -e SESSION_DRIVER=file \
  -e PHP_CLI_SERVER_WORKERS=4 \
  3omar-app:latest -S 0.0.0.0:8000 -t /var/www/html/public \
  /var/www/html/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php

# 5. Installer les dépendances npm épinglées dans un volume dédié
docker run --rm -v "$PWD":/work -v 3omar_browser_node_modules:/work/node_modules -w /work \
  "$(tests/browser/image-playwright.sh)" npm ci

# 6. Lancer les contrats avec un seul worker par défaut
./tests/browser/run.sh

# Cibler un seul fichier ou un seul contrat
./tests/browser/run.sh tests/browser/contracts/result-responsive.spec.js
./tests/browser/run.sh tests/browser/contracts --grep "zoom 200"

# Accepter une évolution voulue du squelette de la page
./tests/browser/run.sh tests/browser/contracts/result-structure.spec.js --update-snapshots
```

`./tests/browser/run.sh`, `npm run test:browser` et `npm run test:browser:update`
sélectionnent uniquement les contrats, même avec un filtre large comme
`tests/browser`. Pour cibler un fichier avec npm, placer son chemin après `--`,
par exemple `npm run test:browser:update -- tests/browser/contracts/result-structure.spec.js`.
Les deux instantanés JSON restent dans `tests/browser/__structure__/result-structure.spec.js/`.

Pour régénérer les [neuf PNG de la page résultat](ux/122-result-layout/INVENTAIRE.md),
lancer `./tests/browser/run.sh tests/browser/captures` ou `npm run test:browser:captures`.
Le lanceur reconnaît `tests/browser/captures` en premier argument et transmet les
arguments suivants à Playwright. Par défaut, les PNG remplacent ceux de
`docs/ux/122-result-layout/`. `CAPTURE_DIR` change uniquement leur destination.
Avec le lanceur, utiliser un chemin vu depuis le conteneur. Cette commande
isole la capture d’impression dans le dossier temporaire `.output` du dépôt.

```bash
CAPTURE_DIR=/work/tests/browser/.output/impression ./tests/browser/run.sh tests/browser/captures --grep "capture 09"
```

Après `npm ci` et avant les contrats, seule la partie 1 du job navigateur exécute
`node --test tests/browser/selection.test.js`. Ce contrôle réutilise l’image Playwright
et le volume `node_modules` de l’étape 5. Il vérifie les tests sélectionnés par les
scripts npm avec `--list`, sans ouvrir de navigateur ni écrire de PNG.

Pour reproduire la répartition de la CI à l’étape 6, lancer
`CI=true ./tests/browser/run.sh tests/browser/contracts --workers=2 --shard=1/2`,
puis la même commande avec `--shard=2/2`. La CI exécute ces deux parties sur deux
machines. Dans chaque partie, deux workers se partagent les fichiers. Dans chaque fichier, les tests
restent séquentiels. Playwright ne relance aucun test en échec.

Le tag `3omar-app:latest` est celui que l'étape 4 lance : il est construit explicitement à
l'étape 2 et ne dépend ni du nom du dossier de clonage ni du nom d'image généré par
Compose (qui peut varier selon le projet, par exemple `autre-checkout-app`). Pour vérifier
le tag, quel que soit le nom du dossier :

```bash
docker image inspect 3omar-app:latest --format '{{.Id}} {{.RepoTags}}'
```

Une erreur `No such image` signifie que le tag est absent à cet instant : relancer l'étape 2.
Relancer aussi l'étape 2 après toute modification de `docker/php/` : le tag n'est jamais
reconstruit automatiquement.

Après les tests, retirer le serveur lancé à l’étape 4 avec `docker rm -f 3omar-browser-app`.
Pour une autre copie du dépôt, choisir un nom de conteneur, un port et des volumes
distincts au démarrage. Indiquer au lanceur les valeurs correspondantes dans
`APP_CONTAINER`, `BROWSER_BASE_URL` et `NODE_MODULES_VOLUME`.

`tests/browser/run.sh` refuse de démarrer tant qu'il n'a pas vérifié que le conteneur
applicatif monte bien **ce** dépôt : un contrat de mise en page exécuté contre une autre
copie du code ne prouve rien. Les versions de Playwright et d'axe sont figées par
`package-lock.json` et l'image Playwright est épinglée. Avant de lancer le navigateur,
le script compare les versions de `@playwright/test`, `playwright`, `playwright-core`,
`axe-core` et `@axe-core/playwright` installées dans le volume à celles du verrou.
Si un paquet manque ou ne correspond pas,
relancer le `npm ci` de l'étape 5 sur le volume indiqué (`NODE_MODULES_VOLUME` si
personnalisé). Le lanceur ne réinstalle rien implicitement.

Les deux jobs CI `Tests navigateur` rejouent ces étapes sur les PR qui dépassent le
[périmètre documentaire](../CONTRIBUTING.md#contrôles-exécutés-sur-une-pr),
à chaque push sur `main` et chaque jour. Chacun construit l’image de développement
`3omar-app:latest` avec `docker/php/Dockerfile`.
En cas d'échec, le rapport HTML et les traces sont publiés en artefact `rapport-navigateur`.
Chaque partie suffixe ses artefacts par son numéro, par exemple `preuves-exercice-1`.
Le contrat `exercice-parcours.spec.js` écrit ses captures de preuve dans
`tests/browser/.output/preuves-exercice/`, publiées à chaque exécution en artefact
`preuves-exercice` (7 jours), dont la page Confidentialité
(`*-06-confidentialite.png` en FR bureau, FR mobile et AR mobile RTL, #300).
Le contrat `trajectoire-ir.spec.js` y ajoute la trajectoire des barèmes de la page
Règles de calcul en mobile (`trajectoire-fr-mobile-390x844.png`,
`trajectoire-ar-rtl-mobile-390x844.png`, #349).
Ce dossier est vidé par Playwright au début de chaque run.
Une montée de version de Playwright change seulement `package.json` et `package-lock.json`.
`tests/browser/image-playwright.sh` en déduit l’image Docker pour le lanceur, ce guide et la CI.
Avant toute étape Docker, la CI vérifie la cohérence des versions avec
`node tests/browser/check-versions.js`. Ce contrôle fonctionne aussi en local
avec Node.js, sans installation npm.

→ Matrice de vérification, captures et principes : [UX.md](UX.md)

## Architecture

```
app/
  Http/Controllers/       Validation des entrées, orchestration HTTP
  Http/Middleware/        SetLocale — applique la langue de session
  Rules/                  CategorieFraisProSupportee : catégorie calculable dans l'exercice demandé
  Services/
    PayrollCalculatorService.php
                          calculer()           brut → net
                          resoudreDepuisNet()  net → brut (dichotomie)
    ExercicesFiscaux.php  Profils d’exercice, paramètres et provenance
    RetourNavigation.php  Validation et reconstruction des cibles de retour
config/
  payroll.php             Taux, plafonds, tranches IR, SMIG : source unique
  regles.php              Règles publiées : paramètres couverts, sources, date de vérification
  app.php                 Locales supportées, timezone
lang/{fr,en,ar,es}/
  ui.php                  Tous les messages d'interface
resources/views/
  layouts/app.blade.php   Layout principal (navbar, footer)
  calculator/             Formulaire (index) et résultat (result)
  documentation/          Page Règles de calcul, générée depuis config/payroll.php et config/regles.php
  home.blade.php          Page d'accueil
public/img/               Identité visuelle approuvée
docker/
  php/                    Dockerfile dev + php.ini + entrypoint
  nginx/                  Configuration Nginx dev
  release/                Image de production (Dockerfile, nginx, supervisor, entrypoint)
```

### Modifier une règle de paie

Dans [la configuration](../config/payroll.php), rattacher le barème IR, les frais professionnels et les charges de famille au profil `exercices.<année>` avec leur source. Un barème seul ne permet pas de calculer un bulletin. Les [profils fiscaux](CALCUL.md#exercices-fiscaux-281) précisent le statut du texte et les vérifications encore attendues.

Vérifier les limites et les arrondis dans [les tests unitaires](../tests/Unit/), puis contrôler les deux sens de calcul. Vérifier l’[exercice par défaut et le recalcul des anciens liens](../tests/Feature/ExerciceParDefautWebTest.php) ainsi que [l’API v1](API.md#exercice-fiscal-appliqué). Pour ouvrir un nouvel exercice, ajouter son profil complet, changer `exercice_defaut` puis retirer l’ancien : ses liens partagés sont alors recalculés avec un avis.

#### Garder la page publique à jour

[Le registre des règles](../config/regles.php) relie chaque paramètre du moteur à la règle qui le publie, à ses sources et à la date de leur dernière lecture. La page [Règles de calcul](https://3omar.ma/documentation) en découle. Les guides thématiques y lisent aussi leurs références : `GuideService::GUIDES` ne cite que les ancres des règles. [ReglesDePaieTest](../tests/Unit/ReglesDePaieTest.php) et le contrôle du contrat de l'API bloquent la CI dans ces cas :

| Changement | Ce que le test demande |
|---|---|
| Un paramètre change de valeur | Relire la source et les textes de la règle, puis mettre à jour `verifiee_le` et `empreinte`. Le message d'échec donne la nouvelle empreinte. |
| Un paramètre est ajouté | Le rattacher à une seule règle. |
| L'exercice par défaut change | Relire les sources de toutes les règles après la publication de la nouvelle loi. |
| L'API renvoie un nouveau champ | Le décrire dans `openapi.json` (contrôle de `OpenApiContractTest`). |
| Un taux, un montant ou une année est écrit dans un texte | Le remplacer par un paramètre lu dans la configuration. |

Ne jamais recopier l'empreinte sans avoir relu la source : la date affichée au public deviendrait fausse. Les tests ne voient pas un changement de calcul sans changement de paramètre. Dans ce cas, relire à la main les textes `ui.documentation.rules` dans les quatre langues, en particulier les « Bon à savoir » qui disent ce que le calculateur n'applique pas.

→ Formules et hypothèses détaillées : [CALCUL.md](CALCUL.md)  
→ Conventions de traduction : [I18N.md](I18N.md)
