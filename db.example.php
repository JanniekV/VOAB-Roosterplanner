<?php
// VOORBEELDBESTAND - veilig om op GitHub te zetten.
// Kopieer dit bestand naar "db.php" en vul je eigen gegevens in.
// "db.php" staat in .gitignore en wordt dus nooit mee gepusht.

// Hosting op de live
$host = "vul-hier-de-live-host-in";
$dbname = "vul-hier-de-live-databasenaam-in";
$username = "vul-hier-de-live-gebruikersnaam-in";
$password = "vul-hier-het-live-wachtwoord-in";

// Hosting local
// $host = "localhost";
// $dbname = "rooster_maker";
// $username = "root";
// $password = "";

try {
    $conn = new mysqli($host, $username, $password, $dbname);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    error_log("DB-verbinding mislukt: " . $e->getMessage());
    die("Verbinding met de database mislukt.");
}
?>
