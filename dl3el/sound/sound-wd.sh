#!/bin/bash
MODE="$1"
APP_DIR="${2:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}"

# 1. Zertifikat prüfen (falls IP/DHCP-Domain sich nach Boot geändert hat)
"$APP_DIR/ensure-tls.sh"

# 2. Backend prüfen & starten (oder bei "restart" sauber neu starten)
if [ "$MODE" = "restart" ] || ! pgrep -f "python3.*backend.py" >/dev/null; then
    pkill -9 -f "python3.*backend.py|Loopback,0,3|Loopback,1,2" || true
    sleep 2
    nohup python3 "$APP_DIR/backend.py" >/tmp/svx-web.log 2>&1 &
fi
