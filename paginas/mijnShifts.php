<?php
require_once __DIR__ . '/../includes/auth_check.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];

$gebruiker = null;
$resultShifts = null;

//Nederlandse dagnamen, zodat dit niet afhankelijk is van de taalinstelling van de server
$dagnamen = [1 => "Maandag", 2 => "Dinsdag", 3 => "Woensdag", 4 => "Donderdag", 5 => "Vrijdag", 6 => "Zaterdag", 7 => "Zondag"];

try {
    //Haalt de gegevens op van de gebruiker die nu is ingelogd
    $sqlGebruiker = "
        SELECT *
        FROM gebruikers
        WHERE idGebruikers = ?
    ";

    $stmtGebruiker = $conn->prepare($sqlGebruiker);

    if (!$stmtGebruiker) {
        throw new Exception("Gebruiker query kon niet worden voorbereid.");
    }

    $stmtGebruiker->bind_param("i", $idGebruikers);

    if (!$stmtGebruiker->execute()) {
        throw new Exception("Gebruiker kon niet worden opgehaald.");
    }

    $resultGebruiker = $stmtGebruiker->get_result();
    $gebruiker = $resultGebruiker->fetch_assoc();

    //Profiel na wijzigingen
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["profiel_opslaan"])) {
        $gebruikersnaam = trim($_POST["gebruikersnaam"] ?? "");
        $maandag = isset($_POST["maandag"]) ? 1 : 0;
        $dinsdag = isset($_POST["dinsdag"]) ? 1 : 0;
        $woensdag = isset($_POST["woensdag"]) ? 1 : 0;
        $donderdag = isset($_POST["donderdag"]) ? 1 : 0;
        $vrijdag = isset($_POST["vrijdag"]) ? 1 : 0;
        $zaterdag = isset($_POST["zaterdag"]) ? 1 : 0;
        $zondag = isset($_POST["zondag"]) ? 1 : 0;
        $werktBar = isset($_POST["werkt_bar"]) ? 1 : 0;
        $werktKeuken = isset($_POST["werkt_keuken"]) ? 1 : 0;

        $sqlUpdate = "
            UPDATE gebruikers
            SET gebruikersnaam = ?,
                beschikbaar_maandag = ?,
                beschikbaar_dinsdag = ?,
                beschikbaar_woensdag = ?,
                beschikbaar_donderdag = ?,
                beschikbaar_vrijdag = ?,
                beschikbaar_zaterdag = ?,
                beschikbaar_zondag = ?,
                werkt_bar = ?,
                werkt_keuken = ?
            WHERE idGebruikers = ?
        ";

        $stmtUpdate = $conn->prepare($sqlUpdate);

        if (!$stmtUpdate) {
            throw new Exception("Update query kon niet worden voorbereid.");
        }

        $stmtUpdate->bind_param(
            "siiiiiiiiii",
            $gebruikersnaam,
            $maandag,
            $dinsdag,
            $woensdag,
            $donderdag,
            $vrijdag,
            $zaterdag,
            $zondag,
            $werktBar,
            $werktKeuken,
            $idGebruikers
        );

        if (!$stmtUpdate->execute()) {
            throw new Exception("Gegevens konden niet worden opgeslagen.");
        }

        $_SESSION["gebruikersnaam"] = $gebruikersnaam;

        header("Location: mijnShifts.php");
        exit;
    }

    //Haalt de shifts op van de gebruiker 
    $sqlShifts = "
        SELECT *
        FROM shifts
        WHERE idGebruikers = ?
        AND starttijd >= CURDATE()
        ORDER BY starttijd ASC
    ";

    $stmtShifts = $conn->prepare($sqlShifts);

    if (!$stmtShifts) {
        throw new Exception("Shift query kon niet worden voorbereid.");
    }

    $stmtShifts->bind_param("i", $idGebruikers);

    if (!$stmtShifts->execute()) {
        throw new Exception("Shifts konden niet worden opgehaald.");
    }

    $resultShifts = $stmtShifts->get_result();
} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden. Probeer het later opnieuw.</p>";

    error_log("MijnShifts fout: " . $e->getMessage());
} finally {

    if (isset($stmtGebruiker) && $stmtGebruiker instanceof mysqli_stmt) {
        $stmtGebruiker->close();
    }

    if (isset($stmtUpdate) && $stmtUpdate instanceof mysqli_stmt) {
        $stmtUpdate->close();
    }

    if (isset($stmtShifts) && $stmtShifts instanceof mysqli_stmt) {
        $stmtShifts->close();
    }
}

//Opmerkingen bij hele dagen ophalen (apart, zodat deze pagina ook werkt als dit mislukt)
$opmerkingenPerDag = [];

try {
    $idBedrijvenOpmerking = (int)$_SESSION["idBedrijven"];

    $sqlOpmerkingen = "
        SELECT
            datum,
            tekst
        FROM dagopmerkingen
        WHERE idBedrijven = ?
        AND datum >= CURDATE()
    ";

    $stmtOpmerkingen = $conn->prepare($sqlOpmerkingen);

    if (!$stmtOpmerkingen) {
        throw new Exception("Opmerkingen query kon niet worden voorbereid.");
    }

    $stmtOpmerkingen->bind_param("i", $idBedrijvenOpmerking);

    if (!$stmtOpmerkingen->execute()) {
        throw new Exception("Opmerkingen konden niet worden opgehaald.");
    }

    $resultOpmerkingen = $stmtOpmerkingen->get_result();

    while ($opmerkingRij = $resultOpmerkingen->fetch_assoc()) {
        $opmerkingenPerDag[$opmerkingRij["datum"]] = $opmerkingRij["tekst"];
    }
} catch (Exception $e) {

    error_log("Dagopmerkingen ophalen fout: " . $e->getMessage());
} finally {

    if (isset($stmtOpmerkingen) && $stmtOpmerkingen instanceof mysqli_stmt) {
        $stmtOpmerkingen->close();
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mijn Shifts</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>

    <style>

    </style>
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="mijnshifts-container">
        <div class="bovenbalk">
            <h1>Mijn Shifts</h1>
            <button type="button" class="open-profiel-knop primary-button" onclick="openProfielModal()">
                Mijn gegevens aanpassen
            </button>
        </div>

        <p>Welkom <?php echo htmlspecialchars($_SESSION["gebruikersnaam"]); ?>, hieronder staan al jouw shifts.</p>

        <div class="shifts-lijst">
            <!-- Voor elke shift die je hebt wordt er een nieuw blokje gemaakt -->
            <?php if ($resultShifts && $resultShifts->num_rows > 0): ?>
                <?php while ($shift = $resultShifts->fetch_assoc()): ?>
                    <?php
                        $locatieSlug = strtolower(trim($shift['locatie'] ?? ''));
                        $locatieClass = in_array($locatieSlug, ['bar', 'keuken'], true) ? 'shift-locatie-' . $locatieSlug : '';
                    ?>
                    <div class="shift-kaart <?php echo $locatieClass; ?>">
                        <h3><?php echo htmlspecialchars($shift["locatie"]); ?></h3>
                        <p><strong>Datum:</strong> <?php echo $dagnamen[(int)date("N", strtotime($shift["starttijd"]))]; ?> <?php echo date("d-m-Y", strtotime($shift["starttijd"])); ?></p>
                        <p><strong>Tijd:</strong> <?php echo date("H:i", strtotime($shift["starttijd"])); ?> - <?php echo date("H:i", strtotime($shift["eindtijd"])); ?></p>
                        <p><strong>Extra informatie:</strong> <?php echo htmlspecialchars($shift["informatie"] ?? ""); ?></p>
                        <?php $opmerkingDag = $opmerkingenPerDag[date("Y-m-d", strtotime($shift["starttijd"]))] ?? ""; ?>
                        <?php if ($opmerkingDag !== ""): ?>
                            <div class="dag-opmerking">
                                <strong>Opmerking bij deze dag:</strong><br>
                                <?php echo nl2br(htmlspecialchars($opmerkingDag)); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p>Je hebt nog geen shifts toegewezen gekregen.</p>
            <?php endif; ?>
        </div>
    </main>

    <div id="profielModal" class="modal">
        <div class="modal-content">
            <div class="modal-scroll-inner">
                <!-- Opent een popup om je eigen gegevens aan te passen -->
                <h3>Mijn gegevens aanpassen</h3>

                <form method="post">
                    <input type="hidden" name="profiel_opslaan" value="1">

                    <label for="gebruikersnaam">Gebruikersnaam</label>
                    <input type="text" name="gebruikersnaam" id="gebruikersnaam" value="<?php echo htmlspecialchars($gebruiker["gebruikersnaam"]); ?>" required>

                    <label>Beschikbaar op:</label>
                    <div class="checkbox-groep">
                        <label><input type="checkbox" name="maandag" <?php echo !empty($gebruiker["beschikbaar_maandag"]) ? "checked" : ""; ?>> Maandag</label>
                        <label><input type="checkbox" name="dinsdag" <?php echo !empty($gebruiker["beschikbaar_dinsdag"]) ? "checked" : ""; ?>> Dinsdag</label>
                        <label><input type="checkbox" name="woensdag" <?php echo !empty($gebruiker["beschikbaar_woensdag"]) ? "checked" : ""; ?>> Woensdag</label>
                        <label><input type="checkbox" name="donderdag" <?php echo !empty($gebruiker["beschikbaar_donderdag"]) ? "checked" : ""; ?>> Donderdag</label>
                        <label><input type="checkbox" name="vrijdag" <?php echo !empty($gebruiker["beschikbaar_vrijdag"]) ? "checked" : ""; ?>> Vrijdag</label>
                        <label><input type="checkbox" name="zaterdag" <?php echo !empty($gebruiker["beschikbaar_zaterdag"]) ? "checked" : ""; ?>> Zaterdag</label>
                        <label><input type="checkbox" name="zondag" <?php echo !empty($gebruiker["beschikbaar_zondag"]) ? "checked" : ""; ?>> Zondag</label>
                    </div>

                    <label>Ik werk bij:</label>
                    <div class="checkbox-groep">
                        <label><input type="checkbox" name="werkt_bar" <?php echo !empty($gebruiker["werkt_bar"]) ? "checked" : ""; ?>> Bar</label>
                        <label><input type="checkbox" name="werkt_keuken" <?php echo !empty($gebruiker["werkt_keuken"]) ? "checked" : ""; ?>> Keuken</label>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="secondary-button" onclick="sluitProfielModal()">Annuleren</button>
                        <button type="submit" class="primary-button">Opslaan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function openProfielModal() {
            document.getElementById("profielModal").style.display = "block";
            document.body.classList.add("modal-open");
        }

        function sluitProfielModal() {
            document.getElementById("profielModal").style.display = "none";
            document.body.classList.remove("modal-open");
        }

        window.onclick = function(event) {
            const modal = document.getElementById("profielModal");
            if (event.target === modal) {
                sluitProfielModal();
            }
        }
    </script>

</body>

</html>