<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/ruilen.php';

$idGebruikers = (int)$_SESSION["idGebruikers"];
$idBedrijven = (int)$_SESSION["idBedrijven"];
$rol = $_SESSION["rol"];

$inkomend = [];
$uitgaand = [];
$afgehandeld = [];
$uitgevoerdeRuilen = [];
$tabelFout = false;

$meldingen = [
    "aangevraagd" => ["succes", "Je ruilverzoek is verstuurd. Je collega krijgt het te zien op zijn of haar dashboard."],
    "geruild" => ["succes", "De ruil is uitgevoerd. De beheerder kan dit terugzien in het overzicht."],
    "afgewezen" => ["succes", "Het ruilverzoek is afgewezen."],
    "ingetrokken" => ["succes", "Je ruilverzoek is ingetrokken."],
    "mislukt" => ["error", "De ruil kon niet worden uitgevoerd, omdat de situatie intussen veranderd is. Zie de uitleg bij het verzoek hieronder."],
    "bezet" => ["error", "Je collega heeft op dat moment al een shift of verlof, dus je kunt je shift niet zomaar afstaan. Kies bij 'Wat krijg je terug?' een shift van je collega om mee te ruilen."],
    "dubbel" => ["error", "Voor deze shift staat al een openstaand ruilverzoek."],
    "ongeldig" => ["error", "Dit verzoek is niet (meer) geldig."],
    "fout" => ["error", "Er ging iets mis. Controleer of de database is bijgewerkt (tabel shift_ruilverzoeken)."]
];

$melding = $meldingen[$_GET["melding"] ?? ""] ?? null;

try {
    $basis = "
        SELECT
            r.*,
            ga.gebruikersnaam AS naam_aanvrager,
            go.gebruikersnaam AS naam_ontvanger
        FROM shift_ruilverzoeken r
        LEFT JOIN gebruikers ga ON ga.idGebruikers = r.idAanvrager
        LEFT JOIN gebruikers go ON go.idGebruikers = r.idOntvanger
        WHERE r.idBedrijven = ?
    ";

    $inkomend = ruilQuery(
        $conn,
        $basis . " AND r.idOntvanger = ? AND r.status = 'In afwachting' ORDER BY r.aangemaakt_op ASC",
        "ii",
        [$idBedrijven, $idGebruikers]
    );

    $uitgaand = ruilQuery(
        $conn,
        $basis . " AND r.idAanvrager = ? AND r.status = 'In afwachting' ORDER BY r.aangemaakt_op ASC",
        "ii",
        [$idBedrijven, $idGebruikers]
    );

    $afgehandeld = ruilQuery(
        $conn,
        $basis . " AND (r.idAanvrager = ? OR r.idOntvanger = ?) AND r.status <> 'In afwachting' ORDER BY r.afgehandeld_op DESC LIMIT 20",
        "iii",
        [$idBedrijven, $idGebruikers, $idGebruikers]
    );

    if ($rol === "beheerder") {
        $uitgevoerdeRuilen = ruilQuery(
            $conn,
            $basis . " AND r.status = 'Geaccepteerd' ORDER BY r.afgehandeld_op DESC LIMIT 50",
            "i",
            [$idBedrijven]
        );
    }
} catch (Exception $e) {

    $tabelFout = true;

    error_log("Ruilen pagina fout: " . $e->getMessage());
}

//Beschrijving van wie wat krijgt, bijv. "Marco geeft za 17-10 15:00-21:00 Bar aan Rob"
function ruilBeschrijving($r)
{
    $aanvrager = htmlspecialchars($r["naam_aanvrager"] ?? "(verwijderde werknemer)");
    $ontvanger = htmlspecialchars($r["naam_ontvanger"] ?? "(verwijderde werknemer)");

    $tekst = "<strong>" . $aanvrager . "</strong> geeft <em>" . htmlspecialchars($r["aanvrager_shift_tekst"]) . "</em> aan <strong>" . $ontvanger . "</strong>";

    if (!empty($r["ontvanger_shift_tekst"])) {
        $tekst .= " en krijgt <em>" . htmlspecialchars($r["ontvanger_shift_tekst"]) . "</em> terug";
    }

    return $tekst;
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ruilen</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="ruilen-container">
        <h1>Shifts ruilen</h1>

        <p>
            Wil je een shift ruilen of afstaan? Ga naar <a href="mijnShifts.php">Mijn shifts</a> en kies
            <em>Ruil aanvragen</em> bij de shift. Zodra je collega accepteert wordt de ruil direct uitgevoerd
            en ziet de beheerder dit terug.
        </p>

        <?php if ($melding): ?>
            <p class="<?php echo $melding[0] === 'error' ? 'error' : 'ruil-succes'; ?>"><?php echo htmlspecialchars($melding[1]); ?></p>
        <?php endif; ?>

        <?php if ($tabelFout): ?>
            <p class="error">De ruilverzoeken konden niet worden opgehaald. Controleer of de database is bijgewerkt (tabel shift_ruilverzoeken).</p>
        <?php endif; ?>

        <section class="dashboard-box ruil-sectie">
            <h2>Verzoeken aan jou</h2>

            <?php if (!$inkomend): ?>
                <p>Er zijn geen ruilverzoeken die op jouw antwoord wachten.</p>
            <?php endif; ?>

            <?php foreach ($inkomend as $r): ?>
                <div class="ruil-kaart">
                    <p><?php echo ruilBeschrijving($r); ?></p>
                    <?php if (!empty($r["reden"])): ?>
                        <p class="ruil-reden">Reden: <?php echo htmlspecialchars($r["reden"]); ?></p>
                    <?php endif; ?>
                    <p class="ruil-uitleg">
                        Als je accepteert, neem jij <?php echo htmlspecialchars($r["aanvrager_shift_tekst"]); ?> over<?php echo !empty($r["ontvanger_shift_tekst"]) ? " en geef je " . htmlspecialchars($r["ontvanger_shift_tekst"]) . " af" : ""; ?>.
                    </p>

                    <form method="post" action="ruil_actie.php" class="actie-form">
                        <input type="hidden" name="idRuilverzoeken" value="<?php echo (int)$r["idRuilverzoeken"]; ?>">
                        <button type="submit" name="actie" value="accepteren" class="primary-button">Accepteren</button>
                        <button type="submit" name="actie" value="afwijzen" class="secondary-button">Afwijzen</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="dashboard-box ruil-sectie">
            <h2>Door jou aangevraagd</h2>

            <?php if (!$uitgaand): ?>
                <p>Je hebt geen openstaande ruilverzoeken.</p>
            <?php endif; ?>

            <?php foreach ($uitgaand as $r): ?>
                <div class="ruil-kaart">
                    <p><?php echo ruilBeschrijving($r); ?></p>
                    <p class="ruil-uitleg">Wacht op antwoord van <?php echo htmlspecialchars($r["naam_ontvanger"] ?? "je collega"); ?>.</p>

                    <form method="post" action="ruil_actie.php" class="actie-form">
                        <input type="hidden" name="idRuilverzoeken" value="<?php echo (int)$r["idRuilverzoeken"]; ?>">
                        <button type="submit" name="actie" value="intrekken" class="secondary-button">Verzoek intrekken</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="dashboard-box ruil-sectie">
            <h2>Eerdere verzoeken</h2>

            <?php if (!$afgehandeld): ?>
                <p>Nog geen afgehandelde ruilverzoeken.</p>
            <?php else: ?>
                <?php foreach ($afgehandeld as $r): ?>
                    <div class="ruil-kaart">
                        <p>
                            <span class="status status-<?php echo strtolower(str_replace(' ', '-', $r['status'])); ?>"><?php echo htmlspecialchars($r["status"]); ?></span>
                            <?php echo ruilBeschrijving($r); ?>
                        </p>
                        <?php if (!empty($r["melding"])): ?>
                            <p class="ruil-uitleg"><?php echo htmlspecialchars($r["melding"]); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <?php if ($rol === "beheerder"): ?>
            <section class="dashboard-box ruil-sectie">
                <h2>Uitgevoerde ruilen (beheerder)</h2>

                <?php if (!$uitgevoerdeRuilen): ?>
                    <p>Er zijn nog geen shifts geruild.</p>
                <?php else: ?>
                    <table class="verlof-tabel">
                        <thead>
                            <tr>
                                <th>Geruild op</th>
                                <th>Wie</th>
                                <th>Wat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($uitgevoerdeRuilen as $r): ?>
                                <tr>
                                    <td><?php echo date("d-m-Y H:i", strtotime($r["afgehandeld_op"])); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($r["naam_aanvrager"] ?? "(verwijderd)"); ?>
                                        &harr;
                                        <?php echo htmlspecialchars($r["naam_ontvanger"] ?? "(verwijderd)"); ?>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($r["aanvrager_shift_tekst"]); ?>
                                        <?php echo !empty($r["ontvanger_shift_tekst"]) ? " &harr; " . htmlspecialchars($r["ontvanger_shift_tekst"]) : " (overgenomen)"; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

</body>

</html>
