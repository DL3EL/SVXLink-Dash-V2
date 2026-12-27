#!/bin/bash
set -e

WEB_ROOT="${1:-/var/www/html}"
APP_DIR="${2:-/var/www/html/dl3el/sound}"

TMP_SETUP="/tmp/svx-setup"
mkdir -p "$TMP_SETUP"

# 1. ALSA Loopback dauerhaft über System-Configs aktivieren (greift spätestens nach Reboot)
echo "options snd-aloop pcm_substreams=4" > "$TMP_SETUP/svx-aloop.conf"
sudo cp "$TMP_SETUP/svx-aloop.conf" /etc/modprobe.d/svx-aloop.conf

echo "snd-aloop" > "$TMP_SETUP/modules-aloop.conf"
sudo cp "$TMP_SETUP/modules-aloop.conf" /etc/modules-load.d/svx-aloop.conf

# 2. SSL-Zertifikat erzeugen
chmod +x "$APP_DIR/ensure-tls.sh" "$APP_DIR/patch-svxlink.py"
"$APP_DIR/ensure-tls.sh"

# 3. Apache-Module & SSL-VirtualHost per sudo cp aktivieren
if [ -d "/etc/apache2/mods-available" ]; then
    for mod in ssl.load ssl.conf socache_shmcb.load proxy.load proxy.conf proxy_http.load proxy_wstunnel.load rewrite.load; do
        if [ -f "/etc/apache2/mods-available/$mod" ] && [ ! -e "/etc/apache2/mods-enabled/$mod" ]; then
            sudo cp "/etc/apache2/mods-available/$mod" "/etc/apache2/mods-enabled/$mod"
        fi
    done


    # Echtes DocumentRoot aus der laufenden HTTP-Konfiguration ermitteln (damit HTTP & HTTPS 100% identisch sind)
    APACHE_DOC_ROOT=$(apache2ctl -S 2>/dev/null | grep -m1 "Main DocumentRoot:" | awk -F'"' '{print $2}')
    APACHE_DOC_ROOT="${APACHE_DOC_ROOT:-/var/www/html}"

    cat << EOF > "$TMP_SETUP/svx-dashboard-ssl.conf"
<IfModule mod_ssl.c>
    <VirtualHost *:443>
        DocumentRoot $APACHE_DOC_ROOT

        SSLEngine on
        SSLCertificateFile /etc/ssl/svx-dashboard/cert.pem
        SSLCertificateKeyFile /etc/ssl/svx-dashboard/key.pem

        ProxyPreserveHost On
        RewriteEngine On
        RewriteCond %{HTTP:Upgrade} =websocket [NC]
        RewriteRule /ws/radio ws://127.0.0.1:8085/ws/radio [P,L]

        <Directory $APACHE_DOC_ROOT>
            Options Indexes FollowSymLinks
            AllowOverride All
            Require all granted
        </Directory>
    </VirtualHost>
</IfModule>
EOF
    sudo cp "$TMP_SETUP/svx-dashboard-ssl.conf" /etc/apache2/sites-enabled/svx-dashboard-ssl.conf
    sudo systemctl restart apache2
fi

# 4. svxlink.conf in /tmp patchen & per sudo cp zurückschreiben
cp /etc/svxlink/svxlink.conf "$TMP_SETUP/svxlink.conf"
if python3 "$APP_DIR/patch-svxlink.py" "$TMP_SETUP/svxlink.conf" | grep -q "erfolgreich erweitert"; then
    sudo cp /etc/svxlink/svxlink.conf /etc/svxlink/svxlink.conf.bak_webtrx
    sudo cp "$TMP_SETUP/svxlink.conf" /etc/svxlink/svxlink.conf
    sudo systemctl restart svxlink
fi

rm -rf "$TMP_SETUP"
