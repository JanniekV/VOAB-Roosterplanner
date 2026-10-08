<?php
require_once __DIR__ . '/../includes/auth_check.php';

//Controleert of je bent ingelogd als een geregistreerde gebruiker en beheerder
if (!isset($_SESSION["idGebruikers"]) || $_SESSION["rol"] !== "beheerder") {
    header("Location: ../login.php");
    exit;
}

$idBedrijven = (int)$_SESSION["idBedrijven"];
$melding = "";

//Werknemer verwijderen proces
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["verwijder_werknemer"])) {

    try {
        $verwijderId = (int)$_POST["verwijder_id"];

        //Controleert en haalt op hoeveel openstaande shifts iemand nogn heeft 
        $sqlCheck = "
            SELECT COUNT(*) AS totaal
            FROM shifts
            WHERE idGebruikers = ?
            AND starttijd >= NOW()
        ";

        $stmtCheck = $conn->prepare($sqlCheck);

        $stmtCheck->bind_param("i", $verwijderId);

        $stmtCheck->execute();

        $resultCheck = $stmtCheck->get_result();

        $rowCheck = $resultCheck->fetch_assoc();

        $aantalShifts = (int)$rowCheck["totaal"];

        //controleert dat de gebruiker niet zichzelf verwijderd
        if ($verwijderId !== (int)$_SESSION["idGebruikers"]) {

            //zet de shifts weer open waar de gebruiker aan gekoppeld was
            $sql = "
                UPDATE shifts
                SET idGebruikers = NULL
                WHERE idGebruikers = ?
            ";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param("i", $verwijderId);

            $stmt->execute();

            //verwijderd de verlof aanvragen van de gebruiker
            $sql = "
                DELETE FROM verlofaanvragen
                WHERE idGebruikers = ?
            ";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param("i", $verwijderId);

            $stmt->execute();

            //verwijderd de gebruiker
            $sql = "
                DELETE FROM gebruikers
                WHERE idGebruikers = ?
                AND idBedrijven = ?
            ";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param("ii", $verwijderId, $idBedrijven);

            $stmt->execute();
        }

        header("Location: werknemers.php");
        exit;
    } catch (Exception $e) {

        $melding = "Verwijderen mislukt.";

        error_log("Werknemer verwijderen: " . $e->getMessage());
    } finally {

        if (isset($stmtCheck) && $stmtCheck instanceof mysqli_stmt) {
            $stmtCheck->close();
        }

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// Wachtwoord resetten
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reset_wachtwoord"])) {

    try {
        $resetId = (int)$_POST["reset_id"];
        $nieuwWachtwoord = $_POST["nieuw_wachtwoord"] ?? "";

        if (
            strlen($nieuwWachtwoord) < 8
            || !preg_match('/[A-Z]/', $nieuwWachtwoord)
            || !preg_match('/[a-z]/', $nieuwWachtwoord)
            || !preg_match('/[0-9]/', $nieuwWachtwoord)
            || !preg_match('/[^A-Za-z0-9]/', $nieuwWachtwoord)
        ) {
            $melding = "Het nieuwe wachtwoord moet minimaal 8 tekens bevatten met een hoofdletter, kleine letter, cijfer en speciaal teken.";
        } else {
            $hashedWachtwoord = password_hash($nieuwWachtwoord, PASSWORD_DEFAULT);

            //idBedrijven check zodat een beheerder alleen eigen werknemers kan resetten
            $sql = "
                UPDATE gebruikers
                SET wachtwoord = ?,
                    moet_wachtwoord_wijzigen = 1
                WHERE idGebruikers = ?
                AND idBedrijven = ?
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception("Reset query kon niet worden voorbereid.");
            }

            $stmt->bind_param("sii", $hashedWachtwoord, $resetId, $idBedrijven);

            if (!$stmt->execute()) {
                throw new Exception("Wachtwoord kon niet worden gereset.");
            }

            header("Location: werknemers.php?reset=succes");
            exit;
        }
    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het resetten van het wachtwoord.";

        error_log("Wachtwoord resetten: " . $e->getMessage());
    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

// Nieuwe werknemer aanmaken
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["nieuwe_werknemer"])) {

    $werknemer_id = $_POST["werknemer_id"] ?? "";

    $gebruikersnaam = trim($_POST["gebruikersnaam"] ?? "");
    $wachtwoord = trim($_POST["wachtwoord"] ?? "");
    $rol = $_POST["rol"] ?? "werknemer";

    $maandag = isset($_POST["maandag"]) ? 1 : 0;
    $dinsdag = isset($_POST["dinsdag"]) ? 1 : 0;
    $woensdag = isset($_POST["woensdag"]) ? 1 : 0;
    $donderdag = isset($_POST["donderdag"]) ? 1 : 0;
    $vrijdag = isset($_POST["vrijdag"]) ? 1 : 0;
    $zaterdag = isset($_POST["zaterdag"]) ? 1 : 0;
    $zondag = isset($_POST["zondag"]) ? 1 : 0;

    $werktBar = isset($_POST["werkt_bar"]) ? 1 : 0;
    $werktKeuken = isset($_POST["werkt_keuken"]) ? 1 : 0;

    if ($werknemer_id === "") {

        //hashed wachtwoord en controleert of het wachtwoord voldoet aan de eisen
        if (strlen($wachtwoord) < 8 || !preg_match('/[A-Z]/', $wachtwoord) || !preg_match('/[a-z]/', $wachtwoord) || !preg_match('/[0-9]/', $wachtwoord) || !preg_match('/[^A-Za-z0-9]/', $wachtwoord)) {
            $melding = "Het wachtwoord moet minimaal 8 tekens bevatten met een hoofdletter, kleine letter, cijfer en speciaal teken.";
        } else {
            $hashedPassword = password_hash($wachtwoord, PASSWORD_DEFAULT);
        }

        // maakt de nieuwe werknemer aan
        $sql = "INSERT INTO gebruikers (
            idBedrijven, gebruikersnaam, wachtwoord, rol,
            beschikbaar_maandag, beschikbaar_dinsdag, beschikbaar_woensdag,
            beschikbaar_donderdag, beschikbaar_vrijdag, beschikbaar_zaterdag,
            beschikbaar_zondag, werkt_bar, werkt_keuken, moet_wachtwoord_wijzigen
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param(
            "isssiiiiiiiii",
            $idBedrijven,
            $gebruikersnaam,
            $hashedPassword,
            $rol,
            $maandag,
            $dinsdag,
            $woensdag,
            $donderdag,
            $vrijdag,
            $zaterdag,
            $zondag,
            $werktBar,
            $werktKeuken
        );
    } else {

        //wijzigt een bestaande werknemer
        $sql = "UPDATE gebruikers
                SET gebruikersnaam = ?,
                    rol = ?,
                    beschikbaar_maandag = ?,
                    beschikbaar_dinsdag = ?,
                    beschikbaar_woensdag = ?,
                    beschikbaar_donderdag = ?,
                    beschikbaar_vrijdag = ?,
                    beschikbaar_zaterdag = ?,
                    beschikbaar_zondag = ?,
                    werkt_bar = ?,
                    werkt_keuken = ?
                WHERE idGebruikers = ?
                AND idBedrijven = ?";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param(
            "ssiiiiiiiiiii",
            $gebruikersnaam,
            $rol,
            $maandag,
            $dinsdag,
            $woensdag,
            $donderdag,
            $vrijdag,
            $zaterdag,
            $zondag,
            $werktBar,
            $werktKeuken,
            $werknemer_id,
            $idBedrijven
        );
    }

    $stmt->execute();

    header("Location: werknemers.php");
    exit;
}

function dagenTekst(array $row): string
{
    $dagen = [];

    if (!empty($row["beschikbaar_maandag"])) {
        $dagen[] = "Ma";
    }
    if (!empty($row["beschikbaar_dinsdag"])) {
        $dagen[] = "Di";
    }
    if (!empty($row["beschikbaar_woensdag"])) {
        $dagen[] = "Wo";
    }
    if (!empty($row["beschikbaar_donderdag"])) {
        $dagen[] = "Do";
    }
    if (!empty($row["beschikbaar_vrijdag"])) {
        $dagen[] = "Vr";
    }
    if (!empty($row["beschikbaar_zaterdag"])) {
        $dagen[] = "Za";
    }
    if (!empty($row["beschikbaar_zondag"])) {
        $dagen[] = "Zo";
    }

    return !empty($dagen) ? implode(", ", $dagen) : "Nog geen dagen gekozen";
}

function werkplekTekst(array $row): string
{
    $bar = !empty($row["werkt_bar"]);
    $keuken = !empty($row["werkt_keuken"]);

    if ($bar && $keuken) {
        return "Bar & Keuken";
    }

    if ($bar) {
        return "Bar";
    }

    if ($keuken) {
        return "Keuken";
    }

    return "Nog niet ingesteld";
}

// alle bestaande werknemers ophalen
$sql = "SELECT g.*,
(
    SELECT COUNT(*)
    FROM shifts s
    WHERE s.idGebruikers = g.idGebruikers
    AND s.starttijd >= NOW()
) AS toekomstige_shifts
FROM gebruikers g
WHERE g.idBedrijven = ?
ORDER BY g.rol ASC, g.gebruikersnaam ASC";

$result = null;

try {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Werknemers query kon niet worden voorbereid.");
    }

    $stmt->bind_param("i", $idBedrijven);

    $stmt->execute();

    $result = $stmt->get_result();
} catch (Exception $e) {

    $melding = "Werknemers konden niet worden opgehaald.";

    error_log("Werknemers ophalen: " . $e->getMessage());
} finally {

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
    <title>Werknemers beheren</title>
    <link rel="stylesheet" href="../style.css">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="werknemers-container">
        <div class="werknemers-topbar">
            <h1>Werknemers beheren</h1>

            <button type="button" class="primary-button" onclick="openModal()">
                Nieuwe werknemer toevoegen
            </button>
        </div>

        <?php if ($melding !== ""): ?>
            <p class="melding"><?php echo htmlspecialchars($melding); ?></p>
        <?php endif; ?>

        <?php if (($_GET['reset'] ?? '') === 'succes'): ?>
            <p class="melding" style="color: green;">Wachtwoord is succesvol gereset. De werknemer wordt bij de volgende login gevraagd een nieuw wachtwoord te kiezen.</p>
        <?php endif; ?>

        <div class="werknemers-overzicht">
            <table class="werknemers-tabel">
                <thead>
                    <tr>
                        <th>Gebruikersnaam</th>
                        <th>Rol</th>
                        <th>Beschikbaar op</th>
                        <th>Werkt bij</th>
                        <th>Acties</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($werknemer = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($werknemer["gebruikersnaam"]); ?></td>

                            <td>
                                <?php echo htmlspecialchars($werknemer["rol"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(dagenTekst($werknemer)); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(werkplekTekst($werknemer)); ?>
                            </td>

                            <td>
                                <button
                                    type="button"
                                    class="primary-button"
                                    onclick="openBewerkModal(this)"
                                    data-shifts="<?php echo $werknemer['toekomstige_shifts']; ?>"

                                    data-id="<?php echo $werknemer['idGebruikers']; ?>"
                                    data-gebruikersnaam="<?php echo htmlspecialchars($werknemer['gebruikersnaam'], ENT_QUOTES); ?>"
                                    data-rol="<?php echo htmlspecialchars($werknemer['rol'], ENT_QUOTES); ?>"

                                    data-maandag="<?php echo $werknemer['beschikbaar_maandag']; ?>"
                                    data-dinsdag="<?php echo $werknemer['beschikbaar_dinsdag']; ?>"
                                    data-woensdag="<?php echo $werknemer['beschikbaar_woensdag']; ?>"
                                    data-donderdag="<?php echo $werknemer['beschikbaar_donderdag']; ?>"
                                    data-vrijdag="<?php echo $werknemer['beschikbaar_vrijdag']; ?>"
                                    data-zaterdag="<?php echo $werknemer['beschikbaar_zaterdag']; ?>"
                                    data-zondag="<?php echo $werknemer['beschikbaar_zondag']; ?>"
                                    data-werkt-bar="<?php echo (int)$werknemer['werkt_bar']; ?>"
                                    data-werkt-keuken="<?php echo (int)$werknemer['werkt_keuken']; ?>">
                                    Bewerken
                                </button>
                                <button
                                    type="button"
                                    class="secondary-button"
                                    onclick="openResetModal(<?php echo $werknemer['idGebruikers']; ?>, '<?php echo htmlspecialchars($werknemer['gebruikersnaam'], ENT_QUOTES); ?>')">
                                    Wachtwoord resetten
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>

    <div id="werknemerModal" class="modal">
        <div class="modal-content">
            <h3>Nieuwe werknemer toevoegen</h3>

            <form method="post" action="">
                <input type="hidden" name="nieuwe_werknemer" value="1">
                <input type="hidden" name="werknemer_id" id="werknemer_id">

                <label for="gebruikersnaam">Gebruikersnaam</label>
                <input type="text" name="gebruikersnaam" id="gebruikersnaam" required>

                <div id="wachtwoord-container">
                    <label for="wachtwoord">Wachtwoord</label>
                    <input type="password" name="wachtwoord" id="wachtwoord"
                        minlength="8"
                        pattern="^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z\d]).{8,}$"
                        title="Minimaal 8 tekens, 1 hoofdletter, 1 kleine letter, 1 cijfer en 1 speciaal teken."
                        required>
                </div>
                <small>
                    Minimaal 8 tekens, 1 hoofdletter,
                    1 kleine letter, 1 cijfer en 1 speciaal teken.
                </small>

                <label for="rol">Rol</label>
                <select name="rol" id="rol">
                    <option value="werknemer">Werknemer</option>
                    <option value="beheerder">Beheerder</option>
                </select>

                <label>Beschikbaar op:</label>
                <div class="checkbox-groep">
                    <label><input type="checkbox" name="maandag" id="maandag"> Maandag</label>
                    <label><input type="checkbox" name="dinsdag" id="dinsdag"> Dinsdag</label>
                    <label><input type="checkbox" name="woensdag" id="woensdag"> Woensdag</label>
                    <label><input type="checkbox" name="donderdag" id="donderdag"> Donderdag</label>
                    <label><input type="checkbox" name="vrijdag" id="vrijdag"> Vrijdag</label>
                    <label><input type="checkbox" name="zaterdag" id="zaterdag"> Zaterdag</label>
                    <label><input type="checkbox" name="zondag" id="zondag"> Zondag</label>
                </div>

                <label>Werkt bij:</label>
                <div class="checkbox-groep">
                    <label><input type="checkbox" name="werkt_bar" id="werkt_bar"> Bar</label>
                    <label><input type="checkbox" name="werkt_keuken" id="werkt_keuken"> Keuken</label>
                </div>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitModal()">
                        Annuleren
                    </button>

                    <button type="submit" class="primary-button">
                        Opslaan
                    </button>

                    <button type="button" id="deleteGebruikerButton" class="delete-button" onclick="openDeleteModal()" style="display:none;">
                        Verwijderen
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h3>Werknemer verwijderen</h3>

            <p id="shiftWaarschuwing"></p>

            <p>
                Weet je zeker dat je deze werknemer wilt verwijderen?
            </p>

            <form method="post">
                <input type="hidden" name="verwijder_werknemer" value="1">
                <input type="hidden" name="verwijder_id" id="verwijder_id">

                <div class="modal-actions">
                    <button
                        type="button"
                        class="secondary-button"
                        onclick="sluitDeleteModal()">
                        Annuleren
                    </button>

                    <button
                        type="submit"
                        class="delete-button">
                        Verwijderen
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="resetModal" class="modal">
        <div class="modal-content">
            <h3>Wachtwoord resetten</h3>

            <p>Nieuw wachtwoord instellen voor <strong id="resetWerknemerNaam"></strong>.</p>
            <p>De werknemer wordt bij de volgende login direct gevraagd dit wachtwoord te wijzigen.</p>

            <form method="post" action="">
                <input type="hidden" name="reset_wachtwoord" value="1">
                <input type="hidden" name="reset_id" id="reset_id">

                <label for="nieuw_wachtwoord">Nieuw wachtwoord</label>
                <input type="password" name="nieuw_wachtwoord" id="nieuw_wachtwoord"
                    minlength="8"
                    pattern="^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z\d]).{8,}$"
                    title="Minimaal 8 tekens, 1 hoofdletter, 1 kleine letter, 1 cijfer en 1 speciaal teken."
                    required>
                <small>
                    Minimaal 8 tekens, 1 hoofdletter,
                    1 kleine letter, 1 cijfer en 1 speciaal teken.
                </small>

                <div class="modal-actions">
                    <button type="button" class="secondary-button" onclick="sluitResetModal()">
                        Annuleren
                    </button>

                    <button type="submit" class="primary-button">
                        Wachtwoord resetten
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let aantalToekomstigeShifts = 0;

        function openModal() {

            // Leeg het formulier, zodat gegevens van een eerder bewerkte werknemer niet blijven staan
            document.querySelector("#werknemerModal form").reset();

            document.getElementById("werknemerModal").style.display = "block";

            document.getElementById("werknemer_id").value = "";

            document.getElementById("wachtwoord-container").style.display = "block";

            document.getElementById("wachtwoord").required = true;


        }

        function sluitModal() {
            document.getElementById("werknemerModal").style.display = "none";
        }

        window.onclick = function(event) {
            const modal = document.getElementById("werknemerModal");
            const deleteModal = document.getElementById("deleteModal");
            const resetModal = document.getElementById("resetModal");

            if (event.target === modal) {
                sluitModal();
            }
            if (event.target === deleteModal) {
                sluitDeleteModal();
            }
            if (event.target === resetModal) {
                sluitResetModal();
            }
        }

        function openBewerkModal(button) {

            document.getElementById("werknemerModal").style.display = "block";

            document.getElementById("werknemer_id").value =
                button.dataset.id;

            document.getElementById("gebruikersnaam").value =
                button.dataset.gebruikersnaam;

            document.getElementById("wachtwoord-container").style.display = "none";

            document.getElementById("wachtwoord").required = false;
            document.getElementById("wachtwoord").value = "";

            document.getElementById("rol").value =
                button.dataset.rol;

            document.getElementById("maandag").checked =
                button.dataset.maandag == "1";

            document.getElementById("dinsdag").checked =
                button.dataset.dinsdag == "1";

            document.getElementById("woensdag").checked =
                button.dataset.woensdag == "1";

            document.getElementById("donderdag").checked =
                button.dataset.donderdag == "1";

            document.getElementById("vrijdag").checked =
                button.dataset.vrijdag == "1";

            document.getElementById("zaterdag").checked =
                button.dataset.zaterdag == "1";

            document.getElementById("zondag").checked =
                button.dataset.zondag == "1";

            document.getElementById("werkt_bar").checked =
                button.dataset.werktBar == "1";

            document.getElementById("werkt_keuken").checked =
                button.dataset.werktKeuken == "1";

            document.getElementById("deleteGebruikerButton").style.display = "inline-block";

            aantalToekomstigeShifts =
                button.dataset.shifts;
        }

        function openDeleteModal() {

            document.getElementById("verwijder_id").value =
                document.getElementById("werknemer_id").value;

            const melding =
                document.getElementById("shiftWaarschuwing");

            if (aantalToekomstigeShifts > 0) {

                melding.innerHTML =
                    "⚠ Deze werknemer heeft nog <strong>" +
                    aantalToekomstigeShifts +
                    "</strong> toekomstige shift(s).<br><br>" +
                    "Deze shifts worden open gezet als je doorgaat.";

            } else {

                melding.innerHTML =
                    "Deze werknemer heeft geen toekomstige shifts.";
            }

            document.getElementById("deleteModal").style.display =
                "block";
        }

        function openResetModal(idGebruikers, gebruikersnaam) {
            document.getElementById("reset_id").value = idGebruikers;
            document.getElementById("resetWerknemerNaam").textContent = gebruikersnaam;
            document.getElementById("nieuw_wachtwoord").value = "";
            document.getElementById("resetModal").style.display = "block";
        }

        function sluitResetModal() {
            document.getElementById("resetModal").style.display = "none";
        }

        function sluitDeleteModal() {
            document.getElementById("deleteModal").style.display = "none";
        }
    </script>

</body>

</html>