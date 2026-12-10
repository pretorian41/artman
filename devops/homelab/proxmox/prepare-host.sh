#!/usr/bin/env bash
# Stage 1. Prepare the Proxmox host (run as root ON the Proxmox host, once).
#   scp -r devops/homelab root@<pve>:/root/artman-homelab
#   ssh root@<pve> /root/artman-homelab/proxmox/prepare-host.sh
#
# What it does (idempotent):
#   - checks hardware virtualization and free memory;
#   - limits the ZFS ARC to 1 GiB if the host uses ZFS (by default ARC may take up to 50% of RAM,
#     which on an 8 GiB host leaves too little for the VM);
#   - switches APT to pve-no-subscription when there is no subscription;
#   - enables the "snippets" content type on the `local` storage (cloud-init vendor data).
set -euo pipefail
# shellcheck source=lib.sh
source "$(dirname "$0")/../lib.sh"
load_env

[ "$(id -u)" -eq 0 ] || die "Run as root on the Proxmox host"
need_cmd pvesm qm pveversion

log "Proxmox: $(pveversion)"

grep -Eq 'vmx|svm' /proc/cpuinfo || die "Hardware virtualization (VT-x) is disabled in BIOS"

mem_total_mb=$(( $(awk '/MemTotal/ {print $2}' /proc/meminfo) / 1024 ))
log "Host RAM: ${mem_total_mb} MiB, CPU threads: $(nproc)"
if [ "$mem_total_mb" -lt $(( ${VM_MEMORY:-4096} + 1536 )) ]; then
    warn "Less than VM_MEMORY + 1.5 GiB of RAM — reduce VM_MEMORY in homelab.env"
fi

# ---- APT repositories ------------------------------------------------------------
# Without a subscription the enterprise repos answer 401 and break `apt update`:
# disable them and add the free pve-no-subscription repo (PVE 9 uses deb822 .sources files).
if pvesubscription get 2>/dev/null | grep -q '^status: active'; then
    log "Active subscription — keeping the enterprise repositories"
else
    codename=$(. /etc/os-release && echo "$VERSION_CODENAME")
    for f in /etc/apt/sources.list.d/pve-enterprise.sources /etc/apt/sources.list.d/ceph.sources; do
        if [ -f "$f" ] && grep -q 'enterprise.proxmox.com' "$f" && ! grep -q '^Enabled: no' "$f"; then
            log "Disabling enterprise repository: $f"
            echo "Enabled: no" >> "$f"
        fi
    done
    for f in /etc/apt/sources.list.d/pve-enterprise.list /etc/apt/sources.list.d/ceph.list; do
        if [ -f "$f" ] && grep -q '^deb .*enterprise.proxmox.com' "$f"; then
            log "Disabling enterprise repository: $f"
            sed -i 's|^deb |# deb |' "$f"
        fi
    done
    if ! grep -rqs 'pve-no-subscription' /etc/apt/sources.list /etc/apt/sources.list.d/; then
        log "Adding the pve-no-subscription repository ($codename)"
        if [ -f /etc/apt/sources.list.d/pve-enterprise.sources ]; then
            cat > /etc/apt/sources.list.d/pve-no-subscription.sources <<EOF
Types: deb
URIs: http://download.proxmox.com/debian/pve
Suites: ${codename}
Components: pve-no-subscription
Signed-By: /usr/share/keyrings/proxmox-archive-keyring.gpg
EOF
        else
            echo "deb http://download.proxmox.com/debian/pve ${codename} pve-no-subscription" \
                > /etc/apt/sources.list.d/pve-no-subscription.list
        fi
    else
        log "pve-no-subscription repository is already configured"
    fi
    apt-get update -qq || warn "apt-get update failed — check /etc/apt/sources.list.d"
fi

# ---- ZFS ARC ----------------------------------------------------------------
if [ -d /sys/module/zfs ]; then
    arc_max=$((1024 * 1024 * 1024))
    conf=/etc/modprobe.d/zfs.conf
    if ! grep -q "zfs_arc_max=${arc_max}" "$conf" 2>/dev/null; then
        log "Limiting ZFS ARC to 1 GiB ($conf)"
        touch "$conf"
        sed -i '/zfs_arc_max/d' "$conf"
        echo "options zfs zfs_arc_max=${arc_max}" >> "$conf"
        echo "$arc_max" > /sys/module/zfs/parameters/zfs_arc_max
        update-initramfs -u -k all >/dev/null
    else
        log "ZFS ARC is already limited"
    fi
else
    log "ZFS is not used — ARC limit is not needed"
fi

# ---- snippets on `local` ---------------------------------------------------------
content=$(awk '/^dir: local$/ {f=1; next} /^[a-z]+: / {f=0} f && $1=="content" {print $2}' /etc/pve/storage.cfg)
[ -n "$content" ] || die "Storage 'local' (dir) not found in /etc/pve/storage.cfg"
if [[ ",$content," != *",snippets,"* ]]; then
    log "Enabling 'snippets' on storage local (was: $content)"
    pvesm set local --content "${content},snippets"
else
    log "'snippets' is already enabled on storage local"
fi

# ---- virtiofs support ----------------------------------------------------------
if [ -n "${PHOTO_ARCHIVE_HOST_PATH:-}" ]; then
    [ -d "$PHOTO_ARCHIVE_HOST_PATH" ] || die "PHOTO_ARCHIVE_HOST_PATH=$PHOTO_ARCHIVE_HOST_PATH does not exist"
    pve_ver=$(pveversion | sed -E 's|^pve-manager/([0-9]+\.[0-9]+).*|\1|')
    # sort -C succeeds when the input is already ordered, i.e. 8.4 <= current version.
    if printf '8.4\n%s\n' "$pve_ver" | sort -V -C; then
        log "Proxmox $pve_ver supports virtiofs"
    else
        warn "virtiofs needs Proxmox VE >= 8.4 (have $pve_ver): upgrade, or share the photos over NFS (docs/deploy-proxmox.md)"
    fi
fi

log "Host is ready. Next: proxmox/create-vm.sh"
