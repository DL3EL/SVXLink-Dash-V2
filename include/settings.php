<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$progname = basename($_SERVER['SCRIPT_FILENAME'],".php");
include_once __DIR__ . "/config.php";
include_once __DIR__ . "/functions.php";
include_once __DIR__ . "/tools.php";
$dbversionFile = DL3EL . "/dbversion";
$dbversion = is_readable($dbversionFile) ? trim(file_get_contents($dbversionFile)) : "";
// $dbversion = shell_exec('cat ' . $dbversionFile);

// svxlink.conf einmalig zentral einlesen und Grundwerte bereitstellen
if ((defined ('debug')) && (debug > 0)) echo "settings.php, Call:" . $callsign . ", Network:" . $fmnetwork . "<br>";
if (($fmnetwork ==="") || ($callsign === "NOCALL")) {
    $svxConfigFile = SVXCONFPATH . SVXCONFIG;
    $svxconfig = parse_svx_ini($svxConfigFile);
    $fmnetwork = getfmnetwork($nodeinfo,$callsign);
}    

// Netzwerk-Konstanten
$uknetwork = "uk.wide.svxlink.uk";
$uknetwork_state = "ukwide.svxlink.net";
$uknetwork_lh = "https://svxlink.qsos.uk/status";
$nanetwork = "north.america.svxlink.net";
$nanetwork_state = "north.america.svxlink.net";
$nanetwork_lh = "https://north.america.svxlink.net/status.php?json";
?>
