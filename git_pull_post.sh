#!/bin/bash
WEB_ROOT="$1"
SOUND_DIR=$(find "$WEB_ROOT" -maxdepth 3 -type d -path "*/dl3el/sound" | head -n 1)

if [ -z "$SOUND_DIR" ]; then
    echo "Warnung: dl3el/sound Verzeichnis unter $WEB_ROOT nicht gefunden.\n"
    echo "Erklärung: das ist ein Test für eine zukünftige Erweiterung des Updateverfahrens.\n"
    exit 0
fi
echo "Test, alles gut"
