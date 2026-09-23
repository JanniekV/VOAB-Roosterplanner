<header class="header">

    <div class="logo-section">
        <img src="../images/voabLogo.png" alt="Bedrijfslogo" class="logo">
    </div>

    <!-- Hamburgerknop, alleen zichtbaar op kleine schermen -->
    <button type="button" class="menu-toggle" onclick="toggleMobielMenu()" aria-label="Menu openen">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <nav class="navbar" id="navbar">
        <a href="dashboard.php">Dashboard</a>
        <a href="mijnShifts.php">Mijn shifts</a>
        <a href="rooster.php">Rooster</a>
        <a href="verlof.php">Verlof aanvragen</a>
        <a href="uren.php">Uren registreren</a>
        <a href="richtlijnen.php">Regels en richtlijnen</a>

        <!-- Zorgt ervoor dat deze alleen getoont worden als je als beheerder bent ingelogd -->
        <?php if ($_SESSION['rol'] === 'beheerder') : ?>
            <a href="roosterMaken.php">Rooster maken</a>
            <a href="werknemers.php">Werknemers beheren</a>
        <?php endif; ?>

        <a href="logout.php" class="uitlog-link">Uitloggen</a>
    </nav>

</header>

<script>
    function toggleMobielMenu() {
        document.getElementById("navbar").classList.toggle("navbar-open");
        document.querySelector(".menu-toggle").classList.toggle("actief");
    }
</script>