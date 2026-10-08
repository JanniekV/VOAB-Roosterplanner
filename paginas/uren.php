<?php
require_once __DIR__ . '/../includes/auth_check.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];
$idBedrijven = (int)$_SESSION["idBedrijven"];
$rol = $_SESSION["rol"];

$melding = "";

// --- Hulpfunctie: aantal gewerkte uren berekenen op basis van begin- en eindtijd ---
function berekenUren($starttijd, $eindtijd)
{
    $start = strtotime($starttijd);
    $eind = strtotime($eindtijd);

    // Als de eindtijd voor de starttijd ligt, loopt de shift door na middernacht
    if ($eind <= $start) {
        $eind = strtotime('+1 day', $eind);
    }

    return round(($eind - $start) / 3600, 2);
}

// ============================================================
// POST-VERWERKING
// ============================================================

// Nieuwe registratie toevoegen (elke ingelogde gebruiker, voor zichzelf)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registratie_toevoegen"])) {

    try {
        $datum = $_POST["datum"] ?? "";
        $starttijd = $_POST["starttijd"] ?? "";
        $eindtijd = $_POST["eindtijd"] ?? "";
        $omschrijving = trim($_POST["omschrijving"] ?? "");

        if ($datum === "" || $starttijd === "" || $eindtijd === "") {
            throw new Exception("Vul een datum, begintijd en eindtijd in.");
        }

        $sql = "
            INSERT INTO urenregistraties
            (idGebruikers, idBedrijven, datum, starttijd, eindtijd, omschrijving)
            VALUES (?, ?, ?, ?, ?, ?)
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Query kon niet worden voorbereid.");
        }

        $stmt->bind_param(
            "iissss",
            $idGebruikers,
            $idBedrijven,
            $datum,
            $starttijd,
            $eindtijd,
            $omschrijving
        );

        if (!$stmt->execute()) {
            throw new Exception("Registratie kon niet worden opgeslagen.");
        }

        header("Location: uren.php");
        exit;

    } catch (Exception $e) {

        $melding = ($e->getMessage() === "Vul een datum, begintijd en eindtijd in.")
            ? $e->getMessage()
            : "Er is een fout opgetreden bij het opslaan van je registratie.";

        error_log("Uren toevoegen fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// Registratie bewerken (alleen de eigenaar, alleen als deze nog niet gelockt is)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registratie_bewerken"])) {

    try {
        $registratieId = (int)($_POST["registratie_id"] ?? 0);
        $datum = $_POST["datum"] ?? "";
        $starttijd = $_POST["starttijd"] ?? "";
        $eindtijd = $_POST["eindtijd"] ?? "";
        $omschrijving = trim($_POST["omschrijving"] ?? "");

        if ($datum === "" || $starttijd === "" || $eindtijd === "") {
            throw new Exception("Vul een datum, begintijd en eindtijd in.");
        }

        $sql = "
            UPDATE urenregistraties
            SET datum = ?, starttijd = ?, eindtijd = ?, omschrijving = ?
            WHERE idUrenregistraties = ?
            AND idGebruikers = ?
            AND gelockt = 0
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Update query kon niet worden voorbereid.");
        }

        $stmt->bind_param(
            "ssssii",
            $datum,
            $starttijd,
            $eindtijd,
            $omschrijving,
            $registratieId,
            $idGebruikers
        );

        if (!$stmt->execute()) {
            throw new Exception("Registratie kon niet worden gewijzigd.");
        }

        header("Location: uren.php");
        exit;

    } catch (Exception $e) {

        $melding = ($e->getMessage() === "Vul een datum, begintijd en eindtijd in.")
            ? $e->getMessage()
            : "Er is een fout opgetreden bij het wijzigen van je registratie.";

        error_log("Uren bewerken fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// Registratie verwijderen (alleen de eigenaar, alleen als deze nog niet gelockt is)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registratie_verwijderen"])) {

    try {
        $registratieId = (int)($_POST["registratie_id"] ?? 0);

        $sql = "
            DELETE FROM urenregistraties
            WHERE idUrenregistraties = ?
            AND idGebruikers = ?
            AND gelockt = 0
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Delete query kon niet worden voorbereid.");
        }

        $stmt->bind_param("ii", $registratieId, $idGebruikers);

        if (!$stmt->execute()) {
            throw new Exception("Registratie kon niet worden verwijderd.");
        }

        header("Location: uren.php");
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het verwijderen van je registratie.";

        error_log("Uren verwijderen fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// Filters ophalen (uit GET bij weergave, uit POST bij een actie zodat de filter behouden blijft na redirect)
$filterVan = $_POST["filter_van"] ?? $_GET["van"] ?? "";
$filterTot = $_POST["filter_tot"] ?? $_GET["tot"] ?? "";
$filterWerknemer = $_POST["filter_werknemer"] ?? $_GET["werknemer"] ?? "";

$filterQueryString = http_build_query([
    "van" => $filterVan,
    "tot" => $filterTot,
    "werknemer" => $filterWerknemer,
]);

// Eén registratie (de)vergrendelen (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registratie_lock_toggle"]) && $rol === "beheerder") {

    try {
        $registratieId = (int)($_POST["registratie_id"] ?? 0);
        $nieuweStatus = (int)($_POST["nieuwe_status"] ?? 1);

        $sql = "
            UPDATE urenregistraties
            SET gelockt = ?
            WHERE idUrenregistraties = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Lock query kon niet worden voorbereid.");
        }

        $stmt->bind_param("iii", $nieuweStatus, $registratieId, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Status kon niet worden bijgewerkt.");
        }

        header("Location: uren.php?" . $filterQueryString);
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het (de)vergrendelen van de registratie.";

        error_log("Uren lock fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// Alle gefilterde resultaten in één keer vergrendelen (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registraties_bulk_locken"]) && $rol === "beheerder") {

    try {
        $voorwaarden = "idBedrijven = ? AND gelockt = 0";
        $params = [$idBedrijven];
        $types = "i";

        if ($filterVan !== "") {
            $voorwaarden .= " AND datum >= ?";
            $params[] = $filterVan;
            $types .= "s";
        }

        if ($filterTot !== "") {
            $voorwaarden .= " AND datum <= ?";
            $params[] = $filterTot;
            $types .= "s";
        }

        if ($filterWerknemer !== "") {
            $voorwaarden .= " AND idGebruikers = ?";
            $params[] = (int)$filterWerknemer;
            $types .= "i";
        }

        $sql = "UPDATE urenregistraties SET gelockt = 1 WHERE " . $voorwaarden;

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Bulk lock query kon niet worden voorbereid.");
        }

        $stmt->bind_param($types, ...$params);

        if (!$stmt->execute()) {
            throw new Exception("Registraties konden niet worden vergrendeld.");
        }

        header("Location: uren.php?" . $filterQueryString);
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het vergrendelen van de registraties.";

        error_log("Uren bulk lock fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// ============================================================
// GEGEVENS OPHALEN
// ============================================================

$eigenRegistraties = [];
$alleRegistraties = [];
$totaalUren = 0;
$werknemersLijst = [];

try {
    // Eigen registraties (alle gebruikers zien hun eigen overzicht)
    $sqlEigen = "
        SELECT *
        FROM urenregistraties
        WHERE idGebruikers = ?
        ORDER BY datum DESC, starttijd DESC
    ";

    $stmtEigen = $conn->prepare($sqlEigen);

    if (!$stmtEigen) {
        throw new Exception("Eigen-registraties query kon niet worden voorbereid.");
    }

    $stmtEigen->bind_param("i", $idGebruikers);

    if (!$stmtEigen->execute()) {
        throw new Exception("Eigen registraties konden niet worden opgehaald.");
    }

    $resultEigen = $stmtEigen->get_result();

    while ($rij = $resultEigen->fetch_assoc()) {
        $rij["berekende_uren"] = berekenUren($rij["starttijd"], $rij["eindtijd"]);
        $eigenRegistraties[] = $rij;
    }

    // Beheerder: werknemerslijst (voor filter) + alle registraties van het bedrijf
    if ($rol === "beheerder") {

        $sqlWerknemers = "
            SELECT idGebruikers, gebruikersnaam
            FROM gebruikers
            WHERE idBedrijven = ?
            ORDER BY gebruikersnaam ASC
        ";

        $stmtWerknemers = $conn->prepare($sqlWerknemers);

        if (!$stmtWerknemers) {
            throw new Exception("Werknemers query kon niet worden voorbereid.");
        }

        $stmtWerknemers->bind_param("i", $idBedrijven);

        if (!$stmtWerknemers->execute()) {
            throw new Exception("Werknemers konden niet worden opgehaald.");
        }

        $resultWerknemers = $stmtWerknemers->get_result();

        while ($werknemer = $resultWerknemers->fetch_assoc()) {
            $werknemersLijst[] = $werknemer;
        }

        $voorwaarden = "u.idBedrijven = ?";
        $params = [$idBedrijven];
        $types = "i";

        if ($filterVan !== "") {
            $voorwaarden .= " AND u.datum >= ?";
            $params[] = $filterVan;
            $types .= "s";
        }

        if ($filterTot !== "") {
            $voorwaarden .= " AND u.datum <= ?";
            $params[] = $filterTot;
            $types .= "s";
        }

        if ($filterWerknemer !== "") {
            $voorwaarden .= " AND u.idGebruikers = ?";
            $params[] = (int)$filterWerknemer;
            $types .= "i";
        }

        $sqlAlle = "
            SELECT u.*, g.gebruikersnaam
            FROM urenregistraties u
            INNER JOIN gebruikers g ON u.idGebruikers = g.idGebruikers
            WHERE " . $voorwaarden . "
            ORDER BY u.datum DESC, u.starttijd DESC
        ";

        $stmtAlle = $conn->prepare($sqlAlle);

        if (!$stmtAlle) {
            throw new Exception("Registraties query kon niet worden voorbereid.");
        }

        $stmtAlle->bind_param($types, ...$params);

        if (!$stmtAlle->execute()) {
            throw new Exception("Registraties konden niet worden opgehaald.");
        }

        $resultAlle = $stmtAlle->get_result();

        while ($rij = $resultAlle->fetch_assoc()) {
            $rij["berekende_uren"] = berekenUren($rij["starttijd"], $rij["eindtijd"]);
            $totaalUren += $rij["berekende_uren"];
            $alleRegistraties[] = $rij;
        }
    }

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het ophalen van de urengegevens.</p>";

    error_log("Uren pagina fout: " . $e->getMessage());

} finally {

    if (isset($stmtEigen) && $stmtEigen instanceof mysqli_stmt) {
        $stmtEigen->close();
    }

    if (isset($stmtWerknemers) && $stmtWerknemers instanceof mysqli_stmt) {
        $stmtWerknemers->close();
    }

    if (isset($stmtAlle) && $stmtAlle instanceof mysqli_stmt) {
        $stmtAlle->close();
    }
}

// Telt of er in de gefilterde beheerderslijst nog ontgrendelde registraties tussen zitten
$aantalOntgrendeld = 0;
foreach ($alleRegistraties as $registratie) {
    if ((int)$registratie["gelockt"] === 0) {
        $aantalOntgrendeld++;
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uren registreren</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="uren-container">
        <h1>Uren registreren</h1>

        <?php if ($melding !== ""): ?>
            <p class="melding"><?php echo htmlspecialchars($melding); ?></p>
        <?php endif; ?>

        <!-- ================= Nieuwe registratie toevoegen ================= -->
        <section class="uren-box">
            <h2>Nieuwe registratie</h2>

            <form method="post" action="" class="uren-formulier">
                <input type="hidden" name="registratie_toevoegen" value="1">

                <div>
                    <label for="datum">Datum</label>
                    <input type="date" name="datum" id="datum" required>
                </div>

                <div>
                    <label for="starttijd">Begintijd</label>
                    <input type="time" name="starttijd" id="starttijd" required>
                </div>

                <div>
                    <label for="eindtijd">Eindtijd</label>
                    <input type="time" name="eindtijd" id="eindtijd" required>
                </div>

                <div class="uren-omschrijving-veld">
                    <label for="omschrijving">Omschrijving (optioneel)</label>
                    <input type="text" name="omschrijving" id="omschrijving" maxlength="255">
                </div>

                <div class="uren-formulier-knop">
                    <button type="submit" class="primary-button">Registreren</button>
                </div>
            </form>
        </section>

        <!-- ================= Mijn registraties ================= -->
        <section class="uren-box">
            <h2>Mijn registraties</h2>

            <?php if (count($eigenRegistraties) > 0): ?>
                <div class="uren-tabel-wrapper">
                    <table class="uren-tabel">
                        <thead>
                            <tr>
                                <th>Datum</th>
                                <th>Begin</th>
                                <th>Eind</th>
                                <th>Uren</th>
                                <th>Omschrijving</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eigenRegistraties as $registratie): ?>
                                <tr>
                                    <td><?php echo date("d-m-Y", strtotime($registratie["datum"])); ?></td>
                                    <td><?php echo date("H:i", strtotime($registratie["starttijd"])); ?></td>
                                    <td><?php echo date("H:i", strtotime($registratie["eindtijd"])); ?></td>
                                    <td><?php echo number_format($registratie["berekende_uren"], 2, ',', '.'); ?></td>
                                    <td><?php echo htmlspecialchars($registratie["omschrijving"] ?? ""); ?></td>
                                    <td>
                                        <?php if ((int)$registratie["gelockt"] === 1): ?>
                                            <span class="status status-gelockt">Uitbetaald</span>
                                        <?php else: ?>
                                            <button
                                                type="button"
                                                class="secondary-button"
                                                onclick="openBewerkModal(
                                                    <?php echo $registratie['idUrenregistraties']; ?>,
                                                    '<?php echo date('Y-m-d', strtotime($registratie['datum'])); ?>',
                                                    '<?php echo date('H:i', strtotime($registratie['starttijd'])); ?>',
                                                    '<?php echo date('H:i', strtotime($registratie['eindtijd'])); ?>',
                                                    '<?php echo htmlspecialchars($registratie['omschrijving'] ?? '', ENT_QUOTES); ?>'
                                                )">
                                                Bewerken
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>Je hebt nog geen uren geregistreerd.</p>
            <?php endif; ?>
        </section>

        <!-- ================= Beheerder: alle registraties ================= -->
        <?php if ($rol === "beheerder"): ?>
            <section class="uren-box">
                <h2>Urenoverzicht (alle werknemers)</h2>

                <form method="get" action="" class="uren-filter-formulier">
                    <div>
                        <label for="van">Van</label>
                        <input type="date" name="van" id="van" value="<?php echo htmlspecialchars($filterVan); ?>">
                    </div>

                    <div>
                        <label for="tot">Tot en met</label>
                        <input type="date" name="tot" id="tot" value="<?php echo htmlspecialchars($filterTot); ?>">
                    </div>

                    <div>
                        <label for="werknemer">Werknemer</label>
                        <select name="werknemer" id="werknemer">
                            <option value="">Alle werknemers</option>
                            <?php foreach ($werknemersLijst as $werknemer): ?>
                                <option value="<?php echo $werknemer['idGebruikers']; ?>" <?php echo ((string)$filterWerknemer === (string)$werknemer['idGebruikers']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($werknemer['gebruikersnaam']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="uren-formulier-knop">
                        <button type="submit" class="primary-button">Filteren</button>
                        <a href="uren.php" class="secondary-button">Wissen</a>
                    </div>
                </form>

                <div class="uren-totaal-balk">
                    <span>Totaal gewerkte uren op basis van huidige filter: <strong><?php echo number_format($totaalUren, 2, ',', '.'); ?></strong></span>

                    <?php if ($aantalOntgrendeld > 0): ?>
                        <form method="post" action="" onsubmit="return confirm('Weet je zeker dat je alle getoonde ontgrendelde registraties wilt vergrendelen?');">
                            <input type="hidden" name="registraties_bulk_locken" value="1">
                            <input type="hidden" name="filter_van" value="<?php echo htmlspecialchars($filterVan); ?>">
                            <input type="hidden" name="filter_tot" value="<?php echo htmlspecialchars($filterTot); ?>">
                            <input type="hidden" name="filter_werknemer" value="<?php echo htmlspecialchars($filterWerknemer); ?>">
                            <button type="submit" class="primary-button">
                                Alle getoonde resultaten vergrendelen (<?php echo $aantalOntgrendeld; ?>)
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (count($alleRegistraties) > 0): ?>
                    <div class="uren-tabel-wrapper">
                        <table class="uren-tabel">
                            <thead>
                                <tr>
                                    <th>Werknemer</th>
                                    <th>Datum</th>
                                    <th>Begin</th>
                                    <th>Eind</th>
                                    <th>Uren</th>
                                    <th>Omschrijving</th>
                                    <th>Status</th>
                                    <th>Actie</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($alleRegistraties as $registratie): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($registratie["gebruikersnaam"]); ?></td>
                                        <td><?php echo date("d-m-Y", strtotime($registratie["datum"])); ?></td>
                                        <td><?php echo date("H:i", strtotime($registratie["starttijd"])); ?></td>
                                        <td><?php echo date("H:i", strtotime($registratie["eindtijd"])); ?></td>
                                        <td><?php echo number_format($registratie["berekende_uren"], 2, ',', '.'); ?></td>
                                        <td><?php echo htmlspecialchars($registratie["omschrijving"] ?? ""); ?></td>
                                        <td>
                                            <?php if ((int)$registratie["gelockt"] === 1): ?>
                                                <span class="status status-gelockt">Uitbetaald</span>
                                            <?php else: ?>
                                                <span class="status status-open">Open</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="post" action="">
                                                <input type="hidden" name="registratie_lock_toggle" value="1">
                                                <input type="hidden" name="registratie_id" value="<?php echo $registratie['idUrenregistraties']; ?>">
                                                <input type="hidden" name="filter_van" value="<?php echo htmlspecialchars($filterVan); ?>">
                                                <input type="hidden" name="filter_tot" value="<?php echo htmlspecialchars($filterTot); ?>">
                                                <input type="hidden" name="filter_werknemer" value="<?php echo htmlspecialchars($filterWerknemer); ?>">

                                                <?php if ((int)$registratie["gelockt"] === 1): ?>
                                                    <input type="hidden" name="nieuwe_status" value="0">
                                                    <button type="submit" class="secondary-button">Ontgrendelen</button>
                                                <?php else: ?>
                                                    <input type="hidden" name="nieuwe_status" value="1">
                                                    <button type="submit" class="primary-button">Vergrendelen</button>
                                                <?php endif; ?>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p>Er zijn geen registraties gevonden voor deze filter.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <!-- ================= Modal: registratie bewerken ================= -->
    <div id="bewerkModal" class="modal">
        <div class="modal-content">
            <h3>Registratie bewerken</h3>

            <form method="post" action="">
                <input type="hidden" name="registratie_bewerken" value="1">
                <input type="hidden" name="registratie_id" id="bewerk_id">

                <label for="bewerk_datum">Datum</label>
                <input type="date" name="datum" id="bewerk_datum" required>

                <label for="bewerk_starttijd">Begintijd</label>
                <input type="time" name="starttijd" id="bewerk_starttijd" required>

                <label for="bewerk_eindtijd">Eindtijd</label>
                <input type="time" name="eindtijd" id="bewerk_eindtijd" required>

                <label for="bewerk_omschrijving">Omschrijving (optioneel)</label>
                <input type="text" name="omschrijving" id="bewerk_omschrijving" maxlength="255">

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitBewerkModal()">
                        Annuleren
                    </button>

                    <button type="button" class="delete-button" onclick="bevestigVerwijderen()">
                        Verwijderen
                    </button>

                    <button type="submit" class="primary-button">
                        Opslaan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Los formulier voor verwijderen, zodat dit los van de opslaan-actie kan worden verstuurd -->
    <form method="post" action="" id="verwijderForm" style="display: none;">
        <input type="hidden" name="registratie_verwijderen" value="1">
        <input type="hidden" name="registratie_id" id="verwijder_id">
    </form>

    <script>
        function openBewerkModal(id, datum, starttijd, eindtijd, omschrijving) {
            document.getElementById("bewerk_id").value = id;
            document.getElementById("bewerk_datum").value = datum;
            document.getElementById("bewerk_starttijd").value = starttijd;
            document.getElementById("bewerk_eindtijd").value = eindtijd;
            document.getElementById("bewerk_omschrijving").value = omschrijving;
            document.getElementById("verwijder_id").value = id;
            document.getElementById("bewerkModal").style.display = "block";
        }

        function sluitBewerkModal() {
            document.getElementById("bewerkModal").style.display = "none";
        }

        function bevestigVerwijderen() {
            if (confirm("Weet je zeker dat je deze registratie wilt verwijderen?")) {
                document.getElementById("verwijderForm").submit();
            }
        }

        window.onclick = function(event) {
            const modal = document.getElementById("bewerkModal");
            if (event.target === modal) {
                sluitBewerkModal();
            }
        }
    </script>

</body>

</html>
