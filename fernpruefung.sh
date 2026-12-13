#!/usr/bin/env bash
# Prüft von außen, ob die Schutzregeln auf dem Server greifen (.htaccess, Wrapper, Sperren).
# Aufruf: ./fernpruefung.sh [https://kurs.kark.org]
set -uo pipefail
U="${1:-https://kurs.kark.org}"
fehler=0

pruefe() { # Beschreibung, erwarteter Status (Regex), Adresse, weitere curl-Argumente
    local was="$1" soll="$2" adresse="$3"; shift 3
    local ist
    ist=$(curl -s -o /dev/null -w '%{http_code}' "$@" "$adresse")
    if [[ "$ist" =~ ^($soll)$ ]]; then
        printf '  ok    %-55s %s\n' "$was" "$ist"
    else
        printf '  FEHLER %-54s %s (erwartet %s)\n' "$was" "$ist" "$soll"
        fehler=1
    fi
}

echo "Prüfe $U"
pruefe "/ ohne Anmeldung leitet zur Anmeldung"           "302"      "$U/"
pruefe "alte Adresse /klasse/ leitet weiter"               "301"      "$U/klasse/"
pruefe "/class/ erreichbar"                             "200|302"  "$U/class/"
pruefe "setup.php ohne Schlüssel gesperrt"           "403|302"  "$U/class/setup.php"
pruefe "store.php ohne Anmeldung abgewiesen"             "401"      "$U/store.php"
pruefe "store.php mit gefälschtem Header abgewiesen"     "401"      "$U/store.php" -H "X-Classling-User: lehrer-axel"
pruefe "Original store-layerling.php nicht im Webroot"   "403|404"  "$U/store-layerling.php"
pruefe "anderes .php im Webroot gesperrt"                "403|404"  "$U/irgendwas.php"
pruefe "vendor/ nicht erreichbar"                        "403|404"  "$U/vendor/layerling-store.php"
pruefe "lang/ nicht erreichbar"                          "403|404"  "$U/lang/en.json"
pruefe "lib/ nicht erreichbar"                           "403|404"  "$U/lib/config.php"
pruefe "data/ nicht erreichbar"                         "403|404"  "$U/data/classling.sqlite"
pruefe "../lib über den Pfad nicht erreichbar"           "400|403|404"  "$U/../lib/config.php" --path-as-is
pruefe ".user.ini nicht lesbar"                          "403|404"  "$U/.user.ini"
pruefe ".htaccess nicht lesbar"                          "403|404"  "$U/.htaccess"
pruefe "Verzeichnisliste aus"                            "403|404"  "$U/_next/"
pruefe "layerling-Dateien kommen an"                     "200"      "$U/manifest.webmanifest"
pruefe "http leitet auf https"                           "301|302|308"  "${U/https:/http:}/class/"

kopf=$(curl -sI "$U/class/" | tr -d '\r')
if grep -qi '^set-cookie: classling=.*secure' <<<"$kopf" || ! grep -qi '^set-cookie: classling=' <<<"$kopf"; then
    echo "  ok    Sitzungs-Cookie nur über HTTPS (secure)"
else
    echo "  FEHLER Sitzungs-Cookie ohne secure"; fehler=1
fi

[ $fehler -eq 0 ] && echo "Alles in Ordnung." || echo "Es gibt Fehler, siehe oben."
exit $fehler
