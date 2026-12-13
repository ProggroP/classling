#!/usr/bin/env bash
# Baut public/ zusammen: layerling-Export an der Wurzel, davor unser store.php, unsere App unter /class/.
# Aufruf aus WSL:
#   ./bauen.sh                    nur die App neu kopieren (schnell)
#   ./bauen.sh --editor [pfad]    auch den layerling-Export neu einbauen (Standard: Export im Klon)
set -euo pipefail
hier="$(cd "$(dirname "$0")" && pwd)"
ziel="$hier/public"

if [ "${1:-}" = "--editor" ] || [ ! -f "$ziel/index.html" ]; then
    export_dir="${2:-/mnt/c/dev/layerling/apps/web/.next-export}"
    [ -f "$export_dir/index.html" ] || { echo "Kein Export in $export_dir" >&2; exit 1; }
    [ -f "$export_dir/store.php" ] || { echo "store.php fehlt im Export" >&2; exit 1; }
    rm -rf "$ziel"
    cp -r "$export_dir" "$ziel"
    # Das Original kommt aus dem Webroot: direkt aufgerufen umginge es den Wrapper.
    mkdir -p "$hier/vendor"
    mv "$ziel/store.php" "$hier/vendor/layerling-store.php"
    # Der Ordner "store" neben store.php wäre ein zweiter, ungeschützter Speicher: weg damit.
    rm -rf "$ziel/store"
    git -C /mnt/c/dev/layerling log -1 --format='layerling %h %ci' > "$hier/vendor/LAYERLING_VERSION.txt" 2>/dev/null || true
    echo "layerling eingebaut: $(cat "$hier/vendor/LAYERLING_VERSION.txt" 2>/dev/null)"
fi
# Reste älterer Stände entfernen.
rm -f "$ziel/store-layerling.php" "$ziel/LAYERLING_VERSION.txt"
[ -f "$hier/vendor/layerling-store.php" ] || { echo "vendor/layerling-store.php fehlt: ./bauen.sh --editor" >&2; exit 1; }

cp "$hier/app/store.php" "$ziel/store.php"
cp "$hier/server/public.htaccess" "$ziel/.htaccess"
cp "$hier/server/user.ini" "$ziel/.user.ini"
rm -rf "$ziel/class" "$ziel/klasse"
mkdir -p "$ziel/class"
for f in "$hier"/app/*; do
    [ "$(basename "$f")" = "store.php" ] && continue
    cp "$f" "$ziel/class/"
done
cp "$hier/server/class.htaccess" "$ziel/class/.htaccess"
cp "$hier/server/user.ini" "$ziel/class/.user.ini"

# lib/, data/, vendor/ und lang/ liegen neben dem Webroot; falls doch einmal erreichbar, sperren.
mkdir -p "$hier/data"
for d in lib data vendor lang; do
    printf 'Require all denied\n' > "$hier/$d/.htaccess"
done

php "$hier/tools/i18n-check.php" | tail -1
for f in "$ziel/store.php" "$ziel"/class/*.php "$hier"/lib/*.php; do
    php -l "$f" > /dev/null || exit 1
done
echo "App eingebaut, PHP-Syntax in Ordnung."
