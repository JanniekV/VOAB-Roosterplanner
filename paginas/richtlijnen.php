<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/opmaak.php';

//Alle ingelogde gebruikers mogen deze pagina bekijken, ongeacht rol
$idBedrijven = (int)$_SESSION["idBedrijven"];
$rol = $_SESSION["rol"];
$melding = "";

//Volgorde van de bladwijzers opslaan na slepen (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["herorden_richtlijnen"]) && $rol === "beheerder") {

    header("Content-Type: application/json");

    try {
        //Komt binnen als "5,2,9": de id's in de nieuwe volgorde
        $ids = array_values(array_filter(array_map("intval", explode(",", $_POST["volgorde"] ?? ""))));

        $sql = "
            UPDATE richtlijnen
            SET volgorde = ?
            WHERE idRichtlijnen = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Herorden query kon niet worden voorbereid.");
        }

        $conn->begin_transaction();

        foreach ($ids as $positie => $richtlijnId) {
            $nummer = $positie + 1;
            $stmt->bind_param("iii", $nummer, $richtlijnId, $idBedrijven);

            if (!$stmt->execute()) {
                throw new Exception("Volgorde kon niet worden opgeslagen.");
            }
        }

        $conn->commit();

        echo json_encode(["ok" => true]);

    } catch (Exception $e) {

        $conn->rollback();

        http_response_code(500);
        echo json_encode(["ok" => false]);

        error_log("Richtlijnen herordenen fout: " . $e->getMessage());

    } finally {

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }

    exit;
}

//Nieuwe bladwijzer toevoegen (alleen beheerder)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["nieuwe_richtlijn"]) && $rol === "beheerder") {

    try {
        $titel = trim($_POST["titel"] ?? "");
        $inhoud = schoonOpmaak($_POST["inhoud"] ?? "");
        $kanBewerken = isset($_POST["bewerkbaar_door_gebruikers"]) ? 1 : 0;

        //Een nieuwe bladwijzer komt automatisch onderaan; daarna kan de beheerder hem slepen
        $sql = "
            INSERT INTO richtlijnen
            (
                idBedrijven,
                titel,
                inhoud,
                bewerkbaar_door_gebruikers,
                volgorde
            )
            SELECT
                ?,
                ?,
                ?,
                ?,
                COALESCE(MAX(volgorde), 0) + 1
            FROM richtlijnen
            WHERE idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Insert query kon niet worden voorbereid.");
        }

        $stmt->bind_param("issii", $idBedrijven, $titel, $inhoud, $kanBewerken, $idBedrijven);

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
        $inhoud = schoonOpmaak($_POST["inhoud"] ?? "");
        $kanBewerken = isset($_POST["bewerkbaar_door_gebruikers"]) ? 1 : 0;

        $sql = "
            UPDATE richtlijnen
            SET
                titel = ?,
                inhoud = ?,
                bewerkbaar_door_gebruikers = ?
            WHERE idRichtlijnen = ?
            AND idBedrijven = ?
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Update query kon niet worden voorbereid.");
        }

        $stmt->bind_param("ssiii", $titel, $inhoud, $kanBewerken, $richtlijnId, $idBedrijven);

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

//Alleen de tekst van een bladwijzer bewerken (door gebruikers, mits de beheerder dat heeft toegestaan)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["bewerk_richtlijn_inhoud"])) {

    $richtlijnId = (int)($_POST["richtlijn_id"] ?? 0);
    $terugParameters = "?id=" . $richtlijnId;

    try {
        $inhoud = schoonOpmaak($_POST["inhoud"] ?? "");

        //De server controleert zelf of dit mag; de knop in de pagina is alleen voor het gemak
        $sqlCheck = "
            SELECT bewerkbaar_door_gebruikers
            FROM richtlijnen
            WHERE idRichtlijnen = ?
            AND idBedrijven = ?
        ";

        $stmtCheck = $conn->prepare($sqlCheck);

        if (!$stmtCheck) {
            throw new Exception("Controle query kon niet worden voorbereid.");
        }

        $stmtCheck->bind_param("ii", $richtlijnId, $idBedrijven);

        if (!$stmtCheck->execute()) {
            throw new Exception("Controle kon niet worden uitgevoerd.");
        }

        $richtlijnRij = $stmtCheck->get_result()->fetch_assoc();

        $magBewerken = $richtlijnRij && ($rol === "beheerder" || (int)$richtlijnRij["bewerkbaar_door_gebruikers"] === 1);

        if (!$magBewerken) {
            $terugParameters .= "&fout=niet_bewerkbaar";
        } else {
            $sql = "
                UPDATE richtlijnen
                SET inhoud = ?
                WHERE idRichtlijnen = ?
                AND idBedrijven = ?
            ";

            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception("Update query kon niet worden voorbereid.");
            }

            $stmt->bind_param("sii", $inhoud, $richtlijnId, $idBedrijven);

            if (!$stmt->execute()) {
                throw new Exception("Bladwijzer kon niet worden bijgewerkt.");
            }
        }

        header("Location: richtlijnen.php" . $terugParameters);
        exit;

    } catch (Exception $e) {

        $melding = "Er is een fout opgetreden bij het opslaan van de bladwijzer.";

        error_log("Richtlijn inhoud bewerken fout: " . $e->getMessage());

    } finally {

        if (isset($stmtCheck) && $stmtCheck instanceof mysqli_stmt) {
            $stmtCheck->close();
        }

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
                volgorde,
                bewerkbaar_door_gebruikers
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

//Melding als de beheerder het bewerken inmiddels heeft uitgezet
if ($melding === "" && ($_GET["fout"] ?? "") === "niet_bewerkbaar") {
    $melding = "Deze bladwijzer kan niet (meer) worden bewerkt.";
}
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Regels en richtlijnen</title>
    <link rel="stylesheet" href="../style.css">
    <script src="../js/opmaak-editor.js" defer></script>
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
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
                    <ul class="bladwijzer-lijst <?php echo $rol === "beheerder" ? "sorteerbaar" : ""; ?>" id="bladwijzerLijst">
                        <?php foreach ($bladwijzers as $bladwijzer): ?>
                            <li data-id="<?php echo $bladwijzer['idRichtlijnen']; ?>">
                                <?php if ($rol === "beheerder"): ?>
                                    <button type="button" class="sleep-handvat" aria-label="Verplaats bladwijzer" title="Sleep om te verplaatsen">&#9776;</button>
                                <?php endif; ?>
                                <a
                                    href="?id=<?php echo $bladwijzer['idRichtlijnen']; ?>"
                                    class="bladwijzer-item <?php echo ((int)$bladwijzer['idRichtlijnen'] === $geselecteerdId) ? 'actief' : ''; ?>">
                                    <?php echo htmlspecialchars($bladwijzer['titel']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if ($rol === "beheerder" && count($bladwijzers) > 1): ?>
                        <p class="sleep-hint">Sleep het &#9776;-icoon om de volgorde te wijzigen.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>

            <section class="richtlijnen-inhoud">
                <?php if ($geselecteerdeRichtlijn): ?>
                    <div class="richtlijnen-inhoud-header">
                        <h2>
                            <?php echo htmlspecialchars($geselecteerdeRichtlijn['titel']); ?>
                            <?php if ($rol === "beheerder" && !empty($geselecteerdeRichtlijn['bewerkbaar_door_gebruikers'])): ?>
                                <span class="bewerkbaar-badge">Bewerkbaar door gebruikers</span>
                            <?php endif; ?>
                        </h2>

                        <?php if ($rol === "beheerder"): ?>
                            <div class="richtlijnen-acties">
                                <button
                                    type="button"
                                    class="secondary-button"
                                    data-id="<?php echo $geselecteerdeRichtlijn['idRichtlijnen']; ?>"
                                    data-titel="<?php echo htmlspecialchars($geselecteerdeRichtlijn['titel'], ENT_QUOTES); ?>"
                                    data-inhoud="<?php echo htmlspecialchars($geselecteerdeRichtlijn['inhoud'] ?? '', ENT_QUOTES); ?>"
                                    data-bewerkbaar="<?php echo !empty($geselecteerdeRichtlijn['bewerkbaar_door_gebruikers']) ? '1' : '0'; ?>"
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
                        <?php elseif (!empty($geselecteerdeRichtlijn['bewerkbaar_door_gebruikers'])): ?>
                            <div class="richtlijnen-acties">
                                <button type="button" class="secondary-button" onclick="openGebruikerBewerkModal()">
                                    Bewerken
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="richtlijnen-tekst"><?php echo toonOpmaak($geselecteerdeRichtlijn['inhoud'] ?? ''); ?></div>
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

                    <label for="nieuwe_inhoud">Inhoud</label>
                    <textarea name="inhoud" id="nieuwe_inhoud" class="opmaak-veld" rows="10"></textarea>

                    <div class="checkbox-groep checkbox-groep-een">
                        <label><input type="checkbox" name="bewerkbaar_door_gebruikers" id="nieuwe_bewerkbaar"> Gebruikers mogen deze bladwijzer bewerken</label>
                    </div>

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

                    <label for="bewerk_inhoud">Inhoud</label>
                    <textarea name="inhoud" id="bewerk_inhoud" class="opmaak-veld" rows="10"></textarea>

                    <div class="checkbox-groep checkbox-groep-een">
                        <label><input type="checkbox" name="bewerkbaar_door_gebruikers" id="bewerk_bewerkbaar"> Gebruikers mogen deze bladwijzer bewerken</label>
                    </div>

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
                document.querySelector("#nieuweRichtlijnModal form").reset();
                document.getElementById("nieuweRichtlijnModal").style.display = "block";
            }

            function sluitNieuweModal() {
                document.getElementById("nieuweRichtlijnModal").style.display = "none";
            }

            function openBewerkModal(button) {
                document.getElementById("bewerk_richtlijn_id").value = button.dataset.id;
                document.getElementById("bewerk_titel").value = button.dataset.titel || "";
                opmaakZetWaarde(document.getElementById("bewerk_inhoud"), button.dataset.inhoud || "");
                document.getElementById("bewerk_bewerkbaar").checked = button.dataset.bewerkbaar === "1";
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

        <script>
            // Bladwijzers slepen om de volgorde te wijzigen (werkt met muis en met touch)
            (function () {
                const lijst = document.getElementById("bladwijzerLijst");

                if (!lijst) {
                    return;
                }

                let sleep = null;

                lijst.querySelectorAll(".sleep-handvat").forEach(function (handvat) {
                    handvat.addEventListener("pointerdown", function (e) {
                        if (e.pointerType === "mouse" && e.button !== 0) {
                            return;
                        }

                        e.preventDefault();

                        const item = handvat.closest("li");
                        const items = Array.from(lijst.children);
                        const rects = items.map(function (li) { return li.getBoundingClientRect(); });
                        const van = items.indexOf(item);
                        const tussenruimte = parseFloat(getComputedStyle(lijst).rowGap) || 0;

                        sleep = {
                            item: item,
                            items: items,
                            rects: rects,
                            van: van,
                            naar: van,
                            startY: e.clientY,
                            stap: rects[van].height + tussenruimte,
                            pointerId: e.pointerId
                        };

                        item.classList.add("wordt-gesleept");
                        lijst.classList.add("is-slepend");
                        handvat.setPointerCapture(e.pointerId);
                    });
                });

                document.addEventListener("pointermove", function (e) {
                    if (!sleep || e.pointerId !== sleep.pointerId) {
                        return;
                    }

                    const dy = e.clientY - sleep.startY;
                    sleep.item.style.transform = "translateY(" + dy + "px)";

                    const midden = sleep.rects[sleep.van].top + sleep.rects[sleep.van].height / 2 + dy;
                    let naar = 0;

                    sleep.items.forEach(function (li, i) {
                        if (i !== sleep.van && sleep.rects[i].top + sleep.rects[i].height / 2 < midden) {
                            naar++;
                        }
                    });

                    sleep.naar = naar;

                    //De andere bladwijzers schuiven op om ruimte te maken
                    sleep.items.forEach(function (li, i) {
                        if (i === sleep.van) {
                            return;
                        }

                        let verschuiving = 0;

                        if (sleep.van < sleep.naar && i > sleep.van && i <= sleep.naar) {
                            verschuiving = -sleep.stap;
                        } else if (sleep.van > sleep.naar && i >= sleep.naar && i < sleep.van) {
                            verschuiving = sleep.stap;
                        }

                        li.style.transform = verschuiving ? "translateY(" + verschuiving + "px)" : "";
                    });
                });

                function stopSleep(e, geannuleerd) {
                    if (!sleep || e.pointerId !== sleep.pointerId) {
                        return;
                    }

                    const s = sleep;
                    sleep = null;

                    //Eerst de animatie uit, dan terugzetten, zodat er niets "terugspringt"
                    lijst.classList.remove("is-slepend");
                    s.item.classList.remove("wordt-gesleept");
                    s.items.forEach(function (li) { li.style.transform = ""; });

                    if (geannuleerd || s.naar === s.van) {
                        return;
                    }

                    const nieuweVolgorde = s.items.slice();
                    nieuweVolgorde.splice(s.van, 1);
                    nieuweVolgorde.splice(s.naar, 0, s.item);
                    nieuweVolgorde.forEach(function (li) { lijst.appendChild(li); });

                    const data = new FormData();
                    data.append("herorden_richtlijnen", "1");
                    data.append("volgorde", nieuweVolgorde.map(function (li) { return li.dataset.id; }).join(","));

                    fetch("richtlijnen.php", { method: "POST", body: data, credentials: "same-origin" })
                        .then(function (antwoord) { return antwoord.json(); })
                        .then(function (resultaat) {
                            if (!resultaat.ok) {
                                throw new Error("Opslaan mislukt");
                            }
                        })
                        .catch(function () {
                            alert("De volgorde kon niet worden opgeslagen. De pagina wordt opnieuw geladen.");
                            location.reload();
                        });
                }

                document.addEventListener("pointerup", function (e) { stopSleep(e, false); });
                document.addEventListener("pointercancel", function (e) { stopSleep(e, true); });
            })();
        </script>

    <?php endif; ?>

    <?php if ($rol !== "beheerder" && $geselecteerdeRichtlijn && !empty($geselecteerdeRichtlijn['bewerkbaar_door_gebruikers'])): ?>

        <div id="gebruikerBewerkModal" class="modal">
            <div class="modal-content">
                <h3>Bladwijzer bewerken</h3>
                <p><strong><?php echo htmlspecialchars($geselecteerdeRichtlijn['titel']); ?></strong></p>

                <form method="post">
                    <input type="hidden" name="bewerk_richtlijn_inhoud" value="1">
                    <input type="hidden" name="richtlijn_id" value="<?php echo (int)$geselecteerdeRichtlijn['idRichtlijnen']; ?>">

                    <label for="gebruiker_inhoud">Inhoud</label>
                    <textarea name="inhoud" id="gebruiker_inhoud" class="opmaak-veld" rows="10"><?php echo htmlspecialchars($geselecteerdeRichtlijn['inhoud'] ?? ''); ?></textarea>

                    <div class="modal-actions">
                        <button type="button" class="secondary-button" onclick="sluitGebruikerBewerkModal()">Annuleren</button>
                        <button type="submit" class="primary-button">Opslaan</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openGebruikerBewerkModal() {
                document.getElementById("gebruikerBewerkModal").style.display = "block";
            }

            function sluitGebruikerBewerkModal() {
                document.getElementById("gebruikerBewerkModal").style.display = "none";
            }

            window.onclick = function(event) {
                if (event.target === document.getElementById("gebruikerBewerkModal")) {
                    sluitGebruikerBewerkModal();
                }
            }
        </script>

    <?php endif; ?>

</body>

</html>
