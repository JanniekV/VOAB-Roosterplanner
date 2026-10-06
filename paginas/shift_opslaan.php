<?php
require_once __DIR__ . '/../includes/auth_check.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

$idBedrijven = (int)$_SESSION["idBedrijven"];

try {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $locatie = trim($_POST["locatie"] ?? "");
        $idGebruikers = $_POST["idGebruikers"] ?? "";
        $informatie = trim($_POST["informatie"] ?? "");
        $starttijd = date("Y-m-d H:i:s", strtotime($_POST["starttijd"]));
        $eindtijd = date("Y-m-d H:i:s", strtotime($_POST["eindtijd"]));
        $redirectMaand = date("Y-m-01", strtotime($_POST["starttijd"]));

        //Alleen toegestane locaties accepteren, ongeacht wat er binnenkomt
        if (!in_array($locatie, ['Bar', 'Keuken'], true)) {
            $locatie = 'Bar';
        }

        //Controleren op een conflicterende verlofaanvraag (goedgekeurd of in behandeling)
        if ($idGebruikers !== "") {
            $datumStart = date("Y-m-d", strtotime($_POST["starttijd"]));
            $datumEind = date("Y-m-d", strtotime($_POST["eindtijd"]));
            $idGebruikersCheck = (int)$idGebruikers;

            $sqlVerlofCheck = "
                SELECT idVerlofAanvragen
                FROM verlofaanvragen
                WHERE idGebruikers = ?
                AND idBedrijven = ?
                AND datum BETWEEN ? AND ?
                AND status IN ('Goedgekeurd', 'In behandeling')
                LIMIT 1
            ";

            $stmtVerlofCheck = $conn->prepare($sqlVerlofCheck);

            if (!$stmtVerlofCheck) {
                throw new Exception("Verlofcontrole kon niet worden voorbereid.");
            }

            $stmtVerlofCheck->bind_param("iiss", $idGebruikersCheck, $idBedrijven, $datumStart, $datumEind);

            if (!$stmtVerlofCheck->execute()) {
                throw new Exception("Verlofcontrole kon niet worden uitgevoerd.");
            }

            $verlofConflict = $stmtVerlofCheck->get_result()->fetch_assoc();
            $stmtVerlofCheck->close();
            $stmtVerlofCheck = null;

            //Shift niet opslaan als de werknemer op deze datum al verlof heeft aangevraagd
            if ($verlofConflict) {
                header("Location: roosterMaken.php?maand=" . $redirectMaand . "&conflict=verlof");
                exit;
            }
        }

        //shift zonder werknemer
        if ($idGebruikers === "") {
            $sql = "
                INSERT INTO shifts
                (
                    idBedrijven,
                    idGebruikers,
                    starttijd,
                    eindtijd,
                    informatie,
                    locatie
                )
                VALUES
                (
                    ?,
                    NULL,
                    ?,
                    ?,
                    ?,
                    ?
                )
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception("Shift query kon niet worden voorbereid.");
            }

            $stmt->bind_param(
                "issss",
                $idBedrijven,
                $starttijd,
                $eindtijd,
                $informatie,
                $locatie
            );

        }

        //Shift met werknemer
        else {
            $idGebruikers = (int)$idGebruikers;

            $sql = "
                INSERT INTO shifts
                (
                    idBedrijven,
                    idGebruikers,
                    starttijd,
                    eindtijd,
                    informatie,
                    locatie
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?
                )
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception("Shift query kon niet worden voorbereid.");
            }

            $stmt->bind_param(
                "iissss",
                $idBedrijven,
                $idGebruikers,
                $starttijd,
                $eindtijd,
                $informatie,
                $locatie
            );
        }

        if (!$stmt->execute()) {
            throw new Exception("Shift kon niet worden opgeslagen.");
        }

        header("Location: roosterMaken.php?maand=" . $redirectMaand);
        exit;
    }

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het opslaan van de shift. </p>";

    error_log("Shift opslaan fout: " . $e->getMessage());

} finally {

    if (isset($stmtVerlofCheck) && $stmtVerlofCheck instanceof mysqli_stmt) {
        $stmtVerlofCheck->close();
    }

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

header("Location: roosterplanner.php");
exit;
?>