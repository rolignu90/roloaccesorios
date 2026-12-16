#!/bin/bash
# Copy source edits from the repo to the run copy and clear compiled views.
. "$(dirname "$0")/env.sh"
for d in app resources routes config database public/css public/js public/brand; do
  [ -d "$ROLO_REPO/$d" ] && rsync -a --delete "$ROLO_REPO/$d/" "$ROLO_RUN/$d/"
done
cd "$ROLO_RUN" && php artisan view:clear -q
