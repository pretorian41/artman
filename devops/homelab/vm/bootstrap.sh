#!/usr/bin/env bash
# Stage 3. Prepare the VM for the application (run as root INSIDE the VM; push-to-vm.sh does it for you).
#   sudo ./bootstrap.sh <deploy-user> <deploy-path> [photo-archive-vm-path]
#
# Idempotent. Installs Docker Engine + Compose plugin from the official repository, a swap file,
# automatic security updates, SSH hardening, the Cloudflare DDNS timer, and prepares $DEPLOY_PATH.
set -euo pipefail

DEPLOY_USER="${1:?Usage: $0 <deploy-user> <deploy-path> [photo-archive-vm-path]}"
DEPLOY_PATH="${2:?Usage: $0 <deploy-user> <deploy-path> [photo-archive-vm-path]}"
ARCHIVE_PATH="${3:-}"
SRC_DIR="$(cd "$(dirname "$0")" && pwd)"

log() { printf '\033[36m[bootstrap]\033[0m %s\n' "$*"; }

[ "$(id -u)" -eq 0 ] || { echo "Run as root" >&2; exit 1; }
id "$DEPLOY_USER" >/dev/null 2>&1 || { echo "User $DEPLOY_USER does not exist" >&2; exit 1; }

export DEBIAN_FRONTEND=noninteractive
# shellcheck disable=SC1091
. /etc/os-release

# ---- Base packages ------------------------------------------------------------------
log "Installing base packages"
apt-get update -q
apt-get install -y -q ca-certificates curl gnupg jq unattended-upgrades apt-listchanges \
    qemu-guest-agent openssl dnsutils
systemctl enable --now qemu-guest-agent >/dev/null 2>&1 || true

# Security updates are installed automatically; reboot (if a kernel update requires it) at 04:30.
cat > /etc/apt/apt.conf.d/52artman-unattended <<'EOF'
Unattended-Upgrade::Automatic-Reboot "true";
Unattended-Upgrade::Automatic-Reboot-Time "04:30";
Unattended-Upgrade::Remove-Unused-Dependencies "true";
EOF
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF

# ---- Docker Engine (official repository) ---------------------------------------------
if ! command -v docker >/dev/null 2>&1; then
    log "Installing Docker Engine"
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    cat > /etc/apt/sources.list.d/docker.sources <<EOF
Types: deb
URIs: https://download.docker.com/linux/debian
Suites: ${VERSION_CODENAME}
Components: stable
Signed-By: /etc/apt/keyrings/docker.asc
EOF
    apt-get update -q
    apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi

# Log rotation as a safety net (compose.prod.yaml sets its own limits too).
if [ ! -f /etc/docker/daemon.json ]; then
    cat > /etc/docker/daemon.json <<'EOF'
{
  "log-driver": "json-file",
  "log-opts": { "max-size": "20m", "max-file": "5" }
}
EOF
    systemctl restart docker
fi
systemctl enable --now docker >/dev/null
usermod -aG docker "$DEPLOY_USER"

# ---- Swap (4 GiB VM: protects against OOM during image pulls and big imports) ------------
if ! swapon --show | grep -q .; then
    log "Creating a 2 GiB swap file"
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile >/dev/null
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
cat > /etc/sysctl.d/90-artman.conf <<'EOF'
vm.swappiness = 10
EOF
sysctl -q --system

# Journald: keep at most 500 MiB of system logs.
mkdir -p /etc/systemd/journald.conf.d
cat > /etc/systemd/journald.conf.d/90-artman.conf <<'EOF'
[Journal]
SystemMaxUse=500M
EOF
systemctl restart systemd-journald

# ---- SSH: keys only, no root login (SSH is reachable from the LAN only) ------------------
cat > /etc/ssh/sshd_config.d/90-artman.conf <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
PermitRootLogin no
EOF
sshd -t && systemctl reload ssh

# ---- Application directory --------------------------------------------------------------
log "Preparing $DEPLOY_PATH"
install -d -m 750 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "$DEPLOY_PATH"
install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "$DEPLOY_PATH/backup-ssh"
install -d -m 755 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "$DEPLOY_PATH/import"

# ---- Photo collection (virtiofs share from the Proxmox host, read-only) -------------------
if [ -n "$ARCHIVE_PATH" ]; then
    install -d -m 755 "$ARCHIVE_PATH"
    if ! grep -q '^photo-archive ' /etc/fstab; then
        echo "photo-archive ${ARCHIVE_PATH} virtiofs ro,nofail 0 0" >> /etc/fstab
        systemctl daemon-reload
    fi
    if mount "$ARCHIVE_PATH" 2>/dev/null || mountpoint -q "$ARCHIVE_PATH"; then
        log "Photo collection mounted at $ARCHIVE_PATH (read-only)"
    else
        log "WARNING: virtiofs share 'photo-archive' is not available (see docs/deploy-proxmox.md)"
    fi
fi

# ---- Cloudflare DDNS ----------------------------------------------------------------------
log "Installing Cloudflare DDNS timer"
install -m 755 "$SRC_DIR/cf-ddns.sh" /usr/local/bin/artman-cf-ddns
install -m 644 "$SRC_DIR/artman-cf-ddns.service" "$SRC_DIR/artman-cf-ddns.timer" /etc/systemd/system/
install -d -m 700 /etc/artman
if [ ! -f /etc/artman/ddns.env ]; then
    install -m 600 /dev/null /etc/artman/ddns.env
    cat > /etc/artman/ddns.env <<'EOF'
# Cloudflare API token with Zone:DNS:Edit on the zone (the same as CLOUDFLARE_API_TOKEN in .env.prod).
CF_API_TOKEN=
CF_ZONE_NAME=
# Space-separated A records to keep pointed at the current public IP.
CF_RECORDS=
EOF
fi
systemctl daemon-reload
# The timer is enabled by push-to-vm.sh only when CF_DDNS=yes (dynamic IP); with a static IP it stays off.
log "DDNS timer installed; state: $(systemctl is-enabled artman-cf-ddns.timer 2>/dev/null || echo disabled)"

log "Done. Docker $(docker --version | awk '{print $3}' | tr -d ,), compose $(docker compose version --short)"
