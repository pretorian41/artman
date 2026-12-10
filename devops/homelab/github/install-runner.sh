#!/usr/bin/env bash
# Stage 7 (CI/CD). Install a self-hosted GitHub Actions runner on the VM for the deploy job.
#
# Why: the VM is behind NAT and SSH is not forwarded, so GitHub-hosted runners cannot reach it.
# A self-hosted runner makes only OUTBOUND connections to GitHub; the deploy job then runs
# deploy.sh locally (job `deploy-self-hosted` in .github/workflows/ci.yml, variable DEPLOY_MODE=self-hosted).
#
# Run ON THE VM as the deploy user (needs sudo for the systemd service):
#   scp devops/homelab/github/install-runner.sh deploy@<vm>:
#   ssh -t deploy@<vm> ./install-runner.sh <owner>/<repo>
# Registration token: repository → Settings → Actions → Runners → New self-hosted runner (valid 1 hour).
#
# SECURITY: use it with a PRIVATE repository only, or enable
# "Require approval for all external contributors" — otherwise a pull request from a fork could run code here.
set -euo pipefail

REPO="${1:?Usage: $0 <owner>/<repo>}"
RUNNER_DIR="${RUNNER_DIR:-$HOME/actions-runner}"
LABELS="${RUNNER_LABELS:-artman-prod}"

log() { printf '\033[36m[runner]\033[0m %s\n' "$*"; }
[ "$(id -u)" -ne 0 ] || { echo "Run as the deploy user, not root" >&2; exit 1; }
id -nG | grep -qw docker || { echo "User $(id -un) is not in the docker group (run vm/bootstrap.sh first)" >&2; exit 1; }
command -v jq >/dev/null || { echo "jq is required" >&2; exit 1; }

if [ -z "${GH_RUNNER_TOKEN:-}" ]; then
    read -rsp "Runner registration token: " GH_RUNNER_TOKEN; echo
fi
[ -n "$GH_RUNNER_TOKEN" ] || { echo "Empty token" >&2; exit 1; }

release="$(curl -fsSL https://api.github.com/repos/actions/runner/releases/latest)"
version="$(jq -r .tag_name <<<"$release" | sed 's/^v//')"
# The release notes contain the SHA-256 of every archive between BEGIN/END SHA markers.
sha="$(jq -r .body <<<"$release" | sed -n 's/.*<!-- BEGIN SHA linux-x64 -->\([0-9a-f]\{64\}\)<!-- END SHA linux-x64 -->.*/\1/p')"
archive="actions-runner-linux-x64-${version}.tar.gz"

mkdir -p "$RUNNER_DIR"
cd "$RUNNER_DIR"
if [ -f .runner ]; then
    log "Runner already configured in $RUNNER_DIR — remove it first: sudo ./svc.sh uninstall && ./config.sh remove"
    exit 1
fi

log "Downloading runner ${version}"
curl -fsSL -o "$archive" "https://github.com/actions/runner/releases/download/v${version}/${archive}"
if [ -n "$sha" ]; then
    echo "${sha}  ${archive}" | sha256sum -c --quiet - || { echo "Checksum mismatch" >&2; exit 1; }
    log "Checksum OK"
else
    log "WARNING: checksum not found in the release notes, skipped"
fi
tar xzf "$archive"
rm -f "$archive"

log "Registering runner for ${REPO} (labels: ${LABELS})"
./config.sh --unattended --replace \
    --url "https://github.com/${REPO}" \
    --token "$GH_RUNNER_TOKEN" \
    --name "$(hostname)-artman" \
    --labels "$LABELS" \
    --work _work

log "Installing systemd service"
sudo ./svc.sh install "$(id -un)"
sudo ./svc.sh start
sudo ./svc.sh status | head -5

cat <<EOF

Next, in GitHub → Settings → Secrets and variables → Actions → Variables:
  DEPLOY_ENABLED=true
  DEPLOY_MODE=self-hosted
  DEPLOY_PATH=/opt/artman   (if different)
EOF
