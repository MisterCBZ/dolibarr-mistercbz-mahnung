# CHANGELOG MODULE MAHNUNG FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

Project: https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung

Fork initiated by Christoph Sareng <doli@vssi.de> of the module Relances (technical name `dunning`) 1.7.0 by Maxime DION, Guiltek: https://github.com/guiltekmdion/dolibarr-relances.
The history of the original module is kept in [docs/original-relances/ChangeLog.md](docs/original-relances/ChangeLog.md).

## 1.1.11

- The installation zip of the current version is in the folder release of the project, linked from the README (not in the zip itself).

## 1.1.10

- README: link to the current release and its zip. First release since 1.0.10, with all the changes of 1.1.0 to 1.1.9.

## 1.1.9

- New: the setting "customers without interest nor fees" is replaced by two tags, "no fees" and "no interest": a customer with both owes neither. Customers of a tag are reminded as usual.
- New: the activation of the module fills the empty settings of the tags (never remind, no fees, no interest) with the customer tags "Mahnung: nie mahnen", "Mahnung: keine Gebühren", "Mahnung: keine Zinsen" (in English "Dunning: never", "Dunning: no fees", "Dunning: no interest" when the default language is not German), found by their German or English name or created, when the module Categories is enabled. Enabled later: disable and enable the module again.
- Guide: section on the tags.

## 1.1.8

- Fix: the links of the description of the module (tab About, list of the modules) to INSTALL.md, docs/ANLEITUNG.md, the ChangeLog and the original documentation open them in the tab Guide of the setup; other files of the module open at their URL.

## 1.1.7

- Guide: the columns of the tables of the PDF (widths, titles by language, default widths).

## 1.1.6

- PDF model: width in mm and title by language of the customer of each column of the tables (invoice and detail of the penalties), in the tab "PDF model". Empty = the default width and title as before; a language without its own titles uses the same language of another country, else the default titles.

## 1.1.5

- Guide of all the settings and of the use (German, docs/ANLEITUNG.md, now in the zip): menu Billing > Reminders > Guide, and the tab Guide of the setup.

## 1.1.4

- Print a reminder: when the next level is due, the button becomes a menu "Print the current level" / "Record <level> and print": the level is recorded as sent by post (with its fee), then its PDF opens in a new tab. Not due: the button prints the current level, as before.

## 1.1.3

- PDF texts: always the WYSIWYG editor (toolbar of the emailings: font, size, bold, colours) when the module of the editor is enabled, else a hint.

## 1.1.2

- New: PDF of the reminder of an invoice (model `mahnungsponge`, a clone of the invoice model sponge of Dolibarr 24): head, addresses and footer of sponge, title and texts of the level, the invoice, the periods of interest and the dunning fees, the total to pay, the bank account and optionally an EPC QR code (GiroCode) with the total. Stored in the documents of the invoice as `<date of the level>_<invoice>_<level>.pdf`, never as the main document of the invoice.
- New: button "Print reminder" in the tab Reminders of an invoice: the PDF of the last level sent, opened in a new tab, without new level or fee; disabled before the first level. Mass action "Print reminders" in the open items: one PDF of all the invoices selected.
- New: PDF attachment of a level "Reminder of each invoice + invoice": the PDF is generated when the email is sent (with the fee of this level) and attached with the invoice.
- New: setup tab "PDF model": models enabled and default, preview, options (hide the invoice date, the days late, the amount paid, the detail of the penalties, the bank account; EPC QR code; free text of the footer; watermark). The logo, the frames, the fonts and the colours are those of the setup of the PDF of Dolibarr.
- New: setup tab "PDF texts": title, introduction and closing per level and language of the customer (same language of another country, then all languages, then default texts), same text for companies and private customers, or the subject and content of the email template of the level. Key `__MAHNUNG_DATE__` (date of the reminder).
- Database: table `llx_mahnung_level_text`, column `pdf_textsource` of `llx_mahnung_level`: deactivate the module before the update, activate it again after.

## 1.0.10

- Fix: the line of a period of interest of the invoice of the penalties lost its rate (6 parameters, the translation takes 5): the period is one parameter.
- Checks of phpcs and phan: SQL parameters sanitized in the query, types of the closures, no function call in a loop test.
- Test of the descriptor for the fork; title of the GitHub release.

## 1.0.9

- Link to the project of the fork, https://github.com/MisterCBZ/dolibarr-mistercbz-mahnung (editor URL of the module, README, ChangeLog), the references to Relances kept.

## 1.0.8

- Module id 230810 (was 554100), permissions 230811 and 230812: deactivate the module before the update, activate it again after, then give the permissions to the users again.

## 1.0.7

- Open items: column of the date of the invoice, hidden by default.

## 1.0.6

- The list of the unpaid invoices is named "Offene Posten" (German) / "Open items" (English).

## 1.0.5

- New list "Unpaid invoices with dunning level" in the left menu Billing > Customer invoices: all the unpaid invoices, one line each, with the due date, the days since it, the level reached, the next level and the interest and fees as of today; filters by ref, customer, level, late only, amount and sales representative; columns to choose and sort.

## 1.0.4

- Christoph Sareng named as the initiator of the fork (editor of the module, copyright headers, README), the references to Relances and its author kept.

## 1.0.3

- Fix: SQL error (one parenthesis too many) in the reading of the credit notes and deposits used, on the tab of the invoices and the list of the reminders.

## 1.0.2

- Late interest day by day on what is due and not paid yet: a partial payment lowers it from its date, the full payment stops it (payments, credit notes and deposits used, the installments of a payment schedule and the retained warranty at their own dates).
- The interest level of the setup counts every reminder sent of the invoice (all installments).
- The reminders announce the fees and the interest accrued to date, to be invoiced separately at the closing.
- Invoice of the penalties at the closing of the dunning, also once the invoice is paid: one line by period of interest and one line by reminder with a fee, the interest up to the date of the invoice or up to the last reminder (chosen when creating it).
- Tab of the invoice: detail of the interest and the fees, with the totals up to today and up to the last reminder.

## 1.0.1

- New module: technical name `mahnung` (folder `htdocs/custom/mahnung`, module id 554100, table `llx_mahnung_level`, constants `MAHNUNG_*`, keys `__MAHNUNG_*__`), so it can be installed next to Relances.
- Dunning fees by level, one for companies and one for private customers (columns `fee` and `fee_private` of the levels). They add up: each reminder sent (or recorded by hand) adds the fee of its level, on all the installments; the fee of the level being sent is in its email and formal notice. New key `__MAHNUNG_FEES__`.
- Late interest from a level chosen in the setup (`MAHNUNG_INTEREST_LEVEL`), counted from the due date once the level is reached; from the due date whatever the level when none is chosen.
- Late interest for private customers too, with an optional rate of their own (`MAHNUNG_PENALTY_RATE_PRIVATE`, empty = the rate of the companies).
- The French fixed recovery indemnity (40 €, article L441-10) is removed, with the key `__DUNNING_INDEMNITY__` and the references to French law.
- The invoice of the penalties: one line of interest and one line of dunning fees, without VAT.
- German translation (`de_DE`) and German email templates ("Mahnung - 1 Zahlungserinnerung", "Mahnung - 2 Mahnung", "Mahnung - 3 Letzte Mahnung"), French and English kept.
