<?php
require_once __DIR__ . '/../includes/auth_check.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];
$idBedrijven = (int)$_SESSION["idBedrijven"];
$rol = $_SESSION["rol"];

$melding = "";
$result = null;

try {
    //Nieuwe aanvraag opslaan
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["nieuwe_verlofaanvraag"])) {
        $datum = $_POST["datum"] ?? "";
        $toelichting = trim($_POST["toelichting"] ?? "");
        $sqlInsert = "
            INSERT INTO verlofaanvragen
            (
                idGebruikers,
                idBedrijven,
                datum,
                toelichting
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?
            )
        ";

        $stmtInsert = $conn->prepare($sqlInsert);

        if (!$stmtInsert) {
            throw new Exception("Insert query kon niet worden voorbereid.");
        }

        $stmtInsert->bind_param("iiss", $idGebruikers, $idBedrijven, $datum, $toelichting);

        if (!$stmtInsert->execute()) {
            throw new Exception("Verlofaanvraag kon niet worden opgeslagen.");
        }

        header("Location: verlof.php");
        exit;
    }

    //Eigen aanvraag bewerken (alleen zolang deze nog in behandeling is)
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["bewerk_verlofaanvraag"])) {
        $aanvraagId = (int)($_POST["aanvraag_id"] ?? 0);
        $datum = $_POST["datum"] ?? "";
        $toelichting = trim($_POST["toelichting"] ?? "");

        $sqlBewerk = "
            UPDATE verlofaanvragen
            SET
                datum = ?,
                toelichting = ?
            WHERE idVerlofAanvragen = ?
            AND idGebruikers = ?
            AND idBedrijven = ?
            AND status = 'In behandeling'
        ";

        $stmtBewerk = $conn->prepare($sqlBewerk);

        if (!$stmtBewerk) {
            throw new Exception("Update query kon niet worden voorbereid.");
        }

        $stmtBewerk->bind_param("ssiii", $datum, $toelichting, $aanvraagId, $idGebruikers, $idBedrijven);

        if (!$stmtBewerk->execute()) {
            throw new Exception("Verlofaanvraag kon niet worden bijgewerkt.");
        }

        //Als er niets is aangepast, was de aanvraag inmiddels al beoordeeld
        if ($stmtBewerk->affected_rows === 0) {
            header("Location: verlof.php?fout=nietmeerbewerkbaar");
            exit;
        }

        header("Location: verlof.php");
        exit;
    }

    //Eigen aanvraag verwijderen (alleen zolang deze nog in behandeling is)
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["verwijder_verlofaanvraag"])) {
        $aanvraagId = (int)($_POST["aanvraag_id"] ?? 0);

        $sqlVerwijder = "
            DELETE FROM verlofaanvragen
            WHERE idVerlofAanvragen = ?
            AND idGebruikers = ?
            AND idBedrijven = ?
            AND status = 'In behandeling'
        ";

        $stmtVerwijder = $conn->prepare($sqlVerwijder);

        if (!$stmtVerwijder) {
            throw new Exception("Delete query kon niet worden voorbereid.");
        }

        $stmtVerwijder->bind_param("iii", $aanvraagId, $idGebruikers, $idBedrijven);

        if (!$stmtVerwijder->execute()) {
            throw new Exception("Verlofaanvraag kon niet worden verwijderd.");
        }

        //Als er niets is verwijderd, was de aanvraag inmiddels al beoordeeld
        if ($stmtVerwijder->affected_rows === 0) {
            header("Location: verlof.php?fout=nietmeerverwijderbaar");
            exit;
        }

        header("Location: verlof.php");
        exit;
    }

    //eigen aanvragen ophalen
    $sqlSelect = "
        SELECT *
        FROM verlofaanvragen
        WHERE idGebruikers = ?
        ORDER BY
            datum ASC,
            aangemaakt_op DESC
    ";

    $stmtSelect = $conn->prepare($sqlSelect);

    if (!$stmtSelect) {
        throw new Exception("Select query kon niet worden voorbereid.");
    }

    $stmtSelect->bind_param("i", $idGebruikers);

    if (!$stmtSelect->execute()) {
        throw new Exception("Verlofaanvragen konden niet worden opgehaald.");
    }

    $result = $stmtSelect->get_result();

} catch (Exception $e) {

    $melding ="Er is een fout opgetreden.";

    error_log("Verlof pagina fout: " . $e->getMessage());

} finally {

    if (isset($stmtInsert) && $stmtInsert instanceof mysqli_stmt) {
        $stmtInsert->close();
    }

    if (isset($stmtBewerk) && $stmtBewerk instanceof mysqli_stmt) {
        $stmtBewerk->close();
    }

    if (isset($stmtVerwijder) && $stmtVerwijder instanceof mysqli_stmt) {
        $stmtVerwijder->close();
    }

    if (isset($stmtSelect) && $stmtSelect instanceof mysqli_stmt) {
        $stmtSelect->close();
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verlof aanvragen</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="verlof-container">
        <div class="verlof-topbar">
            <h1>Verlof aanvragen</h1>

            <?php if ($rol === "beheerder"): ?>
                <a href="verlof_beheren.php" class="primary-button">Verlof beheren</a>
            <?php endif; ?>

            <button type="button" class="primary-button" onclick="openModal()">
                Nieuwe verlofaanvraag
            </button>
        </div>

        <div class="verlof-overzicht">
            <h2>Mijn aanvragen</h2>

            <?php if ($melding !== ""): ?>
                <p class="melding"><?php echo htmlspecialchars($melding); ?></p>
            <?php endif; ?>

            <?php if (($_GET['fout'] ?? '') === 'nietmeerbewerkbaar'): ?>
                <p class="melding">Deze aanvraag is inmiddels al beoordeeld en kon daarom niet meer worden bewerkt.</p>
            <?php elseif (($_GET['fout'] ?? '') === 'nietmeerverwijderbaar'): ?>
                <p class="melding">Deze aanvraag is inmiddels al beoordeeld en kon daarom niet meer worden verwijderd.</p>
            <?php endif; ?>

            <?php if ($result && $result->num_rows > 0): ?>
                <table class="verlof-tabel">
                    <thead>
                        <tr>
                            <th>Datum</th>
                            <th>Toelichting</th>
                            <th>Status</th>
                            <th>Acties</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($aanvraag = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date("d-m-Y", strtotime($aanvraag["datum"])); ?></td>
                                <td><?php echo htmlspecialchars($aanvraag["toelichting"] ?? ""); ?></td>
                                <td>
                                    <span class="status status-<?php echo strtolower(str_replace(' ', '-', $aanvraag['status'])); ?>">
                                        <?php echo htmlspecialchars($aanvraag["status"]); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($aanvraag["status"] === "In behandeling"): ?>
                                        <button
                                            type="button"
                                            class="secondary-button"
                                            data-id="<?php echo $aanvraag['idVerlofAanvragen']; ?>"
                                            data-datum="<?php echo htmlspecialchars($aanvraag['datum'], ENT_QUOTES); ?>"
                                            data-toelichting="<?php echo htmlspecialchars($aanvraag['toelichting'] ?? '', ENT_QUOTES); ?>"
                                            onclick="openBewerkModal(this)">
                                            Bewerken
                                        </button>

                                        <button
                                            type="button"
                                            class="delete-button"
                                            onclick="openVerwijderModal(<?php echo $aanvraag['idVerlofAanvragen']; ?>)">
                                            Verwijderen
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Je hebt nog geen verlofaanvragen gedaan.</p>
            <?php endif; ?>
        </div>
    </main>

    <div id="verlofModal" class="modal">
        <div class="modal-content">
            <h3>Nieuwe verlofaanvraag</h3>

            <form method="post">
                <input type="hidden" name="nieuwe_verlofaanvraag" value="1">

                <label for="datum">Datum</label>
                <input type="date" name="datum" id="datum" required>

                <label for="toelichting">Toelichting</label>
                <textarea name="toelichting" id="toelichting" rows="4"></textarea>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitModal()">Annuleren</button>
                    <button type="submit" class="primary-button">Versturen</button>
                </div>
            </form>
        </div>
    </div>

    <div id="bewerkVerlofModal" class="modal">
        <div class="modal-content">
            <h3>Verlofaanvraag bewerken</h3>

            <form method="post">
                <input type="hidden" name="bewerk_verlofaanvraag" value="1">
                <input type="hidden" name="aanvraag_id" id="bewerk_aanvraag_id">

                <label for="bewerk_datum">Datum</label>
                <input type="date" name="datum" id="bewerk_datum" required>

                <label for="bewerk_toelichting">Toelichting</label>
                <textarea name="toelichting" id="bewerk_toelichting" rows="4"></textarea>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitBewerkModal()">Annuleren</button>
                    <button type="submit" class="primary-button">Opslaan</button>
                </div>
            </form>
        </div>
    </div>

    <div id="verwijderVerlofModal" class="modal">
        <div class="modal-content delete-modal-content">
            <h3>Verlofaanvraag verwijderen</h3>

            <p>Weet je zeker dat je deze verlofaanvraag wilt verwijderen?</p>

            <form method="post">
                <input type="hidden" name="verwijder_verlofaanvraag" value="1">
                <input type="hidden" name="aanvraag_id" id="verwijder_aanvraag_id">

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitVerwijderModal()">Annuleren</button>
                    <button type="submit" class="delete-button">Verwijderen</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal() {
            document.getElementById("verlofModal").style.display = "block";
        }

        function sluitModal() {
            document.getElementById("verlofModal").style.display = "none";
        }

        function openBewerkModal(button) {
            document.getElementById("bewerk_aanvraag_id").value = button.dataset.id;
            document.getElementById("bewerk_datum").value = button.dataset.datum || "";
            document.getElementById("bewerk_toelichting").value = button.dataset.toelichting || "";
            document.getElementById("bewerkVerlofModal").style.display = "block";
        }

        function sluitBewerkModal() {
            document.getElementById("bewerkVerlofModal").style.display = "none";
        }

        function openVerwijderModal(id) {
            document.getElementById("verwijder_aanvraag_id").value = id;
            document.getElementById("verwijderVerlofModal").style.display = "block";
        }

        function sluitVerwijderModal() {
            document.getElementById("verwijderVerlofModal").style.display = "none";
        }

        window.onclick = function(event) {
            const verlofModal = document.getElementById("verlofModal");
            const bewerkModal = document.getElementById("bewerkVerlofModal");
            const verwijderModal = document.getElementById("verwijderVerlofModal");

            if (event.target === verlofModal) {
                sluitModal();
            }

            if (event.target === bewerkModal) {
                sluitBewerkModal();
            }

            if (event.target === verwijderModal) {
                sluitVerwijderModal();
            }
        }
    </script>

</body>

</html>