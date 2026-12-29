#!/bin/bash
WEB_ROOT="$1"
SOUND_DIR=$(find "$WEB_ROOT" -maxdepth 3 -type d -path "*/dl3el/sound" | head -n 1)

echo "WEB_ROOT ist: $WEB_ROOT"
echo "SOUND_DIR ist: $SOUND_DIR"

if [ -z "$SOUND_DIR" ]; then
    echo "Warnung: dl3el/sound Verzeichnis unter $WEB_ROOT nicht gefunden.\n"
    echo "Erklärung: das ist ein Test für eine zukünftige Erweiterung des Updateverfahrens.\n"
    exit 0
fi
echo "prüfen, ob etwas zu tun ist..."
# 1. Einmalige Einrichtung (v1)
if [ ! -f "$SOUND_DIR/.setup_done_v1" ] && [ -f "$SOUND_DIR/setup-webtransceiver.sh" ]; then
	# Eigentümer auf svxlink:svxlink setzen (da sudo git pull als root läuft)
	sudo chown -R svxlink:svxlink "$SOUND_DIR"
    echo "Starte einmalige Web-Transceiver Einrichtung (v1)...: " "$SOUND_DIR/setup-webtransceiver.sh" "$WEB_ROOT" "$SOUND_DIR"
    if bash "$SOUND_DIR/setup-webtransceiver.sh" "$WEB_ROOT" "$SOUND_DIR"; then
        touch "$SOUND_DIR/.setup_done_v1"
        echo "=================================================================="
        echo "ACHTUNG: Erstinstallation des Web-Transceivers abgeschlossen!"
        echo "Der Raspberry Pi startet in 60 Sekunden automatisch neu."
        echo "Im Dashboard kann der Neustart bei Bedarf abgebrochen werden."
        echo "=================================================================="
        # Signaldatei im JSON-Format für renderRebootBanner() anlegen & Reboot in 60s planen
        printf '{"ts":%s,"reason":"Web-Transceiver Einrichtung abgeschlossen"}' "$(date +%s)" > /tmp/svx_reboot_pending
        sudo shutdown -r +1 "Web-Transceiver Einrichtung abgeschlossen" >/dev/null 2>&1 &
    else
        echo "Fehler bei setup-webtransceiver.sh!"
    fi
else 
	echo "nein, alles gut"
fi

# 2. Backend-Prozess neu starten (mit dem gefundenen $SOUND_DIR)
if [ -f "$SOUND_DIR/sound-wd.sh" ]; then
    bash "$SOUND_DIR/sound-wd.sh" restart "$SOUND_DIR"
fi
