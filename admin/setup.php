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
 * \file    mahnung/admin/setup.php
 * \ingroup mahnung
 * \brief   Setup of the reminders: excluded customers and levels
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
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
dol_include_once('/mahnung/class/mahnung.class.php');
require_once '../lib/mahnung.lib.php';

/**
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('admin', 'bills', 'companies', 'cron', 'mahnung@mahnung'));

if (!isModEnabled('mahnung') || !$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$error = 0;
$hookmanager->initHooks(array('mahnungsetup', 'globalsetup'));

$formSetup = new FormSetup($db);
if (isModEnabled('category')) {
	$item = $formSetup->newItem('MAHNUNG_EXCLUDED_CATEGORY')->setAsCategory('customer');
	$item->nameText = $langs->trans('MahnungExcludedCategory');
	$item->helpText = $langs->trans('MahnungExcludedCategoryHelp');
}
$mahnung = new Mahnung($db);
$levels = $mahnung->fetchLevels();
if (!is_array($levels)) {
	dol_print_error($db, $mahnung->error);
	exit;
}

// Late interest, for companies and private customers: from the due date, once the level chosen here is reached. The dunning fees are set on each level.
$item = $formSetup->newItem('MAHNUNG_PENALTY_RATE');
$item->nameText = $langs->trans('MahnungPenaltyRate');
$item->helpText = $langs->trans('MahnungPenaltyRateHelp');
$item->cssClass = 'width75';
$item = $formSetup->newItem('MAHNUNG_PENALTY_RATE_PRIVATE');
$item->nameText = $langs->trans('MahnungPenaltyRatePrivate');
$item->helpText = $langs->trans('MahnungPenaltyRatePrivateHelp');
$item->cssClass = 'width75';
$interestlevels = array(0 => $langs->trans('MahnungInterestFromDueDate'));
foreach ($levels as $levelid => $level) {
	$interestlevels[$levelid] = $level->label.' ('.$langs->trans('MahnungLevelDays', (string) $level->nbdays).')';
}
$item = $formSetup->newItem('MAHNUNG_INTEREST_LEVEL')->setAsSelect($interestlevels);
$item->nameText = $langs->trans('MahnungInterestLevel');
$item->helpText = $langs->trans('MahnungInterestLevelHelp');
if (isModEnabled('category')) {
	foreach (array('MAHNUNG_NOFEE_CATEGORY' => 'MahnungNoFeeCategory', 'MAHNUNG_NOINTEREST_CATEGORY' => 'MahnungNoInterestCategory') as $name => $label) {
		$item = $formSetup->newItem($name)->setAsCategory('customer');
		$item->nameText = $langs->trans($label);
		$item->helpText = $langs->trans('MahnungPenaltyTagsHelp');
	}
}


/*
 * Actions
 */

include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';

if ($action == 'adopt' && GETPOST('token', 'alphanohtml') === currentToken()) {	// An administrator chooses a template of the type of the module: the module sends it from then on
	$result = $mahnung->adoptTemplate($user, GETPOSTINT('templateid'));
	setEventMessages($result > 0 ? $langs->trans('RecordSaved') : ($mahnung->error ?: $langs->trans('MahnungTemplateNotAdoptable')), null, ($result > 0 ? 'mesgs' : 'errors'));
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action == 'savelevels') {
	$labels = GETPOST('label', 'array:alphanohtml');
	$nbdays = GETPOST('nbdays', 'array:int');
	$types = GETPOST('fk_c_type_contact', 'array:int');
	$templates = GETPOST('fk_email_template', 'array:int');
	$percustomer = GETPOST('percustomer', 'array:int');
	$byhand = GETPOST('byhand', 'array:int');
	$joinnotice = GETPOST('joinnotice', 'array:int');
	$fees = GETPOST('fee', 'array:alphanohtml');
	$feesprivate = GETPOST('fee_private', 'array:alphanohtml');
	$active = GETPOST('active', 'array:int');
	$db->begin();
	foreach (array_merge(array_keys($levels), array(0)) as $id) {	// The levels shown, then the new one: bounded by the levels of the setup
		if (!isset($labels[$id]) || ($id == 0 && trim($labels[0]) === '')) {
			continue;
		}
		$level = array('rowid' => $id, 'label' => trim($labels[$id]), 'nbdays' => (int) ($nbdays[$id] ?? 0), 'fk_c_type_contact' => max(0, (int) ($types[$id] ?? 0)),
			'percustomer' => (empty($percustomer[$id]) ? 0 : 1), 'byhand' => (empty($byhand[$id]) ? 0 : 1), 'joinnotice' => min(Mahnung::JOIN_PDF, max(0, (int) ($joinnotice[$id] ?? 0))), 'fk_email_template' => (int) ($templates[$id] ?? 0),
			'fee' => (float) price2num((string) ($fees[$id] ?? '0')), 'fee_private' => (float) price2num((string) ($feesprivate[$id] ?? '0')), 'active' => (empty($active[$id]) ? 0 : 1));
		if ($mahnung->saveLevel($user, $level) < 0) {
			setEventMessages($mahnung->error, null, 'errors');
			$error++;
			break;
		}
	}
	if ($error) {
		$db->rollback();
	} else {
		$db->commit();
		setEventMessages($langs->trans('RecordSaved'), null);
		header('Location: '.$_SERVER['PHP_SELF']);
		exit;
	}
}


/*
 * View
 */

$form = new Form($db);

// External contact types of invoices, the billing one for a new level
$types = array();
$billingtype = 0;
$invoice = new Facture($db);
foreach ((array) $invoice->liste_type_contact('external', 'position', 2, 1) as $typeid => $type) {
	$types[$typeid] = $type['label'];
	$billingtype = ($type['code'] == 'BILLING' ? $typeid : $billingtype);
}
$alltemplates = $mahnung->getModuleTemplates();
if (!is_array($alltemplates)) {
	setEventMessages($mahnung->error, null, 'errors');
	$alltemplates = array();
}
$templates = array();
foreach ($alltemplates as $id => $template) {
	if ($template->module == 'mahnung') {	// Only the templates of the module are sent, never one that any user can change
		$templates[$id] = $langs->trans(preg_replace('/\(|\)/', '', $template->label)).($template->lang ? ' ('.$template->lang.')' : '');
	}
}

llxHeader('', $langs->trans('MahnungSetup'), '', '', 0, 0, '', '', '', 'mod-mahnung page-admin-setup');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.img_picto($langs->trans('BackToModuleList'), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans('BackToModuleList').'</span></a>';
print load_fiche_titre($langs->trans('MahnungSetup'), $linkback, 'title_setup');
$head = mahnungAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans('MahnungSetup'), -1, 'mahnung@mahnung');

if (!$mahnung->isJobEnabled()) {
	print info_admin($langs->trans('JobMustBeEnabledFirst', $langs->transnoentitiesnoconv('MahnungJob'), '<a href="'.DOL_URL_ROOT.'/cron/list.php">'.$langs->transnoentitiesnoconv('CronList').'</a>'), 0, 0, 'warning');
}
if ($mahnung->isCoreJobEnabled()) {
	print info_admin($langs->trans('MahnungCoreJobEnabled', $langs->transnoentitiesnoconv('SendEmailsRemindersOnInvoiceDueDate')), 0, 0, 'warning');
}

if (!empty($formSetup->items)) {
	print $formSetup->generateOutput(true);
}

print '<br>';
print load_fiche_titre($langs->trans('MahnungLevels'), '', '');
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="savelevels">';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$form->textwithpicto($langs->trans('MahnungNbDays'), $langs->trans('MahnungNbDaysHelp')).'</td><td>'.$langs->trans('Label').'</td>';
print '<td>'.$langs->trans('MahnungRecipient').'</td><td class="center">'.$langs->trans('MahnungPerCustomer').'</td>';
print '<td class="center">'.$form->textwithpicto(dol_ucfirst($langs->trans('MahnungByHand')), $langs->trans('MahnungByHandHelp')).'</td><td class="center">'.$form->textwithpicto($langs->trans('MahnungJoinNotice'), $langs->trans('MahnungJoinNoticeHelp')).'</td><td>'.$langs->trans('EmailTemplate').'</td>';
print '<td class="right">'.$form->textwithpicto($langs->trans('MahnungFee'), $langs->trans('MahnungFeeHelp')).'</td><td class="right">'.$form->textwithpicto($langs->trans('MahnungFeePrivate'), $langs->trans('MahnungFeePrivateHelp')).'</td>';
print '<td class="center">'.$langs->trans('Active').'</td></tr>';
$levels[0] = (object) array('label' => '', 'nbdays' => '', 'fk_c_type_contact' => $billingtype, 'percustomer' => 0, 'byhand' => 0, 'joinnotice' => 0, 'fk_email_template' => 0, 'fee' => 0.0, 'fee_private' => 0.0, 'active' => 1, 'template_label' => '');
foreach ($levels as $id => $level) {
	print '<tr class="oddeven">';
	print '<td><input type="number" class="width50" name="nbdays['.$id.']" value="'.dolPrintHTMLForAttribute((string) $level->nbdays).'"></td>';
	print '<td><input type="text" class="minwidth200" maxlength="128" name="label['.$id.']" value="'.dolPrintHTMLForAttribute($level->label).'"></td>';
	print '<td>'.$form->selectarray('fk_c_type_contact['.$id.']', $types, $level->fk_c_type_contact, 1, 0, 0, '', 0, 0, 0, '', 'minwidth150', 0).'</td>';
	print '<td class="center"><input type="checkbox" name="percustomer['.$id.']" value="1"'.($level->percustomer ? ' checked' : '').'></td>';
	print '<td class="center"><input type="checkbox" name="byhand['.$id.']" value="1"'.($level->byhand ? ' checked' : '').'></td>';
	print '<td class="center">'.$form->selectarray('joinnotice['.$id.']', array(1 => $langs->trans('MahnungNoticeSubject'), 2 => $langs->trans('MahnungStatementSubject'), Mahnung::JOIN_PDF => $langs->trans('MahnungJoinPdf')), $level->joinnotice, 1).'</td>';
	print '<td>'.$form->selectarray('fk_email_template['.$id.']', $templates, $level->fk_email_template, 1, 0, 0, '', 0, 0, 0, '', 'minwidth200', 0);
	if ($id > 0 && empty($level->template_label)) {
		$langs->load('errors');
		print ' '.img_warning($langs->trans('ErrorFailedToFindEmailTemplate', (string) $level->fk_email_template));
	} elseif ($id > 0 && !isset($templates[$level->fk_email_template])) {
		print ' '.img_warning($langs->transnoentitiesnoconv('MahnungTemplateNotModule'));
	}
	print '</td>';
	foreach (array('fee', 'fee_private') as $field) {	// Dunning fee of this level, added to the fees of the levels sent before
		print '<td class="right"><input type="text" class="width50 right" name="'.$field.'['.$id.']" value="'.dolPrintHTMLForAttribute($level->$field > 0 ? price($level->$field) : '').'"></td>';
	}
	print '<td class="center"><input type="checkbox" name="active['.$id.']" value="1"'.($level->active ? ' checked' : '').'></td>';
	print '</tr>';
}
print '</table></div>';
print '<div class="opacitymedium">'.$langs->trans('MahnungKeysHelp').'</div>';
print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
print '</form>';

// The templates sent, by label and language, and the templates of the type of the module that an administrator can adopt
print '<br>';
print load_fiche_titre($langs->trans('MahnungTemplates'), '', '');
print '<div class="opacitymedium">'.$langs->trans('MahnungTemplatesHelp', $langs->transnoentitiesnoconv('MahnungTemplateType')).'</div>';
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="adopt">';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Label').'</td><td>'.$langs->trans('Language').'</td><td>'.$langs->trans('Topic').'</td>';
print '<td>'.$langs->trans('MahnungLevels').'</td><td></td></tr>';
$owner = new User($db);
foreach ($alltemplates as $id => $template) {	// The templates of the reminders: a few, one query each for the owner of a template to adopt
	$used = array();
	foreach ($levels as $levelid => $level) {
		if ($levelid > 0 && $level->template_label === $template->label) {
			$used[] = $level->label;
		}
	}
	print '<tr class="oddeven"><td>'.dolPrintLabel($template->label).'</td><td>'.dolPrintLabel((string) $template->lang).'</td><td>'.dolPrintLabel((string) $template->topic).'</td>';
	print '<td>'.dolPrintLabel(implode(', ', $used)).'</td><td class="right">';
	if ($template->module == 'mahnung') {
		print $langs->trans('MahnungTemplateSent');
	} else {
		print ($template->fk_user > 0 && $owner->fetch((int) $template->fk_user) > 0 ? '<span class="opacitymedium">'.dolPrintLabel($langs->transnoentitiesnoconv('MahnungTemplateOwner', $owner->getFullName($langs))).'</span> ' : '');
		print '<button type="submit" class="button smallpaddingimp" name="templateid" value="'.((int) $id).'">'.$langs->trans('MahnungAdoptTemplate').'</button>';
	}
	print '</td></tr>';
}
if (empty($alltemplates)) {
	print '<tr><td colspan="5"><span class="opacitymedium">'.$langs->trans('None').'</span></td></tr>';
}
print '</table></div>';
print '</form>';

print dol_get_fiche_end();

llxFooter();
$db->close();
