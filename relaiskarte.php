<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include_once "include/config.php";         

// Falls die Konstante DL3EL hier noch nicht bekannt ist, ggf. deine Config-Datei einbinden:
// require_once 'config.php'; 

// $aprspos = (defined('DL3EL') ? DL3EL : __DIR__) . "/aprs-follow.pos";
$aprspos = DL3EL . "/aprs-follow.pos";
$targetUrl = "https://relais2.dl3el.de/ge/relaismap.html";

if (file_exists($aprspos)) {
    $filepos = trim(file_get_contents($aprspos));
    // echo "Pos: " . $filepos . "<br>"; // Nur zum Testen ohne header("Location: ...") nutzen!

    if (strpos($filepos, '^') !== false) {
        $qth = aprsToQthLocator($filepos);
        $targetUrl .= "?locator=" . urlencode($qth);
    } else {
        $targetUrl .= "?locator=JO40HD";
    }
} else {
    $targetUrl .= "?locator=JO40HD";
}

header("Location: " . $targetUrl);
exit;

function aprsToQthLocator(string $coordString): string {
    // String an '^' aufteilen (z. B. "5009.20N" und "00839.42E")
    [$latStr, $lonStr] = explode('^', trim($coordString));

    // Breite (Latitude) in Dezimalgrad umrechnen
    $latDir = strtoupper(substr($latStr, -1));
    $latDeg = (int) substr($latStr, 0, 2);
    $latMin = (float) substr($latStr, 2, -1);
    $lat = ($latDeg + $latMin / 60.0) * ($latDir === 'S' ? -1 : 1);

    // Länge (Longitude) in Dezimalgrad umrechnen
    $lonDir = strtoupper(substr($lonStr, -1));
    $lonDeg = (int) substr($lonStr, 0, 3);
    $lonMin = (float) substr($lonStr, 3, -1);
    $lon = ($lonDeg + $lonMin / 60.0) * ($lonDir === 'W' ? -1 : 1);

    // Versatz für das Maidenhead-System addieren
    $lon += 180.0;
    $lat += 90.0;

    // 1. Paar: Field (Großbuchstaben A-R)
    $fieldLon = chr(65 + (int) floor($lon / 20));
    $fieldLat = chr(65 + (int) floor($lat / 10));

    // 2. Paar: Square (Ziffern 0-9)
    $squareLon = (int) floor(fmod($lon, 20) / 2);
    $squareLat = (int) floor(fmod($lat, 10));

    // 3. Paar: Subsquare (Großbuchstaben A-X)
    $subLon = chr(65 + (int) floor((fmod($lon, 2) * 60) / 5));
    $subLat = chr(65 + (int) floor((fmod($lat, 1) * 60) / 2.5));

    return $fieldLon . $fieldLat . $squareLon . $squareLat . $subLon . $subLat;
// Beispielaufruf: echo aprsToQthLocator('5009.20N^00839.42E'); // Ausgabe: JO40HD
}

function showAprsMapLink() {
    $aprspos = DL3EL . "/aprs-follow.pos";
    
    if (file_exists($aprspos)) {
        $delta = time() - filemtime($aprspos);
        // if ($delta > 60) {
            $filepos = trim(file_get_contents($aprspos));
            $position = explode("^", $filepos);
            
            $lat = trim($position[0]);
            $lon = trim($position[1]);
            
            echo "<br>QTH: " . htmlspecialchars($lat) . " " . htmlspecialchars($lon);
            if (isset($position[3])) {
                echo "<br>from: " . htmlspecialchars($position[3]) . " (" . htmlspecialchars($position[2]) . ")";
            }
            
            // URL mit Koordinaten zusammenbauen
            $mapUrl = "https://relais2.dl3el.de/ge/dl3elmap.html?lat=" . urlencode($lat) . "&lon=" . urlencode($lon);
            
            // Variante A: Als klickbaren Link ausgeben
            // echo '<br><a href="' . $mapUrl . '" target="_blank">Relaiskarte</a>';
            
            // Variante B: Falls du direkt automatisch auf die Karte weiterleiten willst (dann Variante A auskommentieren und diese Zeile nutzen):
            header("Location: " . $mapUrl); 
            // exit;
        // }
    } else {
        echo "<br>Keine APRS-Positionsdatei gefunden.";
    }
// Aufruf der Funktion an der gewünschten Stelle:
//showAprsMapLink();
}

?>
