#!/bin/sh
set -e

# Local photo storage directories (persistent volume).
for dir in originals optimized thumbnails; do
    mkdir -p "${MEDIA_STORAGE_DIR}/${dir}"
done

if [ "$(id -u)" = "0" ]; then
    chown www-data:www-data "${MEDIA_STORAGE_DIR}" "${MEDIA_STORAGE_DIR}"/originals "${MEDIA_STORAGE_DIR}"/optimized "${MEDIA_STORAGE_DIR}"/thumbnails
    mkdir -p var/cache var/log
    setfacl -R -m u:www-data:rwX -m u:"$(whoami)":rwX var 2>/dev/null || true
    setfacl -dR -m u:www-data:rwX -m u:"$(whoami)":rwX var 2>/dev/null || true
fi

# Long-running console processes (worker, scheduler) run as www-data.
if [ "$1" = "php" ] && [ "$(id -u)" = "0" ]; then
    exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
fi

exec "$@"
