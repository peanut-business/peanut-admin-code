#!/bin/sh
set -eu

SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd -P)
if [ -x "$SCRIPT_DIR/update.sh" ]; then
    exec "$SCRIPT_DIR/update.sh" recover "$@"
fi
cat >&2 <<'EOF'
The original server-update recovery tool is absent. For an interrupted server-update
transaction, use the matching verified original release and its original update.sh
recover --workspace=<absolute-original-workspace> with its paired backup and journal.
For production packages built with scripts/production/pack.py or Docker images,
follow the matching recovery instructions in scripts/production/README.md.
EOF
exit 1
