//Eenvoudige tekstverwerker voor <textarea class="opmaak-veld">.
//De textarea blijft het veld dat wordt verstuurd; de editor houdt de inhoud daarin bij als HTML.
//De server controleert de HTML altijd opnieuw (includes/opmaak.php).
(function () {
    "use strict";

    var KNOPPEN = [
        { naam: "bold", label: "B", titel: "Vet", stijl: "font-weight:bold" },
        { naam: "italic", label: "I", titel: "Cursief", stijl: "font-style:italic" },
        { naam: "underline", label: "U", titel: "Onderstrepen", stijl: "text-decoration:underline" },
        { naam: "kopje", label: "Kopje", titel: "Kopje maken (nogmaals klikken maakt er weer gewone tekst van)" },
        { naam: "insertUnorderedList", label: "• Lijst", titel: "Opsomming met bolletjes" },
        { naam: "insertOrderedList", label: "1. Lijst", titel: "Genummerde opsomming" },
        { naam: "link", label: "Link", titel: "Link toevoegen" },
        { naam: "removeFormat", label: "Wis", titel: "Opmaak van de selectie wissen" }
    ];

    function platteTekstNaarHtml(tekst) {
        var div = document.createElement("div");
        div.textContent = tekst;
        return div.innerHTML.replace(/\r?\n/g, "<br>");
    }

    //Oude inhoud zonder opmaak (geen tags) omzetten, zodat regeleinden behouden blijven
    function naarEditorHtml(waarde) {
        if (!waarde) {
            return "";
        }

        if (!/<[a-z][\s\S]*>/i.test(waarde)) {
            return platteTekstNaarHtml(waarde);
        }

        return waarde;
    }

    function bouwEditor(textarea) {
        if (textarea.dataset.opmaakKlaar === "1") {
            return;
        }

        textarea.dataset.opmaakKlaar = "1";

        var wrapper = document.createElement("div");
        wrapper.className = "opmaak-editor";

        var balk = document.createElement("div");
        balk.className = "opmaak-balk";

        var vlak = document.createElement("div");
        vlak.className = "opmaak-vlak";
        vlak.contentEditable = "true";
        vlak.setAttribute("role", "textbox");
        vlak.setAttribute("aria-multiline", "true");

        function synchroniseer() {
            textarea.value = vlak.innerHTML;
        }

        KNOPPEN.forEach(function (knop) {
            var b = document.createElement("button");
            b.type = "button";
            b.className = "opmaak-knop";
            b.textContent = knop.label;
            b.title = knop.titel;

            if (knop.stijl) {
                b.setAttribute("style", knop.stijl);
            }

            //mousedown voorkomt dat de selectie in het tekstvak verloren gaat
            b.addEventListener("mousedown", function (e) {
                e.preventDefault();
            });

            b.addEventListener("click", function () {
                vlak.focus();

                if (knop.naam === "kopje") {
                    var huidig = (document.queryCommandValue("formatBlock") || "").toLowerCase();
                    document.execCommand("formatBlock", false, huidig === "h3" ? "p" : "h3");
                } else if (knop.naam === "link") {
                    var adres = window.prompt("Waar moet de link naartoe? (begin met https://)", "https://");

                    if (adres && /^(https?:\/\/|mailto:)/i.test(adres.trim())) {
                        document.execCommand("createLink", false, adres.trim());
                    }
                } else {
                    document.execCommand(knop.naam, false, null);
                }

                synchroniseer();
            });

            balk.appendChild(b);
        });

        //Plakken altijd als gewone tekst, zodat er geen rommelige opmaak van Word of websites meekomt
        vlak.addEventListener("paste", function (e) {
            e.preventDefault();
            var tekst = (e.clipboardData || window.clipboardData).getData("text/plain");
            document.execCommand("insertText", false, tekst);
        });

        vlak.addEventListener("input", synchroniseer);
        vlak.addEventListener("blur", synchroniseer);

        wrapper.appendChild(balk);
        wrapper.appendChild(vlak);

        textarea.style.display = "none";
        textarea.parentNode.insertBefore(wrapper, textarea);
        textarea._opmaakVlak = vlak;

        vlak.innerHTML = naarEditorHtml(textarea.value);

        if (textarea.form) {
            textarea.form.addEventListener("submit", synchroniseer);
            textarea.form.addEventListener("reset", function () {
                setTimeout(function () {
                    vlak.innerHTML = naarEditorHtml(textarea.value);
                }, 0);
            });
        }
    }

    //Zet de inhoud van een editor (bijv. bij het openen van een popup)
    window.opmaakZetWaarde = function (textarea, waarde) {
        textarea.value = waarde || "";

        if (textarea._opmaakVlak) {
            textarea._opmaakVlak.innerHTML = naarEditorHtml(textarea.value);
        }
    };

    document.addEventListener("DOMContentLoaded", function () {
        document.querySelectorAll("textarea.opmaak-veld").forEach(bouwEditor);
    });
})();
