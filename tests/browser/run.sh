#!/usr/bin/env bash
#
# Lance la suite navigateur dans le conteneur Playwright epingle.
#
# Le script refuse de demarrer tant qu'il n'a pas verifie que le conteneur
# applicatif sert bien CE depot : un test de mise en page execute contre une
# autre copie du code ne prouve rien.
#
# Variables surchargeables :
#   APP_CONTAINER          conteneur qui sert l'application   (defaut 3omar-browser-app)
#   BROWSER_BASE_URL       URL de l'application               (defaut http://127.0.0.1:49222)
#                          forme exigee http://127.0.0.1:<port>, port publie par
#                          APP_CONTAINER pour son 8000/tcp
#   PLAYWRIGHT_IMAGE       image Playwright (defaut : version de package.json)
#   NODE_MODULES_VOLUME    volume docker des dependances npm
#   CAPTURE_DIR            sortie des captures, chemin vu depuis le conteneur (/work/...)
#
# Seul le premier argument tests/browser/captures demande les PNG durables.
# Les autres arguments sont transmis a `playwright test`.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
APP_CONTAINER="${APP_CONTAINER:-3omar-browser-app}"
BROWSER_BASE_URL="${BROWSER_BASE_URL:-http://127.0.0.1:49222}"
PLAYWRIGHT_IMAGE="${PLAYWRIGHT_IMAGE:-$("${REPO_ROOT}/tests/browser/image-playwright.sh")}"
NODE_MODULES_VOLUME="${NODE_MODULES_VOLUME:-3omar_browser_node_modules}"

fail() { echo "ERREUR: $*" >&2; exit 1; }

# 0. L'URL doit viser la boucle locale IPv4 avec un port explicite. Une seule
#    barre finale est toleree et retiree.
BROWSER_BASE_URL="${BROWSER_BASE_URL%/}"
[[ "${BROWSER_BASE_URL}" =~ ^http://127\.0\.0\.1:([0-9]{1,5})$ ]] \
    || fail "BROWSER_BASE_URL=${BROWSER_BASE_URL} : forme attendue http://127.0.0.1:<port>."
BROWSER_PORT="${BASH_REMATCH[1]}"

# 1. Le conteneur applicatif doit exister et tourner. Toutes les verifications
#    suivantes portent sur ce meme identifiant, pas sur un nom reattribuable.
APP_ID="$(docker inspect -f '{{.Id}}' "${APP_CONTAINER}" 2>/dev/null)" \
    || fail "conteneur ${APP_CONTAINER} introuvable. Voir docs/DEVELOPPEMENT.md, section \"Tests navigateur\"."
[ -n "${APP_ID}" ] || fail "conteneur ${APP_CONTAINER} sans identifiant."

[ "$(docker inspect -f '{{.State.Running}}' "${APP_ID}")" = "true" ] \
    || fail "conteneur ${APP_CONTAINER} arrete."

# 2. Il doit monter CE depot, et pas une autre copie du code.
MOUNT_SOURCE="$(docker inspect -f \
    '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}' \
    "${APP_ID}")"

[ "${MOUNT_SOURCE}" = "${REPO_ROOT}" ] \
    || fail "le conteneur ${APP_CONTAINER} sert ${MOUNT_SOURCE:-<rien>} alors que ce depot est ${REPO_ROOT}."

# 3. L'URL doit arriver sur CE conteneur : sa publication de 8000/tcp doit
#    contenir exactement 127.0.0.1:<port de l'URL>. Sinon, une autre instance
#    locale repondrait a sa place.
PUBLICATION="$(docker port "${APP_ID}" 8000/tcp 2>/dev/null || true)"
grep -qxF "127.0.0.1:${BROWSER_PORT}" <<< "${PUBLICATION}" \
    || fail "${BROWSER_BASE_URL} ne correspond pas au conteneur ${APP_CONTAINER}, dont 8000/tcp est publie sur ${PUBLICATION:-<rien>}."

# 4. L'application doit repondre.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' "${BROWSER_BASE_URL}/calculateur" || true)"
[ "${STATUS}" = "200" ] \
    || fail "${BROWSER_BASE_URL}/calculateur a repondu ${STATUS} au lieu de 200."

echo "Depot        : ${REPO_ROOT}"
echo "Application  : ${BROWSER_BASE_URL} (conteneur ${APP_CONTAINER})"
echo "Navigateur   : ${PLAYWRIGHT_IMAGE}"
echo

CONFIG=tests/browser/playwright.config.js
if [[ "${1:-}" == tests/browser/captures ]]; then
    CONFIG=tests/browser/playwright.captures.config.js
    shift
fi

# 5. Vérifier les paquets dans le volume réellement utilisé, puis lancer le
#    binaire local dans le même conteneur (jamais de téléchargement npx).
exec docker run --rm --init --network host \
    --label owner=3omar-browser \
    -e BROWSER_BASE_URL="${BROWSER_BASE_URL}" \
    -e CAPTURE_DIR="${CAPTURE_DIR:-}" \
    -e CI="${CI:-}" \
    -v "${REPO_ROOT}":/work \
    -v "${NODE_MODULES_VOLUME}":/work/node_modules \
    -w /work \
    "${PLAYWRIGHT_IMAGE}" \
    bash -c '
        node tests/browser/check-installed-versions.js "$1" || exit $?
        shift
        exec ./node_modules/.bin/playwright test "$@"
    ' run-playwright "${NODE_MODULES_VOLUME}" --config="${CONFIG}" "$@"
