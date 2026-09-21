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

            <?php if ($result && $result->num_rows > 0): ?>
                <table class="verlof-tabel">
                    <thead>
                        <tr>
                            <th>Datum</th>
                            <th>Toelichting</th>
                            <th>Status</th>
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

    <script>
        function openModal() {
            document.getElementById("verlofModal").style.display = "block";
        }

        function sluitModal() {
            document.getElementById("verlofModal").style.display = "none";
        }

        window.onclick = function(event) {
            const modal = document.getElementById("verlofModal");
            if (event.target === modal) {
                sluitModal();
            }
        }
    </script>

</body>

</html>