#!/bin/bash
CERT_DIR="/etc/ssl/svx-dashboard"
TMP_DIR="/tmp/svx-tls-build"
CERT_FILE="$CERT_DIR/cert.pem"
KEY_FILE="$CERT_DIR/key.pem"
SAN_HASH_FILE="$CERT_DIR/san.hash"

HOST=$(hostname -s)
DOMAINS=$(grep -E '^(search|domain)' /etc/resolv.conf | awk '{for(i=2;i<=NF;i++) print $i}' | sort -u)
IPS=$(hostname -I)

FIRST_DOMAIN=$(echo "$DOMAINS" | head -n1)
CN="${FIRST_DOMAIN:+$HOST.$FIRST_DOMAIN}"
CN="${CN:-$HOST.local}"

SAN_LIST="DNS:localhost,DNS:$HOST,DNS:$HOST.local"
for d in $DOMAINS; do
    SAN_LIST="$SAN_LIST,DNS:$HOST.$d"
done
SAN_LIST="$SAN_LIST,IP:127.0.0.1"
for ip in $IPS; do
    [[ "$ip" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]] && SAN_LIST="$SAN_LIST,IP:$ip"
done

CURRENT_HASH=$(echo "$SAN_LIST" | sha256sum | awk '{print $1}')
OLD_HASH=$(cat "$SAN_HASH_FILE" 2>/dev/null)

if [ ! -f "$CERT_FILE" ] || [ ! -f "$KEY_FILE" ] || [ "$CURRENT_HASH" != "$OLD_HASH" ]; then
    mkdir -p "$TMP_DIR"
    openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
        -keyout "$TMP_DIR/key.pem" \
        -out "$TMP_DIR/cert.pem" \
        -subj "/CN=$CN" \
        -addext "subjectAltName=$SAN_LIST" >/dev/null 2>&1

    echo "$CURRENT_HASH" > "$TMP_DIR/san.hash"

    # Zielverzeichnis über sudo cp befüllen (falls /etc/ssl/svx-dashboard noch nicht existiert, via /tmp)
    if [ ! -d "$CERT_DIR" ]; then
        sudo cp -r "$TMP_DIR" "$CERT_DIR"
    else
        sudo cp "$TMP_DIR/cert.pem" "$TMP_DIR/key.pem" "$TMP_DIR/san.hash" "$CERT_DIR/"
    fi
    sudo chmod 600 "$KEY_FILE"
    rm -rf "$TMP_DIR"

    if systemctl is-active --quiet apache2; then
        sudo systemctl reload apache2
    fi
fi
