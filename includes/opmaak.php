<?php
//Opgemaakte tekst (vet, opsommingen, kopjes, links) veilig opslaan en tonen.
//Alleen een vaste lijst tags wordt toegestaan; alles anders (scripts, stijlen, attributen) wordt verwijderd.

//Maakt van willekeurige HTML schone HTML met alleen toegestane opmaak
function schoonOpmaak($html)
{
    $html = trim((string)$html);

    if ($html === "") {
        return "";
    }

    $dom = new DOMDocument();
    $vorigeFouten = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><div id="opmaak-wortel">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($vorigeFouten);

    $wortel = $dom->getElementById("opmaak-wortel");

    if (!$wortel) {
        return htmlspecialchars(strip_tags($html));
    }

    $schoon = "";

    foreach ($wortel->childNodes as $kind) {
        $schoon .= opmaakKnoop($kind);
    }

    //Zit er alleen leegte in (bijv. een lege paragraaf), dan is de inhoud leeg
    $zichtbaar = trim(str_replace("\xC2\xA0", " ", html_entity_decode(strip_tags($schoon))));

    if ($zichtbaar === "") {
        return "";
    }

    $schoon = trim($schoon);

    //Altijd minstens één tag, zodat opgemaakte tekst nooit voor oude platte tekst wordt aangezien
    if (strip_tags($schoon) === $schoon) {
        $schoon = "<p>" . $schoon . "</p>";
    }

    return $schoon;
}

function opmaakKnoop($knoop)
{
    if ($knoop->nodeType === XML_TEXT_NODE) {
        return htmlspecialchars($knoop->nodeValue, ENT_QUOTES);
    }

    if ($knoop->nodeType !== XML_ELEMENT_NODE) {
        return "";
    }

    $naam = strtolower($knoop->nodeName);

    //Deze elementen horen nooit mee, ook hun inhoud niet
    if (in_array($naam, ["script", "style", "iframe", "object", "embed", "head", "title", "meta", "link"], true)) {
        return "";
    }

    $binnenkant = "";

    foreach ($knoop->childNodes as $kind) {
        $binnenkant .= opmaakKnoop($kind);
    }

    $vervangingen = [
        "b" => "strong", "strong" => "strong",
        "i" => "em", "em" => "em",
        "u" => "u",
        "ul" => "ul", "ol" => "ol", "li" => "li",
        "p" => "p", "div" => "p",
        "h1" => "h3", "h2" => "h3", "h3" => "h3", "h4" => "h3"
    ];

    if ($naam === "br") {
        return "<br>";
    }

    if ($naam === "a") {
        $href = trim($knoop->getAttribute("href"));

        if (preg_match('#^(https?://|mailto:)#i', $href)) {
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES) . '" target="_blank" rel="noopener noreferrer">' . $binnenkant . '</a>';
        }

        return $binnenkant;
    }

    if (isset($vervangingen[$naam])) {
        $tag = $vervangingen[$naam];

        //Lege paragrafen en lege lijst-items overslaan
        if (trim(str_replace("\xC2\xA0", " ", html_entity_decode(strip_tags($binnenkant)))) === "" && $tag !== "li") {
            return "";
        }

        return "<" . $tag . ">" . $binnenkant . "</" . $tag . ">";
    }

    //Onbekend element: alleen de inhoud bewaren
    return $binnenkant;
}

//Tekst voor weergave: oude platte tekst blijft werken, opgemaakte tekst wordt opnieuw gecontroleerd
function toonOpmaak($tekst)
{
    $tekst = (string)$tekst;

    if ($tekst === "") {
        return "";
    }

    if (strip_tags($tekst) === $tekst) {
        return nl2br(htmlspecialchars($tekst));
    }

    return schoonOpmaak($tekst);
}
