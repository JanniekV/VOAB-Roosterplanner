<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/ruilen.php';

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

//Gegevens voor ruilverzoeken (apart, zodat deze pagina ook werkt als de tabel ontbreekt)
$ruilCollegas = [];
$ruilShifts = [];
$ruilOpenShifts = [];

try {
    $idBedrijvenRuil = (int)$_SESSION["idBedrijven"];

    $ruilCollegas = ruilQuery(
        $conn,
        "SELECT idGebruikers, gebruikersnaam FROM gebruikers WHERE idBedrijven = ? AND idGebruikers <> ? ORDER BY gebruikersnaam ASC",
        "ii",
        [$idBedrijvenRuil, $idGebruikers]
    );

    $collegaShifts = ruilQuery(
        $conn,
        "SELECT idShifts, idGebruikers, locatie, starttijd, eindtijd
         FROM shifts
         WHERE idBedrijven = ? AND idGebruikers IS NOT NULL AND idGebruikers <> ? AND starttijd > NOW()
         ORDER BY starttijd ASC",
        "ii",
        [$idBedrijvenRuil, $idGebruikers]
    );

    foreach ($collegaShifts as $collegaShift) {
        $ruilShifts[(int)$collegaShift["idGebruikers"]][] = [
            "id" => (int)$collegaShift["idShifts"],
            "datum" => date("Y-m-d", strtotime($collegaShift["starttijd"])),
            "tekst" => ruilShiftTekst($collegaShift)
        ];
    }

    //Shifts van mij waar al een openstaand ruilverzoek voor is
    $openVerzoeken = ruilQuery(
        $conn,
        "SELECT idShiftAanvrager FROM shift_ruilverzoeken WHERE idBedrijven = ? AND idAanvrager = ? AND status = 'In afwachting'",
        "ii",
        [$idBedrijvenRuil, $idGebruikers]
    );

    foreach ($openVerzoeken as $openVerzoek) {
        $ruilOpenShifts[(int)$openVerzoek["idShiftAanvrager"]] = true;
    }
} catch (Exception $e) {

    error_log("Ruildata ophalen fout: " . $e->getMessage());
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

                        <?php if (!empty($ruilOpenShifts[(int)$shift["idShifts"]])): ?>
                            <p class="ruil-uitleg">Ruilverzoek in afwachting (zie <a href="ruilen.php">Ruilen</a>)</p>
                        <?php elseif (!empty($ruilCollegas)): ?>
                            <button
                                type="button"
                                class="primary-button ruil-knop"
                                data-id="<?php echo (int)$shift["idShifts"]; ?>"
                                data-tekst="<?php echo htmlspecialchars(ruilShiftTekst($shift), ENT_QUOTES); ?>"
                                data-datum="<?php echo date("Y-m-d", strtotime($shift["starttijd"])); ?>"
                                onclick="openRuilModal(this)">Ruil aanvragen</button>
                        <?php endif; ?>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p>Je hebt nog geen shifts toegewezen gekregen.</p>
            <?php endif; ?>
        </div>
    </main>

    <div id="ruilModal" class="modal">
        <div class="modal-content">
            <h3>Ruil aanvragen</h3>
            <p>Jouw shift: <strong id="ruilEigenShift"></strong></p>

            <form method="post" action="ruil_actie.php">
                <input type="hidden" name="actie" value="aanvragen">
                <input type="hidden" name="idShiftAanvrager" id="ruilShiftId">

                <label for="ruilCollega">Collega</label>
                <select name="idOntvanger" id="ruilCollega" required onchange="vulRuilShifts()">
                    <option value="">Kies een collega</option>
                    <?php foreach ($ruilCollegas as $collega): ?>
                        <option value="<?php echo (int)$collega["idGebruikers"]; ?>"><?php echo htmlspecialchars($collega["gebruikersnaam"]); ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="ruilTerug">Wat krijg je terug?</label>
                <select name="idShiftOntvanger" id="ruilTerug">
                    <option value="0">Niets, ik sta mijn shift af</option>
                </select>
                <small class="opmerking-hint">
                    Werken jullie allebei op dezelfde dag en willen jullie van tijd wisselen (bijvoorbeeld wie opent en wie sluit)?
                    Kies dan hierboven de shift van je collega. Shifts op dezelfde dag staan bovenaan.
                </small>

                <label for="ruilReden">Reden (niet verplicht)</label>
                <textarea name="reden" id="ruilReden" rows="3" maxlength="255"></textarea>

                <small class="opmerking-hint">Je collega moet het verzoek eerst accepteren. De beheerder ziet de ruil daarna terug in het overzicht.</small>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitRuilModal()">Annuleren</button>
                    <button type="submit" class="primary-button">Verzoek versturen</button>
                </div>
            </form>
        </div>
    </div>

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

        const ruilShifts = <?php echo json_encode((object)$ruilShifts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        let ruilEigenDatum = "";

        function openRuilModal(knop) {
            document.getElementById("ruilShiftId").value = knop.dataset.id;
            document.getElementById("ruilEigenShift").textContent = knop.dataset.tekst;
            ruilEigenDatum = knop.dataset.datum || "";
            document.getElementById("ruilCollega").value = "";
            document.getElementById("ruilReden").value = "";
            vulRuilShifts();
            document.getElementById("ruilModal").style.display = "block";
            document.body.classList.add("modal-open");
        }

        function sluitRuilModal() {
            document.getElementById("ruilModal").style.display = "none";
            document.body.classList.remove("modal-open");
        }

        //Vult de keuzelijst met de toekomstige shifts van de gekozen collega
        function vulRuilShifts() {
            const keuze = document.getElementById("ruilTerug");
            const collegaId = document.getElementById("ruilCollega").value;
            keuze.innerHTML = "";

            const geenTerug = document.createElement("option");
            geenTerug.value = "0";
            geenTerug.textContent = "Niets, ik sta mijn shift af";
            keuze.appendChild(geenTerug);

            //Shifts van de collega op dezelfde dag eerst, en de eerste hiervan alvast gekozen
            const shifts = (ruilShifts[collegaId] || []).slice().sort(function(a, b) {
                return (b.datum === ruilEigenDatum ? 1 : 0) - (a.datum === ruilEigenDatum ? 1 : 0);
            });

            let eersteZelfdeDag = null;

            shifts.forEach(function(shift) {
                const zelfdeDag = shift.datum === ruilEigenDatum;
                const optie = document.createElement("option");
                optie.value = String(shift.id);
                optie.textContent = "Ruilen voor: " + shift.tekst + (zelfdeDag ? " (zelfde dag)" : "");
                keuze.appendChild(optie);

                if (zelfdeDag && eersteZelfdeDag === null) {
                    eersteZelfdeDag = optie;
                }
            });

            if (eersteZelfdeDag !== null) {
                eersteZelfdeDag.selected = true;
            }
        }

        window.onclick = function(event) {
            const modal = document.getElementById("profielModal");
            if (event.target === modal) {
                sluitProfielModal();
            }

            if (event.target === document.getElementById("ruilModal")) {
                sluitRuilModal();
            }
        }
    </script>

</body>

</html>