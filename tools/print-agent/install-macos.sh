#!/bin/bash
# Installs the label print agent so it starts automatically at login.
# Usage: ./install-macos.sh [CUPS_PRINTER_NAME]
set -euo pipefail

PRINTER="${1:-_RP425_ZPL_203DPI_}"
DEST="$HOME/.rolo-print-agent"
PLIST="$HOME/Library/LaunchAgents/com.roloaccesorios.print-agent.plist"
LABEL="com.roloaccesorios.print-agent"

mkdir -p "$DEST" "$HOME/Library/LaunchAgents"
cp "$(dirname "$0")/rolo_print_agent.py" "$DEST/rolo_print_agent.py"

cat > "$PLIST" <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>Label</key><string>$LABEL</string>
    <key>ProgramArguments</key>
    <array>
        <string>/usr/bin/python3</string>
        <string>$DEST/rolo_print_agent.py</string>
    </array>
    <key>EnvironmentVariables</key>
    <dict>
        <key>ROLO_LABEL_PRINTER</key><string>$PRINTER</string>
    </dict>
    <key>RunAtLoad</key><true/>
    <key>KeepAlive</key><true/>
    <key>StandardErrorPath</key><string>$DEST/agent.log</string>
</dict>
</plist>
PLIST

launchctl bootout "gui/$(id -u)/$LABEL" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$PLIST"
echo "Agente instalado (impresora: $PRINTER). Prueba: curl http://127.0.0.1:17777/status"
