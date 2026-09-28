-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Gegenereerd op: 28 sep 2026 om 08:06
-- Serverversie: 5.7.24
-- PHP-versie: 8.2.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `rooster_maker`
--

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `bedrijven`
--

CREATE TABLE `bedrijven` (
  `idBedrijven` int(11) NOT NULL,
  `naam` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `bedrijven`
--

INSERT INTO `bedrijven` (`idBedrijven`, `naam`) VALUES
(1, 'VOAB');

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `gebruikers`
--

CREATE TABLE `gebruikers` (
  `idGebruikers` int(11) NOT NULL,
  `idBedrijven` int(11) DEFAULT NULL,
  `gebruikersnaam` varchar(50) NOT NULL,
  `wachtwoord` varchar(255) NOT NULL,
  `rol` varchar(20) NOT NULL DEFAULT 'gebruiker',
  `beschikbaar_maandag` tinyint(1) NOT NULL DEFAULT '0',
  `beschikbaar_dinsdag` tinyint(1) NOT NULL DEFAULT '0',
  `beschikbaar_woensdag` tinyint(1) NOT NULL DEFAULT '0',
  `beschikbaar_donderdag` tinyint(1) NOT NULL DEFAULT '0',
  `beschikbaar_vrijdag` tinyint(1) NOT NULL DEFAULT '0',
  `beschikbaar_zaterdag` tinyint(1) NOT NULL DEFAULT '0',
  `beschikbaar_zondag` tinyint(1) NOT NULL DEFAULT '0',
  `moet_wachtwoord_wijzigen` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `gebruikers`
--

INSERT INTO `gebruikers` (`idGebruikers`, `idBedrijven`, `gebruikersnaam`, `wachtwoord`, `rol`, `beschikbaar_maandag`, `beschikbaar_dinsdag`, `beschikbaar_woensdag`, `beschikbaar_donderdag`, `beschikbaar_vrijdag`, `beschikbaar_zaterdag`, `beschikbaar_zondag`, `moet_wachtwoord_wijzigen`) VALUES
(1, 1, 'Janniek', '123', 'werknemer', 0, 0, 0, 1, 0, 1, 1, 1),
(8, 1, 'JanniekV', '$2y$10$In0JX4l6X/6m8k54keg2VutG597aoiTTdQWFAXJCTjV4pou25kJDK', 'beheerder', 0, 0, 0, 0, 0, 0, 1, 0),
(9, 1, 'Tanja', '$2y$10$D/Uptf0Zi9K15GJCffqGW.r1M9WMpuQTSwwr6ajxEEXrJ0rf.nCXy', 'werknemer', 0, 0, 0, 0, 0, 1, 1, 0),
(10, 1, 'Jan', '$2y$10$.Dznh.xSpu9Q6.zM.CW9pOfBaDOATbd3HEkgT/j0lMHdFZojNesZC', 'beheerder', 0, 0, 0, 0, 0, 0, 1, 1);

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `mededelingen`
--

CREATE TABLE `mededelingen` (
  `idMededelingen` int(11) NOT NULL,
  `idBedrijven` int(11) NOT NULL,
  `tekst` text NOT NULL,
  `aangepast_op` datetime DEFAULT CURRENT_TIMESTAMP,
  `aangepast_door` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `mededelingen`
--

INSERT INTO `mededelingen` (`idMededelingen`, `idBedrijven`, `tekst`, `aangepast_op`, `aangepast_door`) VALUES
(1, 1, '', '2026-09-10 20:19:07', 8);

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `remember_tokens`
--

CREATE TABLE `remember_tokens` (
  `idRememberTokens` int(11) NOT NULL,
  `idGebruikers` int(11) NOT NULL,
  `selector` varchar(24) NOT NULL,
  `validator_hash` varchar(255) NOT NULL,
  `verloopt_op` datetime NOT NULL,
  `aangemaakt_op` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `richtlijnen`
--

CREATE TABLE `richtlijnen` (
  `idRichtlijnen` int(11) NOT NULL,
  `idBedrijven` int(11) NOT NULL,
  `titel` varchar(255) NOT NULL,
  `inhoud` text,
  `volgorde` int(11) NOT NULL DEFAULT '0',
  `aangemaakt_op` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `richtlijnen`
--

INSERT INTO `richtlijnen` (`idRichtlijnen`, `idBedrijven`, `titel`, `inhoud`, `volgorde`, `aangemaakt_op`) VALUES
(1, 1, 'checklist Bar', 'bla bla bla', 1, '2026-09-23 19:44:33'),
(2, 1, 'checklist keuken', 'test', 0, '2026-09-23 19:44:43');

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `shifts`
--

CREATE TABLE `shifts` (
  `idShifts` int(11) NOT NULL,
  `idBedrijven` int(11) NOT NULL,
  `idGebruikers` int(11) DEFAULT NULL,
  `locatie` varchar(100) NOT NULL,
  `starttijd` datetime NOT NULL,
  `eindtijd` datetime NOT NULL,
  `informatie` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `shifts`
--

INSERT INTO `shifts` (`idShifts`, `idBedrijven`, `idGebruikers`, `locatie`, `starttijd`, `eindtijd`, `informatie`) VALUES
(1, 1, NULL, 'Bar', '2026-05-21 13:30:00', '2026-05-21 20:00:00', ''),
(10, 1, NULL, 'keuken', '2026-05-03 10:00:00', '2026-05-03 18:00:00', 'BBQ'),
(12, 1, NULL, 'keuken', '2026-07-18 08:00:00', '2026-07-18 16:00:00', 'Avonddienst'),
(13, 1, NULL, 'magazijn', '2026-06-28 08:00:00', '2026-06-28 12:00:00', ''),
(14, 1, NULL, 'keuken', '2026-07-03 14:00:00', '2026-07-03 18:00:00', 'Avonddienst'),
(15, 1, 8, 'magazijn', '2026-06-27 09:00:00', '2026-06-27 15:00:00', 'Avonddienst'),
(16, 1, 1, 'Bar', '2026-07-19 09:00:00', '2026-07-19 17:00:00', 'Lunchdienst'),
(17, 1, 1, 'buitenbar', '2026-06-10 09:00:00', '2026-06-10 15:00:00', ''),
(18, 1, 8, 'terras', '2026-06-07 10:00:00', '2026-06-07 16:00:00', 'Avonddienst'),
(19, 1, 1, 'Bar', '2026-07-17 12:00:00', '2026-07-17 20:00:00', ''),
(20, 1, 1, 'Bar', '2026-07-06 10:00:00', '2026-07-06 18:00:00', 'Avonddienst'),
(21, 1, 1, 'magazijn', '2026-06-13 16:00:00', '2026-06-13 20:00:00', ''),
(22, 1, NULL, 'keuken', '2026-07-20 10:00:00', '2026-07-20 14:00:00', 'BBQ'),
(23, 1, 8, 'terras', '2026-06-18 12:00:00', '2026-06-18 20:00:00', 'Evenement'),
(24, 1, 8, 'buitenbar', '2026-06-23 09:00:00', '2026-06-23 17:00:00', 'Evenement'),
(25, 1, NULL, 'Bar', '2026-07-09 16:00:00', '2026-07-09 20:00:00', 'Avonddienst'),
(26, 1, NULL, 'keuken', '2026-06-11 12:00:00', '2026-06-11 18:00:00', 'Evenement'),
(27, 1, NULL, 'magazijn', '2026-06-15 16:00:00', '2026-06-15 22:00:00', ''),
(28, 1, NULL, 'Bar', '2026-07-22 10:00:00', '2026-07-22 16:00:00', 'Evenement'),
(29, 1, NULL, 'keuken', '2026-07-29 14:00:00', '2026-07-29 22:00:00', 'Evenement'),
(30, 1, NULL, 'terras', '2026-06-26 16:00:00', '2026-06-26 22:00:00', 'BBQ'),
(31, 1, 1, 'keuken', '2026-06-16 16:00:00', '2026-06-17 00:00:00', 'Avonddienst'),
(32, 1, 1, 'magazijn', '2026-06-28 14:00:00', '2026-06-28 20:00:00', 'Evenement'),
(33, 1, NULL, 'keuken', '2026-07-03 12:00:00', '2026-07-03 16:00:00', ''),
(34, 1, NULL, 'keuken', '2026-07-11 09:00:00', '2026-07-11 17:00:00', 'Lunchdienst'),
(35, 1, NULL, 'Bar', '2026-06-25 12:00:00', '2026-06-25 20:00:00', 'Lunchdienst'),
(36, 1, NULL, 'buitenbar', '2026-07-06 08:00:00', '2026-07-06 16:00:00', ''),
(37, 1, NULL, 'magazijn', '2026-07-19 10:00:00', '2026-07-19 18:00:00', 'Evenement'),
(38, 1, NULL, 'buitenbar', '2026-06-28 09:00:00', '2026-06-28 15:00:00', ''),
(39, 1, NULL, 'buitenbar', '2026-07-03 09:00:00', '2026-07-03 17:00:00', ''),
(40, 1, NULL, 'buitenbar', '2026-07-24 16:00:00', '2026-07-25 00:00:00', 'Avonddienst'),
(41, 1, 9, 'keuken', '2026-06-24 09:00:00', '2026-06-24 17:00:00', 'Avonddienst'),
(42, 1, NULL, 'magazijn', '2026-06-21 12:00:00', '2026-06-21 16:00:00', ''),
(43, 1, 1, 'buitenbar', '2026-06-16 08:00:00', '2026-06-16 12:00:00', 'Avonddienst'),
(44, 1, NULL, 'Bar', '2026-07-17 12:00:00', '2026-07-17 16:00:00', 'Avonddienst'),
(45, 1, NULL, 'keuken', '2026-07-13 12:00:00', '2026-07-13 20:00:00', 'BBQ'),
(46, 1, 1, 'magazijn', '2026-07-26 14:00:00', '2026-07-26 20:00:00', 'BBQ'),
(47, 1, NULL, 'keuken', '2026-07-16 10:00:00', '2026-07-16 16:00:00', 'Evenement'),
(48, 1, 1, 'magazijn', '2026-06-29 08:00:00', '2026-06-29 12:00:00', 'BBQ'),
(49, 1, 8, 'buitenbar', '2026-06-02 14:00:00', '2026-06-02 22:00:00', 'BBQ'),
(51, 1, NULL, 'Bar', '2026-07-28 08:00:00', '2026-07-28 14:00:00', ''),
(52, 1, 9, 'keuken', '2026-06-18 16:00:00', '2026-06-18 22:00:00', 'BBQ'),
(53, 1, NULL, 'keuken', '2026-07-17 14:00:00', '2026-07-17 22:00:00', 'Lunchdienst'),
(54, 1, NULL, 'terras', '2026-07-22 12:00:00', '2026-07-22 16:00:00', ''),
(55, 1, NULL, 'terras', '2026-06-23 12:00:00', '2026-06-23 18:00:00', 'Lunchdienst'),
(56, 1, NULL, 'Bar', '2026-07-14 16:00:00', '2026-07-15 00:00:00', ''),
(57, 1, NULL, 'terras', '2026-07-17 10:00:00', '2026-07-17 14:00:00', 'BBQ'),
(58, 1, NULL, 'keuken', '2026-07-05 12:00:00', '2026-07-05 16:00:00', 'Lunchdienst'),
(59, 1, NULL, 'buitenbar', '2026-06-30 09:00:00', '2026-06-30 13:00:00', 'Lunchdienst'),
(60, 1, NULL, 'Bar', '2026-06-04 16:00:00', '2026-06-05 00:00:00', ''),
(61, 1, 1, 'Bar', '2026-05-16 20:00:00', '2026-05-16 23:00:00', 'Evenement'),
(62, 1, NULL, 'Bar', '2026-06-10 11:00:00', '2026-06-10 15:00:00', ''),
(63, 1, 8, 'Bar', '2026-09-23 10:00:00', '2026-09-23 20:00:00', ''),
(64, 1, 9, 'Keuken', '2026-09-29 10:00:00', '2026-09-29 12:00:00', ''),
(65, 1, NULL, 'Bar', '2026-09-24 20:00:00', '2026-09-25 01:00:00', ''),
(66, 1, NULL, 'Keuken', '2026-09-26 21:02:00', '2026-09-26 22:02:00', ''),
(67, 1, NULL, 'Bar', '2026-09-27 21:11:00', '2026-09-27 22:11:00', '');

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `urenregistraties`
--

CREATE TABLE `urenregistraties` (
  `idUrenregistraties` int(11) NOT NULL,
  `idGebruikers` int(11) NOT NULL,
  `idBedrijven` int(11) NOT NULL,
  `datum` date NOT NULL,
  `starttijd` time NOT NULL,
  `eindtijd` time NOT NULL,
  `omschrijving` varchar(255) DEFAULT NULL,
  `gelockt` tinyint(1) NOT NULL DEFAULT '0',
  `aangemaakt_op` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `urenregistraties`
--

INSERT INTO `urenregistraties` (`idUrenregistraties`, `idGebruikers`, `idBedrijven`, `datum`, `starttijd`, `eindtijd`, `omschrijving`, `gelockt`, `aangemaakt_op`) VALUES
(1, 9, 1, '2026-09-22', '10:00:00', '15:00:00', '', 0, '2026-09-07 14:03:38'),
(2, 9, 1, '2026-09-27', '13:00:00', '23:30:00', '', 0, '2026-09-07 14:04:00'),
(3, 8, 1, '2026-09-09', '10:00:00', '15:00:00', '', 0, '2026-09-07 14:04:40'),
(4, 8, 1, '2026-09-22', '08:30:00', '16:00:00', '', 1, '2026-09-07 14:04:55'),
(5, 8, 1, '2026-10-20', '20:00:00', '23:00:00', '', 0, '2026-09-07 14:05:20'),
(6, 8, 1, '2026-12-16', '10:15:00', '12:00:00', '', 0, '2026-09-07 14:05:38'),
(7, 9, 1, '2026-09-17', '20:00:00', '01:00:00', '', 0, '2026-09-10 20:17:00');

-- --------------------------------------------------------

--
-- Tabelstructuur voor tabel `verlofaanvragen`
--

CREATE TABLE `verlofaanvragen` (
  `idVerlofAanvragen` int(11) NOT NULL,
  `idGebruikers` int(11) NOT NULL,
  `idBedrijven` int(11) NOT NULL,
  `datum` date NOT NULL,
  `toelichting` varchar(255) DEFAULT NULL,
  `status` enum('In behandeling','Goedgekeurd','Afgekeurd') NOT NULL DEFAULT 'In behandeling',
  `aangemaakt_op` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Gegevens worden geëxporteerd voor tabel `verlofaanvragen`
--

INSERT INTO `verlofaanvragen` (`idVerlofAanvragen`, `idGebruikers`, `idBedrijven`, `datum`, `toelichting`, `status`, `aangemaakt_op`) VALUES
(4, 1, 1, '2026-06-10', 'Doktersafspraak', 'Goedgekeurd', '2026-06-03 11:44:57'),
(8, 1, 1, '2026-06-22', 'Lang weekend', 'In behandeling', '2026-06-03 11:44:57'),
(12, 1, 1, '2026-07-03', 'Vakantie', 'Goedgekeurd', '2026-06-03 11:44:57'),
(16, 1, 1, '2026-07-14', 'Persoonlijke zaken', 'In behandeling', '2026-06-03 11:44:57'),
(20, 1, 1, '2026-07-27', 'Verjaardag', 'In behandeling', '2026-06-03 11:44:57'),
(21, 9, 1, '2026-09-21', '', 'Goedgekeurd', '2026-09-10 20:16:01'),
(22, 8, 1, '2026-09-24', '', 'Goedgekeurd', '2026-09-23 21:01:25'),
(24, 8, 1, '2026-09-27', '', 'Goedgekeurd', '2026-09-23 21:12:03');

--
-- Indexen voor geëxporteerde tabellen
--

--
-- Indexen voor tabel `bedrijven`
--
ALTER TABLE `bedrijven`
  ADD PRIMARY KEY (`idBedrijven`);

--
-- Indexen voor tabel `gebruikers`
--
ALTER TABLE `gebruikers`
  ADD PRIMARY KEY (`idGebruikers`),
  ADD UNIQUE KEY `gebruikersnaam` (`gebruikersnaam`),
  ADD KEY `bedrijfs_id` (`idBedrijven`);

--
-- Indexen voor tabel `mededelingen`
--
ALTER TABLE `mededelingen`
  ADD PRIMARY KEY (`idMededelingen`),
  ADD UNIQUE KEY `unique_bedrijf` (`idBedrijven`),
  ADD KEY `aangepast_door` (`aangepast_door`);

--
-- Indexen voor tabel `remember_tokens`
--
ALTER TABLE `remember_tokens`
  ADD PRIMARY KEY (`idRememberTokens`),
  ADD UNIQUE KEY `unique_selector` (`selector`),
  ADD KEY `idGebruikers` (`idGebruikers`);

--
-- Indexen voor tabel `richtlijnen`
--
ALTER TABLE `richtlijnen`
  ADD PRIMARY KEY (`idRichtlijnen`),
  ADD KEY `idBedrijven` (`idBedrijven`);

--
-- Indexen voor tabel `shifts`
--
ALTER TABLE `shifts`
  ADD PRIMARY KEY (`idShifts`),
  ADD KEY `idBedrijven` (`idBedrijven`),
  ADD KEY `idGebruikers` (`idGebruikers`);

--
-- Indexen voor tabel `urenregistraties`
--
ALTER TABLE `urenregistraties`
  ADD PRIMARY KEY (`idUrenregistraties`),
  ADD KEY `idGebruikers` (`idGebruikers`),
  ADD KEY `idBedrijven` (`idBedrijven`);

--
-- Indexen voor tabel `verlofaanvragen`
--
ALTER TABLE `verlofaanvragen`
  ADD PRIMARY KEY (`idVerlofAanvragen`),
  ADD KEY `idGebruikers` (`idGebruikers`),
  ADD KEY `idBedrijven` (`idBedrijven`);

--
-- AUTO_INCREMENT voor geëxporteerde tabellen
--

--
-- AUTO_INCREMENT voor een tabel `bedrijven`
--
ALTER TABLE `bedrijven`
  MODIFY `idBedrijven` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT voor een tabel `gebruikers`
--
ALTER TABLE `gebruikers`
  MODIFY `idGebruikers` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT voor een tabel `mededelingen`
--
ALTER TABLE `mededelingen`
  MODIFY `idMededelingen` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT voor een tabel `remember_tokens`
--
ALTER TABLE `remember_tokens`
  MODIFY `idRememberTokens` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT voor een tabel `richtlijnen`
--
ALTER TABLE `richtlijnen`
  MODIFY `idRichtlijnen` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT voor een tabel `shifts`
--
ALTER TABLE `shifts`
  MODIFY `idShifts` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=68;

--
-- AUTO_INCREMENT voor een tabel `urenregistraties`
--
ALTER TABLE `urenregistraties`
  MODIFY `idUrenregistraties` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT voor een tabel `verlofaanvragen`
--
ALTER TABLE `verlofaanvragen`
  MODIFY `idVerlofAanvragen` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- Beperkingen voor geëxporteerde tabellen
--

--
-- Beperkingen voor tabel `gebruikers`
--
ALTER TABLE `gebruikers`
  ADD CONSTRAINT `gebruikers_ibfk_1` FOREIGN KEY (`idBedrijven`) REFERENCES `bedrijven` (`idBedrijven`);

--
-- Beperkingen voor tabel `mededelingen`
--
ALTER TABLE `mededelingen`
  ADD CONSTRAINT `mededelingen_ibfk_1` FOREIGN KEY (`idBedrijven`) REFERENCES `bedrijven` (`idBedrijven`),
  ADD CONSTRAINT `mededelingen_ibfk_2` FOREIGN KEY (`aangepast_door`) REFERENCES `gebruikers` (`idGebruikers`);

--
-- Beperkingen voor tabel `remember_tokens`
--
ALTER TABLE `remember_tokens`
  ADD CONSTRAINT `remember_tokens_ibfk_1` FOREIGN KEY (`idGebruikers`) REFERENCES `gebruikers` (`idGebruikers`);

--
-- Beperkingen voor tabel `richtlijnen`
--
ALTER TABLE `richtlijnen`
  ADD CONSTRAINT `richtlijnen_ibfk_1` FOREIGN KEY (`idBedrijven`) REFERENCES `bedrijven` (`idBedrijven`);

--
-- Beperkingen voor tabel `shifts`
--
ALTER TABLE `shifts`
  ADD CONSTRAINT `shifts_ibfk_1` FOREIGN KEY (`idBedrijven`) REFERENCES `bedrijven` (`idBedrijven`),
  ADD CONSTRAINT `shifts_ibfk_2` FOREIGN KEY (`idGebruikers`) REFERENCES `gebruikers` (`idGebruikers`);

--
-- Beperkingen voor tabel `urenregistraties`
--
ALTER TABLE `urenregistraties`
  ADD CONSTRAINT `urenregistraties_ibfk_1` FOREIGN KEY (`idGebruikers`) REFERENCES `gebruikers` (`idGebruikers`),
  ADD CONSTRAINT `urenregistraties_ibfk_2` FOREIGN KEY (`idBedrijven`) REFERENCES `bedrijven` (`idBedrijven`);

--
-- Beperkingen voor tabel `verlofaanvragen`
--
ALTER TABLE `verlofaanvragen`
  ADD CONSTRAINT `verlofaanvragen_ibfk_1` FOREIGN KEY (`idGebruikers`) REFERENCES `gebruikers` (`idGebruikers`),
  ADD CONSTRAINT `verlofaanvragen_ibfk_2` FOREIGN KEY (`idBedrijven`) REFERENCES `bedrijven` (`idBedrijven`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
