# Déploiement

L’image de production regroupe PHP-FPM, Nginx et Supervisor. La [procédure de publication](../CONTRIBUTING.md#releases) distingue la release GitHub, l’image sur GHCR et le déploiement de l’instance.

## Démarrage rapide

### Préparer la clé une seule fois

**Instance existante.** Conserver son `APP_KEY` dans sa configuration privée. Ne pas régénérer la clé lors d’une mise à jour. Un changement de clé invalide les cookies chiffrés avec l’ancienne clé.

**Installation neuve.** Sur l’hôte, utiliser Bash et OpenSSL. Cet exemple crée un fichier privé hors du dépôt et refuse d’écraser un fichier existant. Garder une sauvegarde de la clé dans le gestionnaire de secrets de l’instance. Ne pas activer les traces du shell.

```bash
(
  set -euC
  umask 077
  mkdir -p "$HOME/.config/3omar"
  cle=$(openssl rand -base64 32)
  printf 'APP_KEY=base64:%s\n' "$cle" > "$HOME/.config/3omar/production.env"
)
```

En cas d’erreur, s’arrêter et vérifier la configuration. Le fichier contient une seule ligne. Ne pas capturer la sortie du démarrage de l’image pour générer la clé, car le script y écrit aussi des messages.

### Lancer l’image

Choisir un tag exact dans les [releases stables](https://github.com/Zakmaf/3omar/releases/latest) et vérifier la [publication de l’image](#tags-publiés-par-mode-de-release). Remplacer le tag d’exemple et le domaine. Ce premier lancement suppose un reverse proxy sur l’hôte qui termine HTTPS et joint le port local 8080. Avec un proxy en conteneur, utiliser le réseau Docker partagé et le port interne 80 comme décrit [plus bas](#reverse-proxy-traefik-nginx).

```bash
(
  set -eu
  version=v3.7.3  # Exemple à remplacer par le tag stable vérifié
  image="ghcr.io/zakmaf/3omar:$version"
  fichier="$HOME/.config/3omar/production.env"
  test -s "$fichier"
  docker pull "$image"
  docker run -d --name 3omar --env-file "$fichier" \
    -e APP_URL=https://votre-domaine.com \
    -p 127.0.0.1:8080:80 "$image"
)
```

Attendre l’état `healthy`, puis vérifier `/up` et `/api/v1/health`. Pour une mise à jour, recréer le conteneur avec l’image choisie et les paramètres existants via l’outil de déploiement habituel. Un redémarrage seul conserve la même image.

## Variables d'environnement

| Variable | Obligatoire | Description |
|----------|-------------|-------------|
| `APP_KEY` | Oui en production | Clé privée de 32 octets encodée en base64 avec le préfixe `base64:`. Sans clé fournie, le script génère une clé éphémère. |
| `APP_URL` | Recommandé | URL publique complète, ex : `https://3omar.ma`. Utilisée pour la génération des URL absolues et la cohérence des cookies. |
| `APP_DEBUG` | Non | `false` par défaut. Mettre à `true` uniquement pour déboguer — affiche les erreurs en clair. |

### Publicité retirée (#300)

L'application ne contient plus Google AdSense : ni script, ni emplacement, ni balise de vérification, ni autorisation publicitaire dans la `Content-Security-Policy`. La route `/ads.txt` n'existe plus et répond 404. Les variables `ADSENSE_ENABLED`, `ADSENSE_PUBLISHER_ID`, `ADSENSE_SLOT_HEADER` et `ADSENSE_SLOT_FOOTER` ne sont plus lues : une instance qui les définit encore peut les retirer, sans autre effet. Restent chargés depuis des CDN non publicitaires : Google Fonts (polices) et jsDelivr (Bootstrap, Bootstrap Icons, Chart.js, avec empreinte SRI).

## Tags disponibles

| Tag | Usage recommandé |
|-----|-----------------|
| `vX.Y.Z` | Stable précise à privilégier pour une instance. Le digest identifie l’image. |
| `vX.Y` ou `vX` | Dernière stable publiée sur la série correspondante |
| `latest` | Dernière stable publiée. Le tag mobile ne modifie pas un conteneur existant. |
| `vX.Y.Z-dev.N` ou `dev` | Pré-release précise ou dernière pré-release, réservée aux tests |

Le numéro inscrit dans les sources ou dans les notes préparatoires ne prouve pas qu’une image existe. Vérifier le tag et le résultat de [la publication](https://github.com/Zakmaf/3omar/actions/workflows/docker-release.yml) pour la version choisie.

### Tags publiés par mode de release

Le workflow `docker-release.yml` se déclenche uniquement sur une release GitHub publiée ; il n'a pas de déclenchement manuel (`workflow_dispatch`). Il refuse tout couple tag / type de release hors des deux modes suivants, avant de construire quoi que ce soit.

| Mode | Tag de release | Tags OCI publiés (même digest) | Tags OCI inchangés |
|------|----------------|--------------------------------|--------------------|
| Stable | `vX.Y.Z`, release non marquée pré-release | `vX.Y.Z`, `vX.Y`, `vX`, `latest` | `dev`, `X.Y.Z` (sans `v`) |
| Pré-release | `vX.Y.Z-dev.N`, release marquée pré-release | `vX.Y.Z-dev.N`, `dev` | `latest`, `vX`, `vX.Y`, `X.Y.Z-dev.N` (sans `v`) |

Un tag « inchangé » garde le digest qu'il avait avant la publication ; s'il n'existait pas, il doit toujours ne pas exister. Les formes sans `v` ne sont jamais publiées : `3.7.0-dev.1`, émis par erreur par la publication de `v3.7.0-dev.1`, est le défaut corrigé par #288.

À chaque push sur `main`, chaque jour et sur les PR qui suivent le [parcours complet](../CONTRIBUTING.md#contrôles-exécutés-sur-une-pr), la CI exécute deux contrôles sans publication :

- le job CI `Tags image release` rejoue la vraie `docker/metadata-action` avec la configuration lue dans `docker-release.yml`, pour une stable et deux pré-releases, et exige exactement les tags du tableau ;
- le job CI `Vérification post-publication des tags` exerce `.github/scripts/verifier-tags-image.sh` contre des registres locaux jetables : publications conformes et fautives des deux modes, chacune avec son code de sortie exact (0 conforme, 1 non conforme, 2 lecture impossible) ; vraie connexion refusée et vrai refus d'authentification, qui doivent sortir en 2 sans déclarer aucun tag absent ; enfin la chaîne réelle `docker/build-push-action` (mêmes versions que la publication, attestation de provenance par défaut) poussée vers le registre local et vérifiée avec le digest que l'action renvoie.

À chaque publication réelle, `docker-release.yml` appelle le même script : avant le push, il relève le digest des tags à préserver ; après le push, il relit `ghcr.io/zakmaf/3omar` et échoue si un tag publié manque ou ne porte pas le digest poussé, ou si un tag à préserver a changé (apparition comprise). Le résumé du run liste chaque tag, son digest et le verdict. Un registre illisible (authentification, réseau) fait échouer le script avec le code 2 et le message « Lecture du registre impossible » : il n'est jamais pris pour un tag absent. Un échec de la capture, avant le push, arrête le workflow sans rien publier. Un échec de la vérification survient après le push : l'image est publiée, l'écart de tags est à corriger par le propriétaire.

Vérification manuelle équivalente, après une pré-release (exemple : `v3.7.0-dev.2`, première pré-release publiée après #288) :

```bash
for t in v3.7.0-dev.2 dev latest v3 v3.7; do
  printf '%s ' "$t"; docker buildx imagetools inspect "ghcr.io/zakmaf/3omar:$t" --format '{{json .Manifest}}' | jq -r .digest
done
```

Pour une stable, contrôler le tag exact et ses trois alias. Ils doivent avoir le même digest au moment de la publication. Comparer aussi `dev` et le tag de la stable précédente aux digests relevés avant publication. L’exemple suppose Docker Buildx et jq.

```bash
(
  set -eo pipefail
  version=v3.7.3  # Exemple de stable publiée
  precedente=v3.7.2
  for t in "$version" "${version%.*}" "${version%%.*}" latest dev "$precedente"; do
    printf '%s ' "$t"
    docker buildx imagetools inspect "ghcr.io/zakmaf/3omar:$t" --format '{{json .Manifest}}' | jq -er .digest
  done
)
```

### Tag OCI et APP_VERSION

Ce sont deux contrats distincts :

- **Tag OCI** : nom sous lequel le registre expose une image. Plusieurs tags désignent le même digest, et les tags mobiles (`latest`, `vX`, `vX.Y`, `dev`) changent de digest au fil des releases. Seul le digest identifie une image.
- **`APP_VERSION`** : paramètre applicatif, la version que l'application annonce (pied de page, `version` de `/api/v1/health`). Le workflow la fixe au build à partir du nom du tag de release (`APP_VERSION=vX.Y.Z` ou `vX.Y.Z-dev.N`) ; hors release, la valeur par défaut de `config/app.php` s'applique, et une variable `APP_VERSION` passée au démarrage du conteneur la remplace.

L'une ne prouve pas l'autre : une image tirée par `latest` ou `dev` annonce la version avec laquelle elle a été construite, pas le nom du tag utilisé, et `APP_VERSION` peut être surchargée à l'exécution. Pour savoir quelle image tourne, comparer le digest du conteneur à celui du tag dans le registre ; `/api/v1/health` indique seulement la version déclarée.

## Reverse proxy (Traefik, Nginx…)

Le conteneur écoute sur le port **80**. Passer `APP_URL` avec le schéma `https://`.

### Adresse réelle et HTTPS

L'adresse du visiteur sert de clé aux limiteurs de débit (30 calculs et 60 appels API par minute). Elle ne doit donc jamais venir d'un en-tête que le client peut écrire lui-même.

Dans l'image de release, c'est le Nginx embarqué qui résout l'adresse réelle :

- Il lit `X-Forwarded-For` uniquement depuis les plages privées `10.0.0.0/8`, `172.16.0.0/12` et `192.168.0.0/16` (`set_real_ip_from` dans `docker/release/nginx.conf`).
- Il transmet `HTTPS=on` à PHP-FPM seulement si ce même pair privé annonce `X-Forwarded-Proto: https`. Un client public qui envoie cet en-tête n'est pas cru.
- Il redirige en `301` vers `https://` (même chemin, même chaîne de requête) toute requête dont ce même pair privé annonce `X-Forwarded-Proto: http`, c'est-à-dire une visite en HTTP simple derrière Cloudflare ou Traefik. Sans cet en-tête (accès direct en `http://localhost`, `HEALTHCHECK` de l'image), rien n'est redirigé. Un proxy qui remplacerait `X-Forwarded-Proto` par `http` sur une visite HTTPS ferait boucler la redirection : il doit transmettre le schéma d'origine, comme décrit ci-dessous.
- PHP-FPM reçoit l'adresse déjà résolue. Laravel n'a donc besoin de faire confiance à aucun proxy : **laisser `TRUSTED_PROXIES` vide**.

`TRUSTED_PROXIES` (liste d'adresses ou de plages CIDR séparées par des virgules) ne sert que si Laravel est placé directement derrière un proxy, sans le Nginx de l'image : pile de développement modifiée, hébergement PHP-FPM tiers. Exemple : `TRUSTED_PROXIES=172.18.0.0/16`. La valeur `*` (faire confiance au pair direct, quel qu'il soit) reste possible mais ne doit être posée que si ce pair ne peut pas être joint autrement. Ne jamais la combiner avec le Nginx de l'image : l'adresse du visiteur deviendrait alors falsifiable.

**Traefik seul** : rien à renseigner. Traefik est sur le réseau Docker (plage privée) et ajoute l'adresse du visiteur à `X-Forwarded-For`.

**Tunnel Cloudflare (`cloudflared`)** : rien à renseigner côté conteneur. Le réseau Cloudflare ajoute l'adresse du visiteur à `X-Forwarded-For` (après toute valeur envoyée par le client) et `cloudflared` la relaie depuis le réseau Docker, donc depuis une plage privée.

- `cloudflared` pointe directement sur le conteneur : le Nginx de l'image retrouve l'adresse du visiteur sans autre réglage.
- `cloudflared` passe par Traefik : Traefik doit faire confiance au réseau de `cloudflared` (`entryPoints.<nom>.forwardedHeaders.trustedIPs`, par exemple la plage du réseau Docker partagé). Sans ce réglage, Traefik remplace `X-Forwarded-For` par l'adresse de `cloudflared`, et tous les visiteurs partagent un seul compteur de débit.

Pour vérifier en production : dans `docker logs` du conteneur, la première colonne des logs d'accès doit montrer des adresses publiques variées, pas une adresse privée unique.

**Cloudflare en proxy classique (sans tunnel), puis Traefik** : le pair vu par Traefik est un nœud Cloudflare, donc une adresse publique. Il faut faire confiance aux plages Cloudflare publiées (https://www.cloudflare.com/ips/) côté Traefik, sans quoi le Nginx de l'image retient l'adresse du nœud Cloudflare comme adresse du visiteur.

Exemple minimal avec Traefik (labels sur le conteneur) :

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.3omar.rule=Host(`3omar.ma`)"
  - "traefik.http.routers.3omar.entrypoints=websecure"
  - "traefik.http.routers.3omar.tls.certresolver=letsencrypt"
  - "traefik.http.services.3omar.loadbalancer.server.port=80"
```

## En-têtes de sécurité

Deux sources, sans recouvrement :

- `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` et `Referrer-Policy` : posés une seule fois par le Nginx de l'image (`docker/release/nginx.conf`), sur les pages, l'API et les fichiers statiques. Les mêmes en-têtes émis par le middleware `SecurityHeaders` sont masqués (`fastcgi_hide_header`) pour ne pas être envoyés deux fois. Les valeurs Nginx doivent rester celles du middleware : `SecurityHeadersTest` le vérifie.
- `Referrer-Policy` est différenciée (#283, #295) : `no-referrer` sur les pages du calculateur (`/calculateur`, résultats, comparaison, et leurs redirections), dont l'URL porte les montants saisis, et sur le changement de langue (`/lang/...`), dont le paramètre `retour` peut porter l'adresse d'une simulation ; `strict-origin-when-cross-origin` partout ailleurs. Nginx choisit la valeur par une `map` sur `$request_uri` (URI d'origine, non réécrite vers `index.php`), reprend sinon la valeur du middleware, et à défaut la valeur éditoriale. La CI vérifie un seul en-tête et sa valeur sur l'image release. Un proxy placé devant l'image ne doit pas réécrire cet en-tête.
- `Content-Security-Policy` et, en HTTPS, `Strict-Transport-Security` : posés par le middleware `SecurityHeaders` sur les pages web.

Le job CI `Build image release` démarre l'image et échoue si l'un des trois en-têtes Nginx manque ou apparaît deux fois sur `/`, `/api/v1/health` ou une image de `public/img/`. Pour vérifier en production :

```bash
curl -sSI https://3omar.ma/ | grep -i -E "frame-options|referrer-policy|content-type-options"
```

Chaque en-tête doit apparaître une seule fois. Un proxy placé devant le conteneur (Traefik, Cloudflare) ne doit pas les ajouter à nouveau.

## Health check

Le conteneur embarque un `HEALTHCHECK` Docker via l'endpoint `/up` de Laravel :

- Intervalle : 30 s
- Période de grâce au démarrage : 30 s
- Tentatives : 3

`docker ps` affiche `(healthy)` dès que l'application répond. Traefik et les orchestrateurs peuvent s'appuyer sur ce statut pour ne pas router avant que le conteneur soit prêt.

## Journaux et confidentialité

Un lien de simulation contient les montants saisis, encodés mais lisibles. L'image les tient hors des journaux :

- **Accès.** Méthode, chemin demandé, statut, agent, état de PHP-FPM (`php=`) et durée en secondes. Ni chaîne de requête, ni référent.
- **Erreurs Nginx.** Niveau `crit`. Au niveau `error`, Nginx recopie la requête complète quand PHP-FPM ne répond pas. Une panne se lit dans le journal d'accès, avec un statut 502 ou 504 et `php=`, et dans les messages de Supervisor.
- **Erreurs PHP.** Les traces ne contiennent pas les arguments des fonctions (`zend.exception_ignore_args`).

Le job CI `Build image release` envoie un marqueur fictif, arrête PHP-FPM, puis vérifie que le marqueur n'apparaît nulle part. Un proxy placé devant le conteneur (Traefik, Cloudflare) tient ses propres journaux : y désactiver aussi la chaîne de requête.

## Déboguer en production

Les erreurs Laravel sont redirigées vers **stderr** et apparaissent directement dans `docker logs` :

```bash
docker logs 3omar
# ou en temps réel
docker logs -f 3omar
```

Pour voir l'erreur exacte sans accès aux logs, passer temporairement `APP_DEBUG=true` au redémarrage.
