<?php
require_once __DIR__ . '/../includes/auth_check.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];
$idBedrijven = (int)$_SESSION["idBedrijven"];

//Waar de gebruiker naartoe gaat na het opslaan (alleen toegestane pagina's)
$terug = $_POST["terug"] ?? "";
$maand = $_POST["maand"] ?? "";

if ($terug === "rooster") {
    $maandObject = DateTime::createFromFormat("Y-m-d", $maand);
    $doel = "rooster.php";

    if ($maandObject && $maandObject->format("Y-m-d") === $maand) {
        $doel .= "?maand=" . $maand;
    }
} else {
    $doel = "dashboard.php";
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . $doel);
    exit;
}

$idShifts = (int)($_POST["idShifts"] ?? 0);
$actie = $_POST["actie"] ?? "";
$fout = false;
$stmt = null;

try {
    if ($idShifts > 0 && $actie === "geven") {
        //Alleen op een open shift in de toekomst van dit bedrijf; dubbele voorkeur wordt genegeerd
        $sql = "
            INSERT IGNORE INTO shift_voorkeuren
            (
                idBedrijven,
                idShifts,
                idGebruikers
            )
            SELECT
                idBedrijven,
                idShifts,
                ?
            FROM shifts
            WHERE idShifts = ?
            AND idBedrijven = ?
            AND idGebruikers IS NULL
            AND starttijd >= NOW()
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Insert query kon niet worden voorbereid.");
        }

        $stmt->bind_param("iii", $idGebruikers, $idShifts, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Voorkeur kon niet worden opgeslagen.");
        }
    } elseif ($idShifts > 0 && $actie === "intrekken") {
        $sql = "
            DELETE FROM shift_voorkeuren
            WHERE idShifts = ?
            AND idGebruikers = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Delete query kon niet worden voorbereid.");
        }

        $stmt->bind_param("iii", $idShifts, $idGebruikers, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Voorkeur kon niet worden ingetrokken.");
        }
    }
} catch (Exception $e) {

    $fout = true;

    error_log("Shift voorkeur fout: " . $e->getMessage());
} finally {

    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

header("Location: " . $doel . ($fout ? (strpos($doel, "?") === false ? "?" : "&") . "fout=voorkeur" : ""));
exit;
