-- ============================================================
--  VoabRoosterplanner - database.sql
--  Volledig script om een nieuwe, lege database aan te maken
--  (op één beheerder-account na)
-- ============================================================
--
--  LET OP - hoe dit bestand tot stand is gekomen:
--  Ik heb geen toegang tot de live database (geen netwerkverbinding
--  vanuit deze omgeving), dus dit schema is opgebouwd door alle
--  PHP-bestanden in het project na te lopen op iedere SELECT/
--  INSERT/UPDATE-query en daar de kolommen, types en waarden uit
--  af te leiden. Dat zou een exacte match moeten zijn voor kolom-
--  namen en gebruikte waarden, maar twee dingen kon ik niet
--  controleren:
--    1) exacte kolomlengtes/charsets (hier gangbare, veilige
--       standaarden voor gebruikt);
--    2) of er database-niveau foreign keys bestaan. In
--       werknemers.php wordt het verwijderen van een werknemer
--       handmatig in code afgehandeld (shifts loskoppelen,
--       verlofaanvragen verwijderen) - dat wijst erop dat er in de
--       praktijk GEEN foreign keys op de database staan. Dit
--       script legt daarom ook geen foreign keys aan; zie de
--       toelichting onderaan als je dat alsnog wilt toevoegen.
--
--  Wil je 100% zekerheid? Vergelijk dit met een structuur-only
--  export van je huidige database (phpMyAdmin: Exporteren > alleen
--  "Structuur", of: mysqldump --no-data rooster_maker).
-- ============================================================


CREATE DATABASE IF NOT EXISTS rooster_maker
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE rooster_maker;


-- ------------------------------------------------------------
-- Gebruikers (werknemers + beheerders)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS gebruikers (
    idGebruikers INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    gebruikersnaam VARCHAR(100) NOT NULL,
    wachtwoord VARCHAR(255) NOT NULL,
    rol ENUM('beheerder', 'werknemer') NOT NULL DEFAULT 'werknemer',
    beschikbaar_maandag TINYINT(1) NOT NULL DEFAULT 0,
    beschikbaar_dinsdag TINYINT(1) NOT NULL DEFAULT 0,
    beschikbaar_woensdag TINYINT(1) NOT NULL DEFAULT 0,
    beschikbaar_donderdag TINYINT(1) NOT NULL DEFAULT 0,
    beschikbaar_vrijdag TINYINT(1) NOT NULL DEFAULT 0,
    beschikbaar_zaterdag TINYINT(1) NOT NULL DEFAULT 0,
    beschikbaar_zondag TINYINT(1) NOT NULL DEFAULT 0,
    werkt_bar TINYINT(1) NOT NULL DEFAULT 0,
    werkt_keuken TINYINT(1) NOT NULL DEFAULT 0,
    moet_wachtwoord_wijzigen TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_gebruikersnaam (gebruikersnaam),
    INDEX idx_gebruikers_bedrijf (idBedrijven)
);


-- ------------------------------------------------------------
-- Shifts (het rooster)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS shifts (
    idShifts INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    idGebruikers INT NULL,
    starttijd DATETIME NOT NULL,
    eindtijd DATETIME NOT NULL,
    informatie TEXT NULL,
    locatie VARCHAR(255) NULL,
    INDEX idx_shifts_bedrijf (idBedrijven),
    INDEX idx_shifts_gebruiker (idGebruikers),
    INDEX idx_shifts_starttijd (starttijd)
);


-- ------------------------------------------------------------
-- Verlofaanvragen
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS verlofaanvragen (
    idVerlofAanvragen INT AUTO_INCREMENT PRIMARY KEY,
    idGebruikers INT NOT NULL,
    idBedrijven INT NOT NULL,
    datum DATE NOT NULL,
    toelichting TEXT NULL,
    status ENUM('In behandeling', 'Goedgekeurd', 'Afgekeurd') NOT NULL DEFAULT 'In behandeling',
    aangemaakt_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_verlof_bedrijf (idBedrijven),
    INDEX idx_verlof_gebruiker (idGebruikers),
    INDEX idx_verlof_datum (datum)
);


-- ------------------------------------------------------------
-- Urenregistraties
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS urenregistraties (
    idUrenregistraties INT AUTO_INCREMENT PRIMARY KEY,
    idGebruikers INT NOT NULL,
    idBedrijven INT NOT NULL,
    datum DATE NOT NULL,
    starttijd TIME NOT NULL,
    eindtijd TIME NOT NULL,
    omschrijving VARCHAR(255) NULL,
    gelockt TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_uren_bedrijf (idBedrijven),
    INDEX idx_uren_gebruiker (idGebruikers),
    INDEX idx_uren_datum (datum)
);


-- ------------------------------------------------------------
-- Mededelingen (één actuele mededeling per bedrijf, dashboard)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mededelingen (
    idMededelingen INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    tekst TEXT NULL,
    aangepast_door INT NULL,
    aangepast_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mededeling_bedrijf (idBedrijven)
);


-- ------------------------------------------------------------
-- Regels en richtlijnen (bladwijzers)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS richtlijnen (
    idRichtlijnen INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    titel VARCHAR(255) NOT NULL,
    inhoud TEXT NULL,
    volgorde INT NOT NULL DEFAULT 0,
    bewerkbaar_door_gebruikers TINYINT(1) NOT NULL DEFAULT 0,
    aangemaakt_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_richtlijnen_bedrijf (idBedrijven)
);


-- ------------------------------------------------------------
-- Opmerkingen bij een hele dag (grijs vakje bovenaan de dag in het rooster)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dagopmerkingen (
    idDagopmerkingen INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    datum DATE NOT NULL,
    tekst TEXT NOT NULL,
    aangepast_door INT NULL,
    aangepast_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_dagopmerking (idBedrijven, datum)
);


-- ------------------------------------------------------------
-- Voorkeuren van werknemers op open shifts
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS shift_voorkeuren (
    idShiftVoorkeuren INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    idShifts INT NOT NULL,
    idGebruikers INT NOT NULL,
    aangemaakt_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_shift_voorkeur (idShifts, idGebruikers),
    INDEX idx_voorkeur_bedrijf (idBedrijven)
);


-- ------------------------------------------------------------
-- Ruilverzoeken tussen werknemers
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS shift_ruilverzoeken (
    idRuilverzoeken INT AUTO_INCREMENT PRIMARY KEY,
    idBedrijven INT NOT NULL,
    idAanvrager INT NOT NULL,
    idShiftAanvrager INT NOT NULL,
    idOntvanger INT NOT NULL,
    idShiftOntvanger INT NULL,
    aanvrager_shift_tekst VARCHAR(120) NOT NULL,
    ontvanger_shift_tekst VARCHAR(120) NULL,
    reden VARCHAR(255) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'In afwachting',
    melding VARCHAR(255) NULL,
    aangemaakt_op TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    afgehandeld_op DATETIME NULL,
    INDEX idx_ruil_bedrijf (idBedrijven),
    INDEX idx_ruil_ontvanger (idOntvanger, status),
    INDEX idx_ruil_aanvrager (idAanvrager, status)
);


-- ------------------------------------------------------------
-- Remember-me tokens ("Onthoud mij" bij het inloggen)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS remember_tokens (
    idRememberTokens INT AUTO_INCREMENT PRIMARY KEY,
    idGebruikers INT NOT NULL,
    selector VARCHAR(32) NOT NULL,
    validator_hash VARCHAR(255) NOT NULL,
    verloopt_op DATETIME NOT NULL,
    UNIQUE KEY uq_selector (selector),
    INDEX idx_remember_gebruiker (idGebruikers)
);


-- ============================================================
-- Standaard beheerder-account
-- ============================================================
--  Gebruikersnaam: beheerder
--  Wachtwoord:     Welkom123!
--
--  Het wachtwoord hieronder is al correct gehasht met bcrypt
--  (hetzelfde algoritme als PHP's password_hash()), dus je kan
--  meteen inloggen met de gegevens hierboven.
--
--  "moet_wachtwoord_wijzigen" staat hier op 0, zodat je direct
--  kan inloggen zonder verplichte wachtwoordwijziging. Wil je
--  liever dat er bij de eerste keer inloggen een nieuw wachtwoord
--  gekozen moet worden? Zet de laatste 1 hieronder op 1.
-- ============================================================

INSERT INTO gebruikers (
    idBedrijven,
    gebruikersnaam,
    wachtwoord,
    rol,
    beschikbaar_maandag,
    beschikbaar_dinsdag,
    beschikbaar_woensdag,
    beschikbaar_donderdag,
    beschikbaar_vrijdag,
    beschikbaar_zaterdag,
    beschikbaar_zondag,
    moet_wachtwoord_wijzigen
) VALUES (
    1,
    'beheerder',
    '$2b$10$ii6ufrzYMhsWdnrnsUD7Cewr72wAgals4GDC9r3PADrtFrNc/MKJa',
    'beheerder',
    1, 1, 1, 1, 1, 0, 0,
    1
);


-- ============================================================
-- Optioneel: foreign keys
-- ============================================================
--  Zoals hierboven toegelicht: het huidige PHP-project handelt
--  samenhang tussen tabellen zelf af in code (bijv. bij het
--  verwijderen van een werknemer), dus dit script legt geen
--  foreign keys aan om niets te breken t.o.v. de huidige werking.
--
--  Wil je toch database-niveau afdwinging? Dat kan met onderstaande
--  (voer dit dan pas uit NADAT je precies weet dat alle bestaande
--  data consistent is, anders weigert MySQL de constraint):
--
-- ALTER TABLE shifts
--     ADD CONSTRAINT fk_shifts_gebruiker
--     FOREIGN KEY (idGebruikers) REFERENCES gebruikers(idGebruikers)
--     ON DELETE SET NULL;
--
-- ALTER TABLE verlofaanvragen
--     ADD CONSTRAINT fk_verlof_gebruiker
--     FOREIGN KEY (idGebruikers) REFERENCES gebruikers(idGebruikers)
--     ON DELETE CASCADE;
--
-- ALTER TABLE urenregistraties
--     ADD CONSTRAINT fk_uren_gebruiker
--     FOREIGN KEY (idGebruikers) REFERENCES gebruikers(idGebruikers)
--     ON DELETE CASCADE;
--
-- ALTER TABLE remember_tokens
--     ADD CONSTRAINT fk_remember_gebruiker
--     FOREIGN KEY (idGebruikers) REFERENCES gebruikers(idGebruikers)
--     ON DELETE CASCADE;
--
-- ALTER TABLE mededelingen
--     ADD CONSTRAINT fk_mededelingen_gebruiker
--     FOREIGN KEY (aangepast_door) REFERENCES gebruikers(idGebruikers)
--     ON DELETE SET NULL;
