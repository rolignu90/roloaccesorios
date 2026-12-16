#!/bin/bash
# Serve the run copy on :8888 (foreground). Sync first so it shows the latest edits.
. "$(dirname "$0")/env.sh"
"$(dirname "$0")/sync.sh"
cd "$ROLO_RUN" && PHP_CLI_SERVER_WORKERS=6 exec php artisan serve --host=127.0.0.1 --port=8888
