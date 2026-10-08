<?php
session_start();
require_once __DIR__ . '/../db.php';

// inloggen als beheerder: JanniekV WW:Test@9571 <- Standaard wachtwoord

// Let op: GEEN moet_wachtwoord_wijzigen check hier, anders redirect-loop
if (!isset($_SESSION["idGebruikers"])) {
    header("Location: ../login.php");
    exit;
}

$foutmelding = "";
$succesmelding = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $nieuw = $_POST["nieuw_wachtwoord"] ?? "";
        $herhaal = $_POST["herhaal_wachtwoord"] ?? "";

        if (strlen($nieuw) < 8) {
            $foutmelding = "Wachtwoord moet minimaal 8 tekens bevatten.";
        } elseif ($nieuw !== $herhaal) {
            $foutmelding = "De wachtwoorden komen niet overeen.";
        } else {
            $hash = password_hash($nieuw, PASSWORD_DEFAULT);

            $sql = "UPDATE gebruikers
                    SET wachtwoord = ?, moet_wachtwoord_wijzigen = 0
                    WHERE idGebruikers = ?";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception("Update query kon niet worden voorbereid.");
            }

            $stmt->bind_param("si", $hash, $_SESSION["idGebruikers"]);

            if (!$stmt->execute()) {
                throw new Exception("Wachtwoord kon niet worden opgeslagen.");
            }

            $_SESSION["moet_wachtwoord_wijzigen"] = false;

            header("Location: dashboard.php");
            exit;
        }
    } catch (Exception $e) {
        $foutmelding = "Er is een fout opgetreden bij het wijzigen van je wachtwoord.";
        error_log("Wachtwoord wijzigen fout: " . $e->getMessage());
    } finally {
        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wachtwoord wijzigen - Rooster Maker</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
</head>

<body>

    <div class="login-container">
        <h1>Wachtwoord wijzigen</h1>

        <p>Je logt nog in met een standaard wachtwoord. Kies hieronder een nieuw, persoonlijk wachtwoord om verder te gaan.</p>

        <?php if ($foutmelding != ""): ?>
            <p class="error"><?php echo $foutmelding; ?></p>
        <?php endif; ?>

        <form method="POST" action="">
            <label for="nieuw_wachtwoord">Nieuw wachtwoord</label>
            <input type="password" name="nieuw_wachtwoord" id="nieuw_wachtwoord" minlength="8" required>

            <label for="herhaal_wachtwoord">Herhaal nieuw wachtwoord</label>
            <input type="password" name="herhaal_wachtwoord" id="herhaal_wachtwoord" minlength="8" required>

            <button type="submit">Wachtwoord opslaan</button>
        </form>
    </div>

</body>

</html>