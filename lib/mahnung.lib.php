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
 * Documents of the module that the setup can show: the markdown files of its root and of its folder docs
 *
 * @return	string[]	Paths relative to the folder of the module
 */
function mahnungGetDocFiles()
{
	$root = dol_buildpath('/mahnung/', 0);
	$files = array();
	foreach (array_merge(glob($root.'*.md') ?: array(), glob($root.'docs/*.md') ?: array(), glob($root.'docs/*/*.md') ?: array()) as $path) {
		$files[] = substr($path, strlen($root));
	}

	return $files;
}

/**
 * Links of a document of the module turned into links that work in Dolibarr: a markdown file of the module opens in the
 * viewer of the setup, another file of the module (COPYING) at its own URL; links to web sites and anchors are kept
 *
 * @param	string	$html		HTML of the document
 * @param	string	$basedir	Folder of the document, relative to the folder of the module ('' for its root)
 * @return	string				HTML with the links fixed
 */
function mahnungFixDocLinks($html, $basedir = '')
{
	$docs = mahnungGetDocFiles();

	/**
	 * @param string[] $matches	Link found: path, anchor
	 * @return string			Link fixed
	 */
	$fix = function (array $matches) use ($basedir, $docs) {
		if ($matches[1] === '') {	// An anchor of the page
			return $matches[0];
		}
		$parts = array();
		foreach (explode('/', ($basedir !== '' ? $basedir.'/' : '').$matches[1]) as $part) {	// The path from the folder of the module
			if ($part === '..') {
				array_pop($parts);
			} elseif ($part !== '' && $part !== '.') {
				$parts[] = $part;
			}
		}
		$path = implode('/', $parts).(substr($matches[1], -1) === '/' ? '/README.md' : '');
		$path = ltrim($path, '/');
		if (in_array($path, $docs, true)) {
			return 'href="'.dol_buildpath('/mahnung/admin/guide.php', 1).'?doc='.urlencode($path).(isset($matches[2]) ? $matches[2] : '').'"';
		}

		return 'href="'.dol_buildpath('/mahnung/'.$path, 1).'"';
	};

	return (string) preg_replace_callback('/href="([^"#:?]*)(#[^"]*)?"/', $fix, $html);
}

/**
 * A document of the module as HTML, its links fixed: by default the guide of the settings and of the use (docs/ANLEITUNG.md, in German)
 *
 * @param	string	$doc	Path of the markdown file, relative to the folder of the module (one of mahnungGetDocFiles())
 * @return	string			HTML of the document, empty if it is not a document of the module
 */
function mahnungGetDocHtml($doc = 'docs/ANLEITUNG.md')
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';

	if (!in_array($doc, mahnungGetDocFiles(), true)) {
		return '';
	}
	$content = (string) file_get_contents(dol_buildpath('/mahnung/'.$doc, 0));
	$dir = dirname($doc);

	return ($content === '' ? '' : '<div class="mahnung-guide">'.mahnungFixDocLinks(dolMd2Html($content), $dir === '.' ? '' : $dir).'</div>');
}
