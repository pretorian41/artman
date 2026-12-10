#!/usr/bin/env bash
# Stage 6. Generate the RouterOS script and (optionally) apply it to the MikroTik router.
#   devops/homelab/mikrotik/render-rsc.sh                     # only writes mikrotik/out/artman.rsc
#   devops/homelab/mikrotik/render-rsc.sh admin@192.168.88.1  # + uploads over SSH and imports it
#
# Requires RouterOS 7.x with SSH enabled for the LAN (IP → Services → ssh).
set -euo pipefail
# shellcheck source=lib.sh
source "$(dirname "$0")/../lib.sh"
load_env
require VM_IP MT_WAN_LIST MT_PUBLIC_PORT

ROUTER="${1:-}"
TPL="$HOMELAB_DIR/mikrotik/artman.rsc.tpl"
OUT_DIR="$HOMELAB_DIR/mikrotik/out"
OUT="$OUT_DIR/artman.rsc"

[[ "$VM_IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || die "Invalid VM_IP: $VM_IP"
[[ "$MT_PUBLIC_PORT" =~ ^[0-9]+$ ]] || die "Invalid MT_PUBLIC_PORT: $MT_PUBLIC_PORT"
case "$MT_PUBLIC_PORT" in
    443|2053|2083|2087|2096|8443) ;;
    *) die "Cloudflare proxies HTTPS only to ports 443, 2053, 2083, 2087, 2096, 8443";;
esac
if [ "$MT_PUBLIC_PORT" != 443 ]; then
    warn "Port $MT_PUBLIC_PORT: add a Cloudflare Origin Rule (destination port $MT_PUBLIC_PORT) in the dashboard"
fi

mkdir -p "$OUT_DIR"
sed -e "s|@VM_IP@|${VM_IP}|g" \
    -e "s|@WAN_LIST@|${MT_WAN_LIST}|g" \
    -e "s|@PUBLIC_PORT@|${MT_PUBLIC_PORT}|g" \
    "$TPL" > "$OUT"
grep -q '@[A-Z_]*@' "$OUT" && die "Unreplaced placeholders in $OUT"
log "Generated $OUT"

if [ -z "$ROUTER" ]; then
    cat <<EOF

Apply manually:
  scp $OUT admin@<router>:artman.rsc
  ssh admin@<router> "/import file-name=artman.rsc verbose=yes"
or via WinBox: Files → upload artman.rsc, then in Terminal: /import file-name=artman.rsc verbose=yes
EOF
    exit 0
fi

need_cmd ssh scp
log "Uploading to $ROUTER"
scp -q "$OUT" "$ROUTER:artman.rsc"
log "Importing (verbose)"
ssh "$ROUTER" "/import file-name=artman.rsc verbose=yes"
log "Check: ssh $ROUTER '/ip firewall nat print where comment~\"artman\"'"
