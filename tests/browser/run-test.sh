#!/usr/bin/env bash
#
# Test hors ligne de tests/browser/run.sh (#329) : le vrai lanceur, avec docker
# et curl remplaces par des doublures en tete de PATH. Ni reseau, ni pile, ni
# operation Docker reelle. Les doublures ne repondent qu'aux appels attendus du
# lanceur ; tout autre appel est journalise et fait echouer le cas.
#
# Usage : bash tests/browser/run-test.sh
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
LANCEUR="${REPO_ROOT}/tests/browser/run.sh"

T="$(mktemp -d)"
nettoyer() {
    rm -f "${T}/work/package-lock.json" "${T}/work/tests/browser/check-installed-versions.js" \
        "${T}/work/node_modules/.bin/playwright" \
        "${T}/work/node_modules/"{@playwright/test,playwright,playwright-core,axe-core,@axe-core/playwright}/package.json
    rmdir "${T}/work/node_modules/"{.bin,@playwright/test,@playwright,playwright,playwright-core,axe-core,@axe-core/playwright,@axe-core} \
        "${T}/work/node_modules" "${T}/work/tests/browser" "${T}/work/tests" "${T}/work"
    rm -f "${T}/bin/docker" "${T}/bin/curl" \
        "${T}/j/runner" "${T}/j/curl" "${T}/j/inattendu" "${T}/j/stderr"
    rmdir "${T}/bin" "${T}/j" "${T}/autre-checkout" "${T}"
}
trap nettoyer EXIT
mkdir "${T}/bin" "${T}/j" "${T}/autre-checkout"

cat > "${T}/bin/docker" <<'DOUBLURE'
#!/usr/bin/env bash
nom=3omar-browser-app
id=0329cafe
montage_f='{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}'
case "$*" in
    "inspect -f {{.Id}} $nom") echo "${id}" ;;
    "inspect $nom") echo '[]' ;;  # lanceur d'origine uniquement (reference RED)
    "inspect -f {{.State.Running}} $id"|"inspect -f {{.State.Running}} $nom") echo true ;;
    "inspect -f $montage_f $id"|"inspect -f $montage_f $nom") printf '%s\n' "${FAUX_MONTAGE}" ;;
    "port $id 8000/tcp") echo "127.0.0.1:${FAUX_PORT}" ;;
    "run "*)
        shift
        volume=''
        unset CAPTURE_DIR
        while [ "$#" -gt 0 ]; do
            case "$1" in
                -v) case "$2" in *:/work/node_modules) volume="${2%:*}" ;; esac; shift 2 ;;
                --rm|--init) shift ;;
                -e) export "$2"; shift 2 ;;
                --label|--network|-w) shift 2 ;;
                *) shift; break ;; # image Playwright
            esac
        done
        if [ "${volume}" != "${FAUX_VOLUME}" ]; then
            echo "volume inattendu : ${volume}" >> "${FAUX_J}/inattendu"
            exit 97
        fi
        cd "${FAUX_TRAVAIL}" || exit 97
        "$@"
        ;;
    *)
        echo "$*" >> "${FAUX_J}/inattendu"
        echo "doublure docker : appel inattendu : $*" >&2
        exit 97
        ;;
esac
DOUBLURE

cat > "${T}/bin/curl" <<'DOUBLURE'
#!/usr/bin/env bash
echo "$*" >> "${FAUX_J}/curl"
printf '%s' "${FAUX_HTTP}"
DOUBLURE

chmod +x "${T}/bin/docker" "${T}/bin/curl"

echecs=0

# Le Docker simule execute la vraie commande du conteneur, avec un verrou
# copie, cinq manifestes de paquets et un faux binaire sans navigateur.
mkdir -p "${T}/work/tests/browser" "${T}/work/node_modules/"{.bin,@playwright/test,playwright,playwright-core,axe-core,@axe-core/playwright}
cp "${REPO_ROOT}/package-lock.json" "${T}/work/"
if [ -f "${REPO_ROOT}/tests/browser/check-installed-versions.js" ]; then
    cp "${REPO_ROOT}/tests/browser/check-installed-versions.js" "${T}/work/tests/browser/"
fi
cat > "${T}/work/node_modules/.bin/playwright" <<'DOUBLURE'
#!/usr/bin/env bash
# Une ligne par lancement. %q conserve les espaces dans chaque argument.
{ printf '%q ' "${CAPTURE_DIR:-}" "$@"; echo; } >> "${FAUX_J}/runner"
DOUBLURE
chmod +x "${T}/work/node_modules/.bin/playwright"

paquets_simules() {
    (cd "${T}/work" && node - "$1" <<'NODE'
const fs = require('node:fs');
const { packages } = require('./package-lock.json');
const mode = process.argv[2];
for (const name of ['@playwright/test', 'playwright', 'playwright-core', 'axe-core', '@axe-core/playwright']) {
    const dir = `node_modules/${name}`;
    const manifest = `${dir}/package.json`;
    if (mode === `absent:${name}`) {
        fs.rmSync(manifest, { force: true });
        continue;
    }
    const version = mode === `ancien:${name}` ? '0.0.0' : packages[dir].version;
    fs.writeFileSync(manifest, JSON.stringify({ version }));
}
NODE
    )
}

lignes() { if [ -f "$1" ]; then wc -l < "$1" | tr -d ' '; else echo 0; fi; }

# verifier <cas> <assertion> <obtenu> <attendu>
verifier() {
    [ "$3" = "$4" ] && return 0
    echecs=$((echecs + 1))
    echo "ECHEC [$1] $2 : attendu $4, obtenu $3" >&2
}

lancer() {
    local url="$1" port="$2" montage="$3" http="$4" volume="$5"
    shift 5
    rm -f "${T}/j/runner" "${T}/j/curl" "${T}/j/inattendu" "${T}/j/stderr"

    env -u APP_CONTAINER -u BROWSER_BASE_URL -u PLAYWRIGHT_IMAGE ${url:+"BROWSER_BASE_URL=${url}"} \
        NODE_MODULES_VOLUME="${volume}" FAUX_VOLUME="${volume}" FAUX_TRAVAIL="${T}/work" \
        PATH="${T}/bin:${PATH}" FAUX_J="${T}/j" \
        FAUX_MONTAGE="${montage}" FAUX_PORT="${port}" FAUX_HTTP="${http}" \
        bash "${LANCEUR}" "$@" > /dev/null 2> "${T}/j/stderr" < /dev/null
}

verifier_commande() {
    local nom="$1" config="$2"
    shift 2
    verifier "${nom}" commande "$(cat "${T}/j/runner")" \
        "$(printf '%q ' "${CAPTURE_DIR:-}" test "--config=tests/browser/${config}" "$@")"
}

# cas <nom> <url, vide = defaut> <port publie> <montage> <http> <code> <runner> <requetes http>
cas() {
    local nom="$1" code=0 refus=absent avant="${echecs}"
    local mode="${9:-conforme}" volume="${10:-3omar_browser_node_modules}"
    paquets_simules "${mode}"
    lancer "$2" "$3" "$4" "$5" "${volume}" tests/browser/contracts || code=$?

    verifier "${nom}" appels_docker_inattendus "$(lignes "${T}/j/inattendu")" 0
    verifier "${nom}" code_de_sortie "${code}" "$6"
    verifier "${nom}" lancements_runner "$(lignes "${T}/j/runner")" "$7"
    verifier "${nom}" requetes_http "$(lignes "${T}/j/curl")" "$8"
    if [ "$7" = 1 ]; then
        verifier_commande "${nom}" playwright.config.js tests/browser/contracts
    fi
    if [ "$7" = 0 ]; then
        grep -q '^ERREUR: ' "${T}/j/stderr" && refus=present
        verifier "${nom}" refus_explicite "${refus}" present
        if [ "${mode}" != conforme ]; then
            local diagnostic=absent
            if grep -qF "${volume}" "${T}/j/stderr" && grep -qF "${mode#*:}" "${T}/j/stderr" \
                && grep -qF 'npm ci' "${T}/j/stderr"; then
                diagnostic=present
            fi
            verifier "${nom}" diagnostic_dependances "${diagnostic}" present
        fi
    fi

    if [ "${echecs}" = "${avant}" ]; then
        echo "ok   [${nom}]"
    else
        sed "s/^/    [${nom}] /" "${T}/j/stderr" >&2
    fi
}

# 4922 est un prefixe de 49222 : un controle par sous-chaine l'accepterait a tort.
#   nom                          URL                       port   montage               http code runner http
cas concordant_defaut            ""                        49222 "${REPO_ROOT}"         200  0    1      1
cas concordant_port_personnalise "http://127.0.0.1:49333/" 49333 "${REPO_ROOT}"         200  0    1      1
cas autre_instance_200           "http://127.0.0.1:4922"   49222 "${REPO_ROOT}"         200  1    0      0
cas autre_instance_port_defaut   ""                        49333 "${REPO_ROOT}"         200  1    0      0
cas autre_checkout               ""                        49222 "${T}/autre-checkout"  200  1    0      0
cas http_503                     ""                        49222 "${REPO_ROOT}"         503  1    0      1

cas volume_personnalise          "" 49222 "${REPO_ROOT}" 200 0 1 1 conforme volume-local
cas playwright_core_ancien       "" 49222 "${REPO_ROOT}" 200 1 0 1 ancien:playwright-core volume-ancien
cas playwright_absent            "" 49222 "${REPO_ROOT}" 200 1 0 1 absent:playwright volume-incomplet
cas playwright_test_ancien       "" 49222 "${REPO_ROOT}" 200 1 0 1 ancien:@playwright/test volume-ancien
cas axe_core_absent              "" 49222 "${REPO_ROOT}" 200 1 0 1 absent:axe-core volume-incomplet
cas axe_core_ancien              "" 49222 "${REPO_ROOT}" 200 1 0 1 ancien:axe-core volume-ancien
cas axe_playwright_absent        "" 49222 "${REPO_ROOT}" 200 1 0 1 absent:@axe-core/playwright volume-incomplet
cas axe_playwright_ancien        "" 49222 "${REPO_ROOT}" 200 1 0 1 ancien:@axe-core/playwright volume-ancien

selection() {
    local nom="$1" config="$2" avant="${echecs}" code=0
    shift 2
    lancer "" 49222 "${REPO_ROOT}" 200 volume-local "$@" || code=$?
    verifier "${nom}" code_de_sortie "${code}" 0
    if [ "${config}" = playwright.captures.config.js ]; then
        shift
    fi
    verifier_commande "${nom}" "${config}" "$@"
    if [ "${echecs}" = "${avant}" ]; then
        echo "ok   [${nom}]"
    fi
}

paquets_simules conforme
unset CAPTURE_DIR
selection sans_argument playwright.config.js
CAPTURE_DIR=/work/autre selection filtre_large playwright.config.js --workers=2 tests/browser
selection valeur_option playwright.config.js --grep tests/browser/captures
selection fichier playwright.config.js tests/browser/contracts/result-structure.spec.js --update-snapshots
selection captures playwright.captures.config.js tests/browser/captures
CAPTURE_DIR="/work/autre dossier" selection captures_options playwright.captures.config.js tests/browser/captures --grep "capture 09"

if [ "${echecs}" -ne 0 ]; then
    echo "20 cas, ${echecs} assertion(s) en echec." >&2
    exit 1
fi
echo "20 cas, toutes les assertions passent."
