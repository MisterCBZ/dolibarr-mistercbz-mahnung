# Mahnung für Dolibarr: Mahnwesen mit Mahngebühren und Verzugszinsen

Projekt: <https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung>

**dolibarr-mahnung 1.1.11**, Modul für Dolibarr ERP & CRM, GPL v3 oder später.

**Download:** Installations-ZIP der aktuellen Version direkt im Projekt: **[release/module_mahnung-1.1.11.zip](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/raw/main/release/module_mahnung-1.1.11.zip)**. Releases mit ZIP und INSTALL.md: <https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/releases/latest> (Release [v1.1.11](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/releases/tag/v1.1.11)).

> **Fork-Hinweis:** Dieses Modul ist ein Fork, initiiert von **Christoph Sareng** (<doli@vssi.de>), des freien Moduls **Relances** (technischer Name `dunning`, Version 1.7.0) von
> **Maxime DION, [Guiltek](https://www.guiltek.fr)**: <https://github.com/guiltekmdion/dolibarr-relances>.
> Die gesamte Mahnlogik (Stufen, Liste, Reiter, Zahlungszusagen, PDF, Statistik, Lastschriften, Zahlungspläne) stammt aus diesem Projekt.
> Die Originaldokumentation liegt unverändert unter [docs/original-relances](docs/original-relances/) (Englisch und Französisch).
> Fragen und Fehlermeldungen zu diesem Fork bitte an Christoph Sareng (<doli@vssi.de>) bzw. als Issue im [Projekt des Forks](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/issues), nicht an Guiltek richten.

Das Modul heißt technisch `mahnung` (Ordner `htdocs/custom/mahnung`, Modulnummer 230810). Es kann daher **neben** dem Original installiert werden. Beide teilen sich keine Daten: Mahnstufen, Einstellungen und Ereignisse sind getrennt. Aktivieren Sie aber nicht beide gleichzeitig für dieselben Rechnungen, sonst werden Kunden doppelt gemahnt.

## Was der Fork ändert

- **Mahngebühren pro Mahnstufe**, getrennt für **Firmenkunden** und **Privatkunden** (zwei Spalten in der Stufentabelle).
  - **Kumuliert:** Jede versendete Mahnung fügt die Gebühr ihrer Stufe hinzu. Beispiel: Stufe 1 = 0 €, Stufe 2 = 5 €, Stufe 3 = 10 €; mit Stufe 3 werden 15 € verlangt.
  - **Beliebig viele Stufen:** Jede Stufe hat ihre eigene Gebühr.
  - **Auch von Hand erfasste Mahnungen** („Bereits versendete Mahnung erfassen“) zählen mit ihrer Gebühr.
  - **Gebühr der aktuellen Stufe:** In der E-Mail und im angehängten Mahnschreiben ist die Gebühr der gerade versendeten Stufe schon enthalten.
- **Verzugszinsen ab einer einstellbaren Mahnstufe:** Sobald diese Stufe (oder eine spätere) versendet ist, werden die Zinsen **rückwirkend ab Fälligkeit** berechnet. Ohne gewählte Stufe laufen sie ab Fälligkeit, unabhängig von der Stufe.
- **Zinsen auch für Privatkunden:**
  - Es gibt einen eigenen Zinssatz für Privatkunden. Bleibt er leer, gilt der Satz der Firmenkunden.
  - Als Firma gilt, wer in Dolibarr eine USt-IdNr. oder eine Firmen-ID hat (`Societe::isACompany()`).
- **Keine französische Pauschale mehr:** Die feste „indemnité forfaitaire de recouvrement“ (40 €, Art. L441-10 Code de commerce) und die Verweise auf das französische Recht sind entfernt.
- **Deutsch:** deutsche Übersetzung und deutsche E-Mail-Vorlagen. Französisch und Englisch bleiben erhalten.

Zinsen und Gebühren werden in jeder Mahnung angekündigt (Stand: Tag der Mahnung), aber nie zur Rechnung addiert. **Zum Abschluss** erstellt ein Button im Reiter der Rechnung eine **separate Rechnung im Entwurf**, die Sie prüfen und freigeben. Das geht auch, wenn die Rechnung schon bezahlt ist.

- **Aufschlüsselung:** eine Position je Zinszeitraum (Betrag, von, bis, Tage, Zinssatz) und eine je Mahnung mit Gebühr (Stufe, Datum), alle ohne USt.
- **Wahl des Stichtags:** Beim Erstellen wählen Sie, ob die Zinsen **bis heute** (Ausstellungsdatum) oder nur **bis zur letzten Mahnung** berechnet werden. Spätestens mit der vollständigen Zahlung enden sie.
- **Vorschau:** Der Reiter zeigt die Aufstellung mit beiden Gesamtbeträgen schon vorher.

## Offene Posten

Unter **Rechnungen > Kundenrechnungen > Offene Posten** stehen alle offenen Kundenrechnungen, eine Zeile je Rechnung:
- **Spalten:** Nummer, Kunde, Rechnungsdatum (standardmäßig ausgeblendet), Fälligkeit, Tage seit Fälligkeit (negativ = noch nicht fällig), Betrag, offener Betrag, erreichte Mahnstufe mit Datum, nächste Mahnstufe mit Datum, Zinsen und Gebühren (Stand heute).
- **Filter:** Nummer, Kunde, Mahnstufe (auch „noch keine Mahnstufe“), nur überfällige, Mindestbetrag, Vertreter. Spalten lassen sich ein- und ausblenden und sortieren, die Summen gelten für die ganze gefilterte Liste.
- **Umfang:** Anders als die Arbeitsliste unter Rechnungen > Mahnungen enthält sie auch Rechnungen vor der ersten Stufe, mit Streitfall, von ausgeschlossenen Kunden und mit Lastschrift. Ein Klick auf die Nummer öffnet den Reiter Mahnungen der Rechnung.

## Einrichtung

Unter **Start > Einstellungen > Module > Mahnung**:

1. **Jahreszinssatz Verzugszinsen, Firmenkunden (%)**: z. B. Basiszinssatz + 9 Prozentpunkte (§ 288 Abs. 2 BGB). Leer = keine Zinsen.
2. **Jahreszinssatz Verzugszinsen, Privatkunden (%)**: z. B. Basiszinssatz + 5 Prozentpunkte (§ 288 Abs. 1 BGB). Leer = Satz der Firmenkunden.
3. **Verzugszinsen ab Mahnstufe**: die Stufe, ab der Zinsen verlangt werden, oder „Ab Fälligkeit“.
4. **Schlagwörter** (Modul Kategorien): „nie mahnen“, „keine Gebühren“, „keine Zinsen“. Beim Aktivieren werden leere Felder mit „Mahnung: nie mahnen“, „Mahnung: keine Gebühren“ und „Mahnung: keine Zinsen“ gefüllt (englisch bei anderer Standardsprache), die bei Bedarf angelegt werden. War Kategorien beim Aktivieren aus: Kategorien aktivieren, dann Mahnung deaktivieren und wieder aktivieren.
5. **Mahnstufen**: Tage nach Fälligkeit, Bezeichnung, Empfänger, E-Mail-Vorlage, PDF-Anhang, **Gebühr Firmen**, **Gebühr Privat**, aktiv.

Der Basiszinssatz ändert sich halbjährlich (1. Januar und 1. Juli). Das Modul rechnet mit dem eingetragenen Satz, passen Sie ihn also selbst an.

**Rechtlicher Hinweis (keine Rechtsberatung):**
- Gegenüber Verbrauchern sind pauschale Mahngebühren nur in Höhe der tatsächlich entstandenen Kosten zulässig (Porto, Material).
- Die erste Mahnung, die den Verzug erst begründet, ist in der Regel nicht kostenpflichtig.
- Bitte lassen Sie Ihre Beträge von Steuerberater oder Anwalt prüfen.

## Mahnung drucken (PDF)

Das Modul bringt eine eigene PDF-Vorlage **mahnungsponge** mit, abgeleitet von der Rechnungsvorlage Sponge aus Dolibarr 24. Kopf, Absender- und Empfängerrahmen und Fußzeile sehen aus wie bei den Rechnungen. Darunter folgen die Überschrift und die Texte der Mahnstufe, die Rechnung, die Aufstellung der Zinszeiträume und Mahngebühren, der Gesamtbetrag und die Bankverbindung, auf Wunsch mit EPC-QR-Code (GiroCode) über den Gesamtbetrag.

- **Drucken:** Button **„Mahnung drucken“** im Reiter Mahnungen der Rechnung. Er erzeugt das PDF der zuletzt versendeten Mahnstufe und öffnet es in einem neuen Tab. Es entsteht keine neue Stufe und keine Gebühr, die Zinsen laufen bis heute. Ist die nächste Stufe bereits fällig, wird der Button zu einem Menü: **„Aktuelle Stufe drucken“** oder **„<Stufe> erfassen und drucken“**. Die zweite Wahl erfasst die Stufe als per Post versendet (mit ihrer Gebühr) und druckt sie. Ist die nächste Stufe noch nicht fällig, druckt der Button einfach die aktuelle Stufe. Vor der ersten Mahnstufe ist der Button deaktiviert, außer die erste Stufe ist schon fällig. In **Offene Posten** druckt die Massenaktion **„Mahnungen drucken“** alle ausgewählten Rechnungen in eine PDF-Datei.
- **Ablage:** bei den Dokumenten der Rechnung, Name `Datum der Mahnstufe_Rechnungsnummer_Stufe.pdf`, z. B. `2026-11-27_FA2611-0012_Zahlungserinnerung.pdf`. Die Rechnung selbst bleibt das Hauptdokument.
- **Mit der E-Mail:** In den Mahnstufen unter „PDF anhängen“ die Option **„Mahnschreiben je Rechnung + Rechnung“** wählen. Beim Versand wird das PDF (mit der Gebühr der versendeten Stufe) erzeugt und mit der Rechnung angehängt. Die höhere Stufe entsteht weiterhin nur durch den Versand oder durch „Mahnung manuell erfasst“.
- **Reiter „PDF-Vorlage“** in den Einstellungen: Vorlage aktivieren, als Standard setzen, Vorschau, Optionen (Rechnungsdatum, Verzugstage, Bereits bezahlt, Aufstellung, Bankverbindung ausblenden; EPC-QR-Code; Freitext der Fußzeile; Wasserzeichen), dazu Breite in mm und Bezeichnung je Kundensprache jeder Tabellenspalte. Logo, Rahmen, Schrift, Ränder und Farben kommen aus Start > Einstellungen > PDF.
- **Reiter „PDF-Texte“:** je Mahnstufe und Sprache eine Überschrift, eine Einleitung und ein Schluss mit Platzhaltern, im WYSIWYG-Editor mit Schriftart, Größe, Fettdruck und Farben (Modul „WYSIWYG-Editor“). Verwendet wird die Sprache des Kunden, sonst dieselbe Sprache eines anderen Landes, sonst „Alle Sprachen“, sonst die Standardtexte des Moduls. Firmen und Privatkunden erhalten denselben Text. Je Stufe kann stattdessen der Betreff und Text der zugeordneten E-Mail-Vorlage verwendet werden.

## Platzhalter für die E-Mail-Vorlagen

| Platzhalter | Inhalt |
|---|---|
| `__MAHNUNG_LEVEL__` | Name der Stufe |
| `__MAHNUNG_DATE__` | Datum der Mahnung |
| `__MAHNUNG_DAYS_LATE__` | Verzugstage der ältesten Rechnung |
| `__MAHNUNG_INVOICES__` | Tabelle der Rechnungen (mit Spalte „Zinsen und Gebühren“, wenn etwas anfällt) |
| `__MAHNUNG_TOTAL_REMAIN__` | offener Rechnungsbetrag |
| `__MAHNUNG_PENALTIES__` | Verzugszinsen |
| `__MAHNUNG_FEES__` | Mahngebühren (inkl. Gebühr der versendeten Stufe) |
| `__MAHNUNG_TOTAL_WITH_PENALTIES__` | Gesamtbetrag mit Zinsen und Gebühren |
| `__MAHNUNG_PENALTIES_TEXT__` | Satz zu Zinsen und Gebühren, leer wenn nichts anfällt |

Bei der Aktivierung werden drei Vorlagen in Deutsch, Englisch und Französisch angelegt: „Mahnung - 1 Zahlungserinnerung“, „Mahnung - 2 Mahnung“ und „Mahnung - 3 Letzte Mahnung“. Dazu kommen drei Standardstufen (3 Tage vor, 15 und 30 Tage nach Fälligkeit, die letzte manuell und mit Mahnschreiben), zunächst ohne Gebühren.

## Rechenregeln

- **Zinsen:** Tag für Tag auf den fälligen, noch nicht bezahlten Betrag: Betrag × Jahreszinssatz × Tage / 365, je Zeitraum gerundet.
  - Eine Teilzahlung senkt den Betrag ab ihrem Datum, die vollständige Zahlung beendet die Zinsen. Als Zahlung zählen Zahlungen, verrechnete Gutschriften und Anzahlungen, Letztere mit dem Datum ihres Rabatts.
  - Bei Zahlungsplänen (Modul [Payment schedules](https://github.com/guiltekmdion/dolibarr-echeances)) wird jede Rate ab ihrem eigenen Datum fällig, ein Sicherheitseinbehalt ab seinem Datum.
- **Gebühren:** Summe der Gebühren aller für die Rechnung versendeten Mahnungen, über alle Raten hinweg. Firmen- oder Privatgebühr je nach Kunde.
- **Pro Rechnung:** Die Gebühren werden je Rechnung berechnet. Fasst eine Stufe mehrere Rechnungen in einer E-Mail zusammen, fällt die Gebühr für jede Rechnung an.
- **Nach der Gebührenrechnung:** Sie ist der Abschluss. Danach verlangt das Modul für die Ursprungsrechnung keine weiteren Zinsen oder Gebühren, die Gebührenrechnung selbst trägt keine Zinsen. Löschen Sie den Entwurf, wird wieder neu gerechnet.
- **Fremdwährung:** Gebühren und Zinsen werden zum Kurs der Rechnung umgerechnet.

## Anleitung

Eine ausführliche Anleitung zu allen Einstellungen und zur Bedienung, mit dem, was bei jedem Schritt genau passiert, steht in **[docs/ANLEITUNG.md](docs/ANLEITUNG.md)**. Im Modul öffnen Sie sie unter **Rechnungen > Mahnungen > Anleitung** oder im Reiter **Anleitung** der Einstellungen.

## Installation

Ausführliche Schritt-für-Schritt-Anleitung (Einrichtung, automatischer Versand, Update, Deinstallation, Fehlersuche): **[INSTALL.md](INSTALL.md)**. Kurzfassung:

1. Die ZIP-Datei `module_mahnung-1.1.11.zip` (im Ordner [release](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/tree/main/release) des Projekts oder aus dem [aktuellen Release](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/releases/latest)) unter **Start > Einstellungen > Module > Externes Modul installieren** hochladen. Alternativ den Ordner `mahnung` nach `htdocs/custom/mahnung` entpacken.
2. Das Modul **Mahnung** (Finanzmodule) aktivieren und den Benutzern die Rechte geben.
3. Für den automatischen Versand den Job „Mahnungen für offene Kundenrechnungen versenden“ unter **Start > Admin-Tools > Geplante Jobs** aktivieren. Den Erinnerungsjob von Dolibarr (`sendEmailsRemindersOnInvoiceDueDate`) deaktiviert lassen.

Voraussetzungen: Dolibarr 24.0 oder neuer mit den Modulen Kundenrechnungen, Geplante Jobs und Kalender; PHP 8.1 oder neuer; MySQL/MariaDB oder PostgreSQL.

Nach einem Update des Moduls muss es **deaktiviert und wieder aktiviert** werden.

Alle übrigen Funktionen und Regeln (Liste der zu mahnenden Kunden, Reiter auf der Rechnung, Zahlungszusagen, Streitfälle, Lastschriften, Kontoauszug, Statistik) sind in der [Originaldokumentation](docs/original-relances/README.md) beschrieben. Dort heißen die Platzhalter noch `__DUNNING_*__`, hier `__MAHNUNG_*__`.

## Lizenz und Autoren

- Copyright (C) 2026 Maxime DION, Guiltek (<m.dion@guiltek.fr>): Originalmodul Relances, <https://github.com/guiltekmdion/dolibarr-relances>.
- Copyright (C) 2026 Christoph Sareng (<doli@vssi.de>), <https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung>: Initiator des Forks „Mahnung“ (Mahngebühren pro Stufe, Verzugszinsen ab Stufe und bis zur Zahlung, Privatkunden, Gebührenrechnung zum Abschluss, deutsche Übersetzung).

Dieses Programm ist freie Software: Sie können es unter den Bedingungen der GNU General Public License, wie von der Free Software Foundation veröffentlicht, weitergeben und/oder modifizieren, entweder gemäß Version 3 der Lizenz oder (nach Ihrer Wahl) jeder späteren Version. Siehe [COPYING](COPYING).
