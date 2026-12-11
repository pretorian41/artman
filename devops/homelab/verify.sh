#!/usr/bin/env bash
# Stage 8. End-to-end check of the deployment (run from a machine in the home LAN).
#   devops/homelab/verify.sh
#
# Checks: DNS goes through Cloudflare, http -> https redirect, edge certificate, /health,
# origin certificate on the VM (Let's Encrypt, days until expiry). Exit code 1 if anything failed.
set -uo pipefail
# shellcheck source=lib.sh
source "$(dirname "$0")/lib.sh"
load_env
require DOMAIN VM_IP
need_cmd curl openssl

failed=0
ok()   { printf '  \033[32m✔\033[0m %s\n' "$*"; }
fail() { printf '  \033[31m✘\033[0m %s\n' "$*"; failed=1; }

# Prints "issuer|notAfter" of the certificate served at host:port for SNI $DOMAIN.
cert_info() {
    echo | openssl s_client -connect "$1" -servername "$DOMAIN" 2>/dev/null \
        | openssl x509 -noout -issuer -enddate 2>/dev/null \
        | sed -e 's/^issuer=//' -e 's/^notAfter=//' | paste -sd '|'
}

days_left() {
    local end
    end="$(date -d "$1" +%s 2>/dev/null)" || { echo "?"; return; }
    echo $(( (end - $(date +%s)) / 86400 ))
}

log "1. Cloudflare in front of ${DOMAIN}"
headers="$(curl -sS -I --max-time 15 "https://${DOMAIN}/" 2>&1)"
if grep -qi '^server: cloudflare' <<<"$headers" && grep -qi '^cf-ray:' <<<"$headers"; then
    ok "response comes through Cloudflare ($(grep -i '^cf-ray:' <<<"$headers" | tr -d '\r'))"
else
    fail "no Cloudflare headers — is the DNS record proxied (orange cloud)?"
fi

log "2. HTTP -> HTTPS redirect"
location="$(curl -sS -o /dev/null -w '%{redirect_url}' --max-time 15 "http://${DOMAIN}/")"
if [[ "$location" == https://* ]]; then
    ok "http redirects to $location"
else
    fail "http does not redirect to https (Always Use HTTPS)"
fi

log "3. Edge certificate (Cloudflare Universal SSL)"
edge="$(cert_info "${DOMAIN}:443")"
if [ -n "$edge" ]; then
    ok "issuer: ${edge%%|*}; expires in $(days_left "${edge##*|}") days (renewed by Cloudflare)"
else
    fail "could not read the edge certificate"
fi

log "3a. Aliases redirect to https://${DOMAIN}"
# shellcheck disable=SC2086  # DOMAIN_ALIASES is a space-separated list on purpose
for alias in ${DOMAIN_ALIASES:-}; do
    read -r code target <<<"$(curl -sS -o /dev/null -w '%{http_code} %{redirect_url}' --max-time 15 "https://${alias}/health" 2>/dev/null || true)"
    if [[ "$code" == 30[18] && "$target" == "https://${DOMAIN}/health" ]]; then
        ok "${alias} -> ${target} (${code})"
    else
        fail "${alias}: expected a permanent redirect to https://${DOMAIN}/health, got '${code} ${target}'"
    fi
done

log "4. Application /health"
health="$(curl -sS --max-time 15 "https://${DOMAIN}/health")"
if [[ "$health" =~ \"status\":\ ?\"ok\" ]]; then
    ok "$health"
elif [[ "$health" =~ \"status\":\ ?\"degraded\" ]]; then
    fail "degraded: $health"
else
    fail "unexpected answer: ${health:0:200}"
fi

log "5. Origin certificate on the VM (${VM_IP}:443, LAN only)"
origin="$(cert_info "${VM_IP}:443")"
if [ -z "$origin" ]; then
    fail "no TLS answer from ${VM_IP}:443 (web container down? not in the LAN?)"
else
    issuer="${origin%%|*}"
    left="$(days_left "${origin##*|}")"
    if grep -qiE "let's encrypt|O = ZeroSSL" <<<"$issuer"; then
        ok "issuer: ${issuer}; expires in ${left} days (Caddy renews ~30 days before expiry)"
    else
        fail "unexpected issuer: ${issuer} (Caddy has not obtained the certificate yet? docker compose logs web)"
    fi
    [ "$left" != "?" ] && [ "$left" -lt 14 ] && fail "certificate expires in ${left} days — renewal is not working"
fi

echo
if [ "$failed" -eq 0 ]; then
    log "All checks passed"
else
    warn "Some checks failed"
fi
cat <<EOF
Manual check of the firewall (from OUTSIDE, e.g. a phone on mobile data):
  curl -vk --connect-timeout 5 https://${PUBLIC_IP:-<your public IP>}/   →  must time out (only Cloudflare is allowed)
EOF
exit "$failed"
