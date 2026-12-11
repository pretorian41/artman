#!/usr/bin/env bash
# Stage 5. Configure the Cloudflare zone (run from the WORKSTATION, idempotent).
#   CF_SETUP_TOKEN=... devops/homelab/cloudflare/setup-zone.sh [public-ip]   (default: PUBLIC_IP from homelab.env)
#
# CF_SETUP_TOKEN — a temporary API token with: Zone:Zone:Read, Zone:DNS:Edit, Zone:Zone Settings:Edit
# for the site zones only (it may be deleted after the run). The token is read from the environment only.
#
# Sets:
#   - A records DOMAIN and every DOMAIN_ALIASES host -> public IP, proxied (orange cloud); each host goes to
#     its own zone (found by the longest matching zone name), so aliases may live in other zones. IP: argument, PUBLIC_IP, or detected via 1.1.1.1/cdn-cgi/trace
#     (run it from the home network then). DDNS on the VM keeps it current later;
#   - per zone: SSL/TLS mode "Full (strict)": Cloudflare checks the origin's Let's Encrypt certificate;
#   - Always Use HTTPS, Automatic HTTPS Rewrites, minimum TLS 1.2, TLS 1.3, HTTP/3.
# Edge certificate (Universal SSL) is issued and renewed by Cloudflare itself, free of charge.
set -euo pipefail
# shellcheck source=lib.sh
source "$(dirname "$0")/../lib.sh"
load_env
require DOMAIN
need_cmd curl jq
: "${CF_SETUP_TOKEN:?Set CF_SETUP_TOKEN (see the header of this script)}"

CF_API=https://api.cloudflare.com/client/v4

cf() {
    local method="$1" path="$2" body="${3:-}" out
    local args=(-sS --max-time 20 -X "$method" -H "Authorization: Bearer ${CF_SETUP_TOKEN}" -H "Content-Type: application/json")
    [ -n "$body" ] && args+=(--data "$body")
    out="$(curl "${args[@]}" "${CF_API}${path}")"
    if [ "$(jq -r '.success' <<<"$out")" != "true" ]; then
        echo "$out" | jq -r '.errors[]? | "  Cloudflare error \(.code): \(.message)"' >&2
        die "$method $path failed"
    fi
    echo "$out"
}

# A setting the token may not change (e.g. no "Zone Settings: Edit") is reported, not fatal:
# DNS records still get created, and the leftovers are listed for the dashboard at the end.
manual_settings=()
setting() {
    local name="$1" value="$2"
    if (cf PATCH "/zones/${zone_id}/settings/${name}" "$(jq -nc --arg v "$value" '{value:$v}')" >/dev/null); then
        log "  ${name} = ${value}"
    else
        warn "  ${name}: not changed — set it in the dashboard"
        manual_settings+=("${zone_name}: ${name} = ${value}")
    fi
}

# ---- DNS -------------------------------------------------------------------------------
ip="${1:-${PUBLIC_IP:-}}"
if [ -z "$ip" ]; then
    ip="$(curl -4 -fsS --max-time 10 https://1.1.1.1/cdn-cgi/trace | awk -F= '$1 == "ip" {print $2}')"
    log "Detected public IP: ${ip} (make sure this machine is in the home network)"
fi
[[ "$ip" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || die "Invalid IP: $ip"
case "$ip" in
    10.*|192.168.*|172.1[6-9].*|172.2[0-9].*|172.3[01].*|100.6[4-9].*|100.[7-9][0-9].*|100.1[01][0-9].*|100.12[0-7].*)
        die "$ip is a private/CGNAT address: port forwarding will not work, see docs/deploy-proxmox.md (CGNAT)";;
esac

# Finds the zone of a host: tries the host itself, then each parent (www.example.org -> example.org).
zone_of() {
    local candidate="$1" id
    while [[ "$candidate" == *.* ]]; do
        id="$(cf GET "/zones?name=${candidate}" | jq -r '.result[0].id // empty')"
        if [ -n "$id" ]; then
            echo "${id} ${candidate}"
            return
        fi
        candidate="${candidate#*.}"
    done
    die "No Cloudflare zone for $1 (add the domain to Cloudflare and switch NS at the registrar)"
}

# shellcheck disable=SC2206  # DOMAIN_ALIASES is a space-separated list on purpose
hosts=("$DOMAIN" ${DOMAIN_ALIASES:-})
declare -A configured_zones=()

for host in "${hosts[@]}"; do
    zone="$(zone_of "$host")" || exit 1   # die() inside $(...) only ends the subshell
    read -r zone_id zone_name <<<"$zone"

    if [ -z "${configured_zones[$zone_id]:-}" ]; then
        zone_status="$(cf GET "/zones/${zone_id}" | jq -r .result.status)"
        log "Zone ${zone_name}: ${zone_id} (status: ${zone_status})"
        [ "$zone_status" = "active" ] || warn "Zone is not active yet: NS change at the registrar may take up to 24 h"
        log "Zone settings (${zone_name}):"
        setting ssl strict
        setting always_use_https on
        setting automatic_https_rewrites on
        setting min_tls_version 1.2
        setting tls_1_3 on
        setting http3 on
        configured_zones[$zone_id]=1
    fi

    rec="$(cf GET "/zones/${zone_id}/dns_records?type=A&name=${host}" | jq -c '.result[0] // empty')"
    body="$(jq -nc --arg n "$host" --arg ip "$ip" '{type:"A",name:$n,content:$ip,ttl:1,proxied:true}')"
    if [ -z "$rec" ]; then
        cf POST "/zones/${zone_id}/dns_records" "$body" >/dev/null
        log "DNS: created A ${host} -> ${ip} (proxied)"
    else
        cf PATCH "/zones/${zone_id}/dns_records/$(jq -r .id <<<"$rec")" "$body" >/dev/null
        log "DNS: updated A ${host} -> ${ip} (proxied)"
    fi
done

if [ "${#manual_settings[@]}" -gt 0 ]; then
    warn "Not applied via API (token lacks permission) — set manually in the Cloudflare dashboard:"
    printf '    %s\n' "${manual_settings[@]}" >&2
    warn "  (SSL/TLS → Overview: Full (strict); SSL/TLS → Edge Certificates: Always Use HTTPS, Automatic HTTPS"
    warn "   Rewrites, Minimum TLS 1.2, TLS 1.3; Speed → Optimization → Protocol: HTTP/3)"
fi

cat <<EOF

Done. Manually in the Cloudflare dashboard (not available via this token or a matter of choice):
  - Security → Bots: keep "Bot Fight Mode" OFF — it blocks Instagram/Pinterest crawlers
    that download photos by their public URL.
  - Use a separate token for the server: My Profile → API Tokens → "Edit zone DNS" template,
    Zone Resources: every site zone (${DOMAIN} and the aliases' zones) → CLOUDFLARE_API_TOKEN in .env.prod
    (Caddy DNS-01 for every domain + DDNS).
  - The setup token (CF_SETUP_TOKEN) can now be deleted.
EOF
