<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
/**
 * Plant einen System-Neustart in 60 Sekunden und aktiviert die Dashboard-Warnbox.
 */
function scheduleSystemReboot(string $reason = "Systemänderung abgeschlossen"): void {
    $flagFile = '/tmp/svx_reboot_pending';
    file_put_contents($flagFile, json_encode([
        'ts'     => time(),
        'reason' => $reason
    ]));
    exec('sudo shutdown -r +1 ' . escapeshellarg($reason) . ' >/dev/null 2>&1 &');
    if (function_exists('renderRebootBanner')) renderRebootBanner();
}

/**
 * Prüft auf einen geplanten Neustart, verarbeitet den Abbruch-Button und zeigt die Warnbox an.
 */
function renderRebootBanner(): void {
    $flagFile = '/tmp/svx_reboot_pending';

    // 1. Button "Jetzt sofort neu starten" wurde geklickt
    if (isset($_POST['now_svx_reboot']) && file_exists($flagFile)) {
        exec('sudo shutdown -c >/dev/null 2>&1');
        @unlink($flagFile);
        echo '<div style="background:#2980b9; color:#fff; padding:12px; text-align:center; font-weight:bold; font-family:sans-serif; border-bottom:2px solid #1f618d;">
                🔄 Raspberry Pi startet jetzt sofort neu... Bitte ca. 45 Sekunden warten und danach die Seite neu laden.
              </div>';
        exec('sudo shutdown -r now >/dev/null 2>&1 &');
        return;
    }

    // 2. Button "Neustart abbrechen" wurde geklickt
    if (isset($_POST['cancel_svx_reboot']) && file_exists($flagFile)) {
        exec('sudo shutdown -c >/dev/null 2>&1');
        @unlink($flagFile);
        echo '<div style="background:#27ae60; color:#fff; padding:12px; text-align:center; font-weight:bold; font-family:sans-serif; border-bottom:2px solid #1e8449;">
                ✓ Automatischer Neustart wurde abgebrochen. Bitte den Raspberry Pi bei Gelegenheit manuell neu starten.
              </div>';
        return;
    }

    // 3. Prüfen, ob ein Neustart ansteht
    if (!file_exists($flagFile)) {
        return;
    }

    $raw    = (string)file_get_contents($flagFile);
    $data   = json_decode($raw, true);
    $start  = isset($data['ts']) ? (int)$data['ts'] : (int)trim($raw);
    $reason = !empty($data['reason']) ? htmlspecialchars($data['reason']) : 'Systemneustart erforderlich';
    $remain = max(0, 60 - (time() - $start));

    if ($remain <= 0) {
        @unlink($flagFile);
        return;
    }

    echo '<div id="svx-reboot-banner" style="background:#c0392b; color:#fff; padding:14px; text-align:center; font-family:sans-serif; border-bottom:3px solid #922b21; position:relative; z-index:9999;">
        <form method="post" style="margin:0; display:inline-flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:10px;">
            <span style="font-size:15px; font-weight:bold;">
                ⚠️ ' . $reason . ' – Systemneustart in <span id="svx-rb-sec">' . $remain . '</span> Sekunden!
            </span>
            <button type="submit" name="now_svx_reboot" style="background:#2c3e50; color:#fff; border:1px solid #fff; padding:6px 14px; font-size:14px; font-weight:bold; border-radius:4px; cursor:pointer;">
                Jetzt sofort neu starten
            </button>
            <button type="submit" name="cancel_svx_reboot" style="background:#fff; color:#c0392b; border:none; padding:6px 14px; font-size:14px; font-weight:bold; border-radius:4px; cursor:pointer;">
                Neustart abbrechen
            </button>
        </form>
    </div>
    <script>
    (() => {
        let sec = ' . $remain . ';
        const el = document.getElementById("svx-rb-sec");
        const iv = setInterval(() => {
            sec--;
            if (sec <= 0) {
                clearInterval(iv);
                el.innerText = "0 (Neustart läuft...)";
            } else {
                el.innerText = sec;
            }
        }, 1000);
    })();
    </script>';
}

function renderRebootBanneralt(): void {
    $flagFile = '/tmp/svx_reboot_pending';
echo "ACHTUNG: " . $flagFile . "exisitiert<br>";
    // 1. Abbruch-Button wurde geklickt
    if (isset($_POST['cancel_svx_reboot']) && file_exists($flagFile)) {
        exec('sudo shutdown -c >/dev/null 2>&1');
        @unlink($flagFile);
        echo '<div style="background:#27ae60; color:#fff; padding:12px; text-align:center; font-weight:bold; font-family:sans-serif; border-bottom:2px solid #1e8449;">
                ✓ Automatischer Neustart wurde abgebrochen. Bitte den Raspberry Pi bei Gelegenheit manuell neu starten.
              </div>';
        return;
    }

    // 2. Prüfen, ob ein Neustart ansteht
    if (!file_exists($flagFile)) {
        return;
    }

    $raw    = (string)file_get_contents($flagFile);
    $data   = json_decode($raw, true);
    $start  = isset($data['ts']) ? (int)$data['ts'] : (int)trim($raw);
    $reason = !empty($data['reason']) ? htmlspecialchars($data['reason']) : 'Systemneustart erforderlich';
    $remain = max(0, 60 - (time() - $start));

    if ($remain <= 0) {
        @unlink($flagFile);
        return;
    }

    echo '<div id="svx-reboot-banner" style="background:#c0392b; color:#fff; padding:14px; text-align:center; font-family:sans-serif; border-bottom:3px solid #922b21; position:relative; z-index:9999;">
        <form method="post" style="margin:0; display:inline-flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:12px;">
            <span style="font-size:15px; font-weight:bold;">
                ⚠️ ' . $reason . ' – Systemneustart in <span id="svx-rb-sec">' . $remain . '</span> Sekunden!
            </span>
            <button type="submit" name="cancel_svx_reboot" style="background:#fff; color:#c0392b; border:none; padding:6px 14px; font-size:14px; font-weight:bold; border-radius:4px; cursor:pointer;">
                Neustart abbrechen
            </button>
        </form>
    </div>
    <script>
    (() => {
        let sec = ' . $remain . ';
        const el = document.getElementById("svx-rb-sec");
        const iv = setInterval(() => {
            sec--;
            if (sec <= 0) {
                clearInterval(iv);
                el.innerText = "0 (Neustart läuft...)";
            } else {
                el.innerText = sec;
            }
        }, 1000);
    })();
    </script>';
}

?>
