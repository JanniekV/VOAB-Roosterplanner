<?php
//Hulpfuncties voor voorkeuren op open shifts.
//Alle functies vangen fouten zelf af, zodat een pagina ook werkt als de tabel nog niet bestaat.

//Geeft alle voorkeuren van toekomstige shifts terug: [idShifts => [["id" => 1, "naam" => "Marco"], ...]]
function haalVoorkeuren($conn, $idBedrijven)
{
    $voorkeuren = [];
    $stmt = null;

    try {
        $sql = "
            SELECT
                v.idShifts,
                v.idGebruikers,
                g.gebruikersnaam
            FROM shift_voorkeuren v
            JOIN shifts s
                ON s.idShifts = v.idShifts
            JOIN gebruikers g
                ON g.idGebruikers = v.idGebruikers
            WHERE v.idBedrijven = ?
            AND s.starttijd >= CURDATE()
            ORDER BY v.aangemaakt_op ASC
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Voorkeuren query kon niet worden voorbereid.");
        }

        $stmt->bind_param("i", $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Voorkeuren konden niet worden opgehaald.");
        }

        $result = $stmt->get_result();

        while ($rij = $result->fetch_assoc()) {
            $voorkeuren[(int)$rij["idShifts"]][] = [
                "id" => (int)$rij["idGebruikers"],
                "naam" => $rij["gebruikersnaam"]
            ];
        }
    } catch (Exception $e) {

        error_log("Voorkeuren ophalen fout: " . $e->getMessage());
    } finally {

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }

    return $voorkeuren;
}

//Verwijdert alle voorkeuren van een shift (bij koppelen of verwijderen van de shift)
function wisVoorkeurenShift($conn, $idShifts, $idBedrijven)
{
    $stmt = null;

    try {
        $stmt = $conn->prepare("DELETE FROM shift_voorkeuren WHERE idShifts = ? AND idBedrijven = ?");

        if (!$stmt) {
            throw new Exception("Wissen van voorkeuren kon niet worden voorbereid.");
        }

        $stmt->bind_param("ii", $idShifts, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Voorkeuren konden niet worden gewist.");
        }
    } catch (Exception $e) {

        error_log("Voorkeuren wissen fout: " . $e->getMessage());
    } finally {

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

//Verwijdert alleen de voorkeur van één werknemer voor een shift (bij koppelen aan die werknemer).
//De voorkeuren van anderen blijven bewaard, voor als de gekoppelde werknemer later toch niet kan.
function wisVoorkeurGebruiker($conn, $idShifts, $idGebruikers, $idBedrijven)
{
    $stmt = null;

    try {
        $stmt = $conn->prepare("DELETE FROM shift_voorkeuren WHERE idShifts = ? AND idGebruikers = ? AND idBedrijven = ?");

        if (!$stmt) {
            throw new Exception("Wissen van voorkeur kon niet worden voorbereid.");
        }

        $stmt->bind_param("iii", $idShifts, $idGebruikers, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Voorkeur kon niet worden gewist.");
        }
    } catch (Exception $e) {

        error_log("Voorkeur wissen fout: " . $e->getMessage());
    } finally {

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

//Namen uit een lijst voorkeuren als tekst ("Marco, Rob")
function voorkeurNamen($lijst)
{
    return implode(", ", array_column($lijst, "naam"));
}

//Heeft de gebruiker al een voorkeur in deze lijst?
function heeftVoorkeur($lijst, $idGebruikers)
{
    return in_array((int)$idGebruikers, array_column($lijst, "id"), true);
}
