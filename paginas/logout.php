<?php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/remember_me.php';

// Remember-me token uit de database verwijderen, zodat de cookie (mocht die ooit
// weer opduiken) niet meer bruikbaar is
if (isset($_COOKIE["remember_me"])) {
    $onderdelen = explode(":", $_COOKIE["remember_me"], 2);

    if (count($onderdelen) === 2) {
        $selector = $onderdelen[0];

        try {
            $sql = "DELETE FROM remember_tokens WHERE selector = ?";
            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $stmt->bind_param("s", $selector);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            error_log("Logout token verwijderen fout: " . $e->getMessage());
        }
    }

    onthoudMijCookieVerwijderen();
}

// Sessie volledig opruimen
$_SESSION = [];
session_destroy();

header("Location: ../login.php");
exit;
?>
