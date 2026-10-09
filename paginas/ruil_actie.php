<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/voorkeuren.php';
require_once __DIR__ . '/../includes/ruilen.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];
$idBedrijven = (int)$_SESSION["idBedrijven"];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ruilen.php");
    exit;
}

$actie = $_POST["actie"] ?? "";
$melding = "fout";

try {
    if ($actie === "aanvragen") {
        $idShiftAanvrager = (int)($_POST["idShiftAanvrager"] ?? 0);
        $idOntvanger = (int)($_POST["idOntvanger"] ?? 0);
        $idShiftOntvanger = (int)($_POST["idShiftOntvanger"] ?? 0);
        $reden = mb_substr(trim($_POST["reden"] ?? ""), 0, 255);

        //Eigen shift in de toekomst
        $eigen = ruilQuery(
            $conn,
            "SELECT * FROM shifts WHERE idShifts = ? AND idBedrijven = ? AND idGebruikers = ? AND starttijd > NOW()",
            "iii",
            [$idShiftAanvrager, $idBedrijven, $idGebruikers]
        );

        //Collega van hetzelfde bedrijf
        $collega = ruilQuery(
            $conn,
            "SELECT idGebruikers FROM gebruikers WHERE idGebruikers = ? AND idBedrijven = ? AND idGebruikers <> ?",
            "iii",
            [$idOntvanger, $idBedrijven, $idGebruikers]
        );

        if (!$eigen || !$collega) {
            throw new RuilFout("ongeldig");
        }

        //Optioneel: de shift van de collega die je er voor terug wilt
        $tekstOntvanger = null;
        $idShiftOntvangerOpslaan = null;

        if ($idShiftOntvanger > 0) {
            $shiftCollega = ruilQuery(
                $conn,
                "SELECT * FROM shifts WHERE idShifts = ? AND idBedrijven = ? AND idGebruikers = ? AND starttijd > NOW()",
                "iii",
                [$idShiftOntvanger, $idBedrijven, $idOntvanger]
            );

            if (!$shiftCollega) {
                throw new RuilFout("ongeldig");
            }

            $tekstOntvanger = ruilShiftTekst($shiftCollega[0]);
            $idShiftOntvangerOpslaan = $idShiftOntvanger;
        }

        //Zonder shift terug moet de collega die shift er gewoon bij kunnen nemen:
        //heeft de collega op dat moment al een shift of verlof, dan is alleen een ruil mogelijk
        if ($idShiftOntvanger === 0) {
            $beginEigen = $eigen[0]["starttijd"];
            $eindEigen = $eigen[0]["eindtijd"];

            if (
                ruilHeeftVerlof($conn, $idOntvanger, $idBedrijven, $beginEigen, $eindEigen)
                || ruilHeeftOverlap($conn, $idOntvanger, $idBedrijven, $beginEigen, $eindEigen, $idShiftAanvrager, 0)
            ) {
                throw new RuilFout("bezet");
            }
        }

        //Per shift maar één openstaand verzoek tegelijk
        $dubbel = ruilQuery(
            $conn,
            "SELECT idRuilverzoeken FROM shift_ruilverzoeken WHERE idShiftAanvrager = ? AND status = 'In afwachting' LIMIT 1",
            "i",
            [$idShiftAanvrager]
        );

        if ($dubbel) {
            throw new RuilFout("dubbel");
        }

        $tekstAanvrager = ruilShiftTekst($eigen[0]);
        $redenOpslaan = $reden === "" ? null : $reden;

        ruilQuery(
            $conn,
            "INSERT INTO shift_ruilverzoeken
                (idBedrijven, idAanvrager, idShiftAanvrager, idOntvanger, idShiftOntvanger, aanvrager_shift_tekst, ontvanger_shift_tekst, reden)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            "iiiiisss",
            [$idBedrijven, $idGebruikers, $idShiftAanvrager, $idOntvanger, $idShiftOntvangerOpslaan, $tekstAanvrager, $tekstOntvanger, $redenOpslaan]
        );

        $melding = "aangevraagd";
    } elseif ($actie === "intrekken") {
        $idRuil = (int)($_POST["idRuilverzoeken"] ?? 0);

        $geraakt = ruilQuery(
            $conn,
            "UPDATE shift_ruilverzoeken SET status = 'Ingetrokken', afgehandeld_op = NOW()
             WHERE idRuilverzoeken = ? AND idBedrijven = ? AND idAanvrager = ? AND status = 'In afwachting'",
            "iii",
            [$idRuil, $idBedrijven, $idGebruikers]
        );

        $melding = $geraakt > 0 ? "ingetrokken" : "ongeldig";
    } elseif ($actie === "afwijzen") {
        $idRuil = (int)($_POST["idRuilverzoeken"] ?? 0);

        $geraakt = ruilQuery(
            $conn,
            "UPDATE shift_ruilverzoeken SET status = 'Afgewezen', afgehandeld_op = NOW()
             WHERE idRuilverzoeken = ? AND idBedrijven = ? AND idOntvanger = ? AND status = 'In afwachting'",
            "iii",
            [$idRuil, $idBedrijven, $idGebruikers]
        );

        $melding = $geraakt > 0 ? "afgewezen" : "ongeldig";
    } elseif ($actie === "accepteren") {
        $idRuil = (int)($_POST["idRuilverzoeken"] ?? 0);
        $melding = ruilAccepteren($conn, $idRuil, $idGebruikers, $idBedrijven);
    }
} catch (RuilFout $e) {

    $melding = $e->getMessage();
} catch (Exception $e) {

    $melding = "fout";

    error_log("Ruilverzoek fout (" . $actie . "): " . $e->getMessage());
}

header("Location: ruilen.php?melding=" . $melding);
exit;

//Voert een ruil uit nadat de ontvanger heeft geaccepteerd. Geeft de meldingscode terug.
function ruilAccepteren($conn, $idRuil, $idGebruikers, $idBedrijven)
{
    $conn->begin_transaction();

    try {
        $verzoek = ruilQuery(
            $conn,
            "SELECT * FROM shift_ruilverzoeken
             WHERE idRuilverzoeken = ? AND idBedrijven = ? AND idOntvanger = ? AND status = 'In afwachting'
             FOR UPDATE",
            "iii",
            [$idRuil, $idBedrijven, $idGebruikers]
        );

        if (!$verzoek) {
            throw new RuilFout("ongeldig");
        }

        $verzoek = $verzoek[0];
        $idAanvrager = (int)$verzoek["idAanvrager"];
        $idShiftA = (int)$verzoek["idShiftAanvrager"];
        $idShiftB = (int)($verzoek["idShiftOntvanger"] ?? 0);

        //Shifts opnieuw ophalen en vergrendelen: is nog alles zoals het was?
        $shiftA = ruilQuery(
            $conn,
            "SELECT * FROM shifts WHERE idShifts = ? AND idBedrijven = ? FOR UPDATE",
            "ii",
            [$idShiftA, $idBedrijven]
        );

        $shiftB = [];

        if ($idShiftB > 0) {
            $shiftB = ruilQuery(
                $conn,
                "SELECT * FROM shifts WHERE idShifts = ? AND idBedrijven = ? FOR UPDATE",
                "ii",
                [$idShiftB, $idBedrijven]
            );
        }

        $nu = date("Y-m-d H:i:s");
        $fout = "";

        if (!$shiftA || (int)$shiftA[0]["idGebruikers"] !== $idAanvrager || $shiftA[0]["starttijd"] <= $nu) {
            $fout = "De shift van de aanvrager is intussen gewijzigd, verwijderd of al begonnen.";
        } elseif ($idShiftB > 0 && (!$shiftB || (int)$shiftB[0]["idGebruikers"] !== $idGebruikers || $shiftB[0]["starttijd"] <= $nu)) {
            $fout = "Jouw shift in dit verzoek is intussen gewijzigd, verwijderd of al begonnen.";
        } elseif (
            ruilHeeftVerlof($conn, $idGebruikers, $idBedrijven, $shiftA[0]["starttijd"], $shiftA[0]["eindtijd"])
            || ruilHeeftOverlap($conn, $idGebruikers, $idBedrijven, $shiftA[0]["starttijd"], $shiftA[0]["eindtijd"], $idShiftA, $idShiftB)
        ) {
            $fout = "Je hebt op dat moment verlof aangevraagd of al een andere shift.";
        } elseif ($idShiftB > 0 && (
            ruilHeeftVerlof($conn, $idAanvrager, $idBedrijven, $shiftB[0]["starttijd"], $shiftB[0]["eindtijd"])
            || ruilHeeftOverlap($conn, $idAanvrager, $idBedrijven, $shiftB[0]["starttijd"], $shiftB[0]["eindtijd"], $idShiftA, $idShiftB)
        )) {
            $fout = "De aanvrager heeft op het moment van jouw shift verlof aangevraagd of al een andere shift.";
        }

        if ($fout !== "") {
            //Verzoek als niet uitgevoerd markeren en wel bewaren
            ruilQuery(
                $conn,
                "UPDATE shift_ruilverzoeken SET status = 'Niet uitgevoerd', melding = ?, afgehandeld_op = NOW() WHERE idRuilverzoeken = ?",
                "si",
                [$fout, $idRuil]
            );
            $conn->commit();

            return "mislukt";
        }

        //De ruil zelf: A gaat naar de ontvanger, B (indien aanwezig) naar de aanvrager
        ruilQuery($conn, "UPDATE shifts SET idGebruikers = ? WHERE idShifts = ? AND idBedrijven = ?", "iii", [$idGebruikers, $idShiftA, $idBedrijven]);

        if ($idShiftB > 0) {
            ruilQuery($conn, "UPDATE shifts SET idGebruikers = ? WHERE idShifts = ? AND idBedrijven = ?", "iii", [$idAanvrager, $idShiftB, $idBedrijven]);
        }

        ruilQuery(
            $conn,
            "UPDATE shift_ruilverzoeken SET status = 'Geaccepteerd', afgehandeld_op = NOW() WHERE idRuilverzoeken = ?",
            "i",
            [$idRuil]
        );

        //Andere openstaande verzoeken over deze shifts kunnen niet meer kloppen
        $andere = $idShiftB > 0 ? [$idShiftA, $idShiftB] : [$idShiftA, $idShiftA];

        ruilQuery(
            $conn,
            "UPDATE shift_ruilverzoeken
             SET status = 'Niet uitgevoerd', melding = 'De shift is intussen aan iemand anders geruild.', afgehandeld_op = NOW()
             WHERE idBedrijven = ? AND status = 'In afwachting' AND idRuilverzoeken <> ?
             AND (idShiftAanvrager IN (?, ?) OR idShiftOntvanger IN (?, ?))",
            "iiiiii",
            [$idBedrijven, $idRuil, $andere[0], $andere[1], $andere[0], $andere[1]]
        );

        $conn->commit();
    } catch (Throwable $e) {

        $conn->rollback();

        throw $e instanceof Exception ? $e : new Exception($e->getMessage());
    }

    //Voorkeuren van de nieuwe eigenaar voor deze shift hebben geen zin meer
    wisVoorkeurGebruiker($conn, $idShiftA, $idGebruikers, $idBedrijven);

    if ($idShiftB > 0) {
        wisVoorkeurGebruiker($conn, $idShiftB, $idAanvrager, $idBedrijven);
    }

    return "geruild";
}
