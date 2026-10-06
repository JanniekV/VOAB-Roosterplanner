<?php
require_once __DIR__ . '/../includes/auth_check.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

$idBedrijven = (int)$_SESSION["idBedrijven"];

// Geselecteerde maand bepalen
$maandParam = $_GET["maand"] ?? date("Y-m-01");
$maandStart = DateTime::createFromFormat("Y-m-d", substr($maandParam, 0, 10));

if (!$maandStart) {
    $maandStart = new DateTime("first day of this month");
}

$maandStart->modify("first day of this month");
$maandEinde = clone $maandStart;
$maandEinde->modify("last day of this month");

$vorigeMaand = (clone $maandStart)->modify("-1 month")->format("Y-m-01");
$volgendeMaand = (clone $maandStart)->modify("+1 month")->format("Y-m-01");

$maanden = [
    1 => "Januari",
    2 => "Februari",
    3 => "Maart",
    4 => "April",
    5 => "Mei",
    6 => "Juni",
    7 => "Juli",
    8 => "Augustus",
    9 => "September",
    10 => "Oktober",
    11 => "November",
    12 => "December"
];

$maandTitel = $maanden[(int)$maandStart->format("n")] . " " . $maandStart->format("Y");

$shiftsPerDag = [];

$resultWerknemers = null;
$resultShifts = null;

try {

    //Werknemers ophalen
    $sqlWerknemers = "
        SELECT
            idGebruikers,
            gebruikersnaam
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

    //Shifts ophalen
    $startRange = $maandStart->format("Y-m-d 00:00:00");

    $endRange = $maandEinde->format("Y-m-d 23:59:59");

    $sqlShifts = "
        SELECT
            s.*,
            g.gebruikersnaam
        FROM shifts s
        LEFT JOIN gebruikers g
            ON s.idGebruikers = g.idGebruikers
        WHERE s.idBedrijven = ?
        AND s.starttijd BETWEEN ? AND ?
        ORDER BY s.starttijd ASC
    ";

    $stmtShifts = $conn->prepare($sqlShifts);

    if (!$stmtShifts) {
        throw new Exception("Shift query kon niet worden voorbereid.");
    }

    $stmtShifts->bind_param("iss", $idBedrijven, $startRange, $endRange);

    if (!$stmtShifts->execute()) {
        throw new Exception("Shifts konden niet worden opgehaald.");
    }

    $resultShifts = $stmtShifts->get_result();

    //Shifts per dag 
    while ($shift = $resultShifts->fetch_assoc()) {
        $dag = date("Y-m-d", strtotime($shift["starttijd"]));
        $shiftsPerDag[$dag][] = $shift;
    }
} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het ophalen van de roostergegevens.</p>";

    error_log("Roosterbeheer fout: " . $e->getMessage());
} finally {

    if (isset($stmtWerknemers) && $stmtWerknemers instanceof mysqli_stmt) {
        $stmtWerknemers->close();
    }

    if (isset($stmtShifts) && $stmtShifts instanceof mysqli_stmt) {
        $stmtShifts->close();
    }
}

//Kalendergegevens
$eersteWeekdag = (int)$maandStart->format("N");

$aantalDagen = (int)$maandStart->format("t");

//Nederlandse dagnamen, zodat dit niet afhankelijk is van de taalinstelling van de server
$dagnamen = [1 => "Maandag", 2 => "Dinsdag", 3 => "Woensdag", 4 => "Donderdag", 5 => "Vrijdag", 6 => "Zaterdag", 7 => "Zondag"];
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Roosterplanner</title>
    <link rel="stylesheet" href="../style.css">
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="planner-container">
        <div class="planner-topbar">
            <h1>Roosterplanner</h1>

            <button type="button" class="primary-button" onclick="openCreateModal()">
                Nieuwe shift toevoegen
            </button>
        </div>

        <?php if (($_GET['conflict'] ?? '') === 'verlof'): ?>
            <p class="error">
                De shift is niet opgeslagen: deze werknemer heeft op deze datum al een verlofaanvraag
                (goedgekeurd of in behandeling) staan.
            </p>
        <?php endif; ?>

        <div class="calendar-nav">
            <a href="?maand=<?php echo $vorigeMaand; ?>">&larr; Vorige maand</a>
            <h2><?php echo $maandTitel; ?></h2>
            <a href="?maand=<?php echo $volgendeMaand; ?>">Volgende maand &rarr;</a>
        </div>

        <div class="locatie-legenda">
            <span class="locatie-legenda-item"><span class="locatie-bolletje shift-locatie-bar"></span> Bar</span>
            <span class="locatie-legenda-item"><span class="locatie-bolletje shift-locatie-keuken"></span> Keuken</span>
            <span class="locatie-legenda-item"><span class="locatie-bolletje geen-werknemer"></span> Geen werknemer gekoppeld</span>
        </div>

        <div class="calendar-legend">
            <div>Ma</div>
            <div>Di</div>
            <div>Wo</div>
            <div>Do</div>
            <div>Vr</div>
            <div>Za</div>
            <div>Zo</div>
        </div>

        <div class="calendar-grid">
            <?php for ($i = 1; $i < $eersteWeekdag; $i++): ?>
                <div class="calendar-cell empty"></div>
            <?php endfor; ?>

            <?php for ($dag = 1; $dag <= $aantalDagen; $dag++): ?>
                <?php
                $datum = $maandStart->format("Y-m-") . str_pad($dag, 2, "0", STR_PAD_LEFT);
                $isVandaag = ($datum === date("Y-m-d"));
                ?>
                <div class="calendar-cell <?php echo $isVandaag ? 'today' : ''; ?>">
                    <div class="day-number">
                        <span class="day-nr"><?php echo $dag; ?> - </span>
                        <span class="day-name"><?php echo $dagnamen[(int)date("N", strtotime($datum))]; ?></span>
                    </div>

                    <?php if (!empty($shiftsPerDag[$datum])): ?>
                        <?php foreach ($shiftsPerDag[$datum] as $shift): ?>
                            <?php
                                $locatieSlug = strtolower(trim($shift['locatie'] ?? ''));
                                $locatieClass = in_array($locatieSlug, ['bar', 'keuken'], true) ? 'shift-locatie-' . $locatieSlug : '';
                            ?>
                            <button
                                type="button"
                                class="shift-item <?php echo $locatieClass; ?> <?php echo empty($shift['idGebruikers']) ? 'geen-werknemer' : ''; ?>"
                                data-id="<?php echo $shift['idShifts']; ?>"
                                data-locatie="<?php echo htmlspecialchars($shift['locatie'] ?? '', ENT_QUOTES); ?>"
                                data-informatie="<?php echo htmlspecialchars($shift['informatie'] ?? '', ENT_QUOTES); ?>"
                                data-starttijd="<?php echo date("Y-m-d\TH:i", strtotime($shift['starttijd'])); ?>"
                                data-eindtijd="<?php echo date("Y-m-d\TH:i", strtotime($shift['eindtijd'])); ?>"
                                data-idgebruiker="<?php echo $shift['idGebruikers'] ?? ''; ?>"
                                onclick="openEditModal(this)">
                                <strong><?php echo date("H:i", strtotime($shift["starttijd"])); ?></strong>
                                <?php if (!empty($shift["gebruikersnaam"])): ?>
                                    <br><small><?php echo htmlspecialchars($shift["gebruikersnaam"]); ?></small>
                                <?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endfor; ?>
        </div>
    </main>

    <div id="shiftModal" class="modal">
        <div class="modal-content">
            <h3 id="modalTitle">Nieuwe shift toevoegen</h3>

            <form id="shiftForm" method="post" action="shift_opslaan.php">
                <input type="hidden" name="shift_id" id="shift_id">
                <input type="hidden" id="delete_shift_id">

                <label for="locatie">Locatie</label>
                <select name="locatie" id="locatie" required>
                    <option value="Bar">Bar</option>
                    <option value="Keuken">Keuken</option>
                </select>

                <label for="idGebruikers">Werknemer</label>
                <select name="idGebruikers" id="idGebruikers">
                    <option value="">Geen werknemer gekoppeld</option>
                    <?php while ($werknemer = $resultWerknemers->fetch_assoc()): ?>
                        <option value="<?php echo $werknemer['idGebruikers']; ?>">
                            <?php echo htmlspecialchars($werknemer['gebruikersnaam']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>

                <label for="informatie">Extra informatie</label>
                <textarea name="informatie" id="informatie" rows="4"></textarea>

                <label for="starttijd">Begin tijd</label>
                <input type="datetime-local" name="starttijd" id="starttijd" required>

                <label for="eindtijd">Eind tijd</label>
                <input type="datetime-local" name="eindtijd" id="eindtijd" required>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitModal()">
                        Annuleren
                    </button>

                    <button type="submit" class="primary-button">
                        Opslaan
                    </button>

                    <button type="button" class="delete-button" onclick="verwijderShift()">
                        Shift verwijderen
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteModal" class="modal">
        <div class="modal-content delete-modal-content">

            <h3>Shift verwijderen</h3>

            <p>
                Weet je zeker dat je deze shift wilt verwijderen?
            </p>

            <div class="modal-actions">

                <button
                    type="button"
                    class="secondary-button"
                    onclick="sluitDeleteModal()">
                    Annuleren
                </button>

                <button
                    type="button"
                    class="delete-button"
                    onclick="bevestigVerwijderen()">
                    Verwijderen
                </button>

            </div>

        </div>
    </div>

    <script>
        function openCreateModal() {
            document.getElementById("modalTitle").textContent = "Nieuwe shift toevoegen";
            document.getElementById("shiftForm").action = "shift_opslaan.php";
            document.getElementById("shift_id").value = "";
            document.getElementById("locatie").value = "Bar";
            document.getElementById("idGebruikers").value = "";
            document.getElementById("informatie").value = "";
            document.getElementById("starttijd").value = "";
            document.getElementById("eindtijd").value = "";
            document.getElementById("shiftModal").style.display = "block";
        }

        function openEditModal(button) {
            document.getElementById("modalTitle").textContent = "Shift wijzigen";
            document.getElementById("shiftForm").action = "shift_updaten.php";
            document.getElementById("shift_id").value = button.dataset.id;
            document.getElementById("locatie").value = button.dataset.locatie || "";
            document.getElementById("idGebruikers").value = button.dataset.idgebruiker || "";
            document.getElementById("informatie").value = button.dataset.informatie || "";
            document.getElementById("starttijd").value = button.dataset.starttijd || "";
            document.getElementById("eindtijd").value = button.dataset.eindtijd || "";
            document.getElementById("shiftModal").style.display = "block";
        }

        function sluitModal() {
            document.getElementById("shiftModal").style.display = "none";
        }

        window.onclick = function(event) {

            const shiftModal =
                document.getElementById("shiftModal");

            const deleteModal =
                document.getElementById("deleteModal");

            if (event.target === shiftModal) {
                sluitModal();
            }

            if (event.target === deleteModal) {
                sluitDeleteModal();
            }
        }

        function verwijderShift() {

            const shiftId =
                document.getElementById("shift_id").value;

            if (!shiftId) {
                return;
            }

            document.getElementById(
                "delete_shift_id"
            ).value = shiftId;

            document.getElementById(
                "deleteModal"
            ).style.display = "block";
        }

        function sluitDeleteModal() {

            document.getElementById(
                "deleteModal"
            ).style.display = "none";
        }

        function bevestigVerwijderen() {

            const shiftId =
                document.getElementById(
                    "delete_shift_id"
                ).value;

            window.location.href =
                "shift_verwijderen.php?id=" + shiftId;
        }
    </script>

</body>

</html>