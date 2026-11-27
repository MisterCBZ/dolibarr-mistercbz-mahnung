-- Copyright (C) 2026		Maxime DION				<m.dion@guiltek.fr>
-- Copyright (C) 2026		Christoph Sareng		<doli@vssi.de>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.
--
-- Levels of the reminders of the module Reminders (mahnung)


CREATE TABLE llx_mahnung_level(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	label varchar(128) NOT NULL,
	nbdays integer NOT NULL,						-- days after the due date, negative = before
	fk_c_type_contact integer DEFAULT 0 NOT NULL,	-- external contact type of the invoice (llx_c_type_contact), 0 = email of the thirdparty
	percustomer tinyint DEFAULT 0 NOT NULL,			-- 1 = one email per customer with all its invoices due at this level
	byhand tinyint DEFAULT 0 NOT NULL,				-- 1 = never sent by the job: the reminder waits to be checked and sent by a user
	joinnotice tinyint DEFAULT 0 NOT NULL,			-- 1 = the formal notice of the customer (PDF) is attached to the email
	fk_email_template integer NOT NULL,				-- llx_c_email_templates (type facture_send), its label finds the version in the customer language
	fee double(24,8) DEFAULT 0 NOT NULL,			-- dunning fee of this level for a company, added to the fees of the levels sent before
	fee_private double(24,8) DEFAULT 0 NOT NULL,	-- dunning fee of this level for a private customer (not a company)
	pdf_textsource tinyint DEFAULT 0 NOT NULL,		-- texts of the PDF of the level: 0 = its own texts (llx_mahnung_level_text), 1 = the email template
	active tinyint DEFAULT 1 NOT NULL
) ENGINE=innodb;

-- Columns added after the version 1.0.0, for a table created before (the error of a column already there is ignored)
ALTER TABLE llx_mahnung_level ADD COLUMN joinnotice tinyint DEFAULT 0 NOT NULL;
ALTER TABLE llx_mahnung_level ADD COLUMN fee double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_mahnung_level ADD COLUMN fee_private double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_mahnung_level ADD COLUMN pdf_textsource tinyint DEFAULT 0 NOT NULL;
