# Shared helpers for devops/homelab scripts (sourced, not executed).
# shellcheck shell=bash

HOMELAB_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

log()  { printf '\033[36m[%s]\033[0m %s\n' "$(date +%H:%M:%S)" "$*"; }
warn() { printf '\033[33m[warn]\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[31m[error]\033[0m %s\n' "$*" >&2; exit 1; }

# Loads homelab.env (path may be overridden with HOMELAB_ENV). Variables already set in the
# environment win over the file, so single values can be overridden per call.
load_env() {
    local file="${HOMELAB_ENV:-$HOMELAB_DIR/homelab.env}"
    [ -f "$file" ] || die "Config not found: $file (copy homelab.env.example)"
    local line key value
    while IFS= read -r line || [ -n "$line" ]; do
        line="${line%%#*}"                       # strip comments
        line="${line%"${line##*[![:space:]]}"}"  # strip trailing spaces
        [[ "$line" =~ ^[A-Z_][A-Z0-9_]*= ]] || continue
        key="${line%%=*}"
        value="${line#*=}"
        [ -n "${!key+x}" ] && continue
        value="${value/#\~/$HOME}"
        export "$key=$value"
    done < "$file"
}

require() {
    local name
    for name in "$@"; do
        [ -n "${!name:-}" ] || die "Variable $name is not set (homelab.env)"
    done
}

need_cmd() {
    local c
    for c in "$@"; do
        command -v "$c" >/dev/null 2>&1 || die "Command '$c' is required"
    done
}
