<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/voorkeuren.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

$idBedrijven = (int)$_SESSION["idBedrijven"];

//Opmerking bij een hele dag opslaan of verwijderen
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["dag_opmerking_opslaan"])) {

    $opmerkingDatum = $_POST["datum"] ?? "";
    $opmerkingTekst = mb_substr(trim($_POST["tekst"] ?? ""), 0, 500);
    $idBeheerder = (int)$_SESSION["idGebruikers"];

    //Alleen een geldige datum (JJJJ-MM-DD) accepteren
    $datumObject = DateTime::createFromFormat("Y-m-d", $opmerkingDatum);

    if (!$datumObject || $datumObject->format("Y-m-d") !== $opmerkingDatum) {
        header("Location: roosterMaken.php");
        exit;
    }

    $terugNaarMaand = $datumObject->format("Y-m-01");
    $opmerkingFout = false;

    try {
        if ($opmerkingTekst === "") {
            //Lege opmerking = opmerking verwijderen
            $sqlOpmerking = "
                DELETE FROM dagopmerkingen
                WHERE idBedrijven = ?
                AND datum = ?
            ";

            $stmtOpmerking = $conn->prepare($sqlOpmerking);

            if (!$stmtOpmerking) {
                throw new Exception("Delete query kon niet worden voorbereid.");
            }

            $stmtOpmerking->bind_param("is", $idBedrijven, $opmerkingDatum);
        } else {
            //Nieuwe opmerking toevoegen, of de bestaande van die dag bijwerken
            $sqlOpmerking = "
                INSERT INTO dagopmerkingen
                (
                    idBedrijven,
                    datum,
                    tekst,
                    aangepast_door
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?
                )
                ON DUPLICATE KEY UPDATE
                    tekst = ?,
                    aangepast_door = ?
            ";

            $stmtOpmerking = $conn->prepare($sqlOpmerking);

            if (!$stmtOpmerking) {
                throw new Exception("Insert query kon niet worden voorbereid.");
            }

            $stmtOpmerking->bind_param(
                "issisi",
                $idBedrijven,
                $opmerkingDatum,
                $opmerkingTekst,
                $idBeheerder,
                $opmerkingTekst,
                $idBeheerder
            );
        }

        if (!$stmtOpmerking->execute()) {
            throw new Exception("Opmerking kon niet worden opgeslagen.");
        }
    } catch (Exception $e) {

        $opmerkingFout = true;

        error_log("Dagopmerking opslaan fout: " . $e->getMessage());
    } finally {

        if (isset($stmtOpmerking) && $stmtOpmerking instanceof mysqli_stmt) {
            $stmtOpmerking->close();
        }
    }

    header("Location: roosterMaken.php?maand=" . $terugNaarMaand . ($opmerkingFout ? "&fout=opmerking" : ""));
    exit;
}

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

//Opmerkingen bij hele dagen ophalen (apart, zodat het rooster ook werkt als dit mislukt)
$opmerkingenPerDag = [];

try {
    $opmerkingVan = $maandStart->format("Y-m-01");
    $opmerkingTot = $maandStart->format("Y-m-t");

    $sqlOpmerkingen = "
        SELECT
            datum,
            tekst
        FROM dagopmerkingen
        WHERE idBedrijven = ?
        AND datum BETWEEN ? AND ?
    ";

    $stmtOpmerkingen = $conn->prepare($sqlOpmerkingen);

    if (!$stmtOpmerkingen) {
        throw new Exception("Opmerkingen query kon niet worden voorbereid.");
    }

    $stmtOpmerkingen->bind_param("iss", $idBedrijven, $opmerkingVan, $opmerkingTot);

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

//Voorkeuren op open shifts (apart, zodat het rooster ook werkt als de tabel ontbreekt)
$voorkeurenPerShift = haalVoorkeuren($conn, $idBedrijven);

//Kalendergegevens
$eersteWeekdag = (int)$maandStart->format("N");

$aantalDagen = (int)$maandStart->format("t");

//Nederlandse dagnamen, zodat dit niet afhankelijk is van de taalinstelling van de server
$dagnamen = [1 => "maandag", 2 => "dinsdag", 3 => "woensdag", 4 => "donderdag", 5 => "vrijdag", 6 => "zaterdag", 7 => "zondag"];
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Roosterplanner</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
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

        <?php if (($_GET['fout'] ?? '') === 'opmerking'): ?>
            <p class="error">De opmerking kon niet worden opgeslagen. Controleer of de database is bijgewerkt (tabel dagopmerkingen).</p>
        <?php endif; ?>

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
                        <span class="day-nr"><?php echo $dag; ?></span>
                        <span class="day-name"><?php echo $dagnamen[(int)date("N", strtotime($datum))]; ?></span>
                    </div>

                    <?php
                        $dagOpmerking = $opmerkingenPerDag[$datum] ?? "";
                        $dagLabel = $dagnamen[(int)date("N", strtotime($datum))] . " " . date("d-m-Y", strtotime($datum));
                    ?>
                    <?php if ($dagOpmerking !== ""): ?>
                        <button
                            type="button"
                            class="dag-opmerking"
                            title="Klik om de opmerking te wijzigen"
                            data-datum="<?php echo $datum; ?>"
                            data-label="<?php echo htmlspecialchars($dagLabel, ENT_QUOTES); ?>"
                            data-tekst="<?php echo htmlspecialchars($dagOpmerking, ENT_QUOTES); ?>"
                            onclick="openOpmerkingModal(this)"><?php echo nl2br(htmlspecialchars($dagOpmerking)); ?></button>
                    <?php else: ?>
                        <button
                            type="button"
                            class="dag-opmerking-toevoegen"
                            data-datum="<?php echo $datum; ?>"
                            data-label="<?php echo htmlspecialchars($dagLabel, ENT_QUOTES); ?>"
                            data-tekst=""
                            onclick="openOpmerkingModal(this)">+ Opmerking</button>
                    <?php endif; ?>

                    <?php if (!empty($shiftsPerDag[$datum])): ?>
                        <?php foreach ($shiftsPerDag[$datum] as $shift): ?>
                            <?php
                                $locatieSlug = strtolower(trim($shift['locatie'] ?? ''));
                                $locatieClass = in_array($locatieSlug, ['bar', 'keuken'], true) ? 'shift-locatie-' . $locatieSlug : '';
                                $voorkeurLijst = empty($shift['idGebruikers']) ? ($voorkeurenPerShift[(int)$shift['idShifts']] ?? []) : [];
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
                                data-voorkeuren="<?php echo htmlspecialchars(json_encode($voorkeurLijst), ENT_QUOTES); ?>"
                                onclick="openEditModal(this)">
                                <strong><?php echo date("H:i", strtotime($shift["starttijd"])); ?></strong>
                                <?php if (!empty($shift["gebruikersnaam"])): ?>
                                    <br><small><?php echo htmlspecialchars($shift["gebruikersnaam"]); ?></small>
                                <?php endif; ?>
                                <?php if (!empty($voorkeurLijst)): ?>
                                    <br><small class="voorkeur-teller">&#9733; <?php echo count($voorkeurLijst); ?> voorkeur</small>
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

                <div id="voorkeurBlok" class="voorkeur-beheer" style="display: none;">
                    <strong>Voorkeur van:</strong>
                    <div id="voorkeurKnoppen" class="voorkeur-beheer-knoppen"></div>
                    <small>Klik op een naam om die werknemer te kiezen, en sla daarna de shift op.</small>
                </div>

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

    <div id="opmerkingModal" class="modal">
        <div class="modal-content">
            <h3>Opmerking bij dag</h3>
            <p id="opmerkingDatumLabel" class="opmerking-datum"></p>

            <form method="post" action="roosterMaken.php" id="opmerkingForm">
                <input type="hidden" name="dag_opmerking_opslaan" value="1">
                <input type="hidden" name="datum" id="opmerking_datum">

                <label for="opmerking_tekst">Opmerking</label>
                <textarea name="tekst" id="opmerking_tekst" rows="4" maxlength="500"></textarea>
                <small class="opmerking-hint">Deze opmerking staat als grijs vakje bovenaan de dag, ook voor werknemers.</small>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitOpmerkingModal()">Annuleren</button>
                    <button type="button" class="delete-button" id="opmerkingVerwijderKnop" onclick="verwijderOpmerking()">Verwijderen</button>
                    <button type="submit" class="primary-button">Opslaan</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openOpmerkingModal(knop) {
            document.getElementById("opmerking_datum").value = knop.dataset.datum;
            document.getElementById("opmerking_tekst").value = knop.dataset.tekst || "";
            document.getElementById("opmerkingDatumLabel").textContent = knop.dataset.label || "";

            //Verwijderen kan alleen als er al een opmerking is
            document.getElementById("opmerkingVerwijderKnop").style.display =
                knop.dataset.tekst ? "inline-block" : "none";

            document.getElementById("opmerkingModal").style.display = "block";
            document.getElementById("opmerking_tekst").focus();
        }

        function sluitOpmerkingModal() {
            document.getElementById("opmerkingModal").style.display = "none";
        }

        function verwijderOpmerking() {
            //Een lege opmerking opslaan = de opmerking verwijderen
            document.getElementById("opmerking_tekst").value = "";
            document.getElementById("opmerkingForm").submit();
        }

        function openCreateModal() {
            document.getElementById("modalTitle").textContent = "Nieuwe shift toevoegen";
            document.getElementById("shiftForm").action = "shift_opslaan.php";
            document.getElementById("shift_id").value = "";
            document.getElementById("locatie").value = "Bar";
            document.getElementById("idGebruikers").value = "";
            document.getElementById("informatie").value = "";
            document.getElementById("starttijd").value = "";
            document.getElementById("eindtijd").value = "";
            toonVoorkeuren([]);
            document.getElementById("shiftModal").style.display = "block";
        }

        //Toont de werknemers die een voorkeur hebben voor deze shift als klikbare knoppen
        function toonVoorkeuren(lijst) {
            const blok = document.getElementById("voorkeurBlok");
            const knoppen = document.getElementById("voorkeurKnoppen");
            knoppen.innerHTML = "";

            lijst.forEach(function(voorkeur) {
                const knop = document.createElement("button");
                knop.type = "button";
                knop.className = "voorkeur-naam-knop";
                knop.textContent = voorkeur.naam;
                knop.onclick = function() {
                    document.getElementById("idGebruikers").value = String(voorkeur.id);
                };
                knoppen.appendChild(knop);
            });

            blok.style.display = lijst.length > 0 ? "block" : "none";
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

            let voorkeuren = [];
            try {
                voorkeuren = JSON.parse(button.dataset.voorkeuren || "[]");
            } catch (e) {
                voorkeuren = [];
            }
            toonVoorkeuren(voorkeuren);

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

            if (event.target === document.getElementById("opmerkingModal")) {
                sluitOpmerkingModal();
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