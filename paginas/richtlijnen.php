<?php
require_once __DIR__ . '/../includes/auth_check.php';

//Alle ingelogde gebruikers mogen deze pagina bekijken, ongeacht rol
$idBedrijven = (int)$_SESSION["idBedrijven"];
$rol = $_SESSION["rol"];
$melding = "";

//Nieuwe bladwijzer toevoegen (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["nieuwe_richtlijn"]) && $rol === "beheerder") {

    try {
        $titel = trim($_POST["titel"] ?? "");
        $inhoud = trim($_POST["inhoud"] ?? "");
        $volgorde = (int)($_POST["volgorde"] ?? 0);

        $sql = "
            INSERT INTO richtlijnen
            (
                idBedrijven,
                titel,
                inhoud,
                volgorde
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?
            )
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Insert query kon niet worden voorbereid.");
        }

        $stmt->bind_param("issi", $idBedrijven, $titel, $inhoud, $volgorde);

        if (!$stmt->execute()) {
            throw new Exception("Bladwijzer kon niet worden opgeslagen.");
        }

        $nieuweId = $stmt->insert_id;

        header("Location: richtlijnen.php?id=" . $nieuweId);
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het toevoegen van de bladwijzer.";

        error_log("Richtlijn toevoegen fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

//Bladwijzer bewerken (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["bewerk_richtlijn"]) && $rol === "beheerder") {

    try {
        $richtlijnId = (int)($_POST["richtlijn_id"] ?? 0);
        $titel = trim($_POST["titel"] ?? "");
        $inhoud = trim($_POST["inhoud"] ?? "");
        $volgorde = (int)($_POST["volgorde"] ?? 0);

        $sql = "
            UPDATE richtlijnen
            SET
                titel = ?,
                inhoud = ?,
                volgorde = ?
            WHERE idRichtlijnen = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Update query kon niet worden voorbereid.");
        }

        $stmt->bind_param("ssiii", $titel, $inhoud, $volgorde, $richtlijnId, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Bladwijzer kon niet worden bijgewerkt.");
        }

        header("Location: richtlijnen.php?id=" . $richtlijnId);
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het bewerken van de bladwijzer.";

        error_log("Richtlijn bewerken fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

//Bladwijzer verwijderen (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["verwijder_richtlijn"]) && $rol === "beheerder") {

    try {
        $richtlijnId = (int)($_POST["richtlijn_id"] ?? 0);

        $sql = "
            DELETE FROM richtlijnen
            WHERE idRichtlijnen = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Delete query kon niet worden voorbereid.");
        }

        $stmt->bind_param("ii", $richtlijnId, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Bladwijzer kon niet worden verwijderd.");
        }

        header("Location: richtlijnen.php");
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het verwijderen van de bladwijzer.";

        error_log("Richtlijn verwijderen fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

//Alle bladwijzers ophalen (voor de zijbalk)
$bladwijzers = [];

try {
    $sql = "
        SELECT
            idRichtlijnen,
            titel,
            volgorde
        FROM richtlijnen
        WHERE idBedrijven = ?
        ORDER BY
            volgorde ASC,
            titel ASC
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Select query kon niet worden voorbereid.");
    }

    $stmt->bind_param("i", $idBedrijven);

    if (!$stmt->execute()) {
        throw new Exception("Bladwijzers konden niet worden opgehaald.");
    }

    $resultBladwijzers = $stmt->get_result();

    while ($rij = $resultBladwijzers->fetch_assoc()) {
        $bladwijzers[] = $rij;
    }

} catch (Exception $e) {

    $melding = "Er is een fout opgetreden bij het ophalen van de bladwijzers.";

    error_log("Richtlijnen ophalen fout: " . $e->getMessage());

} finally {

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
}

//Geselecteerde bladwijzer bepalen (via ?id=, anders de eerste in de lijst)
$geselecteerdId = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($geselecteerdId === 0 && !empty($bladwijzers)) {
    $geselecteerdId = (int)$bladwijzers[0]["idRichtlijnen"];
}

$geselecteerdeRichtlijn = null;

if ($geselecteerdId > 0) {

    try {
        $sql = "
            SELECT
                idRichtlijnen,
                titel,
                inhoud,
                volgorde
            FROM richtlijnen
            WHERE idRichtlijnen = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Select query kon niet worden voorbereid.");
        }

        $stmt->bind_param("ii", $geselecteerdId, $idBedrijven);

        if (!$stmt->execute()) {
            throw new Exception("Bladwijzer kon niet worden opgehaald.");
        }

        $geselecteerdeRichtlijn = $stmt->get_result()->fetch_assoc();

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het ophalen van de bladwijzer.";

        error_log("Richtlijn ophalen fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Regels en richtlijnen</title>
    <link rel="stylesheet" href="../style.css">
</head>

<body>

    <?php include 'header.php'; ?>

    <main class="richtlijnen-container">
        <div class="richtlijnen-topbar">
            <h1>Regels en richtlijnen</h1>

            <?php if ($rol === "beheerder"): ?>
                <button type="button" class="primary-button" onclick="openNieuweModal()">
                    Nieuwe bladwijzer toevoegen
                </button>
            <?php endif; ?>
        </div>

        <?php if ($melding !== ""): ?>
            <p class="melding"><?php echo htmlspecialchars($melding); ?></p>
        <?php endif; ?>

        <div class="richtlijnen-layout">
            <nav class="richtlijnen-sidebar">
                <?php if (empty($bladwijzers)): ?>
                    <p>Er zijn nog geen bladwijzers.</p>
                <?php else: ?>
                    <ul class="bladwijzer-lijst">
                        <?php foreach ($bladwijzers as $bladwijzer): ?>
                            <li>
                                <a
                                    href="?id=<?php echo $bladwijzer['idRichtlijnen']; ?>"
                                    class="bladwijzer-item <?php echo ((int)$bladwijzer['idRichtlijnen'] === $geselecteerdId) ? 'actief' : ''; ?>">
                                    <?php echo htmlspecialchars($bladwijzer['titel']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </nav>

            <section class="richtlijnen-inhoud">
                <?php if ($geselecteerdeRichtlijn): ?>
                    <div class="richtlijnen-inhoud-header">
                        <h2><?php echo htmlspecialchars($geselecteerdeRichtlijn['titel']); ?></h2>

                        <?php if ($rol === "beheerder"): ?>
                            <div class="richtlijnen-acties">
                                <button
                                    type="button"
                                    class="secondary-button"
                                    data-id="<?php echo $geselecteerdeRichtlijn['idRichtlijnen']; ?>"
                                    data-titel="<?php echo htmlspecialchars($geselecteerdeRichtlijn['titel'], ENT_QUOTES); ?>"
                                    data-inhoud="<?php echo htmlspecialchars($geselecteerdeRichtlijn['inhoud'] ?? '', ENT_QUOTES); ?>"
                                    data-volgorde="<?php echo (int)$geselecteerdeRichtlijn['volgorde']; ?>"
                                    onclick="openBewerkModal(this)">
                                    Bewerken
                                </button>

                                <button
                                    type="button"
                                    class="delete-button"
                                    onclick="openVerwijderModal(<?php echo $geselecteerdeRichtlijn['idRichtlijnen']; ?>)">
                                    Verwijderen
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <p class="richtlijnen-tekst"><?php echo nl2br(htmlspecialchars($geselecteerdeRichtlijn['inhoud'] ?? '')); ?></p>
                <?php else: ?>
                    <p>
                        <?php echo $rol === "beheerder"
                            ? "Er zijn nog geen bladwijzers. Voeg de eerste toe via de knop hierboven."
                            : "Er zijn nog geen regels en richtlijnen toegevoegd."; ?>
                    </p>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <?php if ($rol === "beheerder"): ?>

        <div id="nieuweRichtlijnModal" class="modal">
            <div class="modal-content">
                <h3>Nieuwe bladwijzer toevoegen</h3>

                <form method="post">
                    <input type="hidden" name="nieuwe_richtlijn" value="1">

                    <label for="nieuwe_titel">Titel</label>
                    <input type="text" name="titel" id="nieuwe_titel" required>

                    <label for="nieuwe_volgorde">Volgorde</label>
                    <input type="number" name="volgorde" id="nieuwe_volgorde" value="0">

                    <label for="nieuwe_inhoud">Inhoud</label>
                    <textarea name="inhoud" id="nieuwe_inhoud" rows="10"></textarea>

                    <div class="modal-actions">
                        <button type="button" class="secondary-button" onclick="sluitNieuweModal()">Annuleren</button>
                        <button type="submit" class="primary-button">Opslaan</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="bewerkRichtlijnModal" class="modal">
            <div class="modal-content">
                <h3>Bladwijzer bewerken</h3>

                <form method="post">
                    <input type="hidden" name="bewerk_richtlijn" value="1">
                    <input type="hidden" name="richtlijn_id" id="bewerk_richtlijn_id">

                    <label for="bewerk_titel">Titel</label>
                    <input type="text" name="titel" id="bewerk_titel" required>

                    <label for="bewerk_volgorde">Volgorde</label>
                    <input type="number" name="volgorde" id="bewerk_volgorde">

                    <label for="bewerk_inhoud">Inhoud</label>
                    <textarea name="inhoud" id="bewerk_inhoud" rows="10"></textarea>

                    <div class="modal-actions">
                        <button type="button" class="secondary-button" onclick="sluitBewerkModal()">Annuleren</button>
                        <button type="submit" class="primary-button">Opslaan</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="verwijderRichtlijnModal" class="modal">
            <div class="modal-content delete-modal-content">
                <h3>Bladwijzer verwijderen</h3>

                <p>Weet je zeker dat je deze bladwijzer wilt verwijderen?</p>

                <form method="post">
                    <input type="hidden" name="verwijder_richtlijn" value="1">
                    <input type="hidden" name="richtlijn_id" id="verwijder_richtlijn_id">

                    <div class="modal-actions">
                        <button type="button" class="secondary-button" onclick="sluitVerwijderModal()">Annuleren</button>
                        <button type="submit" class="delete-button">Verwijderen</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openNieuweModal() {
                document.getElementById("nieuweRichtlijnModal").style.display = "block";
            }

            function sluitNieuweModal() {
                document.getElementById("nieuweRichtlijnModal").style.display = "none";
            }

            function openBewerkModal(button) {
                document.getElementById("bewerk_richtlijn_id").value = button.dataset.id;
                document.getElementById("bewerk_titel").value = button.dataset.titel || "";
                document.getElementById("bewerk_volgorde").value = button.dataset.volgorde || 0;
                document.getElementById("bewerk_inhoud").value = button.dataset.inhoud || "";
                document.getElementById("bewerkRichtlijnModal").style.display = "block";
            }

            function sluitBewerkModal() {
                document.getElementById("bewerkRichtlijnModal").style.display = "none";
            }

            function openVerwijderModal(id) {
                document.getElementById("verwijder_richtlijn_id").value = id;
                document.getElementById("verwijderRichtlijnModal").style.display = "block";
            }

            function sluitVerwijderModal() {
                document.getElementById("verwijderRichtlijnModal").style.display = "none";
            }

            window.onclick = function(event) {
                const nieuweModal = document.getElementById("nieuweRichtlijnModal");
                const bewerkModal = document.getElementById("bewerkRichtlijnModal");
                const verwijderModal = document.getElementById("verwijderRichtlijnModal");

                if (event.target === nieuweModal) {
                    sluitNieuweModal();
                }

                if (event.target === bewerkModal) {
                    sluitBewerkModal();
                }

                if (event.target === verwijderModal) {
                    sluitVerwijderModal();
                }
            }
        </script>

    <?php endif; ?>

</body>

</html>
