<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/voorkeuren.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

//Maand waarin de verwijderde shift stond, zodat je na het verwijderen in dezelfde maand blijft
$redirectMaand = "";

try {
    if (isset($_GET["id"])) {
        $shiftId =(int)$_GET["id"];
        $idBedrijven = (int)$_SESSION["idBedrijven"];

        //Eerst opzoeken in welke maand de shift valt (daarna bestaat de shift niet meer)
        $sqlMaand = "
            SELECT starttijd
            FROM shifts
            WHERE idShifts = ?
            AND idBedrijven = ?
        ";

        $stmtMaand = $conn->prepare($sqlMaand);

        if (!$stmtMaand) {
            throw new Exception("Maand query kon niet worden voorbereid.");
        }

        $stmtMaand->bind_param("ii", $shiftId, $idBedrijven);

        if (!$stmtMaand->execute()) {
            throw new Exception("Maand van de shift kon niet worden opgehaald.");
        }

        $shiftRij = $stmtMaand->get_result()->fetch_assoc();
        $stmtMaand->close();
        $stmtMaand = null;

        if ($shiftRij) {
            $redirectMaand = date("Y-m-01", strtotime($shiftRij["starttijd"]));
        }

        $sql = "
            DELETE FROM shifts
            WHERE idShifts = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Delete query kon niet worden voorbereid.");
        }

        $stmt->bind_param("ii", $shiftId, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Shift kon niet worden verwijderd.");
        }

        //Voorkeuren van de verwijderde shift opruimen
        wisVoorkeurenShift($conn, $shiftId, $idBedrijven);
    }

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het verwijderen van de shift.</p>";

    error_log("Shift verwijderen fout: " . $e->getMessage());

} finally {

    if (isset($stmtMaand) && $stmtMaand instanceof mysqli_stmt) {
        $stmtMaand->close();
    }

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

if ($redirectMaand !== "") {
    header("Location: roosterMaken.php?maand=" . $redirectMaand);
} else {
    header("Location: roosterMaken.php");
}
exit;
?>