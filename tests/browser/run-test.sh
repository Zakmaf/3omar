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
    "run "*) echo "$*" >> "${FAUX_J}/runner" ;;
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

lignes() { if [ -f "$1" ]; then wc -l < "$1" | tr -d ' '; else echo 0; fi; }

# verifier <cas> <assertion> <obtenu> <attendu>
verifier() {
    [ "$3" = "$4" ] && return 0
    echecs=$((echecs + 1))
    echo "ECHEC [$1] $2 : attendu $4, obtenu $3" >&2
}

# cas <nom> <url, vide = defaut> <port publie> <montage> <http> <code> <runner> <requetes http>
cas() {
    local nom="$1" url="$2" port="$3" montage="$4" http="$5" code refus=absent avant="${echecs}"
    rm -f "${T}/j/runner" "${T}/j/curl" "${T}/j/inattendu" "${T}/j/stderr"

    set +e
    env -u APP_CONTAINER -u BROWSER_BASE_URL ${url:+"BROWSER_BASE_URL=${url}"} \
        PATH="${T}/bin:${PATH}" FAUX_J="${T}/j" \
        FAUX_MONTAGE="${montage}" FAUX_PORT="${port}" FAUX_HTTP="${http}" \
        bash "${LANCEUR}" tests/browser/contracts > /dev/null 2> "${T}/j/stderr" < /dev/null
    code=$?
    set -e

    verifier "${nom}" appels_docker_inattendus "$(lignes "${T}/j/inattendu")" 0
    verifier "${nom}" code_de_sortie "${code}" "$6"
    verifier "${nom}" lancements_runner "$(lignes "${T}/j/runner")" "$7"
    verifier "${nom}" requetes_http "$(lignes "${T}/j/curl")" "$8"
    if [ "$7" = 0 ]; then
        grep -q '^ERREUR: ' "${T}/j/stderr" && refus=present
        verifier "${nom}" refus_explicite "${refus}" present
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

if [ "${echecs}" -ne 0 ]; then
    echo "6 cas, ${echecs} assertion(s) en echec." >&2
    exit 1
fi
echo "6 cas, toutes les assertions passent."
