<?php
/**
 * SVXLink Multi-Instance Dashboard (dash.php)
 *
 * Beispiel für die Einbindung in der konfig.php:
 * define("DL3EL_EXTERN1", "http://192.168.241.67/display/dash.php?url=http://44.149.162.71/display/display-json.php,http://44.149.160.197/display/display-json.php,http://192.168.192.135/display/display-json.php,http://192.168.1.138/display/display-json.php");
 * define("DL3EL_EXTERN1_NAME", "Dashboards");
 */

// Parameter 'url' prüfen (kommagetrennte Liste, Pflichtparameter)
if (empty($_GET['url']) || !is_string($_GET['url'])) {
    http_response_code(400);
    exit('Fehler: Parameter "url" fehlt. Aufruf z.B.: dash.php?url=http://192.168.241.61/display/display-json.php');
}

$rawUrls = array_filter(array_map('trim', explode(',', $_GET['url'])));
$urls = [];

foreach ($rawUrls as $u) {
    if (filter_var($u, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string)parse_url($u, PHP_URL_SCHEME));
        if ($scheme === 'http' || $scheme === 'https') {
            $urls[] = $u;
        }
    }
}

if (empty($urls)) {
    http_response_code(400);
    exit('Fehler: Keine gültige http/https URL im Parameter "url" gefunden.');
}

/**
 * Ruft mehrere URLs ab – parallel via curl_multi (falls verfügbar),
 * sonst sequenziell über file_get_contents.
 */
function fetchUrls(array $urls, int $timeout = 3): array {
    $results = [];

    if (function_exists('curl_multi_init')) {
        $mh = curl_multi_init();
        $handles = [];

        foreach ($urls as $idx => $url) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_USERAGENT      => 'SVXLink-Dashboard/1.0',
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh, 0.2);
            }
        } while ($active && $status === CURLM_OK);

        foreach ($handles as $idx => $ch) {
            $content = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $results[$idx] = ($content !== false && $httpCode >= 200 && $httpCode < 400) ? $content : false;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return $results;
    }

    // Fallback ohne php-curl
    $ctx = stream_context_create([
        'http' => [
            'timeout' => $timeout,
            'header'  => "User-Agent: SVXLink-Dashboard/1.0\r\n",
        ]
    ]);
    foreach ($urls as $idx => $url) {
        $results[$idx] = @file_get_contents($url, false, $ctx);
    }

    return $results;
}

$rawResponses = fetchUrls($urls, 3);
$instances = [];

foreach ($urls as $idx => $url) {
    $raw = $rawResponses[$idx] ?? false;
    $decoded = $raw ? json_decode($raw, true) : null;
    $instances[] = [
        'url'  => $url,
        'data' => (is_array($decoded) && !empty($decoded['ok'])) ? $decoded : null,
    ];
}

function e($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="15">
    <title>SVXLink Dashboards</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #e6e6e6;
            color: #111111;
            padding: 10px;
            font-size: 13px;
        }
        .container { max-width: 1150px; margin: 0 auto; }
        .instance-block {
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 2px solid #999999;
        }
        .instance-block:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        .error-box {
            background: #ffe6e6;
            border: 2px solid #cc0000;
            color: #990000;
            padding: 12px 15px;
            font-weight: bold;
        }
        .top-bar {
            background: #0000cc;
            color: #ffffff;
            padding: 8px 12px;
            border: 1px solid #000080;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 10px;
        }
        .callsign { font-size: 1.25rem; font-weight: bold; letter-spacing: 0.5px; }
        .sub { font-size: 0.85rem; color: #e0e0ff; }
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            border: 1px solid rgba(0,0,0,0.25);
        }
        .badge-green { background: #00b300; color: #ffffff; }
        .badge-lightgreen { background: #99ff99; color: #004d00; }
        .badge-red { background: #e60000; color: #ffffff; }
        .badge-blue { background: #0000ff; color: #ffffff; font-family: Consolas, monospace; }
        .badge-gray { background: #dcdcdc; color: #444444; }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        .box {
            background: #ffffff;
            border: 1px solid #999999;
        }
        .box-header {
            background: #0000cc;
            color: #ffffff;
            font-weight: bold;
            padding: 5px 10px;
            font-size: 13px;
        }
        .box-body { padding: 8px 10px; }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
            border-bottom: 1px solid #e0e0e0;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: #444444; font-weight: bold; }
        .tg-list { display: flex; flex-wrap: wrap; gap: 6px; }
        .tg-item {
            background: #f2f2f2;
            border: 1px solid #b0b0b0;
            padding: 3px 6px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
        }
        .tg-item.active {
            background: #ccffcc;
            border-color: #009900;
            font-weight: bold;
        }
        table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
        th {
            background: #0000cc;
            color: #ffffff;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #000099;
        }
        td {
            padding: 5px 8px;
            border: 1px solid #cccccc;
        }
        tbody tr:nth-child(even) { background: #f4f4f4; }
        tbody tr:hover { background: #e6f0ff; }
        .mono { font-family: Consolas, Monaco, monospace; font-weight: bold; }
        .tx-on {
            background: #ff0000;
            color: #ffffff;
            padding: 2px 6px;
            border-radius: 3px;
            font-weight: bold;
        }
    </style>
</head>
<body>
<div class="container">

<?php foreach ($instances as $inst): ?>
    <?php $data = $inst['data']; ?>
    <div class="instance-block">

    <?php if (!$data): ?>
        <div class="error-box">
            Keine Verbindung zur SVXLink-API unter: <?= e($inst['url']) ?>
        </div>
    <?php else: ?>

        <div class="top-bar">
            <div>
                <span class="callsign"><?= e($data['callsign'] ?? 'N/A') ?></span>
                <span class="sub">
                    &nbsp;|&nbsp; Netz: <strong><?= e($data['network_name'] ?? '') ?></strong>
                    &nbsp;|&nbsp; <?= e($data['backend'] ?? '') ?> DB:<?= e($data['api_version'] ?? '') ?>
                </span>
            </div>
            <div>
                <?php $isListening = (($data['radio_status'] ?? '') === 'Listening'); ?>
                <span class="badge <?= $isListening ? 'badge-green' : 'badge-red' ?>">
                    <?= e($data['radio_status'] ?? 'Unknown') ?>
                </span>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <div class="box-header">System &amp; Reflector</div>
                <div class="box-body">
                    <div class="info-row">
                        <span class="info-label">Prozess:</span>
                        <span class="badge badge-lightgreen"><?= e($data['system']['process'] ?? '') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Reflector:</span>
                        <span><?= e($data['reflector_status'] ?? '') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Aktive TG / Default:</span>
                        <span>
                            <span class="badge badge-green">TG <?= e($data['tg']['active'] ?? '0') ?></span>
                            / <span class="badge badge-blue">TG <?= e($data['tg']['default'] ?? '0') ?></span>
                        </span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Letzter Reboot:</span>
                        <span class="mono"><?= e($data['system']['reboot'] ?? '') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Koordinaten:</span>
                        <span class="mono"><?= e($data['hs_lat'] ?? '') ?>, <?= e($data['hs_lon'] ?? '') ?></span>
                    </div>
                </div>
            </div>

            <div class="box">
                <div class="box-header">Logics &amp; Module</div>
                <div class="box-body">
                    <div class="info-row">
                        <span class="info-label">Aktive Logics:</span>
                        <span><?= e(implode(', ', $data['logics'] ?? [])) ?></span>
                    </div>
                    <div style="margin-top: 8px;">
                        <div class="info-label" style="margin-bottom: 5px;">Geladene Module:</div>
                        <div class="tg-list">
                            <?php foreach (($data['modules'] ?? []) as $mod): ?>
                                <span class="badge <?= !empty($mod['active']) ? 'badge-lightgreen' : 'badge-gray' ?>">
                                    <?= e($mod['name'] ?? '') ?>: <?= !empty($mod['active']) ? 'AN' : 'AUS' ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php if (!empty($data['controls']['dtmf'])): ?>
                    <div style="margin-top: 10px; padding-top: 6px; border-top: 1px solid #e0e0e0; font-size: 12px; color: #333333;">
                        <strong>DTMF:</strong>
                        Aktiv <span class="mono"><?= e($data['controls']['active_tg_command'] ?? '') ?></span> &middot;
                        Link <span class="mono"><?= e($data['controls']['link_tg_command'] ?? '') ?></span> &middot;
                        Mon <span class="mono"><?= e($data['controls']['monitor_tg_command'] ?? '') ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="box" style="margin-bottom: 10px;">
            <div class="box-header">Talkgroups (Monitor &amp; Aktiv)</div>
            <div class="box-body">
                <div class="tg-list">
                    <?php foreach (($data['tg']['list'] ?? []) as $tg): ?>
                        <div class="tg-item <?= !empty($tg['active']) ? 'active' : '' ?>">
                            <span class="badge <?= !empty($tg['active']) ? 'badge-green' : 'badge-blue' ?>">
                                <?= e($tg['id'] ?? '') ?>
                            </span>
                            <span><?= e(!empty($tg['name']) ? $tg['name'] : '---') ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="box">
            <div class="box-header">Last Heard</div>
            <table>
                <thead>
                    <tr>
                        <th>Zeit</th>
                        <th>Call</th>
                        <th>Name</th>
                        <th>TG</th>
                        <th>TG Name</th>
                        <th>Quelle</th>
                        <th>TX</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($data['last_heard'] ?? []) as $lh): ?>
                    <tr>
                        <td class="mono"><?= e($lh['time_local'] ?? '') ?> <small style="color:#666;">(<?= substr(e($lh['time'] ?? ''), 0, 10) ?>)</small></td>
                        <td class="mono">
                            <?= e($lh['callsign'] ?? '') ?>
                            <?php if (($lh['station'] ?? '') !== ($lh['callsign'] ?? '')): ?>
                                <small style="color:#555; font-weight:normal;">(<?= e($lh['station'] ?? '') ?>)</small>
                            <?php endif; ?>
                        </td>
                        <td><?= e(!empty($lh['fname']) ? $lh['fname'] : '–') ?></td>
                        <td><span class="badge badge-blue"><?= e($lh['talkgroup'] ?? '') ?></span></td>
                        <td><?= e(!empty($lh['target_name']) ? $lh['target_name'] : '---') ?></td>
                        <td><?= e($lh['src'] ?? '') ?> (<?= e($lh['mode'] ?? '') ?>)</td>
                        <td>
                            <?php if (($lh['tx'] ?? '') === 'ON'): ?>
                                <span class="tx-on">TX ON</span>
                            <?php else: ?>
                                <span style="color:#777;">OFF</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
    </div>
<?php endforeach; ?>

</div>
</body>
</html>
