<?php
require_once __DIR__ . '/includes/beveiliging.php';
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VOAB Roosterplanner</title>
    <meta name="description" content="De VOAB Roosterplanner: het roosterprogramma voor medewerkers van VOAB.">
    <meta name="robots" content="noindex, nofollow">
    <link rel="stylesheet" href="style.css">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
</head>

<body>
    <div class="container">
        <img src="images/voabLogo.png" alt="VOAB logo" class="login-logo">
        <h1>VOAB Roosterplanner</h1>
        <p>Welkom bij de roosterapplicatie van VOAB. Hier bekijk je je shifts, vraag je verlof aan en registreer je je uren.</p>
        <a href="login.php" class="login-button">
            Login
        </a>
    </div>

    <footer class="login-voet">
        <p>VOAB Roosterplanner &middot; Alleen voor medewerkers van VOAB</p>
    </footer>
</body>

</html>