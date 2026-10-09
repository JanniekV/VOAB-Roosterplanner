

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

    <?php
        //$huidigeFile komt al uit includes/auth_check.php, hier alleen als terugval
        $huidigeFile = $huidigeFile ?? basename($_SERVER['PHP_SELF']);
        require_once __DIR__ . '/../includes/ruilen.php';
        $ruilTeller = telInkomendeRuilverzoeken($conn, (int)$_SESSION['idGebruikers'], (int)$_SESSION['idBedrijven']);
        $beheerPaginas = ['roosterMaken.php', 'werknemers.php'];
        $isBeheerPagina = in_array($huidigeFile, $beheerPaginas, true);

        if (!function_exists('navLinkClass')) {
            function navLinkClass($bestand, $huidigeFile) {
                return 'nav-link' . ($bestand === $huidigeFile ? ' actief' : '');
            }
        }
    ?>

    <nav class="navbar" id="navbar">
        <a href="dashboard.php" class="<?php echo navLinkClass('dashboard.php', $huidigeFile); ?>">Dashboard</a>
        <a href="mijnShifts.php" class="<?php echo navLinkClass('mijnShifts.php', $huidigeFile); ?>">Mijn shifts</a>
        <a href="rooster.php" class="<?php echo navLinkClass('rooster.php', $huidigeFile); ?>">Rooster</a>
        <a href="ruilen.php" class="<?php echo navLinkClass('ruilen.php', $huidigeFile); ?>">Ruilen<?php if ($ruilTeller > 0): ?> <span class="nav-badge"><?php echo $ruilTeller; ?></span><?php endif; ?></a>
        <a href="verlof.php" class="<?php echo navLinkClass('verlof.php', $huidigeFile); ?>">Verlof aanvragen</a>
        <a href="uren.php" class="<?php echo navLinkClass('uren.php', $huidigeFile); ?>">Uren registreren</a>
        <a href="richtlijnen.php" class="<?php echo navLinkClass('richtlijnen.php', $huidigeFile); ?>">Regels en richtlijnen</a>

        <!-- Zorgt ervoor dat deze alleen getoont worden als je als beheerder bent ingelogd -->
        <?php if ($_SESSION['rol'] === 'beheerder') : ?>
            <div class="nav-dropdown">
                <button
                    type="button"
                    class="nav-link nav-dropdown-toggle <?php echo $isBeheerPagina ? 'actief' : ''; ?>"
                    onclick="toggleBeheerMenu()">
                    Beheer <span class="nav-dropdown-pijl">&#9662;</span>
                </button>

                <div class="nav-dropdown-menu <?php echo $isBeheerPagina ? 'open' : ''; ?>" id="beheerMenu">
                    <a href="roosterMaken.php" class="<?php echo navLinkClass('roosterMaken.php', $huidigeFile); ?>">Rooster maken</a>
                    <a href="werknemers.php" class="<?php echo navLinkClass('werknemers.php', $huidigeFile); ?>">Werknemers beheren</a>
                </div>
            </div>
        <?php endif; ?>

        <a href="logout.php" class="uitlog-link">Uitloggen</a>
    </nav>

</header>

<script>
    function toggleMobielMenu() {
        document.getElementById("navbar").classList.toggle("navbar-open");
        document.querySelector(".menu-toggle").classList.toggle("actief");
    }

    function toggleBeheerMenu() {
        document.getElementById("beheerMenu").classList.toggle("open");
    }

    // Sluit het beheer-dropdownmenu als er ergens anders geklikt wordt
    document.addEventListener("click", function(event) {
        const dropdown = document.querySelector(".nav-dropdown");
        const menu = document.getElementById("beheerMenu");

        if (dropdown && menu && !dropdown.contains(event.target)) {
            menu.classList.remove("open");
        }
    });
</script>