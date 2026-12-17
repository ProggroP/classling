#!/usr/bin/env bash
# Checks from outside whether the protection rules on the server work (.htaccess, wrapper, locks).
# Usage: ./remote-check.sh [https://kurs.kark.org]
set -uo pipefail
U="${1:-https://kurs.kark.org}"
fehler=0

pruefe() { # description, expected status (regex), address, more curl arguments
    local was="$1" soll="$2" adresse="$3"; shift 3
    local ist
    ist=$(curl -s -o /dev/null -w '%{http_code}' "$@" "$adresse")
    if [[ "$ist" =~ ^($soll)$ ]]; then
        printf '  ok    %-55s %s\n' "$was" "$ist"
    else
        printf '  ERROR %-55s %s (expected %s)\n' "$was" "$ist" "$soll"
        fehler=1
    fi
}

echo "Checking $U"
pruefe "/ without login goes to the login page"          "302"      "$U/"
pruefe "old address /klasse/ redirects"                    "301"      "$U/klasse/"
pruefe "/class/ reachable"                              "200|302"  "$U/class/"
pruefe "setup.php locked without key"                "403|302"  "$U/class/setup.php"
pruefe "store.php refused without login"                "401"      "$U/store.php"
pruefe "store.php refused with a forged header"         "401"      "$U/store.php" -H "X-Classling-User: teacher-someone"
pruefe "original store-layerling.php not in web root"   "403|404"  "$U/store-layerling.php"
pruefe "other .php in the web root locked"              "403|404"  "$U/irgendwas.php"
pruefe "vendor/ not reachable"                          "403|404"  "$U/vendor/layerling-store.php"
pruefe "lang/ not reachable"                            "403|404"  "$U/lang/en.json"
pruefe "lib/ not reachable"                             "403|404"  "$U/lib/config.php"
pruefe "data/ not reachable"                           "403|404"  "$U/data/classling.sqlite"
pruefe "course material refused without login"         "302"      "$U/class/material.php?class=1&file=x.pdf"
pruefe "data/materials/ not reachable"                 "403|404"  "$U/data/materials/"
pruefe "../lib not reachable through the path"          "400|403|404"  "$U/../lib/config.php" --path-as-is
pruefe ".user.ini not readable"                         "403|404"  "$U/.user.ini"
pruefe ".htaccess not readable"                         "403|404"  "$U/.htaccess"
pruefe "directory listing off"                          "403|404"  "$U/_next/"
pruefe "layerling files are served"                     "200"      "$U/manifest.webmanifest"
pruefe "http redirects to https"                        "301|302|308"  "${U/https:/http:}/class/"

kopf=$(curl -sI "$U/class/" | tr -d '\r')
if grep -qi '^set-cookie: classling=.*secure' <<<"$kopf" || ! grep -qi '^set-cookie: classling=' <<<"$kopf"; then
    echo "  ok    session cookie only over HTTPS (secure)"
else
    echo "  ERROR session cookie without secure"; fehler=1
fi

[ $fehler -eq 0 ] && echo "All good." || echo "There are errors, see above."
exit $fehler
