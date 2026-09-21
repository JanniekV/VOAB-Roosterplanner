<?php

// Controleert of er een geldige remember-me cookie is en bouwt zo nodig de sessie op.
// Geeft true terug zodra er een actieve sessie is (of er al één was, of er net één is opgebouwd).
function onthoudMijValideren(mysqli $conn): bool
{
    if (isset($_SESSION["idGebruikers"])) {
        return true;
    }

    if (!isset($_COOKIE["remember_me"])) {
        return false;
    }

    $onderdelen = explode(":", $_COOKIE["remember_me"], 2);

    if (count($onderdelen) !== 2) {
        onthoudMijCookieVerwijderen();
        return false;
    }

    [$selector, $validator] = $onderdelen;

    try {
        $sql = "
            SELECT rt.idRememberTokens, rt.validator_hash,
                   g.idGebruikers, g.gebruikersnaam, g.rol, g.idBedrijven, g.moet_wachtwoord_wijzigen
            FROM remember_tokens rt
            INNER JOIN gebruikers g ON rt.idGebruikers = g.idGebruikers
            WHERE rt.selector = ?
            AND rt.verloopt_op >= NOW()
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("s", $selector);
        $stmt->execute();
        $result = $stmt->get_result();
        $rij = $result->fetch_assoc();
        $stmt->close();

        if (!$rij || !password_verify($validator, $rij["validator_hash"])) {
            onthoudMijCookieVerwijderen();
            return false;
        }

        // Geldig token: sessie opbouwen alsof de gebruiker zojuist is ingelogd
        $_SESSION["idGebruikers"] = $rij["idGebruikers"];
        $_SESSION["gebruikersnaam"] = $rij["gebruikersnaam"];
        $_SESSION["rol"] = $rij["rol"];
        $_SESSION["idBedrijven"] = $rij["idBedrijven"];
        $_SESSION["moet_wachtwoord_wijzigen"] = (bool)$rij["moet_wachtwoord_wijzigen"];

        // Token roteren: voorkomt hergebruik van dezelfde cookie-waarde
        onthoudMijAanmaken($conn, $rij["idGebruikers"], (int)$rij["idRememberTokens"]);

        return true;

    } catch (Exception $e) {
        error_log("Remember-me valideren fout: " . $e->getMessage());
        return false;
    }
}

// Maakt een nieuw token aan (bij inloggen), of vervangt een bestaand token (bij rotatie).
function onthoudMijAanmaken(mysqli $conn, int $idGebruikers, ?int $bestaandTokenId = null): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $validatorHash = password_hash($validator, PASSWORD_DEFAULT);
    $verlooptOp = date("Y-m-d H:i:s", strtotime("+30 days"));

    try {
        if ($bestaandTokenId !== null) {
            $sql = "
                UPDATE remember_tokens
                SET selector = ?, validator_hash = ?, verloopt_op = ?
                WHERE idRememberTokens = ?
            ";

            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $stmt->bind_param("sssi", $selector, $validatorHash, $verlooptOp, $bestaandTokenId);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $sql = "
                INSERT INTO remember_tokens (idGebruikers, selector, validator_hash, verloopt_op)
                VALUES (?, ?, ?, ?)
            ";

            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $stmt->bind_param("isss", $idGebruikers, $selector, $validatorHash, $verlooptOp);
                $stmt->execute();
                $stmt->close();
            }
        }

        setcookie("remember_me", $selector . ":" . $validator, [
            "expires" => time() + (30 * 24 * 60 * 60),
            "path" => "/",
            "httponly" => true,
            "samesite" => "Lax"
        ]);

    } catch (Exception $e) {
        error_log("Remember-me aanmaken fout: " . $e->getMessage());
    }
}

// Verwijdert de cookie bij de browser (laat eventuele databaserij ongemoeid,
// dat gebeurt expliciet bij uitloggen of hierboven bij een ongeldig token).
function onthoudMijCookieVerwijderen(): void
{
    setcookie("remember_me", "", [
        "expires" => time() - 3600,
        "path" => "/"
    ]);
}

// Ruimt verlopen tokens op. Draait niet bij elk verzoek (dat zou onnodige belasting
// geven), maar met een kleine kans, zodat de tabel toch regelmatig wordt opgeschoond.
function onthoudMijOpruimen(mysqli $conn): void
{
    if (random_int(1, 100) > 2) {
        return;
    }

    try {
        $conn->query("DELETE FROM remember_tokens WHERE verloopt_op < NOW()");
    } catch (Exception $e) {
        error_log("Remember-me opruimen fout: " . $e->getMessage());
    }
}
?>
