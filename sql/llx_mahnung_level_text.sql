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
-- Texts of the PDF of the reminders, by level and language


CREATE TABLE llx_mahnung_level_text(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_level integer NOT NULL,					-- llx_mahnung_level
	lang varchar(6) DEFAULT '' NOT NULL,		-- language of the customer (de_DE), '' = all the languages without their own texts
	title varchar(255),							-- title of the document, empty = label of the level
	intro text,									-- text before the invoice, with the substitution keys
	closing text								-- text after the total
) ENGINE=innodb;
