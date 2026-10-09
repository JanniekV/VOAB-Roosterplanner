<?php
//Hulpfuncties voor ruilverzoeken tussen werknemers.

class RuilFout extends Exception
{
}

//Korte tekst van een shift, bijv. "za 17-10 15:00-21:00 Bar"
function ruilShiftTekst($shift)
{
    $dagen = [1 => "ma", 2 => "di", 3 => "wo", 4 => "do", 5 => "vr", 6 => "za", 7 => "zo"];
    $start = strtotime($shift["starttijd"]);

    return $dagen[(int)date("N", $start)] . " " . date("d-m", $start) . " "
        . date("H:i", $start) . "-" . date("H:i", strtotime($shift["eindtijd"]))
        . " " . $shift["locatie"];
}

//Voert een query uit en geeft de rijen terug (SELECT) of het aantal geraakte rijen (overig)
function ruilQuery($conn, $sql, $types, $params)
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Query kon niet worden voorbereid.");
    }

    try {
        if ($types !== "") {
            $stmt->bind_param($types, ...$params);
        }

        if (!$stmt->execute()) {
            throw new Exception("Query kon niet worden uitgevoerd.");
        }

        $result = $stmt->get_result();

        if ($result instanceof mysqli_result) {
            return $result->fetch_all(MYSQLI_ASSOC);
        }

        return $stmt->affected_rows;
    } finally {
        $stmt->close();
    }
}

//Aantal openstaande verzoeken dat op de reactie van deze gebruiker wacht
function telInkomendeRuilverzoeken($conn, $idGebruikers, $idBedrijven)
{
    try {
        $rijen = ruilQuery(
            $conn,
            "SELECT COUNT(*) AS aantal FROM shift_ruilverzoeken WHERE idOntvanger = ? AND idBedrijven = ? AND status = 'In afwachting'",
            "ii",
            [(int)$idGebruikers, (int)$idBedrijven]
        );

        return (int)($rijen[0]["aantal"] ?? 0);
    } catch (Exception $e) {

        error_log("Ruilverzoeken tellen fout: " . $e->getMessage());

        return 0;
    }
}

//Heeft deze werknemer verlof (goedgekeurd of in behandeling) op een van de dagen van de shift?
function ruilHeeftVerlof($conn, $idGebruikers, $idBedrijven, $start, $eind)
{
    $rijen = ruilQuery(
        $conn,
        "SELECT idVerlofAanvragen FROM verlofaanvragen
         WHERE idGebruikers = ? AND idBedrijven = ?
         AND datum BETWEEN ? AND ?
         AND status IN ('Goedgekeurd', 'In behandeling')
         LIMIT 1",
        "iiss",
        [$idGebruikers, $idBedrijven, date("Y-m-d", strtotime($start)), date("Y-m-d", strtotime($eind))]
    );

    return count($rijen) > 0;
}

//Heeft deze werknemer al een andere shift die overlapt (de twee te ruilen shifts tellen niet mee)?
function ruilHeeftOverlap($conn, $idGebruikers, $idBedrijven, $start, $eind, $negeerA, $negeerB)
{
    $rijen = ruilQuery(
        $conn,
        "SELECT idShifts FROM shifts
         WHERE idGebruikers = ? AND idBedrijven = ?
         AND idShifts NOT IN (?, ?)
         AND starttijd < ? AND eindtijd > ?
         LIMIT 1",
        "iiiiss",
        [$idGebruikers, $idBedrijven, $negeerA, $negeerB, $eind, $start]
    );

    return count($rijen) > 0;
}
