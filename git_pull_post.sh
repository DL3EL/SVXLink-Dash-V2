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
echo "Test, alles gut"
# 1. Einmalige Einrichtung (v1)
if [ ! -f "$SOUND_DIR/.setup_done_v1" ] && [ -f "$SOUND_DIR/setup-webtransceiver.sh" ]; then
    echo "Starte einmalige Web-Transceiver Einrichtung (v1)...: " "$SOUND_DIR/setup-webtransceiver.sh" "$WEB_ROOT" "$SOUND_DIR"
    if bash "$SOUND_DIR/setup-webtransceiver.sh" "$WEB_ROOT" "$SOUND_DIR"; then
        touch "$SOUND_DIR/.setup_done_v1"
		# Eigentümer auf svxlink:svxlink setzen (da sudo git pull als root läuft)
		sudo chown -R svxlink:svxlink "$SOUND_DIR"
		echo '<div style="background:#c0392b; color:#fff; padding:15px; margin:10px 0; border-radius:6px; font-size:16px; font-weight:bold; text-align:center;">'
        echo 'ACHTUNG: Erstinstallation des Web-Transceivers abgeschlossen!<br>'
        echo 'Der Raspberry Pi startet JETZT automatisch neu, um die Sound-Treiber zu aktivieren.<br>'
        echo 'Bitte ca. 30–60 Sekunden warten und die Seite danach neu laden.'
        echo '</div>'
        echo "Web-Transceiver Einrichtung (v1) erfolgreich abgeschlossen. Rechner wird neu gestartet"
		sleep 2
		sudo shutdown -r now
    else
        echo "Fehler bei setup-webtransceiver.sh!"
    fi
fi

# 2. Backend-Prozess neu starten (mit dem gefundenen $SOUND_DIR)
if [ -f "$SOUND_DIR/sound-wd.sh" ]; then
    bash "$SOUND_DIR/sound-wd.sh" restart "$SOUND_DIR"
fi
