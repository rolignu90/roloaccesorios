#!/bin/bash
# One-time: create the local run copy, install PHP deps, start MySQL (container only).
set -euo pipefail
. "$(dirname "$0")/env.sh"
mkdir -p "$ROLO_RUN"
rsync -a --exclude .git --exclude vendor --exclude node_modules --exclude .tmp-wa-report --exclude 'storage/logs/*' --exclude public/hot "$ROLO_REPO/" "$ROLO_RUN/"
cd "$ROLO_RUN" && composer install --no-interaction --prefer-dist -q
cd "$ROLO_REPO" && ./vendor/bin/sail up -d mysql
echo "Run copy ready at $ROLO_RUN. Start the app with scripts/local/serve.sh"
