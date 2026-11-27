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

print dol_get_fiche_end();

llxFooter();
$db->close();
