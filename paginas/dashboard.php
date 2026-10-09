<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/voorkeuren.php';
require_once __DIR__ . '/../includes/ruilen.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];
$idBedrijven = (int)$_SESSION["idBedrijven"];
$rol = $_SESSION["rol"];

$resultPersoonlijk = null;
$resultOpen = null;
$mededelingTekst = "";
$meldingMededeling = "";

//Nederlandse dagnamen, zodat dit niet afhankelijk is van de taalinstelling van de server
$dagnamen = [1 => "Maandag", 2 => "Dinsdag", 3 => "Woensdag", 4 => "Donderdag", 5 => "Vrijdag", 6 => "Zaterdag", 7 => "Zondag"];


// Mededeling opslaan (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["mededeling_opslaan"]) && $rol === "beheerder") {

    try {
        $nieuweTekst = trim($_POST["mededeling_tekst"] ?? "");

        $sqlUpsert = "
            INSERT INTO mededelingen (idBedrijven, tekst, aangepast_door)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                tekst = VALUES(tekst),
                aangepast_door = VALUES(aangepast_door),
                aangepast_op = CURRENT_TIMESTAMP
        ";

        $stmtUpsert = $conn->prepare($sqlUpsert);

        if (!$stmtUpsert) {
            throw new Exception("Mededeling query kon niet worden voorbereid.");
        }

        $stmtUpsert->bind_param("isi", $idBedrijven, $nieuweTekst, $idGebruikers);

        if (!$stmtUpsert->execute()) {
            throw new Exception("Mededeling kon niet worden opgeslagen.");
        }

        header("Location: dashboard.php");
        exit;

    } catch (Exception $e) {

        $meldingMededeling = "Er is een fout opgetreden bij het opslaan van de mededeling.";

        error_log("Mededeling opslaan fout: " . $e->getMessage());

    } finally {

        if (isset($stmtUpsert) && $stmtUpsert instanceof mysqli_stmt) {
            $stmtUpsert->close();
        }
    }
}

try {
    // Persoonlijke shifts ophalen
    $sqlPersoonlijk = "SELECT *
                       FROM shifts
                       WHERE idGebruikers = ?
                       AND starttijd >= NOW()
                       ORDER BY starttijd ASC
                       LIMIT 5";

    $stmtPersoonlijk = $conn->prepare($sqlPersoonlijk);

    if (!$stmtPersoonlijk) {
        throw new Exception("Persoonlijke shifts query kon niet worden voorbereid.");
    }

    $stmtPersoonlijk->bind_param("i", $idGebruikers);

    if (!$stmtPersoonlijk->execute()) {
        throw new Exception("Persoonlijke shifts konden niet worden opgehaald.");
    }

    $resultPersoonlijk =$stmtPersoonlijk->get_result();

    // Open shifts ophalen
    $sqlOpen = "SELECT *
                FROM shifts
                WHERE idBedrijven = ?
                AND idGebruikers IS NULL
                AND starttijd >= NOW()
                ORDER BY starttijd ASC
                LIMIT 5";

    $stmtOpen = $conn->prepare($sqlOpen);

    if (!$stmtOpen) {
        throw new Exception("Open shifts query kon niet worden voorbereid.");
    }

    $stmtOpen->bind_param("i", $idBedrijven);

    if (!$stmtOpen->execute()) {
        throw new Exception("Open shifts konden niet worden opgehaald.");
    }

    $resultOpen = $stmtOpen->get_result();

    // Mededeling ophalen
    $sqlMededeling = "
        SELECT tekst
        FROM mededelingen
        WHERE idBedrijven = ?
    ";

    $stmtMededeling = $conn->prepare($sqlMededeling);

    if (!$stmtMededeling) {
        throw new Exception("Mededeling query kon niet worden voorbereid.");
    }

    $stmtMededeling->bind_param("i", $idBedrijven);

    if (!$stmtMededeling->execute()) {
        throw new Exception("Mededeling kon niet worden opgehaald.");
    }

    $resultMededeling = $stmtMededeling->get_result();
    $rijMededeling = $resultMededeling->fetch_assoc();
    $mededelingTekst = $rijMededeling["tekst"] ?? "";

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het ophalen van de gegevens.</p>";

    error_log("Dashboard fout: " . $e->getMessage());

} finally {

    if (isset($stmtPersoonlijk) && $stmtPersoonlijk instanceof mysqli_stmt) {
        $stmtPersoonlijk->close();
    }

    if (isset($stmtOpen) && $stmtOpen instanceof mysqli_stmt) {
        $stmtOpen->close();
    }

    if (isset($stmtMededeling) && $stmtMededeling instanceof mysqli_stmt) {
        $stmtMededeling->close();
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

//Voorkeuren op open shifts (apart, zodat deze pagina ook werkt als de tabel ontbreekt)
$voorkeurenPerShift = haalVoorkeuren($conn, $idBedrijven);

//Ruilverzoeken: openstaande verzoeken aan deze gebruiker, en voor de beheerder de recente ruilen
$aantalRuilverzoeken = telInkomendeRuilverzoeken($conn, $idGebruikers, $idBedrijven);
$recenteRuilen = [];

if ($rol === "beheerder") {
    try {
        $recenteRuilen = ruilQuery(
            $conn,
            "SELECT r.*, ga.gebruikersnaam AS naam_aanvrager, go.gebruikersnaam AS naam_ontvanger
             FROM shift_ruilverzoeken r
             LEFT JOIN gebruikers ga ON ga.idGebruikers = r.idAanvrager
             LEFT JOIN gebruikers go ON go.idGebruikers = r.idOntvanger
             WHERE r.idBedrijven = ? AND r.status = 'Geaccepteerd'
             ORDER BY r.afgehandeld_op DESC
             LIMIT 5",
            "i",
            [$idBedrijven]
        );
    } catch (Exception $e) {

        error_log("Recente ruilen ophalen fout: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Rooster Maker</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="dashboard-container">
        <h1>Welkom <?php echo htmlspecialchars($_SESSION["gebruikersnaam"]); ?></h1>

        <?php if (($_GET["fout"] ?? "") === "voorkeur"): ?>
            <p class="error">Je voorkeur kon niet worden opgeslagen. Controleer of de database is bijgewerkt (tabel shift_voorkeuren).</p>
        <?php endif; ?>

        <?php if ($aantalRuilverzoeken > 0): ?>
            <p class="ruil-banner">
                Je hebt <?php echo $aantalRuilverzoeken; ?> ruilverzoek<?php echo $aantalRuilverzoeken > 1 ? "en" : ""; ?> van een collega.
                <a href="ruilen.php">Bekijk en reageer</a>
            </p>
        <?php endif; ?>

        <section class="mededeling-box">
            <div class="mededeling-header">
                <h2>Mededelingen</h2>

                <?php if ($rol === "beheerder"): ?>
                    <button type="button" class="primary-button" onclick="openMededelingModal()">
                        Mededeling bewerken
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($mededelingTekst !== ""): ?>
                <p class="mededeling-tekst"><?php echo nl2br(htmlspecialchars($mededelingTekst)); ?></p>
            <?php else: ?>
                <p class="mededeling-leeg">Er is momenteel geen mededeling.</p>
            <?php endif; ?>
        </section>

        <div class="dashboard-grid">
            <section class="dashboard-box">
                <!-- Toont je eigen komende 5 shifts  -->
                <h2>Mijn eerstvolgende shifts</h2>

                <?php if (mysqli_num_rows($resultPersoonlijk) > 0): ?>
                    <?php while ($shift = mysqli_fetch_assoc($resultPersoonlijk)): ?>
                        <?php
                            $locatieSlug = strtolower(trim($shift['locatie'] ?? ''));
                            $locatieClass = in_array($locatieSlug, ['bar', 'keuken'], true) ? 'shift-locatie-' . $locatieSlug : '';
                        ?>
                        <div class="shift-card <?php echo $locatieClass; ?>">
                            <h3><?php echo htmlspecialchars($shift["locatie"]); ?></h3>
                            <p><strong>Datum:</strong> <?php echo $dagnamen[(int)date("N", strtotime($shift["starttijd"]))]; ?> <?php echo date("d-m-Y", strtotime($shift["starttijd"])); ?></p>
                            <p><strong>Tijd:</strong> <?php echo date("H:i", strtotime($shift["starttijd"])); ?> - <?php echo date("H:i", strtotime($shift["eindtijd"])); ?></p>
                            <p><?php echo htmlspecialchars($shift["informatie"] ?? ""); ?></p>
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
                    <p>Je hebt nog geen geplande shifts.</p>
                <?php endif; ?>
            </section>

            <section class="dashboard-box">
                <!-- Toont de eerst volgende 5 shifts waar nog geen werknemer aan gekoppeld is  -->
                <h2>Openstaande shifts</h2>

                <?php if (mysqli_num_rows($resultOpen) > 0): ?>
                    <?php while ($shift = mysqli_fetch_assoc($resultOpen)): ?>
                        <?php
                            $locatieSlug = strtolower(trim($shift['locatie'] ?? ''));
                            $locatieClass = in_array($locatieSlug, ['bar', 'keuken'], true) ? 'shift-locatie-' . $locatieSlug : '';
                        ?>
                        <div class="shift-card open-shift <?php echo $locatieClass; ?>">
                            <h3><?php echo htmlspecialchars($shift["locatie"]); ?></h3>
                            <p><strong>Datum:</strong> <?php echo $dagnamen [(int)date("N", strtotime($shift["starttijd"]))]; ?> <?php echo date("d-m-Y", strtotime($shift["starttijd"])); ?></p>
                            <p><strong>Tijd:</strong> <?php echo date("H:i", strtotime($shift["starttijd"])); ?> - <?php echo date("H:i", strtotime($shift["eindtijd"])); ?></p>
                            <p><?php echo htmlspecialchars($shift["informatie"] ?? ""); ?></p>
                            <?php $opmerkingDag = $opmerkingenPerDag[date("Y-m-d", strtotime($shift["starttijd"]))] ?? ""; ?>
                            <?php if ($opmerkingDag !== ""): ?>
                                <div class="dag-opmerking">
                                    <strong>Opmerking bij deze dag:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($opmerkingDag)); ?>
                                </div>
                            <?php endif; ?>

                            <?php
                                $voorkeurLijst = $voorkeurenPerShift[(int)$shift["idShifts"]] ?? [];
                                $heeftVoorkeur = heeftVoorkeur($voorkeurLijst, $idGebruikers);
                            ?>
                            <div class="voorkeur-blok">
                                <?php if (!empty($voorkeurLijst)): ?>
                                    <p class="voorkeur-namen"><strong>Voorkeur van:</strong> <?php echo htmlspecialchars(voorkeurNamen($voorkeurLijst)); ?></p>
                                <?php endif; ?>

                                <form method="post" action="shift_voorkeur.php">
                                    <input type="hidden" name="idShifts" value="<?php echo (int)$shift["idShifts"]; ?>">
                                    <input type="hidden" name="terug" value="dashboard">
                                    <input type="hidden" name="actie" value="<?php echo $heeftVoorkeur ? 'intrekken' : 'geven'; ?>">
                                    <button type="submit" class="voorkeur-knop <?php echo $heeftVoorkeur ? 'voorkeur-actief' : ''; ?>">
                                        <?php echo $heeftVoorkeur ? 'Voorkeur intrekken' : 'Ik heb voorkeur voor deze shift'; ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p>Er zijn momenteel geen openstaande shifts.</p>
                <?php endif; ?>
            </section>
        </div>

        <?php if ($rol === "beheerder"): ?>
            <section class="dashboard-box ruil-dashboard">
                <h2>Recente ruilen</h2>

                <?php if (empty($recenteRuilen)): ?>
                    <p>Er zijn nog geen shifts geruild.</p>
                <?php else: ?>
                    <ul class="ruil-lijst">
                        <?php foreach ($recenteRuilen as $ruil): ?>
                            <li>
                                <strong><?php echo htmlspecialchars($ruil["naam_aanvrager"] ?? "(verwijderd)"); ?></strong>
                                &harr;
                                <strong><?php echo htmlspecialchars($ruil["naam_ontvanger"] ?? "(verwijderd)"); ?></strong>:
                                <?php echo htmlspecialchars($ruil["aanvrager_shift_tekst"]); ?>
                                <?php echo !empty($ruil["ontvanger_shift_tekst"]) ? " &harr; " . htmlspecialchars($ruil["ontvanger_shift_tekst"]) : " (overgenomen)"; ?>
                                <small>(<?php echo date("d-m H:i", strtotime($ruil["afgehandeld_op"])); ?>)</small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <a href="ruilen.php">Alle ruilen bekijken</a>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php if ($rol === "beheerder"): ?>
        <div id="mededelingModal" class="modal">
            <div class="modal-content-vast">
                <div class="modal-scroll-inner">
                    <h3>Mededeling bewerken</h3>

                    <?php if ($meldingMededeling !== ""): ?>
                        <p class="error"><?php echo htmlspecialchars($meldingMededeling); ?></p>
                    <?php endif; ?>

                    <form method="post" action="">
                        <input type="hidden" name="mededeling_opslaan" value="1">

                        <label for="mededeling_tekst">Type hier je mededeling:</label>
                        <textarea name="mededeling_tekst" id="mededeling_tekst" rows="6"><?php echo htmlspecialchars($mededelingTekst); ?></textarea>

                        <div class="modal-actions">
                            <button type="button" class="secondary-button" onclick="sluitMededelingModal()">
                                Annuleren
                            </button>

                            <button type="submit" class="primary-button">
                                Opslaan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            function openMededelingModal() {
                document.getElementById("mededelingModal").style.display = "block";
                document.body.classList.add("modal-open");
            }

            function sluitMededelingModal() {
                document.getElementById("mededelingModal").style.display = "none";
                document.body.classList.remove("modal-open");
            }

            window.onclick = function(event) {
                const modal = document.getElementById("mededelingModal");
                if (event.target === modal) {
                    sluitMededelingModal();
                }
            }
        </script>
    <?php endif; ?>

</body>

</html>