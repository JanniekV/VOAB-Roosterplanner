<?php
require_once __DIR__ . '/../includes/auth_check.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

$idBedrijven = (int)$_SESSION["idBedrijven"];

$result = null;

try {
    //Status wijzigen
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["aanvraag_id"], $_POST["status"])) {
        $aanvraagId = (int)$_POST["aanvraag_id"];
        $status = trim($_POST["status"]);

        $sqlUpdate = "
            UPDATE verlofaanvragen
            SET status = ?
            WHERE idVerlofAanvragen = ?
            AND idBedrijven = ?
        ";

        $stmtUpdate = $conn->prepare($sqlUpdate);

        if (!$stmtUpdate) {
            throw new Exception("Update query kon niet worden voorbereid.");
        }

        $stmtUpdate->bind_param("sii", $status, $aanvraagId, $idBedrijven);

        if (!$stmtUpdate->execute()) {
            throw new Exception("Status kon niet worden bijgewerkt.");
        }

        header("Location: verlof_beheren.php");
        exit;
    }

    //Aanvragen ophalen
    $sql = "
        SELECT
            v.*,
            g.gebruikersnaam
        FROM verlofaanvragen v
        INNER JOIN gebruikers g
            ON v.idGebruikers = g.idGebruikers
        WHERE v.idBedrijven = ?
        ORDER BY
            v.datum ASC,
            v.aangemaakt_op DESC
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Select query kon niet worden voorbereid.");
    }

    $stmt->bind_param("i", $idBedrijven);

    if (!$stmt->execute()) {
        throw new Exception("Verlofaanvragen konden niet worden opgehaald.");
    }

    $result = $stmt->get_result();

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het verwerken van de verlofaanvragen.</p>";

    error_log("Verlof beheren fout: " . $e->getMessage());

} finally {

    if (isset($stmtUpdate) && $stmtUpdate instanceof mysqli_stmt) {
        $stmtUpdate->close();
    }

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verlof beheren</title>
    <link rel="stylesheet" href="../style.css">
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="verlof-container">
        <div class="verlof-topbar">
            <h1>Verlof beheren</h1>
            <a href="verlof.php" class="primary-button">Terug naar verlof</a>
        </div>

        <div class="verlof-overzicht">
            <?php if (mysqli_num_rows($result) > 0): ?>
                <table class="verlof-tabel">
                    <thead>
                        <tr>
                            <th>Werknemer</th>
                            <th>Datum</th>
                            <th>Toelichting</th>
                            <th>Status</th>
                            <th>Acties</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($aanvraag = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($aanvraag["gebruikersnaam"]); ?></td>
                                <td><?php echo date("d-m-Y", strtotime($aanvraag["datum"])); ?></td>
                                <td><?php echo htmlspecialchars($aanvraag["toelichting"] ?? ""); ?></td>
                                <td>
                                    <span class="status status-<?php echo strtolower(str_replace(' ', '-', $aanvraag['status'])); ?>">
                                        <?php echo htmlspecialchars($aanvraag["status"]); ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="post" class="actie-form">
                                        <input type="hidden" name="aanvraag_id" value="<?php echo $aanvraag["idVerlofAanvragen"]; ?>">

                                        <button type="submit" name="status" value="Goedgekeurd" class="primary-button">
                                            Goedkeuren
                                        </button>

                                        <button type="submit" name="status" value="Afgekeurd" class="secondary-button">
                                            Afkeuren
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Er zijn nog geen verlofaanvragen.</p>
            <?php endif; ?>
        </div>
    </main>

</body>

</html>