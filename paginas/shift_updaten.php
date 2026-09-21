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
        $shift_id = (int)$_POST["shift_id"];
        $locatie = trim($_POST["locatie"] ?? "");
        $idGebruikers = $_POST["idGebruikers"] ?? "";
        $informatie = trim($_POST["informatie"] ?? "");
        $starttijd = date("Y-m-d H:i:s", strtotime($_POST["starttijd"]));
        $eindtijd = date("Y-m-d H:i:s", strtotime($_POST["eindtijd"]));
        $redirectMaand = date("Y-m-01", strtotime($_POST["starttijd"]));


        //Shift zonder werknemer
        if ($idGebruikers === "") {
            $sql = "
                UPDATE shifts
                SET
                    idGebruikers = NULL,
                    locatie = ?,
                    informatie = ?,
                    starttijd = ?,
                    eindtijd = ?
                WHERE idShifts = ?
                AND idBedrijven = ?
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception('Update query kon niet worden voorbereid.');
            }

            $stmt->bind_param(
                "ssssii",
                $locatie,
                $informatie,
                $starttijd,
                $eindtijd,
                $shift_id,
                $idBedrijven
            );

        }

        //Shift met werknemer
        else {
            $idGebruikers = (int)$idGebruikers;
            $sql = "
                UPDATE shifts
                SET
                    idGebruikers = ?,
                    locatie = ?,
                    informatie = ?,
                    starttijd = ?,
                    eindtijd = ?
                WHERE idShifts = ?
                AND idBedrijven = ?
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception('Update query kon niet worden voorbereid.');
            }

            $stmt->bind_param(
                "issssii",
                $idGebruikers,
                $locatie,
                $informatie,
                $starttijd,
                $eindtijd,
                $shift_id,
                $idBedrijven
            );
        }

        if (!$stmt->execute()) {

            throw new Exception('Shift kon niet worden gewijzigd.');
        }

        header("Location: roosterMaken.php?maand=" . $redirectMaand);

        exit;
    }

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het wijzigen van de shift.</p>";

    error_log("Shift wijzigen fout: " . $e->getMessage());

} finally {

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

header("Location: roosterplanner.php");
exit;
?>