#!/usr/bin/env bash
# Cloudflare dynamic DNS: keeps A records pointed at the current public IPv4 of the home connection.
# Runs on the VM from artman-cf-ddns.timer (every 5 min). Config: /etc/artman/ddns.env
#   CF_API_TOKEN  — token with Zone:DNS:Edit for the zone
#   CF_ZONE_NAME  — e.g. example.com
#   CF_RECORDS    — space-separated names, e.g. "example.com www.example.com"
# Records keep their `proxied` flag; missing records are created as proxied (orange cloud).
set -euo pipefail

CONFIG="${DDNS_CONFIG:-/etc/artman/ddns.env}"
STATE_DIR="${DDNS_STATE_DIR:-/var/lib/artman-ddns}"
CF_API=https://api.cloudflare.com/client/v4
# Cloudflare's own trace endpoint returns the caller's public IP (no third-party service).
IP_ENDPOINT=https://1.1.1.1/cdn-cgi/trace
# Re-check the records at Cloudflare at least this often even if the local IP did not change.
FORCE_CHECK_SECONDS=3600

# shellcheck disable=SC1090
[ -f "$CONFIG" ] && . "$CONFIG"
: "${CF_API_TOKEN:?CF_API_TOKEN is empty ($CONFIG)}"
: "${CF_ZONE_NAME:?CF_ZONE_NAME is empty ($CONFIG)}"
: "${CF_RECORDS:?CF_RECORDS is empty ($CONFIG)}"

log() { echo "[cf-ddns] $*"; }

cf() {
    local method="$1" path="$2" body="${3:-}"
    local args=(-fsS --max-time 20 -X "$method" -H "Authorization: Bearer ${CF_API_TOKEN}" -H "Content-Type: application/json")
    [ -n "$body" ] && args+=(--data "$body")
    curl "${args[@]}" "${CF_API}${path}"
}

ip="$(curl -4 -fsS --max-time 10 "$IP_ENDPOINT" | awk -F= '$1 == "ip" {print $2}')"
[[ "$ip" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || { log "Could not detect public IPv4 (got '$ip')"; exit 1; }

mkdir -p "$STATE_DIR"
last_ip="$(cat "$STATE_DIR/last_ip" 2>/dev/null || true)"
last_check="$(cat "$STATE_DIR/last_check" 2>/dev/null || echo 0)"
now="$(date +%s)"
if [ "$ip" = "$last_ip" ] && [ $((now - last_check)) -lt "$FORCE_CHECK_SECONDS" ]; then
    exit 0
fi

zone_id="$(cf GET "/zones?name=${CF_ZONE_NAME}" | jq -r '.result[0].id // empty')"
[ -n "$zone_id" ] || { log "Zone ${CF_ZONE_NAME} not found or token has no access"; exit 1; }

for name in $CF_RECORDS; do
    rec="$(cf GET "/zones/${zone_id}/dns_records?type=A&name=${name}" | jq -c '.result[0] // empty')"
    if [ -z "$rec" ]; then
        log "Creating A ${name} -> ${ip} (proxied)"
        cf POST "/zones/${zone_id}/dns_records" \
            "$(jq -nc --arg n "$name" --arg ip "$ip" '{type:"A",name:$n,content:$ip,ttl:1,proxied:true}')" >/dev/null
        continue
    fi
    current="$(jq -r .content <<<"$rec")"
    if [ "$current" != "$ip" ]; then
        log "Updating A ${name}: ${current} -> ${ip}"
        cf PATCH "/zones/${zone_id}/dns_records/$(jq -r .id <<<"$rec")" \
            "$(jq -nc --arg ip "$ip" '{content:$ip}')" >/dev/null
    fi
done

echo "$ip" > "$STATE_DIR/last_ip"
echo "$now" > "$STATE_DIR/last_check"
[ "$ip" != "$last_ip" ] && log "Public IP: ${ip}"
exit 0
