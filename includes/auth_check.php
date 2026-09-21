<?php
session_start();

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/remember_me.php';

// Probeert automatisch in te loggen via een geldige remember-me cookie
// als er nog geen actieve sessie is, en ruimt af en toe verlopen tokens op.
onthoudMijValideren($conn);
onthoudMijOpruimen($conn);

// Basis inlogcheck
if (!isset($_SESSION["idGebruikers"])) {
    header("Location: /login.php");
    exit;
}

// Afdwingen wachtwoordwijziging
$huidigeFile = basename($_SERVER['PHP_SELF']);

if (!empty($_SESSION["moet_wachtwoord_wijzigen"]) && $huidigeFile !== 'wachtwoord_wijzigen.php') {
    header("Location: /paginas/wachtwoord_wijzigen.php");
    exit;
}
?>
