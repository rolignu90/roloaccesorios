# Shared settings for the local helper scripts. Override any of these in your shell.
# Repo lives in iCloud; Docker/PHP cannot read iCloud-evicted files fast, so the app runs from a local copy.
ROLO_REPO="${ROLO_REPO:-$HOME/Library/Mobile Documents/com~apple~CloudDocs/Desktop/Projects/rolo-inventory-sales}"
ROLO_RUN="${ROLO_RUN:-$HOME/rolo-run}"                       # local run copy (has its own vendor/)
ROLO_LOGIN_FILE="${ROLO_LOGIN_FILE:-$HOME/.config/rolo/local_login}"  # lines: user=... / password=... (LOCAL test admin only)
ROLO_URL="${ROLO_URL:-http://127.0.0.1:8888}"
export DB_HOST="${DB_HOST:-127.0.0.1}" DB_PORT="${DB_PORT:-3308}"  # MySQL container published on 3308
