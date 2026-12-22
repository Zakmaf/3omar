#!/usr/bin/env bash
#
# Affiche l'image Playwright qui correspond à la version de @playwright/test
# épinglée dans package.json. Seule source de cette version pour run.sh, la CI
# et docs/DEVELOPPEMENT.md : une montée Dependabot met tout à jour (#397).
# sed plutôt que node : le poste local n'a besoin que de Docker.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
VERSION="$(sed -nE 's/^ *"@playwright\/test": "([0-9]+\.[0-9]+\.[0-9]+)",?$/\1/p' "${REPO_ROOT}/package.json")"

[[ "${VERSION}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || {
    echo "ERREUR: version exacte de @playwright/test introuvable dans package.json." >&2
    exit 1
}
echo "mcr.microsoft.com/playwright:v${VERSION}-noble"
