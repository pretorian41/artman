#!/usr/bin/env bash
# Stage 2. Create the application VM from the Debian 13 cloud image (run as root ON the Proxmox host).
#   /root/artman-homelab/proxmox/create-vm.sh
#
# Result: VM $VMID with a static IP, SSH key access for $VM_USER, qemu-guest-agent,
# autostart on host boot. Docker etc. are installed later by vm/bootstrap.sh.
# Sizing for an 8 GiB / i5-6200U (2C/4T) host: 3 vCPU (type host), 4 GiB RAM with ballooning down to 2 GiB,
# 40 GiB disk (discard/ssd so that freed space returns to thin storage).
set -euo pipefail
# shellcheck source=lib.sh
source "$(dirname "$0")/../lib.sh"
load_env
require VMID VM_NAME VM_CORES VM_MEMORY VM_BALLOON_MIN VM_DISK_SIZE VM_STORAGE VM_BRIDGE \
        VM_IP VM_CIDR VM_GATEWAY VM_DNS VM_USER VM_SSH_PUBKEY DEBIAN_IMAGE_URL

[ "$(id -u)" -eq 0 ] || die "Run as root on the Proxmox host"
need_cmd qm pvesm pvesh curl sha512sum

PVE_NODE="${PVE_NODE:-$(hostname)}"
[ -f "$VM_SSH_PUBKEY" ] || die "SSH public key not found: $VM_SSH_PUBKEY"
if qm status "$VMID" >/dev/null 2>&1; then
    die "VM $VMID already exists. Delete it (qm destroy $VMID) or choose another VMID"
fi

# ---- Debian cloud image (checked against the official SHA512SUMS) ----------------
img_dir=/var/lib/vz/template/cloud
img_name="$(basename "$DEBIAN_IMAGE_URL")"
img="$img_dir/$img_name"
mkdir -p "$img_dir"
log "Downloading $img_name"
curl -fL --retry 3 -z "$img" -o "$img" "$DEBIAN_IMAGE_URL"
sums="$(curl -fsSL "$(dirname "$DEBIAN_IMAGE_URL")/SHA512SUMS")"
expected="$(awk -v f="$img_name" '$2 == f {print $1}' <<<"$sums")"
[ -n "$expected" ] || die "Checksum for $img_name not found in SHA512SUMS"
echo "$expected  $img" | sha512sum -c --quiet - || die "Image checksum mismatch: delete $img and retry"
log "Image checksum OK"

# ---- cloud-init vendor data: guest agent + base packages -------------------------
snippet=/var/lib/vz/snippets/${VM_NAME}-vendor.yaml
mkdir -p "$(dirname "$snippet")"
cat > "$snippet" <<'YAML'
#cloud-config
package_update: true
package_upgrade: true
packages:
  - qemu-guest-agent
  - ca-certificates
  - curl
timezone: Europe/Kyiv
runcmd:
  - systemctl enable --now qemu-guest-agent
YAML

# ---- VM -----------------------------------------------------------------------------
log "Creating VM $VMID ($VM_NAME): ${VM_CORES} vCPU, ${VM_MEMORY} MiB RAM (balloon >= ${VM_BALLOON_MIN}), disk ${VM_DISK_SIZE}"
qm create "$VMID" \
    --name "$VM_NAME" \
    --tags artman \
    --ostype l26 \
    --machine q35 \
    --cpu host \
    --cores "$VM_CORES" \
    --memory "$VM_MEMORY" \
    --balloon "$VM_BALLOON_MIN" \
    --scsihw virtio-scsi-single \
    --net0 "virtio,bridge=${VM_BRIDGE},firewall=0" \
    --agent enabled=1,fstrim_cloned_disks=1 \
    --serial0 socket --vga serial0 \
    --onboot 1 --startup order=10,up=30

qm set "$VMID" --scsi0 "${VM_STORAGE}:0,import-from=${img},discard=on,ssd=1,iothread=1"
qm resize "$VMID" scsi0 "$VM_DISK_SIZE"
qm set "$VMID" --ide2 "${VM_STORAGE}:cloudinit" --boot order=scsi0
qm set "$VMID" \
    --ciuser "$VM_USER" \
    --sshkeys "$VM_SSH_PUBKEY" \
    --ipconfig0 "ip=${VM_IP}/${VM_CIDR},gw=${VM_GATEWAY}" \
    --nameserver "$VM_DNS" \
    --ciupgrade 1 \
    --cicustom "vendor=local:snippets/$(basename "$snippet")"

# ---- Photo collection via virtiofs (optional) --------------------------------------
if [ -n "${PHOTO_ARCHIVE_HOST_PATH:-}" ]; then
    [ -d "$PHOTO_ARCHIVE_HOST_PATH" ] || die "PHOTO_ARCHIVE_HOST_PATH=$PHOTO_ARCHIVE_HOST_PATH does not exist"
    if ! pvesh get /cluster/mapping/dir/photo-archive >/dev/null 2>&1; then
        log "Creating directory mapping photo-archive -> $PHOTO_ARCHIVE_HOST_PATH"
        pvesh create /cluster/mapping/dir --id photo-archive \
            --map "node=${PVE_NODE},path=${PHOTO_ARCHIVE_HOST_PATH}"
    fi
    # The guest mounts it read-only (vm/bootstrap.sh); the application only reads the collection.
    qm set "$VMID" --virtiofs0 "photo-archive,cache=auto"
fi

log "Starting VM $VMID"
qm start "$VMID"

log "Waiting for qemu-guest-agent (first boot installs packages, 1–3 min)"
for _ in $(seq 1 60); do
    if qm agent "$VMID" ping >/dev/null 2>&1; then
        log "VM is up: ssh ${VM_USER}@${VM_IP}"
        log "Next (from your workstation): devops/homelab/vm/push-to-vm.sh"
        exit 0
    fi
    sleep 5
done
warn "Guest agent did not answer in 5 min. Check the console: qm terminal $VMID (Ctrl+O to exit)"
exit 1
