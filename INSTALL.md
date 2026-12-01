# Installationsanleitung: Modul Mahnung für Dolibarr

Projekt: <https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung>

## 1. Voraussetzungen

- **Dolibarr** 24.0 oder neuer.
- **PHP** 8.1 oder neuer.
- **Datenbank:** MySQL/MariaDB oder PostgreSQL.
- **Aktive Dolibarr-Module:** Kundenrechnungen, Geplante Jobs (Cron) und Kalender/Agenda. Für die Ausnahmeliste der Kunden zusätzlich Kategorien.
- **E-Mail-Versand:** Er muss in Dolibarr eingerichtet sein (Start > Einstellungen > E-Mails), sonst können keine Mahnungen verschickt werden.

**Tipp:** Installieren Sie das Modul zuerst in einer Testinstanz oder machen Sie vorher eine Datensicherung von Datenbank und `documents`-Ordner.

## 2. Herunterladen

Laden Sie auf der [Release-Seite](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/releases) die Datei **`module_mahnung-<Version>.zip`** herunter.

Nehmen Sie **nicht** „Source code (zip)“. Dieses Archiv hat nicht den Aufbau, den Dolibarr zum Installieren erwartet.

## 3. Installieren

**Variante A: über die Oberfläche (empfohlen)**

1. Als Administrator anmelden.
2. **Start > Einstellungen > Module/Anwendungen** öffnen, oben den Reiter **Externes Modul installieren** wählen.
3. Die Datei `module_mahnung-<Version>.zip` auswählen und hochladen.

Meldet Dolibarr, dass das Hochladen nicht erlaubt ist, muss in `conf/conf.php` der Ordner für externe Module freigeschaltet sein:

```php
$dolibarr_main_url_root_alt = '/custom';
$dolibarr_main_document_root_alt = '/pfad/zu/dolibarr/htdocs/custom';
```

**Variante B: von Hand auf dem Server**

1. Das ZIP entpacken. Es enthält einen Ordner `mahnung`.
2. Diesen Ordner nach `htdocs/custom/` kopieren. Danach gibt es `htdocs/custom/mahnung/core/modules/modMahnung.class.php`.
3. Den Webserver-Benutzer als Eigentümer setzen, z. B. `chown -R www-data:www-data htdocs/custom/mahnung`.

## 4. Aktivieren und Rechte vergeben

1. Unter **Start > Einstellungen > Module/Anwendungen** das Modul **Mahnung** (Bereich Finanzen) suchen und aktivieren.
   - Dabei legt das Modul seine Tabelle, drei Mahnstufen (zunächst ohne Gebühren), die E-Mail-Vorlagen in Deutsch, Englisch und Französisch sowie einen geplanten Job an.
2. Unter **Benutzer & Gruppen** den Benutzern oder Gruppen die Rechte geben:
   - **Mahnungen offener Rechnungen lesen**
   - **Mahnungen versenden, Zahlungszusagen erfassen**

Administratoren haben automatisch alle Rechte.

## 5. Einrichten

Unter **Start > Einstellungen > Module > Mahnung** (Zahnrad-Symbol beim Modul):

1. **Zinssätze:**
   - **Jahreszinssatz Verzugszinsen, Firmenkunden (%)**: z. B. Basiszinssatz + 9 Prozentpunkte. Leer = keine Zinsen.
   - **Jahreszinssatz Verzugszinsen, Privatkunden (%)**: z. B. Basiszinssatz + 5 Prozentpunkte. Leer = Satz der Firmenkunden.
   - Der Basiszinssatz ändert sich zum 1. Januar und 1. Juli und muss von Hand angepasst werden.
2. **Verzugszinsen ab Mahnstufe:** die Stufe, ab der Zinsen verlangt werden. Sie werden dann rückwirkend ab Fälligkeit berechnet.
3. **Mahnstufen:** für jede Stufe Tage nach Fälligkeit, Bezeichnung, Empfänger, E-Mail-Vorlage, PDF-Anhang, **Gebühr Firmen** und **Gebühr Privat**. Die Gebühren werden über die Stufen addiert.
4. **Schlagwörter (optional, Modul Kategorien):** „nie mahnen“, „keine Gebühren“, „keine Zinsen“. Mahnung legt sie beim Aktivieren an und trägt sie ein, wenn die Felder leer sind. War das Modul Kategorien beim Aktivieren aus: zuerst Kategorien aktivieren, dann Mahnung deaktivieren und wieder aktivieren. Ausführlich in der Anleitung (Rechnungen > Mahnungen > Anleitung).
5. **PDF (optional):** im Reiter **„PDF-Vorlage“** die Optionen der Vorlage und die Vorschau, im Reiter **„PDF-Texte“** die Texte je Mahnstufe und Sprache. Soll das PDF mit der E-Mail hinausgehen, in der Mahnstufe unter „PDF anhängen“ „Mahnschreiben je Rechnung + Rechnung“ wählen.
6. **E-Mail-Vorlagen** prüfen und an Ihr Unternehmen anpassen: Start > Einstellungen > E-Mails > E-Mail-Vorlagen, Typ „Mahnungen (Modul Mahnung)“.

**Firma oder Privat:** Das Modul übernimmt die Einstufung von Dolibarr. Kunden mit USt-IdNr. gelten als Firma. Sonst entscheidet das Feld **„Art des Geschäftspartners“** auf der Kundenkarte, z. B. „Privatperson“ oder eine Unternehmensgröße. Pflegen Sie dieses Feld bei allen Kunden.

## 6. Automatischen Versand einschalten (optional)

1. **Start > Admin-Tools > Geplante Jobs** öffnen.
2. Den Job **„Mahnungen für offene Kundenrechnungen versenden“** aktivieren.
3. Den Dolibarr-eigenen Job **„Send email reminders on invoice due date“** (`sendEmailsRemindersOnInvoiceDueDate`) **deaktiviert lassen**. Sonst gehen Erinnerungen doppelt hinaus.
4. Dafür sorgen, dass die geplanten Jobs regelmäßig laufen, z. B. per System-Cron mit `scripts/cron/cron_run_jobs.php`. Siehe die Dolibarr-Dokumentation zu geplanten Jobs.

Ohne aktiven Job wird nichts automatisch versendet. Mahnungen gehen dann nur von Hand hinaus, aus der Liste unter Rechnungen > Mahnungen oder aus dem Reiter „Mahnungen“ einer Rechnung. Stufen, die als „manuell“ markiert sind (z. B. die letzte Mahnung), versendet der Job nie.

## 7. Wo finde ich was?

- **Rechnungen > Mahnungen > Anleitung** (und Reiter „Anleitung“ in den Einstellungen): ausführliche Anleitung zu allen Einstellungen und zur Bedienung, auch als [docs/ANLEITUNG.md](docs/ANLEITUNG.md).
- **Rechnungen > Mahnungen:** Arbeitsliste der zu mahnenden Kunden, mit Massenversand.
- **Rechnungen > Kundenrechnungen > Offene Posten:** alle offenen Rechnungen mit Mahnstufe und Tagen seit Fälligkeit.
- **Reiter „Mahnungen“ auf jeder Kundenrechnung:** Stand, nächste Stufe, Verlauf, Aufstellung von Zinsen und Gebühren, Button „Mahnung drucken“ (PDF der aktuellen Stufe). Dort wird auch zum Abschluss die **Gebührenrechnung** erstellt.
- **Rechnungen > Mahnungen > Statistik:** Auswertung der versendeten Mahnungen.

## 8. Update auf eine neue Version

1. Das Modul unter Start > Einstellungen > Module **deaktivieren**.
2. Den Ordner `htdocs/custom/mahnung` durch den Inhalt des neuen ZIPs ersetzen. Alternativ das neue ZIP über „Externes Modul installieren“ hochladen, nachdem Sie den alten Ordner gelöscht haben.
3. Das Modul wieder **aktivieren**.

Einstellungen, Mahnstufen, Vorlagen und der Mahnverlauf bleiben erhalten, sie liegen in der Datenbank. Was sich geändert hat, steht in der [ChangeLog.md](ChangeLog.md). Ein Update von einer Version vor 1.0.8 (Modulnummer 554100) erfordert danach eine neue Vergabe der Rechte.

## 9. Deinstallieren

1. Das Modul **deaktivieren**.
2. Den Ordner `htdocs/custom/mahnung` löschen.

Die Tabelle `llx_mahnung_level`, die Einstellungen `MAHNUNG_*` und die Ereignisse im Kalender bleiben in der Datenbank. Wer sie nicht mehr braucht, entfernt sie von Hand.

## 10. Probleme?

- **Menüpunkt fehlt:** Modul deaktivieren und wieder aktivieren. Menüeinträge legt Dolibarr nur beim Aktivieren an.
- **Fehlermeldung, z. B. SQL-Fehler:** Unter Start > Einstellungen > Module das Modul **Debug-Logs** (Syslog) aktivieren. Die vollständige Meldung steht dann in `documents/dolibarr.log`.
- **Keine E-Mails:** E-Mail-Einstellungen von Dolibarr prüfen, ebenso eine E-Mail-Adresse beim Kunden bzw. beim gewählten Kontakttyp.
- **Fehler melden:** als Issue im [Projekt](https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung/issues), mit Dolibarr- und PHP-Version und dem Auszug aus `dolibarr.log`.

**Nebeneinander mit dem Original:** Das Modul kann neben dem Original „Relances“ (Guiltek) installiert sein, weil Name und Nummer verschieden sind. Aktivieren Sie aber nicht beide gleichzeitig, sonst werden Kunden doppelt gemahnt.
