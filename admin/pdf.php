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
 * \file    mahnung/admin/pdf.php
 * \ingroup mahnung
 * \brief   Setup of the PDF of the reminders: document models, options, preview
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formadmin.class.php';
dol_include_once('/mahnung/core/modules/mahnung/doc/pdf_mahnungsponge.modules.php');
dol_include_once('/mahnung/class/mahnung.class.php');
require_once '../lib/mahnung.lib.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('admin', 'bills', 'mahnung@mahnung'));

if (!isModEnabled('mahnung') || !$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$value = GETPOST('value', 'aZ09');
$collang = GETPOST('collang', 'aZ09');
$collang = (preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $collang) ? $collang : (string) $langs->defaultlang);
$hookmanager->initHooks(array('mahnungpdfsetup', 'globalsetup'));

// Options of the PDF of the module; the logo, the frames, the fonts and the colours are those of the setup of the PDF of Dolibarr
$formSetup = new FormSetup($db);
$options = array('MAHNUNG_PDF_HIDE_DATEF' => 'MahnungPdfOptionHideDatef', 'MAHNUNG_PDF_HIDE_DAYSLATE' => 'MahnungPdfOptionHideDaysLate', 'MAHNUNG_PDF_HIDE_PAID' => 'MahnungPdfOptionHidePaid',
	'MAHNUNG_PDF_HIDE_PENALTY_DETAIL' => 'MahnungPdfOptionHidePenaltyDetail', 'MAHNUNG_PDF_HIDE_BANK' => 'MahnungPdfOptionHideBank', 'MAHNUNG_PDF_EPC_QR' => 'MahnungPdfOptionEpcQr');
foreach ($options as $name => $label) {
	$item = $formSetup->newItem($name)->setAsYesNo();
	$item->nameText = $langs->trans($label);
	$item->helpText = ($name == 'MAHNUNG_PDF_EPC_QR' ? $langs->trans('MahnungPdfOptionEpcQrHelp') : '');
}
$item = $formSetup->newItem('MAHNUNG_PDF_FREE_TEXT')->setAsTextarea();
$item->nameText = $langs->trans('MahnungPdfOptionFreeText');
$item->helpText = $langs->trans('MahnungPdfOptionFreeTextHelp');
$item = $formSetup->newItem('MAHNUNG_PDF_WATERMARK');
$item->nameText = $langs->trans('MahnungPdfOptionWatermark');

// The document models of the module: core/modules/mahnung/doc/pdf_*.modules.php
$models = array();
foreach (glob(dol_buildpath('/mahnung/core/modules/mahnung/doc/', 0).'pdf_*.modules.php') ?: array() as $path) {
	$name = preg_replace('/^pdf_(.*)\.modules\.php$/', '$1', basename($path));
	if (preg_match('/^[a-z0-9_]+$/', $name)) {
		$models[$name] = $path;
	}
}


/*
 * Actions
 */

include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';

// Columns of the tables of the PDF: widths in mm for all languages, titles by language of the customer
if ($action == 'setcolwidths' && GETPOST('token', 'alphanohtml') === currentToken()) {
	$widths = array();
	foreach (array_keys(pdf_mahnungsponge::COLUMNS) as $key) {
		$width = str_replace(',', '.', GETPOST('colwidth_'.$key, 'alphanohtml'));
		if ($width !== '' && is_numeric($width) && (float) $width >= 0) {
			$widths[$key] = (float) $width;
		}
	}
	$result = dolibarr_set_const($db, 'MAHNUNG_PDF_COL_WIDTHS', (string) json_encode($widths), 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans($result > 0 ? 'SetupSaved' : 'Error'), null, $result > 0 ? 'mesgs' : 'errors');
	header('Location: '.$_SERVER['PHP_SELF'].'?collang='.urlencode($collang).'#columns');
	exit;
}
if ($action == 'setcollabels' && GETPOST('token', 'alphanohtml') === currentToken()) {
	$all = json_decode(getDolGlobalString('MAHNUNG_PDF_COL_LABELS'), true);
	$all = (is_array($all) ? $all : array());
	$labels = array();
	foreach (array_keys(pdf_mahnungsponge::COLUMNS) as $key) {
		$label = trim(GETPOST('collabel_'.$key, 'alphanohtml'));
		if ($label !== '') {
			$labels[$key] = dol_trunc($label, 64, 'right', 'UTF-8', 1);
		}
	}
	if ($labels) {
		$all[$collang] = $labels;
	} else {	// No own title left: the default titles again
		unset($all[$collang]);
	}
	$result = dolibarr_set_const($db, 'MAHNUNG_PDF_COL_LABELS', (string) json_encode($all), 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans($result > 0 ? 'SetupSaved' : 'Error'), null, $result > 0 ? 'mesgs' : 'errors');
	header('Location: '.$_SERVER['PHP_SELF'].'?collang='.urlencode($collang).'#columns');
	exit;
}

if (in_array($action, array('set', 'del', 'setdoc', 'specimen')) && !isset($models[$value])) {
	$action = '';
}
if ($action == 'set') {
	addDocumentModel($value, 'mahnung');
} elseif ($action == 'del') {
	delDocumentModel($value, 'mahnung');
	if (getDolGlobalString('MAHNUNG_ADDON_PDF') == $value) {
		dolibarr_del_const($db, 'MAHNUNG_ADDON_PDF', $conf->entity);
	}
} elseif ($action == 'setdoc') {	// The default model is also enabled
	if (dolibarr_set_const($db, 'MAHNUNG_ADDON_PDF', $value, 'chaine', 0, '', $conf->entity) > 0) {
		delDocumentModel($value, 'mahnung');
		addDocumentModel($value, 'mahnung');
	}
} elseif ($action == 'specimen') {	// An invoice and a level of example, the texts of the first level
	require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
	$mahnung = new Mahnung($db);
	$invoice = new Facture($db);
	$invoice->initAsSpecimen();
	list($row, $level) = $mahnung->getSpecimen(dol_now());
	$invoice->date_lim_reglement = $row->refdate;
	include_once $models[$value];
	$class = 'pdf_'.$value;
	$generator = new $class($db);
	'@phan-var-force pdf_mahnungsponge $generator';
	$generator->row = $row;
	$generator->level = $level;
	$generator->leveldate = dol_now();
	if ($generator->write_file($invoice, $langs) > 0) {
		header('Location: '.DOL_URL_ROOT.'/document.php?modulepart=facture&attachment=0&file='.urlencode(dol_basename($generator->result['fullpath'])));
		exit;
	}
	setEventMessages($generator->error, null, 'errors');
}


/*
 * View
 */

$form = new Form($db);
$active = getListOfModels($db, 'mahnung');
$active = (is_array($active) ? $active : array());

llxHeader('', $langs->trans('MahnungSetup'), '', '', 0, 0, '', '', '', 'mod-mahnung page-admin-pdf');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.img_picto($langs->trans('BackToModuleList'), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans('BackToModuleList').'</span></a>';
print load_fiche_titre($langs->trans('MahnungSetup'), $linkback, 'title_setup');
$head = mahnungAdminPrepareHead();
print dol_get_fiche_head($head, 'pdf', $langs->trans('MahnungSetup'), -1, 'mahnung@mahnung');

print '<span class="opacitymedium">'.$langs->trans('MahnungPdfSetupHelp', '<a href="'.DOL_URL_ROOT.'/admin/pdf.php">'.$langs->transnoentitiesnoconv('PDF').'</a>').'</span><br><br>';

// Document models: enabled, default, preview
print load_fiche_titre($langs->trans('DocumentModels'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Name').'</td><td>'.$langs->trans('Description').'</td><td class="center">'.$langs->trans('Status').'</td>';
print '<td class="center">'.$langs->trans('Default').'</td><td class="center">'.$langs->trans('Preview').'</td></tr>';
foreach ($models as $name => $path) {
	include_once $path;
	$class = 'pdf_'.$name;
	if (!class_exists($class)) {
		continue;
	}
	$module = new $class($db);
	'@phan-var-force pdf_mahnungsponge $module';
	$isactive = isset($active[$name]);
	print '<tr class="oddeven"><td>'.dolPrintLabel($name).'</td><td>'.dolPrintLabel($module->description).'</td><td class="center">';
	if ($isactive) {
		print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=del&token='.newToken().'&value='.urlencode($name).'">'.img_picto($langs->trans('Enabled'), 'switch_on').'</a>';
	} else {
		print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=set&token='.newToken().'&value='.urlencode($name).'">'.img_picto($langs->trans('Disabled'), 'switch_off').'</a>';
	}
	print '</td><td class="center">';
	if (getDolGlobalString('MAHNUNG_ADDON_PDF', Mahnung::PDF_DEFAULT_MODEL) == $name) {
		print img_picto($langs->trans('Default'), 'on');
	} else {
		print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=setdoc&token='.newToken().'&value='.urlencode($name).'">'.img_picto($langs->trans('SetAsDefault'), 'off').'</a>';
	}
	print '</td><td class="center"><a href="'.$_SERVER['PHP_SELF'].'?action=specimen&token='.newToken().'&value='.urlencode($name).'" target="_blank" rel="noopener">'.img_object($langs->trans('Preview'), 'pdf').'</a></td></tr>';
}
print '</table></div><br>';

// Options of the module
print load_fiche_titre($langs->trans('Options'), '', '');
print $formSetup->generateOutput(true);

// Columns of the tables: width in mm, title in the language chosen (the default title when empty)
$formadmin = new FormAdmin($db);
$tl = new Translate('', $conf);
$tl->setDefaultLang($collang);
$tl->loadLangs(array('main', 'bills', 'mahnung@mahnung'));
$widths = json_decode(getDolGlobalString('MAHNUNG_PDF_COL_WIDTHS'), true);
$widths = (is_array($widths) ? $widths : array());
$all = json_decode(getDolGlobalString('MAHNUNG_PDF_COL_LABELS'), true);
$all = (is_array($all) ? $all : array());
$own = (isset($all[$collang]) && is_array($all[$collang]) ? $all[$collang] : array());
print '<br><a id="columns"></a>'.load_fiche_titre($langs->trans('MahnungPdfColumns'), '', '');
print '<span class="opacitymedium">'.$langs->trans('MahnungPdfColumnsHelp').'</span><br><br>';
print '<div class="fichehalfleft">';
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'#columns">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setcolwidths">';
print '<input type="hidden" name="collang" value="'.dolPrintHTMLForAttribute($collang).'">';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('MahnungPdfColumn').'</td><td class="right">'.$langs->trans('MahnungPdfColumnWidth').'</td></tr>';
foreach (pdf_mahnungsponge::COLUMNS as $key => $column) {
	$table = (in_array($key, array('date', 'description', 'amount')) ? $langs->trans('MahnungPdfTablePenalties') : $langs->trans('MahnungPdfTableInvoice'));
	print '<tr class="oddeven"><td>'.dolPrintLabel($langs->transnoentities($column[0])).' <span class="opacitymedium">('.dolPrintLabel($table).')</span></td>';
	print '<td class="right"><input type="text" class="width50 right" name="colwidth_'.$key.'" value="'.dolPrintHTMLForAttribute(isset($widths[$key]) ? (string) $widths[$key] : '').'"';
	print ' placeholder="'.dolPrintHTMLForAttribute($column[1] > 0 ? (string) $column[1] : $langs->transnoentities('MahnungPdfColumnRest')).'"> mm</td></tr>';
}
print '</table><div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div></form>';
print '</div><div class="fichehalfright">';
print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'#columns">'.$langs->trans('Language').' ';
print $formadmin->select_language($collang, 'collang', 0, array(), 0, 0, 0, 'minwidth200');
print ' <input type="submit" class="button smallpaddingimp" value="'.$langs->trans('Select').'"></form>';
if ($all) {	// The languages with their own titles
	$links = array();
	foreach (array_keys($all) as $code) {
		$links[] = '<a href="'.$_SERVER['PHP_SELF'].'?collang='.urlencode((string) $code).'#columns">'.picto_from_langcode((string) $code).' '.dolPrintLabel((string) $code).'</a>';
	}
	print '<div class="opacitymedium">'.$langs->trans('MahnungPdfColumnLangs').' '.implode(', ', $links).'</div>';
}
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'#columns">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setcollabels">';
print '<input type="hidden" name="collang" value="'.dolPrintHTMLForAttribute($collang).'">';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('MahnungPdfColumnDefault', $collang).'</td><td>'.$langs->trans('MahnungPdfColumnTitle').'</td></tr>';
foreach (pdf_mahnungsponge::COLUMNS as $key => $column) {
	$default = $tl->transnoentities($column[0]);
	print '<tr class="oddeven"><td>'.dolPrintLabel($default).'</td><td><input type="text" class="minwidth200" maxlength="64" name="collabel_'.$key.'"';
	print ' value="'.dolPrintHTMLForAttribute((string) ($own[$key] ?? '')).'" placeholder="'.dolPrintHTMLForAttribute($default).'"></td></tr>';
}
print '</table><div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div></form>';
print '</div><div class="clearboth"></div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
