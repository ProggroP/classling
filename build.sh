#!/usr/bin/env bash
# Assembles public/: the layerling export at the root, our store.php in front of it, our app under /class/.
# Run from WSL or Linux:
#   ./build.sh                    copy only the app again (fast)
#   ./build.sh --editor [path]    also put the layerling export in again (default: the export in the clone)
set -euo pipefail
hier="$(cd "$(dirname "$0")" && pwd)"
ziel="$hier/public"

if [ "${1:-}" = "--editor" ] || [ ! -f "$ziel/index.html" ]; then
    export_dir="${2:-/mnt/c/dev/layerling/apps/web/.next-export}"
    [ -f "$export_dir/index.html" ] || { echo "No export in $export_dir" >&2; exit 1; }
    [ -f "$export_dir/store.php" ] || { echo "store.php missing in the export" >&2; exit 1; }
    rm -rf "$ziel"
    cp -r "$export_dir" "$ziel"
    # The original leaves the web root: called directly, it would bypass the wrapper.
    mkdir -p "$hier/vendor"
    mv "$ziel/store.php" "$hier/vendor/layerling-store.php"
    # The folder "store" next to store.php would be a second, unprotected storage: remove it.
    rm -rf "$ziel/store"
    # The export lies inside the clone it was built in, so git there names the version.
    tag="$(git -C "$export_dir" describe --tags 2>/dev/null || true)"
    git -C "$export_dir" log -1 --format="layerling ${tag:+$tag }%h %ci" > "$hier/vendor/LAYERLING_VERSION.txt" 2>/dev/null || true
    echo "layerling built in: $(cat "$hier/vendor/LAYERLING_VERSION.txt" 2>/dev/null)"
fi
# Our own version: the release tag, or tag + commits since + hash when built between releases.
c_version="$(git -C "$hier" describe --tags --match 'v[0-9]*' --dirty 2>/dev/null || true)"
git -C "$hier" log -1 --format="classling ${c_version:+$c_version }%h %ci" > "$hier/vendor/CLASSLING_VERSION.txt" 2>/dev/null || true
echo "classling version: ${c_version:-unknown}"
# Remove leftovers of older versions.
rm -f "$ziel/store-layerling.php" "$ziel/LAYERLING_VERSION.txt"
[ -f "$hier/vendor/layerling-store.php" ] || { echo "vendor/layerling-store.php missing: run ./build.sh --editor" >&2; exit 1; }

cp "$hier/app/store.php" "$ziel/store.php"
cp "$hier/server/index.php" "$ziel/index.php"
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

# lib/, data/, vendor/ and lang/ sit next to the web root; lock them in case they are ever reachable.
mkdir -p "$hier/data"
for d in lib data vendor lang; do
    printf 'Require all denied\n' > "$hier/$d/.htaccess"
done

php "$hier/tools/i18n-check.php" | tail -1
for f in "$ziel/store.php" "$ziel/index.php" "$ziel"/class/*.php "$hier"/lib/*.php; do
    php -l "$f" > /dev/null || exit 1
done
echo "App built, PHP syntax OK."
