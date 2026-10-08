<?php
//Favicon-tags voor in de <head>. Bepaalt zelf of de pagina in de hoofdmap of in /paginas staat.
$faviconBasis = (basename(dirname($_SERVER["SCRIPT_FILENAME"])) === "paginas") ? "../" : "";
$faviconMap = $faviconBasis . "images/favicon/";
?>
    <link rel="icon" type="image/png" href="<?php echo $faviconMap; ?>favicon-96x96.png" sizes="96x96">
    <link rel="icon" type="image/svg+xml" href="<?php echo $faviconMap; ?>favicon.svg">
    <link rel="shortcut icon" href="<?php echo $faviconMap; ?>favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo $faviconMap; ?>apple-touch-icon.png">
    <link rel="manifest" href="<?php echo $faviconMap; ?>site.webmanifest">
