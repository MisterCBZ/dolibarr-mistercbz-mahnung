# Mahnung für Dolibarr – Anleitung zu Einstellungen und Bedienung

Stand: Version 1.1.10

## Überblick: wie das Modul arbeitet

Das Modul mahnt offene Kundenrechnungen in Stufen, rechnet Mahngebühren und Verzugszinsen und erzeugt E-Mails und PDF-Mahnschreiben. Diese Anleitung beschreibt Version 1.1.10 auf Dolibarr 24.

- **Mahnstufen** sind feste Schritte, z. B. Zahlungserinnerung, 1. Mahnung, letzte Mahnung. Jede Stufe hat einen Abstand in Tagen zur Fälligkeit, eine E-Mail-Vorlage, eine Gebühr für Firmen und eine für Privatkunden.
- **Das Gedächtnis sind Kalenderereignisse.** Jede versendete oder von Hand erfasste Mahnung legt an der Rechnung ein Ereignis an. Daraus liest das Modul, welche Stufe erreicht ist, wann sie erreicht wurde und welche Gebühren angefallen sind. Löscht man ein solches Ereignis im Kalender, gilt die Mahnung als nicht versendet.
- **Die nächste Stufe** ist immer die erste aktive Stufe nach der zuletzt erreichten. Es wird nie zurückgesprungen und nie zwei Stufen am selben Tag versendet. Fällig ist sie, wenn sowohl ihre Tage nach Fälligkeit als auch der Abstand zur vorigen Stufe erreicht sind.
- **Gebühren und Zinsen** gehören zur Rechnung. Jede versendete Mahnung zählt mit ihrer Gebühr, die Zinsen laufen tagesgenau. Zum Abschluss fasst eine Gebührenrechnung alles zusammen.
- **Firma oder Privat** übernimmt das Modul aus Dolibarr: Kunden mit USt-IdNr. sind Firmen, sonst entscheidet das Feld „Art des Geschäftspartners“.

Alle Einstellungen liegen unter **Start > Einstellungen > Module > Mahnung** (Zahnrad beim Modul) in den Reitern Einstellungen, PDF-Vorlage, PDF-Texte, Anleitung und Über. Ändern dürfen sie nur Administratoren. Diese Anleitung steht außerdem unter **Rechnungen > Mahnungen > Anleitung**.

## Reiter „Einstellungen“

Hier legen Sie fest, wer gemahnt wird, was es kostet und in welchen Schritten gemahnt wird. Gespeichert wird jeder Block mit seinem eigenen Button.

### Allgemeine Einstellungen

| Einstellung | Was genau passiert |
| --- | --- |
| Kunden mit diesem Schlagwort werden nie gemahnt | Rechnungen dieser Kunden erscheinen nicht in der Arbeitsliste, der Job und der Massenversand übergehen sie. In „Offene Posten“ bleiben sie sichtbar. Das Schlagwort setzt auch die Massenaktion „Kunden vom Mahnwesen ausschließen“, mit einem Ereignis am Kunden. Entfernen Sie das Schlagwort auf der Kundenkarte, wird der Kunde wieder gemahnt. Benötigt das Modul Kategorien. Beim Aktivieren wird ein leeres Feld mit „Mahnung: nie mahnen“ gefüllt, siehe Abschnitt „Schlagwörter“ unten. |
| Jahreszinssatz Verzugszinsen, Firmenkunden (%) | Satz für Firmenkunden, z. B. Basiszinssatz + 9 Prozentpunkte (§ 288 Abs. 2 BGB). Komma oder Punkt sind erlaubt. Leer = keine Zinsen. Den Basiszinssatz passen Sie zum 1. Januar und 1. Juli selbst an. |
| Jahreszinssatz Verzugszinsen, Privatkunden (%) | Satz für Kunden, die Dolibarr nicht als Firma erkennt, z. B. Basiszinssatz + 5 Prozentpunkte (§ 288 Abs. 1 BGB). Leer = es gilt der Satz der Firmenkunden. |
| Verzugszinsen ab Mahnstufe | Ab welcher versendeten Stufe Zinsen verlangt werden. Ist diese Stufe oder eine spätere versendet, werden die Zinsen rückwirkend ab Fälligkeit berechnet. „Ab Fälligkeit“ = Zinsen unabhängig von der Stufe. |
| Kunden mit diesem Schlagwort zahlen keine Mahngebühren | Kunden mit diesem Schlagwort werden normal gemahnt und zahlen Verzugszinsen, aber keine Mahngebühren. Beim Aktivieren wird ein leeres Feld mit „Mahnung: keine Gebühren“ gefüllt. |
| Kunden mit diesem Schlagwort zahlen keine Verzugszinsen | Kunden mit diesem Schlagwort werden normal gemahnt und zahlen Mahngebühren, aber keine Verzugszinsen. Beim Aktivieren wird ein leeres Feld mit „Mahnung: keine Zinsen“ gefüllt. Ein Kunde mit beiden Schlagwörtern zahlt weder Gebühren noch Zinsen. |

### Mahnstufen

Jede Zeile ist eine Stufe, die leere letzte Zeile legt eine neue an. Stufen werden nie gelöscht, nur deaktiviert: Ihre bereits versendeten Mahnungen behalten so ihre Stufe und ihre Gebühr.

| Spalte | Was genau passiert |
| --- | --- |
| Tage nach Fälligkeit | Ab wie vielen Tagen nach dem Fälligkeitsdatum die Stufe fällig wird. Negativ = Erinnerung vor Fälligkeit (nicht bei Lastschrift). Zwei Stufen dürfen nicht dieselbe Zahl haben. Zwischen zwei Stufen wird außerdem ihr Abstand ab dem Versand der vorigen abgewartet. |
| Bezeichnung | Name der Stufe, z. B. „Zahlungserinnerung“. Er erscheint im Verlauf, im Platzhalter `__MAHNUNG_LEVEL__`, als Standardüberschrift des PDFs und im Dateinamen des PDFs. |
| Empfänger | Kontaktart, an die die E-Mail geht: zuerst der Kontakt dieser Art an der Rechnung, dann am Kunden, sonst die E-Mail-Adresse des Kunden. Ohne Adresse wird nichts versendet und eine Warnung angezeigt. |
| Eine E-Mail pro Kunde | Alle Rechnungen desselben Kunden, die zur selben Zeit auf dieser Stufe fällig sind, gehen in einer E-Mail (je Währung und Empfänger). Die Gebühr fällt trotzdem je Rechnung an. |
| Manuell | Der geplante Job versendet diese Stufe nie. Sie wartet in der Arbeitsliste, bis jemand sie im Reiter Mahnungen der Rechnung versendet, erfasst oder druckt. Auch der Massenversand übergeht sie. |
| PDF anhängen | Leer = kein PDF-Anhang. **Mahnung**: das Mahnschreiben über alle Rechnungen der E-Mail, abgelegt beim Kunden. **Kontoauszug**: alle offenen Rechnungen des Kunden nach Alter, abgelegt beim Kunden. **Mahnschreiben je Rechnung + Rechnung**: beim Versand wird für jede Rechnung das PDF der neuen Vorlage erzeugt (mit der Gebühr dieser Stufe), bei der Rechnung abgelegt und zusammen mit dem Rechnungs-PDF angehängt. |
| E-Mail-Vorlage | Welche Vorlage versendet wird. Nur Vorlagen des Moduls stehen zur Wahl. Ein Warnsymbol zeigt eine gelöschte Vorlage oder eine, die nicht zum Modul gehört. |
| Gebühr Firmen / Gebühr Privat | Mahngebühr, die mit dem Versand dieser Stufe anfällt. Jede versendete Mahnung addiert ihre Gebühr. Leer = keine Gebühr. Gegenüber Verbrauchern sind nur die tatsächlichen Kosten zulässig. |
| Aktiv | Inaktive Stufen werden übersprungen, die nächste aktive Stufe folgt. |

Bei der ersten Aktivierung legt das Modul drei Stufen an: 3 Tage vor Fälligkeit, 15 und 30 Tage nach Fälligkeit, die letzte manuell und mit Mahnschreiben, alle zunächst ohne Gebühr.

### E-Mail-Vorlagen der Mahnungen

Die Tabelle zeigt alle Vorlagen vom Typ „Mahnungen (Modul Mahnung)“ mit Sprache, Betreff und den Stufen, die sie verwenden. Vorlagen des Moduls zeigen „Vom Modul versendet“. Eine von einem Benutzer angelegte Vorlage erscheint mit dem Button **Übernehmen**: Danach gehört sie dem Modul, ihr Besitzer wird entfernt und nur noch Administratoren können sie ändern. Erst dann kann sie versendet werden.

## Schlagwörter: Kunden vom Mahnen, von Gebühren oder Zinsen ausnehmen

Mit drei Schlagwörtern auf der Kundenkarte legen Sie fest, ob ein Kunde gemahnt wird und ob er Mahngebühren und Verzugszinsen zahlt. Jedes Schlagwort schaltet genau eine Sache ab, mehrere wirken zusammen.

| Schlagwort (Deutsch) | Schlagwort (Englisch) | Gemahnt | Mahngebühren | Verzugszinsen |
| --- | --- | --- | --- | --- |
| Mahnung: nie mahnen | Dunning: never | nein | – | – |
| Mahnung: keine Gebühren | Dunning: no fees | ja | nein | ja |
| Mahnung: keine Zinsen | Dunning: no interest | ja | ja | nein |
| „keine Gebühren“ und „keine Zinsen“ | „no fees“ und „no interest“ | ja | nein | nein |
| kein Schlagwort | kein Schlagwort | ja | ja | ja |

### Voraussetzung: das Modul Kategorien

Schlagwörter gibt es nur mit dem Dolibarr-Modul **Kategorien** (Start > Einstellungen > Module, Suchbegriff „Kategorien“ oder „Schlagwörter“). Ohne dieses Modul fehlen die drei Felder in den Einstellungen, und alle Kunden werden gemahnt und zahlen Gebühren und Zinsen.

### Was beim Aktivieren von Mahnung genau passiert

Bei jeder Aktivierung von Mahnung, also auch beim Deaktivieren und erneuten Aktivieren nach einem Update, geht das Modul die drei Felder der Einstellungen durch:

1. **Ist das Modul Kategorien nicht aktiv,** passiert nichts.
2. **Ist das Feld schon gefüllt,** bleibt es, wie es ist. Ihre eigene Auswahl wird nie überschrieben, und für dieses Feld wird nichts angelegt.
3. **Ist das Feld leer,** sucht Mahnung bei den Kunden-Schlagwörtern eines mit dem deutschen oder dem englischen Namen aus der Tabelle oben. Gibt es eines, wird es verwendet, nicht doppelt angelegt.
4. **Gibt es keines,** legt Mahnung das Schlagwort an. Der Name richtet sich nach der Standardsprache der Installation (Start > Einstellungen > Anzeige): Deutsch ergibt die deutschen Namen, jede andere Sprache die englischen. Ist die Standardsprache „automatisch“, zählt die Sprache des Administrators, der aktiviert.
5. **Das Feld wird mit diesem Schlagwort gefüllt.** Ab sofort gilt es für alle Kunden, denen Sie es geben.

> **Wichtig: Kategorien erst nachträglich aktiviert?** War das Modul Kategorien beim Aktivieren von Mahnung nicht aktiv, wurden keine Schlagwörter angelegt. Aktivieren Sie dann zuerst **Kategorien**, danach **Mahnung einmal deaktivieren und wieder aktivieren**. Erst dabei entstehen die Schlagwörter und werden in die Einstellungen eingetragen. Einstellungen, Mahnstufen, Vorlagen und der Mahnverlauf bleiben beim Deaktivieren erhalten.

Beim **Deaktivieren** von Mahnung bleiben die Schlagwörter und ihre Zuordnung zu den Kunden erhalten. Sie werden nie automatisch gelöscht.

### Kunden markieren

- **Auf der Kundenkarte:** Geschäftspartner öffnen, bearbeiten, im Feld **Schlagwörter/Kategorien (Kunden)** das gewünschte Schlagwort hinzufügen und speichern. Für alle drei Schlagwörter.
- **Massenaktion für „nie mahnen“:** In der Arbeitsliste Rechnungen > Mahnungen Kunden auswählen und **„Kunden vom Mahnwesen ausschließen“** wählen. Das gibt ihnen das Schlagwort „nie mahnen“ und legt am Kunden ein Ereignis an. Für „keine Gebühren“ und „keine Zinsen“ gibt es keine Massenaktion, sie werden nur auf der Kundenkarte gesetzt.

### Was sich je Schlagwort genau ändert

| Stelle | nie mahnen | keine Gebühren | keine Zinsen |
| --- | --- | --- | --- |
| Arbeitsliste Mahnungen | Kunde fehlt | wie sonst, ohne Gebühren | wie sonst, ohne Zinsen |
| Offene Posten | Rechnungen sichtbar, aber nicht gemahnt | Spalte Zinsen und Gebühren ohne Gebühren | Spalte Zinsen und Gebühren ohne Zinsen |
| Job und Massenversand | übergehen den Kunden | versenden normal | versenden normal |
| Reiter Mahnungen der Rechnung | nennt den Ausschluss als Grund | Zeile Zinsen und Gebühren und Aufstellung ohne Gebühren | ohne Zinsen |
| E-Mail-Platzhalter | – | `__MAHNUNG_FEES__` = 0, Gesamtbetrag ohne Gebühren | `__MAHNUNG_PENALTIES__` = 0, Gesamtbetrag ohne Zinsen |
| PDF-Mahnschreiben | – | Aufstellung und Gesamtblock ohne Gebühren | ohne Zinszeiträume und Zinsen |
| Rechnung über Zinsen und Gebühren | – | nur Zinspositionen | nur Gebührenpositionen |

Mit beiden Schlagwörtern „keine Gebühren“ und „keine Zinsen“ fällt nichts an. Dann lässt sich auch keine Rechnung über Zinsen und Gebühren erstellen.

Die Mahnstufen laufen in allen Fällen außer „nie mahnen“ ganz normal weiter, es entfallen nur die Gebühren bzw. Zinsen.

### Schlagwort wieder entfernen

Nehmen Sie einem Kunden ein Schlagwort weg, gilt das sofort und auch rückwirkend für seine offenen Rechnungen. Nach „nie mahnen“ erscheint der Kunde wieder in der Arbeitsliste und wird mit der nächsten fälligen Stufe gemahnt. Nach „keine Gebühren“ zählen die Gebühren aller bisher versendeten Mahnungen wieder mit. Nach „keine Zinsen“ laufen die Zinsen wieder ab Fälligkeit. Ausnahme: Gibt es für eine Rechnung schon eine Rechnung über Zinsen und Gebühren, bleibt sie abgeschlossen.

### Eigene Schlagwörter statt der automatischen

Sie können in den drei Feldern jederzeit ein anderes Kunden-Schlagwort wählen, z. B. ein bereits genutztes. Die automatisch angelegten Schlagwörter bleiben dann ungenutzt bestehen und lassen sich unter Geschäftspartner > Schlagwörter löschen. Wird ein Feld später geleert, füllt die nächste Aktivierung es wieder mit dem Standard-Schlagwort.

## Reiter „PDF-Vorlage“

Hier wählen Sie die Vorlage des Mahnschreibens je Rechnung und schalten Teile davon ab. Logo, Absender- und Empfängerrahmen, Schrift, Ränder und Farben kommen nicht von hier, sondern aus **Start > Einstellungen > PDF**, genau wie bei den Rechnungen.

### Dokumentvorlagen

Das Modul bringt die Vorlage **mahnungsponge** mit, abgeleitet von der Rechnungsvorlage Sponge aus Dolibarr 24.

| Spalte | Was genau passiert |
| --- | --- |
| Status | Schalter an/aus: Die Vorlage wird in Dolibarr als Dokumentvorlage vom Typ „mahnung“ geführt oder nicht. Beim Deaktivieren der Standardvorlage wird auch die Standardeinstellung gelöscht, das Modul fällt dann auf mahnungsponge zurück. |
| Standard | Die Vorlage, mit der gedruckt und angehängt wird. Wer eine Vorlage zum Standard macht, aktiviert sie zugleich. |
| Vorschau | Erzeugt ein Beispiel-PDF und öffnet es im neuen Tab: eine Beispielrechnung über 1.190,00, davon 190,00 bezahlt, seit 45 Tagen fällig, einmal auf der ersten Stufe gemahnt. Es zeigt Ihre Texte der ersten Stufe, Ihren Zinssatz und Ihre Gebühr. Abgelegt wird nur eine Beispieldatei, an keiner Rechnung. |

### Optionen

| Option | Was genau passiert |
| --- | --- |
| Rechnungsdatum ausblenden | Entfernt das Rechnungsdatum aus dem Kopfblock rechts oben und aus der Rechnungstabelle. |
| Spalte Verzugstage ausblenden | Entfernt die Spalte mit den Tagen seit Fälligkeit aus der Rechnungstabelle. |
| Spalte Bereits bezahlt ausblenden | Entfernt die Spalte mit Zahlungen, verrechneten Gutschriften und Anzahlungen. Rechnungsbetrag und offener Betrag bleiben. |
| Aufstellung der Zinszeiträume und Mahngebühren ausblenden | Entfernt die Tabelle mit einer Zeile je Zinszeitraum und je Mahnung. Die Summen von Zinsen und Gebühren im Gesamtblock bleiben. |
| Bankverbindung ausblenden | Entfernt Bankverbindung und QR-Code. Ohne diese Option erscheint die Bankverbindung, wenn das Modul Banken aktiv ist, ein Konto an der Rechnung oder in den Rechnungseinstellungen hinterlegt ist, die Zahlungsart Überweisung oder leer ist und keine Lastschrift läuft. |
| EPC-QR-Code (GiroCode) mit dem Gesamtbetrag | Druckt rechts neben der Bankverbindung einen QR-Code für Banking-Apps über den Gesamtbetrag einschließlich Zinsen und Gebühren, mit der Rechnungsnummer als Verwendungszweck. Nur in Euro und nur, wenn die Bankverbindung gedruckt wird. |
| Freitext in der Fußzeile | Text über der Fußzeile jeder Seite, mit denselben Platzhaltern wie bei Rechnungen. Leer = der Freitext der Rechnungen. |
| Wasserzeichen | Text, der schräg über jede Seite gedruckt wird, z. B. „KOPIE“. Leer = keines. |

### Spalten der Tabellen

Unter den Optionen stellen Sie für jede Spalte der Rechnungstabelle und der Aufstellung die Breite in mm und die Bezeichnung je Kundensprache ein. Leere Felder behalten die bisherigen Werte.

| Einstellung | Was genau passiert |
| --- | --- |
| Breite (mm) | Gilt für alle Sprachen. Leer = Standardbreite, sie steht grau im Feld. Spalten mit „Rest“ oder 0 teilen sich den restlichen Platz der Seite, mindestens 10 mm je Spalte. Sind alle Spalten zusammen breiter als die Seite, oder hat keine „Rest“, werden alle Breiten im Verhältnis auf die Seitenbreite gebracht: Die Tabelle ist immer so breit wie die Seite. Ausgeblendete Spalten geben ihren Platz an die Spalte „Rest“ ab. |
| Sprache | Wählt die Kundensprache, deren Bezeichnungen Sie bearbeiten. Darunter stehen die Sprachen, die schon eigene Bezeichnungen haben, als Links. |
| Eigene Bezeichnung | Ersetzt die Standardbezeichnung der Spalte in PDFs für Kunden dieser Sprache. Leer = Standardbezeichnung, sie steht links und grau im Feld. Hat eine Sprache keine eigenen Bezeichnungen, gelten die derselben Sprache eines anderen Landes (de_AT nutzt de_DE), sonst die Standardbezeichnungen. Sind alle Felder einer Sprache leer, wird sie aus der Liste entfernt. |

| Tabelle | Spalte | Standardbreite bei A4 mit 10 mm Rand |
| --- | --- | --- |
| Rechnung | Rechnung | Rest (bei allen Spalten 30 mm) |
| Rechnung | Rechnungsdatum, Fälligkeit, Verzugstage | je 26 mm |
| Rechnung | Betrag, Bereits bezahlt | je 27 mm |
| Rechnung | Offen | 28 mm |
| Aufstellung | Datum | 49 mm |
| Aufstellung | Beschreibung | Rest |
| Aufstellung | Betrag | 27 mm |

Die Spaltenbezeichnungen sind unabhängig von den Texten im Reiter „PDF-Texte“: Dort stehen Überschrift, Einleitung und Schluss, hier nur die Köpfe der Tabellen.

### Aufbau des PDFs

1. **Kopf** wie Sponge: Logo links, rechts die Überschrift der Stufe, darunter Rechnungsnummer, Kundenreferenz, Datum der Mahnung, Rechnungsdatum, Fälligkeit und Kundennummer.
2. **Adressen** wie Sponge: Absenderrahmen mit dem internen Rechnungskontakt, Empfängerrahmen mit dem externen Rechnungskontakt der Rechnung, sonst dem Kunden.
3. **Einleitung** der Stufe.
4. **Rechnungstabelle**: Rechnung, Rechnungsdatum, Fälligkeit, Verzugstage, Betrag, bereits bezahlt, offen. Bei Zahlungsplänen steht die gemahnte Rate darunter.
5. **Aufstellung** der Zinszeiträume (Betrag, Tage, Satz) und der Mahngebühren je Mahnung mit Datum.
6. **Gesamtblock**: offener Betrag, Verzugszinsen, Mahngebühren, zu zahlender Gesamtbetrag.
7. **Schluss** der Stufe, dann Bankverbindung und QR-Code. Passt das nicht mehr auf die Seite, beginnt eine neue.
8. **Fußzeile** auf jeder Seite wie bei Rechnungen.

Das PDF wird nie zum Hauptdokument der Rechnung, das Rechnungs-PDF bleibt unverändert.

## Reiter „PDF-Texte“

Hier schreiben Sie je Mahnstufe und Sprache die Überschrift, die Einleitung und den Schluss des PDFs. Firmen und Privatkunden erhalten denselben Text.

### Texte des PDF (Textquelle je Stufe)

| Auswahl | Was genau passiert |
| --- | --- |
| Eigene PDF-Texte der Stufe | Das PDF nimmt die unten gespeicherten Texte dieser Stufe. |
| Betreff und Text der E-Mail-Vorlage | Das PDF nimmt die E-Mail-Vorlage der Stufe in der Sprache des Kunden: Der Betreff wird zur Überschrift, der Text zur Einleitung, ein Schluss entfällt. So stimmen E-Mail und Brief überein. Wird keine Vorlage gefunden, gelten die eigenen Texte. |

### Texte anlegen und bearbeiten

1. **Mahnstufe** wählen.
2. **Sprache** wählen, z. B. Deutsch (de_DE), oder „Alle Sprachen“ für einen Text, der für jede Sprache ohne eigenen Text gilt.
3. **Überschrift** eintragen. Leer = der Name der Stufe.
4. **Einleitung** (vor der Rechnungstabelle) und **Schluss** (nach dem Gesamtbetrag) im WYSIWYG-Editor schreiben: Schriftart, Größe, Fett, Kursiv, Farbe, Listen, Ausrichtung. Der Editor erscheint, wenn das Dolibarr-Modul „WYSIWYG-Editor“ aktiv ist, sonst ein einfaches Textfeld mit Hinweis.
5. **Speichern.** Gibt es für dieselbe Stufe und Sprache schon Texte, werden sie ersetzt.

Die Tabelle „PDF-Texte“ darunter listet alle gespeicherten Texte mit Stufe, Sprache und Überschrift. Der Stift lädt einen Text ins Formular, der Mülleimer löscht ihn sofort.

Im PDF kennt TCPDF nur die für PDFs eingebauten Schriften. Exotische Schriftarten aus dem Editor werden durch eine Standardschrift ersetzt, Größe, Fett und Farbe bleiben.

### Welcher Text wird gedruckt?

Die Sprache ist die Sprache des Kunden (Kundenkarte), ohne Kundensprache die Sprache des Benutzers, der druckt, oder die der E-Mail. Gesucht wird in dieser Reihenfolge:

1. Text der Stufe in genau dieser Sprache, z. B. de_DE.
2. Text derselben Sprache eines anderen Landes, z. B. de_AT oder de_CH.
3. Text „Alle Sprachen“.
4. Die Standardtexte des Moduls in dieser Sprache (Deutsch, Englisch, Französisch).

### Platzhalter

Alle Platzhalter werden beim Erzeugen ersetzt, in Überschrift, Einleitung und Schluss.

| Platzhalter | Inhalt im PDF |
| --- | --- |
| `__MAHNUNG_LEVEL__` | Name der Stufe |
| `__MAHNUNG_DATE__` | Datum der Mahnstufe (Versand- oder Erfassungsdatum) |
| `__MAHNUNG_DAYS_LATE__` | Tage seit Fälligkeit |
| `__MAHNUNG_TOTAL_REMAIN__` | offener Rechnungsbetrag |
| `__MAHNUNG_PENALTIES__` | Verzugszinsen bis heute |
| `__MAHNUNG_FEES__` | Summe der Mahngebühren |
| `__MAHNUNG_TOTAL_WITH_PENALTIES__` | Gesamtbetrag mit Zinsen und Gebühren |
| `__MAHNUNG_PENALTIES_TEXT__` | Satz zu Zinsen und Gebühren, leer wenn nichts anfällt |
| `__MAHNUNG_INVOICES__` | bleibt im PDF leer, die Tabelle druckt das PDF selbst |
| `__REF__`, `__THIRDPARTY_NAME__`, `__MYCOMPANY_NAME__` und weitere | die üblichen Platzhalter der Rechnungen von Dolibarr |

## E-Mail-Vorlagen und Platzhalter

Die Mahn-E-Mails kommen aus Dolibarr-Vorlagen vom Typ „Mahnungen (Modul Mahnung)“ unter **Start > Einstellungen > E-Mails > E-Mail-Vorlagen**. Der Typ ist absichtlich nicht „Rechnung senden“: So kann der Erinnerungsjob von Dolibarr sie nie verwenden.

- **Bei der Aktivierung** legt das Modul drei Vorlagen in Deutsch, Englisch und Französisch an: „Mahnung - 1 Zahlungserinnerung“, „Mahnung - 2 Mahnung“ und „Mahnung - 3 Letzte Mahnung“.
- **Sprache:** Hat der Kunde eine Sprache, wird die Vorlage mit derselben Bezeichnung in dieser Sprache gesucht, dann in derselben Sprache eines anderen Landes, dann ohne Sprache, zuletzt die Vorlage der Stufe selbst. Ohne Kundensprache geht die Vorlage der Stufe hinaus.
- **Eigene Vorlage oder neue Sprache:** Vorlage mit dem Typ des Moduls und derselben Bezeichnung anlegen, dann im Reiter Einstellungen „Übernehmen“. Vorher wird sie nie versendet.
- **Dateien anhängen** in der Vorlage hängt das PDF jeder Rechnung der E-Mail an. Fehlt es, geht die E-Mail ohne hinaus und es erscheint eine Warnung, beim Job ein Fehler im Protokoll.
- **Text:** Ein reiner Text wird mit seinen Zeilenumbrüchen als HTML versendet. Absender ist die Absenderadresse der Vorlage, sonst die allgemeine Absenderadresse von Dolibarr. CC und BCC kommen aus der Vorlage.

| Platzhalter | Inhalt in der E-Mail |
| --- | --- |
| `__MAHNUNG_LEVEL__` | Name der versendeten Stufe |
| `__MAHNUNG_DATE__` | Datum des Versands |
| `__MAHNUNG_DAYS_LATE__` | Verzugstage der ältesten Rechnung der E-Mail |
| `__MAHNUNG_INVOICES__` | Tabelle der Rechnungen: Nummer, Fälligkeit, Verzugstage, Betrag, bezahlt, offen, bei Bedarf Zinsen und Gebühren. Mit Zahlungslink je Rechnung, wenn Online-Zahlung und Sicherheitsschlüssel eingerichtet sind. |
| `__MAHNUNG_TOTAL_REMAIN__` | offener Gesamtbetrag aller Rechnungen der E-Mail |
| `__MAHNUNG_PENALTIES__` | Verzugszinsen |
| `__MAHNUNG_FEES__` | Mahngebühren einschließlich der Gebühr dieser Stufe |
| `__MAHNUNG_TOTAL_WITH_PENALTIES__` | Gesamtbetrag mit Zinsen und Gebühren |
| `__MAHNUNG_PENALTIES_TEXT__` | ein fertiger Satz zu Zinsen und Gebühren, leer wenn nichts anfällt |

Die üblichen Platzhalter von Dolibarr wie `__REF__` oder `__ONLINE_PAYMENT_URL__` funktionieren auch. In einer E-Mail mit mehreren Rechnungen beschreiben aber nur die `__MAHNUNG_*__`-Platzhalter alle Rechnungen, die Beträge und Daten einer einzelnen Rechnung bleiben dort leer. Im normalen E-Mail-Formular einer Rechnung zeigen die Platzhalter die Werte der nächsten (oder letzten) Stufe.

## Automatischer Versand per geplantem Job

Der Job „Mahnungen für offene Kundenrechnungen versenden“ unter **Start > Admin-Tools > Geplante Jobs** läuft einmal am Tag und versendet alle fälligen Mahnstufen. Er ist nach der Installation deaktiviert. Ohne ihn geht nichts automatisch hinaus.

Bei jedem Lauf passiert Folgendes:

1. **Schutz vor doppelten Erinnerungen:** Ist der Dolibarr-eigene Job „Send email reminders on invoice due date“ aktiv, bricht der Job ohne Versand ab und meldet das. Auch der Versand von Hand ist dann gesperrt.
2. **Erster Lauf:** Das Datum des ersten Laufs wird gespeichert. Stufen, die schon vorher erreicht waren, versendet der Job nie. Sie stehen in der Arbeitsliste mit dem Hinweis „vor dem ersten Lauf des Jobs erreicht“ und werden von Hand versendet. So bekommt niemand am ersten Tag alle alten Mahnungen auf einmal.
3. **Auswahl:** alle Rechnungen, deren nächste Stufe heute oder früher fällig ist. Ein ausgefallener Tag wird so nachgeholt. Ausgelassen werden manuelle Stufen, Streitfälle, ausgeschlossene Kunden, laufende Lastschriften und Rechnungen mit Zahlungszusage bis zum zugesagten Tag.
4. **Versand:** je Rechnung eine E-Mail, oder eine je Kunde bei Stufen mit „Eine E-Mail pro Kunde“. Unmittelbar vor dem Versand wird erneut geprüft, ob diese Stufe inzwischen versendet wurde.
5. **Gedächtnis:** Nach dem Versand entsteht an jeder Rechnung der E-Mail ein Ereignis „Mahnstufe … per E-Mail versendet“ mit Empfänger, Betreff und Text. Damit ist die Stufe erreicht und ihre Gebühr gezählt.
6. **Protokoll:** Fehler (z. B. fehlendes Rechnungs-PDF) stehen in der Liste der geplanten Jobs. Kunden ohne E-Mail-Adresse erscheinen nur als Hinweis in der Ausgabe und werden gemahnt, sobald sie eine Adresse haben.

Damit der Job täglich läuft, müssen die geplanten Jobs von Dolibarr regelmäßig angestoßen werden, z. B. per System-Cron mit `scripts/cron/cron_run_jobs.php`. Der Benutzer, unter dem der Job läuft, braucht das Recht, alle Kunden zu sehen.

## Verwendung im Alltag

Gemahnt wird an drei Stellen: in der Arbeitsliste „Mahnungen“, in „Offene Posten“ und im Reiter „Mahnungen“ jeder Kundenrechnung. Lesen braucht das Recht „Mahnungen offener Rechnungen lesen“, alles was etwas verändert das Recht „Mahnungen versenden, Zahlungszusagen erfassen“.

### Rechnungen > Mahnungen (Arbeitsliste)

Eine Zeile je Kunde mit Rechnungen im Mahnkreislauf: Anzahl Rechnungen, gemahnter Betrag, Altersstruktur, erreichte Stufe, Zahlungszusage und nächste Mahnung. Strittige Rechnungen, ausgeschlossene Kunden, laufende Lastschriften und Rechnungen vor ihrer ersten Stufe stehen nicht darin. Verfügbare Rabatte und offene Gutschriften des Kunden werden als Warnung gezeigt, damit Sie sie vor dem Mahnen verrechnen. Auf der Startseite zeigt eine Kachel die Zahl der zu mahnenden Kunden.

| Massenaktion | Was genau passiert |
| --- | --- |
| Mahnung per E-Mail senden | Versendet für die ausgewählten Kunden alle fälligen Stufen, wie der Job: je Rechnung oder je Kunde, mit Ereignis und Gebühr. Manuelle Stufen werden ausgelassen. Die Abfrage nennt vorher Anzahl und Summe. |
| Eine E-Mail pro Kunde versenden | Wie oben, aber alle fälligen Rechnungen eines Kunden und einer Stufe in einer E-Mail, auch wenn die Stufe das nicht vorsieht. |
| Zahlungszusage | Erfasst für alle Rechnungen der Kunden eine Zusage mit Datum und Notiz. Bis einschließlich zu diesem Tag wird nicht gemahnt, danach geht es mit der nächsten Stufe weiter. |
| Kunden vom Mahnwesen ausschließen | Gibt den Kunden das Schlagwort „nie mahnen“ aus den Einstellungen, mit einem Ereignis am Kunden. Keine Rechnung wird mehr gemahnt, bis das Schlagwort entfernt wird. |

### Rechnungen > Kundenrechnungen > Offene Posten

Alle offenen Kundenrechnungen, eine Zeile je Rechnung, auch vor der ersten Stufe, mit Streitfall, von ausgeschlossenen Kunden und mit Lastschrift. Spalten: Nummer, Kunde, Rechnungsdatum (standardmäßig ausgeblendet), Fälligkeit, Tage seit Fälligkeit (negativ = noch nicht fällig), Betrag, offen, erreichte Stufe, nächste Mahnung, Zinsen und Gebühren Stand heute. Filter und Summen gelten für die ganze gefilterte Liste. Ein Klick auf die Nummer öffnet den Reiter Mahnungen der Rechnung.

**Massenaktion „Mahnungen drucken (PDF)“:** Auswählbar sind nur Rechnungen mit einer versendeten Stufe. Für jede wird das PDF ihrer aktuellen Stufe erzeugt und bei der Rechnung abgelegt, dann werden alle zu einer Datei zusammengefasst und heruntergeladen. Es entsteht keine neue Stufe und keine Gebühr, die Sprache ist je Kunde die Kundensprache.

### Reiter „Mahnungen“ einer Kundenrechnung

Oben stehen erreichte Stufe mit Datum, nächste Mahnung mit Datum und Art (automatisch, manuell, vor dem ersten Lauf, Job aus), die gemahnte Rate bei Zahlungsplänen, die Zahlungszusage, der Empfänger und Zinsen und Gebühren Stand heute. Wird die Rechnung nicht gemahnt, steht dort der Grund mit einem Link zur Abhilfe. Darunter die Aufstellung für den Abschluss und der Verlauf aller Ereignisse.

| Button | Was genau passiert |
| --- | --- |
| Mahnung per E-Mail senden | Nur aktiv, wenn die nächste Stufe fällig ist. Die Abfrage nennt Stufe, Empfänger und weitere Rechnungen derselben E-Mail. Danach: E-Mail mit Vorlage und Anhängen, Ereignis an jeder Rechnung, Gebühr der Stufe. |
| Mahnung drucken | Nichts fällig: erzeugt das PDF der aktuellen Stufe, legt es bei der Rechnung ab und öffnet es im neuen Tab. Keine neue Stufe, keine Gebühr, Zinsen bis heute, Datei mit dem Datum der Stufe. Nächste Stufe fällig: der Button wird ein Menü, siehe unten. Vor der ersten Stufe und ohne Fälligkeit ausgegraut. |
| Zahlungszusage | Datum, zugesagter Betrag (optional) und Notiz. Bis zu diesem Tag wird nicht gemahnt. Mit Betrag zeigt das Modul später, ob die Zusage eingehalten wurde. |
| Bereits versendete Mahnung erfassen | Für eine Mahnung außerhalb des Moduls (Brief, Telefon, von Hand): Stufe, Datum (heute oder früher) und Notiz. Nichts wird versendet. Die Stufe gilt als erreicht, ihre Gebühr zählt, es geht mit der nächsten Stufe weiter. |
| Telefonat erfassen | Ein Anruf erscheint im Verlauf und im Kalender. Die Stufe ändert sich nicht, keine Gebühr. |
| Rechnung über Zinsen und Gebühren erstellen | Nur wenn etwas anfällt, auch nach Zahlung. Sie wählen „Zinsen bis heute“ oder „bis zur letzten Mahnung“, beide mit Gesamtbetrag. Es entsteht ein Rechnungsentwurf mit einer Position je Zinszeitraum und je Mahnung, Dolibarr öffnet ihn. Danach verlangt das Modul für diese Rechnung keine weiteren Zinsen oder Gebühren. Löschen Sie den Entwurf, wird wieder gerechnet. |
| Streitfall eröffnen | Öffnet die Rechnungskarte zum Setzen des Streitfalls. Solange er offen ist, wird die Rechnung nicht gemahnt. |

### Drucken, wenn die nächste Stufe fällig ist

Ist die Frist der nächsten Stufe abgelaufen, zeigt „Mahnung drucken“ ein Menü. Ist sie noch nicht abgelaufen, erscheint keine Auswahl.

| Eintrag | Was genau passiert |
| --- | --- |
| Aktuelle Stufe drucken (Name) | Wie oben: PDF der bisherigen Stufe, keine neue Stufe, keine Gebühr. |
| Name erfassen und drucken | Die nächste Stufe wird mit Datum heute als „Per Post (gedruckt)“ erfasst, wie „Bereits versendete Mahnung erfassen“, ihre Gebühr zählt. Dann öffnet ihr PDF im neuen Tab, Dateiname mit dem heutigen Datum. Den Reiter laden Sie danach neu, um die neue Stufe zu sehen. |

Wurde noch keine Stufe versendet, die erste aber ist fällig, gibt es nur den Eintrag „erfassen und drucken“. Ein erneutes Laden des neuen Tabs erfasst keine zweite Stufe, weil die nächste dann noch nicht fällig ist.

### Rechnungen > Mahnungen > Statistik

Versendete Mahnungen und gemahnte Rechnungen eines Jahres nach Monat und nach Stufe. Dazu: wie viele innerhalb von 30 Tagen nach einer Mahnung bezahlt wurden und wie viele Tage es von der ersten Mahnung bis zur vollständigen Zahlung im Schnitt dauerte.

## Rechenregeln

Gebühren zählen je versendeter Mahnung, Zinsen laufen Tag für Tag auf den fälligen, noch nicht bezahlten Betrag.

### Mahngebühren

- Jede versendete oder erfasste Mahnung einer Rechnung addiert die Gebühr ihrer Stufe, Firmen- oder Privatgebühr je nach Kunde.
- Fasst eine E-Mail mehrere Rechnungen zusammen, fällt die Gebühr für jede Rechnung an.
- Telefonate, Zahlungszusagen und das bloße Drucken der aktuellen Stufe kosten nichts.
- Kunden mit dem Schlagwort „keine Gebühren“ zahlen keine Mahngebühren.

### Verzugszinsen

Kunden mit dem Schlagwort „keine Zinsen“ zahlen keine Verzugszinsen. Für alle anderen wird je Zeitraum mit gleichem offenem Betrag gerechnet und gerundet:

**Zinsen = offener Betrag × Jahreszinssatz / 100 × Tage / 365**

- **Beginn:** das Fälligkeitsdatum, sobald die Stufe aus „Verzugszinsen ab Mahnstufe“ versendet ist, dann rückwirkend.
- **Teilzahlungen** senken den Betrag ab ihrem Datum und beginnen einen neuen Zeitraum. Als Zahlung zählen auch verrechnete Gutschriften und Anzahlungen, mit dem Datum ihres Rabatts.
- **Ende:** die vollständige Zahlung. Davor laufen sie bis heute, in E-Mail und PDF bis zum Erzeugungstag.
- **Beispiel:** 1.000,00 offen, 9,12 % p. a., 30 Tage = 1.000,00 × 0,0912 × 30 / 365 = 7,50.
- **Zahlungspläne** (Modul Payment schedules): jede Rate wird ab ihrem eigenen Datum fällig und gemahnt. Ein Sicherheitseinbehalt wird ab seinem eigenen Datum fällig.
- **Fremdwährung:** Zinsen und Gebühren werden zum Kurs der Rechnung umgerechnet.

### Abschluss mit der Gebührenrechnung

Die Rechnung über Zinsen und Gebühren ist der Abschluss. Sie enthält eine Position je Zinszeitraum und je Mahnung, Zinsen bis heute oder bis zur letzten Mahnung. Danach verlangt das Modul für die Ursprungsrechnung nichts mehr, auch nicht in E-Mail und PDF, und die Gebührenrechnung selbst trägt keine Zinsen. Wird ihr Entwurf gelöscht, rechnet das Modul wieder.

**Rechtlicher Hinweis (keine Rechtsberatung):** Gegenüber Verbrauchern sind pauschale Mahngebühren nur in Höhe der tatsächlichen Kosten zulässig, und die erste Mahnung, die den Verzug erst begründet, ist in der Regel kostenfrei. Lassen Sie Ihre Beträge von Steuerberater oder Anwalt prüfen.

## Häufige Fragen und Fehlersuche

| Problem | Ursache und Lösung |
| --- | --- |
| Nach einem Update fehlen PDF-Reiter, Texte oder es erscheinen SQL-Fehler | Das Modul wurde nicht neu aktiviert. Modul deaktivieren und wieder aktivieren: Erst dann werden neue Tabellen und Spalten angelegt. Einstellungen und Verlauf bleiben erhalten. |
| Es wird nichts automatisch versendet | Job „Mahnungen für offene Kundenrechnungen versenden“ ist aus, der System-Cron läuft nicht, oder die Stufe ist manuell bzw. vor dem ersten Lauf erreicht. |
| Meldung „Der geplante Job … ist aktiv“ | Der Erinnerungsjob von Dolibarr läuft. Deaktivieren, sonst ist der Versand gesperrt. |
| Eine Rechnung wird nicht gemahnt | Der Reiter Mahnungen nennt den Grund: Streitfall, ausgeschlossener Kunde, laufende Lastschrift, bezahlt oder keine Stufe eingerichtet. |
| „Mahnung drucken“ ist ausgegraut | Es wurde noch keine Stufe versendet und die erste ist nicht fällig, oder Ihnen fehlt das Recht „Mahnungen versenden“. |
| E-Mail ohne Rechnungs-PDF | Die Rechnung hat kein erzeugtes PDF. Rechnungs-PDF erzeugen und erneut senden. |
| „Vorlage nicht gefunden“ | Die Vorlage der Stufe wurde gelöscht oder deaktiviert, oder das Modul ist aus. Im Reiter Einstellungen eine Vorlage des Moduls wählen. |
| Falsche Sprache im PDF | Die Sprache kommt von der Kundenkarte. Ohne Kundensprache gilt die Sprache des Benutzers. Prüfen Sie auch, ob für die Sprache ein Text existiert. |
| Schrift im PDF anders als im Editor | Das PDF kennt nur die eingebauten Schriften, andere werden ersetzt. Größe, Fett und Farbe bleiben. |
| Kein QR-Code | Option aus, Bankverbindung ausgeblendet, kein Bankkonto, Zahlungsart nicht Überweisung, laufende Lastschrift oder nicht in Euro. |
| Zinsen fehlen | Kein Zinssatz eingetragen, die Stufe aus „Verzugszinsen ab“ noch nicht versendet, Kunde mit Schlagwort „keine Zinsen“, oder die Gebührenrechnung existiert schon. |
| Gebühren fehlen | Die Stufe hat für diese Kundenart (Firma/Privat) keine Gebühr, der Kunde hat das Schlagwort „keine Gebühren“, oder die Gebührenrechnung existiert schon. |
| Schlagwörter fehlen nach dem Aktivieren | Das Modul Kategorien war beim Aktivieren aus. Kategorien aktivieren, dann Mahnung deaktivieren und wieder aktivieren. Oder ein Feld war schon gefüllt: Dann legt Mahnung dafür nichts an. |
| Kunde wird trotz Schlagwort berechnet bzw. gemahnt | In den Einstellungen ist ein anderes Schlagwort gewählt als das am Kunden. Feld in den Einstellungen und Schlagwort auf der Kundenkarte vergleichen. |
| Kunde als Privat statt Firma | USt-IdNr. eintragen oder „Art des Geschäftspartners“ auf der Kundenkarte setzen. |
| Eine Mahnung ungewollt erfasst | Das Ereignis im Verlauf des Reiters öffnen und im Kalender löschen. Die Stufe und ihre Gebühr gelten dann als nicht versendet. |
