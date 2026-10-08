<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/voorkeuren.php';

//Huidige maand ophalen
$maandParam = $_GET["maand"] ?? date("Y-m-01");
$maandStart = DateTime::createFromFormat("Y-m-d",
    substr($maandParam, 0, 10)
);

if (!$maandStart) {
    $maandStart = new DateTime("first day of this month");
}

$maandStart->modify("first day of this month");

$maandEinde = clone $maandStart;

$maandEinde->modify("last day of this month");

$vorigeMaand =(clone $maandStart)->modify("-1 month")->format("Y-m-01");

$volgendeMaand =(clone $maandStart)->modify("+1 month")->format("Y-m-01");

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

$startRange = $maandStart->format("Y-m-d 00:00:00");

$endRange = $maandEinde->format("Y-m-d 23:59:59");

$shiftsPerDag = [];

try {
    ///Alle shifts ophalen
    $sqlShifts = "
        SELECT
            s.*,
            g.gebruikersnaam
        FROM shifts s
        LEFT JOIN gebruikers g
            ON s.idGebruikers = g.idGebruikers
        WHERE s.starttijd
            BETWEEN ? AND ?
        ORDER BY s.starttijd ASC
    ";

    $stmtShifts = $conn->prepare($sqlShifts);

    if (!$stmtShifts) {
        throw new Exception("Shift query kon niet worden voorbereid.");
    }

    $stmtShifts->bind_param("ss", $startRange, $endRange);

    if (!$stmtShifts->execute()) {
        throw new Exception("Shifts konden niet worden opgehaald.");
    }

    $resultShifts = $stmtShifts->get_result();

    while ($shift =$resultShifts->fetch_assoc()) {
        $dag = date("Y-m-d", strtotime($shift["starttijd"]));

        $shiftsPerDag[$dag][] = $shift;
    }

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het ophalen van de shifts.</p>";

    error_log("Roosterplanner fout: " . $e->getMessage());

} finally {

    if (isset($stmtShifts) && $stmtShifts instanceof mysqli_stmt) {
        $stmtShifts->close();
    }
}

//Opmerkingen bij hele dagen ophalen (apart, zodat het rooster ook werkt als dit mislukt)
$opmerkingenPerDag = [];

try {
    $idBedrijven = (int)$_SESSION["idBedrijven"];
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
$voorkeurenPerShift = haalVoorkeuren($conn, (int)$_SESSION["idBedrijven"]);
$mijnId = (int)$_SESSION["idGebruikers"];

//Kalender gegevens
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
    <title>Rooster</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>

</head>

<body>

    <?php include 'header.php'; ?>

    <main class="planner-container">
        <?php if (($_GET["fout"] ?? "") === "voorkeur"): ?>
            <p class="error">Je voorkeur kon niet worden opgeslagen. Controleer of de database is bijgewerkt (tabel shift_voorkeuren).</p>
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

                    <?php if (!empty($opmerkingenPerDag[$datum])): ?>
                        <div class="dag-opmerking"><?php echo nl2br(htmlspecialchars($opmerkingenPerDag[$datum])); ?></div>
                    <?php endif; ?>

                    <!-- voor elke shift wordt er een nieuw blokje gemaakt -->
                    <?php if (!empty($shiftsPerDag[$datum])): ?>
                        <?php foreach ($shiftsPerDag[$datum] as $shift): ?>
                            <?php
                                $locatieSlug = strtolower(trim($shift['locatie'] ?? ''));
                                $locatieClass = in_array($locatieSlug, ['bar', 'keuken'], true) ? 'shift-locatie-' . $locatieSlug : '';
                                $isOpen = empty($shift['idGebruikers']) && strtotime($shift['starttijd']) >= time();
                                $voorkeurLijst = $isOpen ? ($voorkeurenPerShift[(int)$shift['idShifts']] ?? []) : [];
                            ?>
                            <button
                                type="button"
                                class="shift-item <?php echo $locatieClass; ?> <?php echo empty($shift['idGebruikers']) ? 'geen-werknemer' : ''; ?>"
                                data-id="<?php echo (int)$shift['idShifts']; ?>"
                                data-open="<?php echo $isOpen ? '1' : '0'; ?>"
                                data-voorkeuren="<?php echo htmlspecialchars(voorkeurNamen($voorkeurLijst), ENT_QUOTES); ?>"
                                data-heeft-voorkeur="<?php echo heeftVoorkeur($voorkeurLijst, $mijnId) ? '1' : '0'; ?>"
                                data-locatie="<?php echo htmlspecialchars($shift['locatie'] ?? '', ENT_QUOTES); ?>"
                                data-informatie="<?php echo htmlspecialchars($shift['informatie'] ?? '', ENT_QUOTES); ?>"
                                data-starttijd="<?php echo date("d-m-Y H:i", strtotime($shift['starttijd'])); ?>"
                                data-eindtijd="<?php echo date("d-m-Y H:i", strtotime($shift['eindtijd'])); ?>"
                                data-werknemer="<?php echo htmlspecialchars($shift['gebruikersnaam'] ?? 'Nog niet gekoppeld', ENT_QUOTES); ?>"
                                onclick="openDetailModal(this)">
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

    <!-- Toont de informatie die bij een shift hoort in een popup -->
    <div id="detailModal" class="modal">
        <div class="modal-content">
            <h3>Shift informatie</h3>

            <div class="detail-row">
                <span class="detail-label">Locatie:</span>
                <span id="modalLocatie"></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Werknemer:</span>
                <span id="modalWerknemer"></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Begin tijd:</span>
                <span id="modalStarttijd"></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Eind tijd:</span>
                <span id="modalEindtijd"></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Extra informatie:</span>
                <p id="modalInformatie"></p>
            </div>

            <div class="detail-row" id="modalVoorkeurRij" style="display: none;">
                <span class="detail-label">Voorkeur van:</span>
                <span id="modalVoorkeuren"></span>
            </div>

            <form method="post" action="shift_voorkeur.php" id="voorkeurForm" style="display: none;">
                <input type="hidden" name="idShifts" id="voorkeurShiftId">
                <input type="hidden" name="terug" value="rooster">
                <input type="hidden" name="maand" value="<?php echo $maandStart->format("Y-m-01"); ?>">
                <input type="hidden" name="actie" id="voorkeurActie">
                <button type="submit" class="voorkeur-knop" id="voorkeurKnop"></button>
            </form>

            <button type="button" class="close-button" onclick="sluitDetailModal()">Sluiten</button>
        </div>
    </div>

    <script>
        function openDetailModal(button) {
            document.getElementById("modalLocatie").textContent = button.dataset.locatie || "";
            document.getElementById("modalWerknemer").textContent = button.dataset.werknemer || "Nog niet gekoppeld";
            document.getElementById("modalStarttijd").textContent = button.dataset.starttijd || "";
            document.getElementById("modalEindtijd").textContent = button.dataset.eindtijd || "";
            document.getElementById("modalInformatie").textContent = button.dataset.informatie || "Geen extra informatie";

            //Voorkeur: alleen bij open shifts in de toekomst
            const isOpen = button.dataset.open === "1";
            const heeftVoorkeur = button.dataset.heeftVoorkeur === "1";
            const voorkeuren = button.dataset.voorkeuren || "";

            document.getElementById("modalVoorkeurRij").style.display = voorkeuren ? "block" : "none";
            document.getElementById("modalVoorkeuren").textContent = voorkeuren;
            document.getElementById("voorkeurForm").style.display = isOpen ? "block" : "none";
            document.getElementById("voorkeurShiftId").value = button.dataset.id || "";
            document.getElementById("voorkeurActie").value = heeftVoorkeur ? "intrekken" : "geven";

            const voorkeurKnop = document.getElementById("voorkeurKnop");
            voorkeurKnop.textContent = heeftVoorkeur ? "Voorkeur intrekken" : "Ik heb voorkeur voor deze shift";
            voorkeurKnop.classList.toggle("voorkeur-actief", heeftVoorkeur);

            document.getElementById("detailModal").style.display = "block";
        }

        function sluitDetailModal() {
            document.getElementById("detailModal").style.display = "none";
        }

        window.onclick = function(event) {
            const modal = document.getElementById("detailModal");
            if (event.target === modal) {
                sluitDetailModal();
            }
        }
    </script>

</body>

</html>