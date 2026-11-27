<?php
/* Copyright (C) 2026		Maxime DION				<m.dion@guiltek.fr>
 * Copyright (C) 2026		Christoph Sareng		<doli@vssi.de>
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
 * \file    mahnung/admin/pdftexts.php
 * \ingroup mahnung
 * \brief   Texts of the PDF of the reminders by level and language, or the email template of the level
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formadmin.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/doleditor.class.php';
dol_include_once('/mahnung/class/mahnung.class.php');
require_once '../lib/mahnung.lib.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('admin', 'bills', 'mails', 'mahnung@mahnung'));

if (!isModEnabled('mahnung') || !$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$editid = GETPOSTINT('edit');
$hookmanager->initHooks(array('mahnungpdftexts', 'globalsetup'));

$mahnung = new Mahnung($db);
$levels = $mahnung->fetchLevels();
$texts = $mahnung->getLevelTexts();
if (!is_array($levels) || !is_array($texts)) {
	dol_print_error($db, $mahnung->error);
	exit;
}


/*
 * Actions
 */

if ($action == 'settextsource' && GETPOST('token', 'alphanohtml') === currentToken()) {
	$sources = GETPOST('pdf_textsource', 'array:int');
	$error = 0;
	foreach (array_keys($levels) as $levelid) {	// Bounded by the levels of the setup
		if ($mahnung->setTextSource($user, $levelid, (int) ($sources[$levelid] ?? 0)) < 0) {
			$error++;
		}
	}
	setEventMessages($error ? $mahnung->error : $langs->trans('RecordSaved'), null, $error ? 'errors' : 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
if ($action == 'savetext' && GETPOST('token', 'alphanohtml') === currentToken()) {
	$lang = GETPOST('textlang', 'aZ09');
	$lang = ($lang == '0' || $lang == '-1' ? '' : $lang);
	$result = $mahnung->saveLevelText($user, GETPOSTINT('textlevel'), $lang, GETPOST('texttitle', 'alphanohtml'), GETPOST('textintro', 'restricthtml'), GETPOST('textclosing', 'restricthtml'));
	setEventMessages($result < 0 ? $mahnung->error : $langs->trans('RecordSaved'), null, $result < 0 ? 'errors' : 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF'].($result > 0 ? '?edit='.$result : ''));
	exit;
}
if ($action == 'deletetext' && GETPOST('token', 'alphanohtml') === currentToken()) {
	$result = $mahnung->deleteLevelText($user, GETPOSTINT('id'));
	setEventMessages($result < 0 ? $mahnung->error : $langs->trans('RecordDeleted'), null, $result < 0 ? 'errors' : 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}


/*
 * View
 */

$form = new Form($db);
$formadmin = new FormAdmin($db);
$levellabels = array();
foreach ($levels as $levelid => $level) {
	$levellabels[$levelid] = $level->label.' ('.$langs->trans('MahnungLevelDays', (string) $level->nbdays).')';
}
$edit = $texts[$editid] ?? (object) array('rowid' => 0, 'fk_level' => GETPOSTINT('textlevel') ?: (int) array_key_first($levels), 'lang' => '', 'title' => '', 'intro' => '', 'closing' => '');

llxHeader('', $langs->trans('MahnungSetup'), '', '', 0, 0, '', '', '', 'mod-mahnung page-admin-pdftexts');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.img_picto($langs->trans('BackToModuleList'), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans('BackToModuleList').'</span></a>';
print load_fiche_titre($langs->trans('MahnungSetup'), $linkback, 'title_setup');
$head = mahnungAdminPrepareHead();
print dol_get_fiche_head($head, 'pdftexts', $langs->trans('MahnungSetup'), -1, 'mahnung@mahnung');

// Source of the texts of each level
print load_fiche_titre($langs->trans('MahnungPdfTextSource'), '', '');
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="settextsource">';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('MahnungLevels').'</td><td>'.$langs->trans('EmailTemplate').'</td><td>'.$langs->trans('MahnungPdfTextSource').'</td></tr>';
$sources = array(0 => $langs->trans('MahnungPdfTextSourceOwn'), 1 => $langs->trans('MahnungPdfTextSourceTemplate'));
foreach ($levels as $levelid => $level) {
	print '<tr class="oddeven"><td>'.dolPrintLabel($levellabels[$levelid]).'</td><td>'.dolPrintLabel($langs->trans(preg_replace('/\(|\)/', '', $level->template_label))).'</td>';
	print '<td>'.$form->selectarray('pdf_textsource['.$levelid.']', $sources, $level->pdf_textsource, 0, 0, 0, '', 0, 0, 0, '', 'minwidth200').'</td></tr>';
}
if (empty($levels)) {
	print '<tr><td colspan="3"><span class="opacitymedium">'.$langs->trans('None').'</span></td></tr>';
}
print '</table></div>';
print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
print '</form><br>';

// Texts of a level in a language
if (!empty($levels)) {
	print load_fiche_titre($langs->trans($edit->rowid ? 'MahnungPdfTextEdit' : 'MahnungPdfTextNew'), '', '');
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="savetext">';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefieldcreate">'.$langs->trans('MahnungLevels').'</td><td>'.$form->selectarray('textlevel', $levellabels, $edit->fk_level, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300').'</td></tr>';
	print '<tr><td>'.$form->textwithpicto($langs->trans('Language'), $langs->trans('MahnungPdfTextLangHelp')).'</td><td>';
	print $formadmin->select_language($edit->lang, 'textlang', 0, array(), $langs->trans('MahnungPdfAllLanguages'), 0, 0, 'minwidth300');
	print '</td></tr>';
	print '<tr><td>'.$form->textwithpicto($langs->trans('Title'), $langs->trans('MahnungPdfTitleHelp')).'</td><td><input type="text" class="minwidth500" maxlength="255" name="texttitle" value="'.dolPrintHTMLForAttribute($edit->title).'"></td></tr>';
	// WYSIWYG editor with fonts, sizes, bold and colours (toolbar of the emailings) whenever the module of the editor is enabled
	if (!isModEnabled('fckeditor')) {
		print '<tr><td></td><td>'.info_admin($langs->trans('MahnungPdfEditorDisabled'), 0, 0, 'warning').'</td></tr>';
	}
	foreach (array('textintro' => array('MahnungPdfIntro', $edit->intro), 'textclosing' => array('MahnungPdfClosing', $edit->closing)) as $field => $text) {
		print '<tr><td class="tdtop">'.$langs->trans($text[0]).'</td><td>';
		$editor = new DolEditor($field, $text[1], '', 250, 'dolibarr_mailings', '', true, true, true, ROWS_8, '90%');
		print $editor->Create(1);
		print '</td></tr>';
	}
	print '</table>';
	print '<div class="opacitymedium">'.$langs->trans('MahnungPdfKeysHelp').'</div>';
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'">';
	print ($edit->rowid ? ' <a class="button button-cancel" href="'.$_SERVER['PHP_SELF'].'">'.$langs->trans('Cancel').'</a>' : '').'</div>';
	print '</form><br>';
}

// Texts saved
print load_fiche_titre($langs->trans('MahnungPdfTexts'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('MahnungLevels').'</td><td>'.$langs->trans('Language').'</td><td>'.$langs->trans('Title').'</td><td></td></tr>';
foreach ($texts as $id => $text) {
	print '<tr class="oddeven"><td>'.dolPrintLabel($levellabels[$text->fk_level] ?? (string) $text->fk_level).'</td>';
	print '<td>'.($text->lang !== '' ? picto_from_langcode($text->lang).' '.dolPrintLabel($text->lang) : '<span class="opacitymedium">'.$langs->trans('MahnungPdfAllLanguages').'</span>').'</td>';
	print '<td>'.dolPrintLabel($text->title !== '' ? $text->title : ($levels[$text->fk_level]->label ?? '')).'</td><td class="right nowraponall">';
	print '<a class="editfielda paddingright" href="'.$_SERVER['PHP_SELF'].'?edit='.((int) $id).'">'.img_edit().'</a>';
	print '<a href="'.$_SERVER['PHP_SELF'].'?action=deletetext&token='.newToken().'&id='.((int) $id).'">'.img_delete().'</a></td></tr>';
}
if (empty($texts)) {
	print '<tr><td colspan="4"><span class="opacitymedium">'.$langs->trans('MahnungPdfNoText').'</span></td></tr>';
}
print '</table></div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
