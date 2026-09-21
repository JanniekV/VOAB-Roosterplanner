<?php
require_once __DIR__ . '/../includes/auth_check.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

try {
    if (isset($_GET["id"])) {
        $shiftId =(int)$_GET["id"];
        $idBedrijven = (int)$_SESSION["idBedrijven"];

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
    }

} catch (Exception $e) {

    echo "<p>Er is een fout opgetreden bij het verwijderen van de shift.</p>";

    error_log("Shift verwijderen fout: " . $e->getMessage());

} finally {

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

header("Location: roosterMaken.php");
exit;
?>