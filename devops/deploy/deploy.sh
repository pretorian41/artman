#!/usr/bin/env bash
# Deploy a specific image version on the server.
#   ./deploy.sh <image-tag>
#
# Expects in the current directory: compose.yaml, compose.prod.yaml, .env.prod
# (see devops/deploy/.env.prod.example in the repository). The previous successful tag is saved
# to .previous_tag for rollback.
set -euo pipefail

TAG="${1:?Usage: $0 <image-tag>}"
cd "$(dirname "$0")"

ENV_FILE=.env.prod
[ -f "$ENV_FILE" ] || { echo "Missing $ENV_FILE" >&2; exit 1; }
SERVER_NAME="$(grep -E '^SERVER_NAME=' "$ENV_FILE" | cut -d= -f2-)"

export IMAGE_TAG="$TAG"
DC=(docker compose --env-file "$ENV_FILE" -f compose.yaml -f compose.prod.yaml)

CURRENT_TAG="$(cat .deployed_tag 2>/dev/null || true)"

log() { echo "[deploy $(date -u +%FT%TZ)] $*"; }

health_check() {
    for _ in $(seq 1 30); do
        if curl -fsS --max-time 5 "https://${SERVER_NAME}/health" >/dev/null; then
            return 0
        fi
        sleep 2
    done
    return 1
}

# Directory for the backup sftp repository's ssh key (mounted into the backup container).
mkdir -p backup-ssh && chmod 700 backup-ssh

log "Pulling images for tag ${TAG}"
"${DC[@]}" pull php web backup

log "Starting database"
"${DC[@]}" up -d --wait database

log "Running Doctrine migrations"
"${DC[@]}" run --rm --no-deps php php bin/console doctrine:migrations:migrate \
    --no-interaction --allow-no-migration --all-or-nothing

# Workers receive SIGTERM and finish the current message before replacement (stop_grace_period).
log "Recreating containers"
"${DC[@]}" up -d --wait --remove-orphans

# Idempotent: queues WebP variants only for photos that do not have them yet (new workers process them).
log "Queueing missing image variants"
"${DC[@]}" exec -T php php bin/console app:media:generate-variants --no-interaction || log "Image variants were not queued (non-fatal)"

log "Health check https://${SERVER_NAME}/health"
if health_check; then
    [ -n "$CURRENT_TAG" ] && [ "$CURRENT_TAG" != "$TAG" ] && echo "$CURRENT_TAG" > .previous_tag
    echo "$TAG" > .deployed_tag
    log "Deployed ${TAG}"
    docker image prune -f >/dev/null || true
    exit 0
fi

log "Health check FAILED for ${TAG}"
if [ -n "$CURRENT_TAG" ] && [ "$CURRENT_TAG" != "$TAG" ]; then
    log "Rolling back to ${CURRENT_TAG} (database migrations are not rolled back automatically)"
    export IMAGE_TAG="$CURRENT_TAG"
    "${DC[@]}" up -d --wait --remove-orphans || true
fi
exit 1
