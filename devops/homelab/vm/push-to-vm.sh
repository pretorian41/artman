#!/usr/bin/env bash
# Stages 3–4. From your WORKSTATION (repository root): prepare the VM and upload the application config.
#   devops/homelab/vm/push-to-vm.sh [path/to/.env.prod]
#
# 1. copies devops/homelab/vm/* to the VM and runs bootstrap.sh (Docker, swap, updates, DDNS timer units);
# 2. uploads compose.yaml, compose.prod.yaml, deploy.sh, rollback.sh to $DEPLOY_PATH;
# 3. if a .env.prod is given — uploads it (chmod 600); with CF_DDNS=yes (dynamic IP) also writes
#    /etc/artman/ddns.env from its CLOUDFLARE_API_TOKEN and enables the DDNS timer, otherwise disables it.
#    Secrets go over SSH stdin, never as command arguments.
set -euo pipefail
# shellcheck source=lib.sh
source "$(dirname "$0")/../lib.sh"
load_env
require VM_IP VM_USER DEPLOY_PATH DOMAIN CF_ZONE_NAME
need_cmd ssh scp

ENV_PROD="${1:-}"
REPO_ROOT="$(cd "$HOMELAB_DIR/../.." && pwd)"
TARGET="${VM_USER}@${VM_IP}"
SSH=(ssh -o StrictHostKeyChecking=accept-new "$TARGET")
REMOTE_TMP=/tmp/artman-homelab

log "Uploading bootstrap scripts to $TARGET"
"${SSH[@]}" "rm -rf $REMOTE_TMP && mkdir -p $REMOTE_TMP"
scp -q "$HOMELAB_DIR"/vm/bootstrap.sh "$HOMELAB_DIR"/vm/cf-ddns.sh \
    "$HOMELAB_DIR"/vm/artman-cf-ddns.service "$HOMELAB_DIR"/vm/artman-cf-ddns.timer \
    "$TARGET:$REMOTE_TMP/"

archive_path=""
[ -n "${PHOTO_ARCHIVE_HOST_PATH:-}" ] && archive_path="${PHOTO_ARCHIVE_VM_PATH:-/srv/photo-archive}"

if [ -n "$ENV_PROD" ]; then
    [ -f "$ENV_PROD" ] || die "File not found: $ENV_PROD"
    cf_token="$(grep -E '^CLOUDFLARE_API_TOKEN=' "$ENV_PROD" | cut -d= -f2- || true)"
    [ -n "$cf_token" ] || die "CLOUDFLARE_API_TOKEN is empty in $ENV_PROD"
    env_server_name="$(grep -E '^SERVER_NAME=' "$ENV_PROD" | cut -d= -f2- || true)"
    [ "$env_server_name" = "$DOMAIN" ] || die "SERVER_NAME in $ENV_PROD ($env_server_name) != DOMAIN ($DOMAIN)"
    env_aliases="$(grep -E '^SERVER_ALIASES=' "$ENV_PROD" | cut -d= -f2- || true)"
    [ "$env_aliases" = "${DOMAIN_ALIASES:-}" ] \
        || die "SERVER_ALIASES in $ENV_PROD ($env_aliases) != DOMAIN_ALIASES (${DOMAIN_ALIASES:-})"
fi

log "Running bootstrap.sh on the VM (a few minutes on the first run)"
"${SSH[@]}" "sudo bash $REMOTE_TMP/bootstrap.sh '$VM_USER' '$DEPLOY_PATH' '$archive_path'"

log "Uploading compose files and deploy scripts to $DEPLOY_PATH"
scp -q "$REPO_ROOT/devops/compose.yaml" "$REPO_ROOT/devops/compose.prod.yaml" \
    "$REPO_ROOT/devops/deploy/deploy.sh" "$REPO_ROOT/devops/deploy/rollback.sh" \
    "$TARGET:$DEPLOY_PATH/"
"${SSH[@]}" "chmod 755 '$DEPLOY_PATH/deploy.sh' '$DEPLOY_PATH/rollback.sh'"

if [ -n "$ENV_PROD" ]; then
    log "Uploading .env.prod (chmod 600)"
    "${SSH[@]}" "umask 077 && cat > '$DEPLOY_PATH/.env.prod'" < "$ENV_PROD"

    if [ "${CF_DDNS:-no}" = yes ]; then
        log "Writing /etc/artman/ddns.env and enabling the DDNS timer (dynamic IP)"
        printf 'CF_API_TOKEN=%s\nCF_ZONE_NAME=%s\nCF_RECORDS="%s"\n' "$cf_token" "$CF_ZONE_NAME" "$DOMAIN" \
            | "${SSH[@]}" "sudo install -m 600 /dev/stdin /etc/artman/ddns.env \
                && sudo systemctl enable --now artman-cf-ddns.timer \
                && sudo systemctl start artman-cf-ddns.service \
                && sudo journalctl -u artman-cf-ddns.service -n 5 --no-pager"
    else
        log "Static IP (CF_DDNS=no): DDNS timer disabled, the A record is set once by cloudflare/setup-zone.sh"
        "${SSH[@]}" "sudo systemctl disable --now artman-cf-ddns.timer >/dev/null 2>&1 || true"
    fi
else
    warn "No .env.prod given: upload it later — devops/homelab/vm/push-to-vm.sh path/to/.env.prod"
fi

"${SSH[@]}" "rm -rf $REMOTE_TMP"
log "VM is ready. Next: Cloudflare (cloudflare/setup-zone.sh) and MikroTik (mikrotik/render-rsc.sh)"
