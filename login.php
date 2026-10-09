<?php
session_start();
require_once __DIR__ . '/includes/beveiliging.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/remember_me.php';

// Als er al een actieve sessie is, of een geldige remember-me cookie,
// hoeft de gebruiker niet opnieuw in te loggen
if (onthoudMijValideren($conn)) {
    header("Location: paginas/dashboard.php");
    exit;
}

onthoudMijOpruimen($conn);

$foutmelding = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        //Controleert of de gebruiker bestaat in de database
        $gebruikersnaam = trim($_POST["gebruikersnaam"]);
        $wachtwoord = $_POST["wachtwoord"];
        $sql = "SELECT *
                FROM gebruikers
                WHERE gebruikersnaam = ?";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Voorbereiden van query mislukt.");
        }

        $stmt->bind_param("s", $gebruikersnaam);

        if (!$stmt->execute()) {
            throw new Exception("Uitvoeren van query mislukt.");
        }

        $result = $stmt->get_result();

        if ($rij = $result->fetch_assoc()) {
            //Verifieert het wachtwoord als die klopt wordt je doorgestuurd naar het dashboard
            if (password_verify($wachtwoord, $rij["wachtwoord"])) {
                $_SESSION["idGebruikers"] = $rij["idGebruikers"];
                $_SESSION["gebruikersnaam"] = $rij["gebruikersnaam"];
                $_SESSION["rol"] = $rij["rol"];
                $_SESSION["idBedrijven"] = $rij["idBedrijven"];
                $_SESSION["moet_wachtwoord_wijzigen"] = (bool)$rij["moet_wachtwoord_wijzigen"];

                // "Onthoud mij" - maakt een veilig selector/validator-token aan voor 30 dagen
                if (isset($_POST["onthoud_mij"])) {
                    onthoudMijAanmaken($conn, (int)$rij["idGebruikers"]);
                }

                header("Location: paginas/dashboard.php");
                exit;
            } else {
                $foutmelding = "Onjuist wachtwoord.";
            }
        } else {
            $foutmelding = "Gebruiker niet gevonden.";
        }
    } catch (Exception $e) {
        $foutmelding = "Er is een fout opgetreden tijdens het inloggen.";

        error_log("Login fout: " . $e->getMessage());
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
    <title>Inloggen - VOAB Roosterplanner</title>
    <meta name="description" content="Inlogpagina van de VOAB Roosterplanner, het roosterprogramma voor medewerkers van VOAB.">
    <meta name="robots" content="noindex, nofollow">
    <link rel="stylesheet" href="style.css">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
</head>

<body>

    <div class="login-container">
        <img src="images/voabLogo.png" alt="VOAB logo" class="login-logo">
        <h1>Inloggen</h1>
        <p class="login-uitleg">
            Log in met je persoonlijke account om je rooster, verlofaanvragen en uren te bekijken.
        </p>

        <?php if ($foutmelding != ""): ?>
            <p class="error"><?php echo $foutmelding; ?></p>
        <?php endif; ?>

        <form method="POST" action="">
            <label for="gebruikersnaam">Gebruikersnaam</label>
            <input type="text" name="gebruikersnaam" id="gebruikersnaam" autocomplete="username" required>

            <label for="wachtwoord">Wachtwoord</label>
            <input type="password" name="wachtwoord" id="wachtwoord" autocomplete="current-password" required>

            <label class="onthoud-mij-label">
                <input type="checkbox" name="onthoud_mij" id="onthoud_mij">
                Onthoud mij voor 30 dagen
            </label>

            <button type="submit">Inloggen</button>
        </form>

        <p class="login-hulp">
            Wachtwoord vergeten of geen account? Neem contact op met de beheerder van VOAB.
        </p>
    </div>

    <footer class="login-voet">
        <p>VOAB Roosterplanner &middot; Alleen voor medewerkers van VOAB</p>
        <p>Je gegevens worden beveiligd verstuurd en alleen gebruikt voor het rooster.</p>
    </footer>

</body>

</html>