#!/usr/bin/env python3
import re
import shutil
import sys

CONF_PATH = sys.argv[1] if len(sys.argv) > 1 else "/etc/svxlink/svxlink.conf"

with open(CONF_PATH, "r", encoding="utf-8") as f:
    content = f.read()

# Abbrechen, falls Web-Transceiver schon eingetragen ist
if "[RxWeb]" in content:
    print("svxlink.conf enthält bereits [RxWeb] – keine Änderung nötig.")
    sys.exit(0)

# Backup anlegen
shutil.copy2(CONF_PATH, CONF_PATH + ".bak_webtrx")

# 1. RX / Voter prüfen und erweitern
if "[Voter]" in content:
    content = re.sub(
        r"(\[Voter\][^\[]*?RECEIVERS\s*=\s*)([^\r\n#;]+)",
        lambda m: m.group(1) + (m.group(2).strip() + ",RxWeb" if "RxWeb" not in m.group(2) else m.group(2).strip()),
        content,
        count=1,
        flags=re.DOTALL
    )
    add_voter = ""
else:
    rx_match = re.search(r"^\s*RX\s*=\s*([^\s#;]+)", content, re.MULTILINE)
    orig_rx = rx_match.group(1) if rx_match else "Rx1"
    if orig_rx != "Voter":
        content = re.sub(r"^(\s*RX\s*=\s*)[^\s#;]+", r"\1Voter", content, count=1, flags=re.MULTILINE)
    add_voter = f"""
[Voter]
TYPE=Voter
RECEIVERS={orig_rx},RxWeb
VOTING_DELAY=200
BUFFER_LENGTH=0
"""

# 2. TX / MultiTx prüfen und erweitern
if "[MultiTx]" in content:
    content = re.sub(
        r"(\[MultiTx\][^\[]*?TRANSMITTERS\s*=\s*)([^\r\n#;]+)",
        lambda m: m.group(1) + (m.group(2).strip() + ",TxWeb" if "TxWeb" not in m.group(2) else m.group(2).strip()),
        content,
        count=1,
        flags=re.DOTALL
    )
    add_multitx = ""
else:
    tx_match = re.search(r"^\s*TX\s*=\s*([^\s#;]+)", content, re.MULTILINE)
    orig_tx = tx_match.group(1) if tx_match else "Tx1"
    if orig_tx != "MultiTx":
        content = re.sub(r"^(\s*TX\s*=\s*)[^\s#;]+", r"\1MultiTx", content, count=1, flags=re.MULTILINE)
    add_multitx = f"""
[MultiTx]
TYPE=Multi
TRANSMITTERS={orig_tx},TxWeb
"""

# 3. Neue Web-Transceiver-Blöcke anhängen (bereinigter [RxWeb] ohne DTMF)
addition = f"""

# === Automatisch hinzugefuegt: SvxLink Web-Transceiver ==={add_voter}{add_multitx}
[RxWeb]
TYPE=Local
AUDIO_DEV=alsa:plughw:Loopback,0,2
AUDIO_CHANNEL=0
SQL_DET=PTY
PTY_PATH=/tmp/web_sql

[TxWeb]
TYPE=Local
AUDIO_DEV=alsa:plughw:Loopback,1,3
AUDIO_CHANNEL=0
PTT_TYPE=PTY
PTT_PTY=/tmp/web_ptt
"""

with open(CONF_PATH, "w", encoding="utf-8") as f:
    f.write(content + addition)

print(f"svxlink.conf erfolgreich erweitert ({CONF_PATH}).")
