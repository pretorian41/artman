#!/usr/bin/env bash
# Manual rollback to the previous (or given) image version.
#   ./rollback.sh            — to the tag from .previous_tag
#   ./rollback.sh <tag>      — to a specific tag (git SHA)
#
# Note: DB migrations are not rolled back. If the new version changed the schema
# incompatibly, run doctrine:migrations:migrate prev manually first.
set -euo pipefail
cd "$(dirname "$0")"

TAG="${1:-$(cat .previous_tag 2>/dev/null || true)}"
[ -n "$TAG" ] || { echo "No previous tag found; pass a tag explicitly" >&2; exit 1; }

echo "Rolling back to ${TAG}"
exec ./deploy.sh "$TAG"
