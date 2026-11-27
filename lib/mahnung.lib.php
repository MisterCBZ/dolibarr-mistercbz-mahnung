<?php
/* Copyright (C) 2026		Maxime DION				<m.dion@guiltek.fr>
 * Copyright (C) 2026		Christoph Sareng		<doli@vssi.de>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

/**
 * \file    mahnung/lib/mahnung.lib.php
 * \ingroup mahnung
 * \brief   Library files with common functions for Mahnung
 */

/**
 * Prepare admin pages header
 *
 * @return array<array{string,string,string}>
 */
function mahnungAdminPrepareHead()
{
	global $langs, $conf;

	// global $db;
	// $extrafields = new ExtraFields($db);
	// $extrafields->fetch_name_optionals_label('myobject');

	$langs->load("mahnung@mahnung");

	$h = 0;
	$head = array();

	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/setup.php", 1));
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/pdf.php", 1));
	$head[$h][1] = $langs->trans("MahnungPdfSetup");
	$head[$h][2] = 'pdf';
	$h++;

	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/pdftexts.php", 1));
	$head[$h][1] = $langs->trans("MahnungPdfTexts");
	$head[$h][2] = 'pdftexts';
	$h++;

	/*
	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/myobject_extrafields.php", 1));
	$head[$h][1] = $langs->trans("ExtraFields");
	$nbExtrafields = (isset($extrafields->attributes['myobject']['label']) && is_countable($extrafields->attributes['myobject']['label'])) ? count($extrafields->attributes['myobject']['label']) : 0;
	if ($nbExtrafields > 0) {
		$head[$h][1] .= '<span class="badge marginleftonlyshort">' . $nbExtrafields . '</span>';
	}
	$head[$h][2] = 'myobject_extrafields';
	$h++;

	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/myobjectline_extrafields.php", 1));
	$head[$h][1] = $langs->trans("ExtraFieldsLines");
	$nbExtrafields = (isset($extrafields->attributes['myobjectline']['label']) && is_countable($extrafields->attributes['myobjectline']['label'])) ? count($extrafields->attributes['myobject']['label']) : 0;
	if ($nbExtrafields > 0) {
		$head[$h][1] .= '<span class="badge marginleftonlyshort">' . $nbExtrafields . '</span>';
	}
	$head[$h][2] = 'myobject_extrafieldsline';
	$h++;
	*/

	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/guide.php", 1));
	$head[$h][1] = $langs->trans("MahnungGuide");
	$head[$h][2] = 'guide';
	$h++;

	$head[$h][0] = dolBuildUrl(dol_buildpath("/mahnung/admin/about.php", 1));
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@mahnung:/mahnung/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@mahnung:/mahnung/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'mahnung@mahnung');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'mahnung@mahnung', 'remove');

	return $head;
}

/**
 * Guide of the settings and of the use of the module (docs/ANLEITUNG.md, in German) as HTML
 *
 * @return	string	HTML of the guide, empty if the file is missing
 */
function mahnungGetGuideHtml()
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';

	$file = dol_buildpath('/mahnung/docs/ANLEITUNG.md', 0);
	$content = (is_readable($file) ? (string) file_get_contents($file) : '');

	return ($content === '' ? '' : '<div class="mahnung-guide">'.dolMd2Html($content).'</div>');
}
