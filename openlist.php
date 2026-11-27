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
 * \file    mahnung/openlist.php
 * \ingroup mahnung
 * \brief   All the unpaid customer invoices, one line each: due date, days since it, level reached, next level, interest and fees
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
dol_include_once('/mahnung/class/mahnung.class.php');
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('bills', 'companies', 'commercial', 'mahnung@mahnung'));

if (!isModEnabled('mahnung') || !isModEnabled('invoice') || !$user->hasRight('mahnung', 'read') || !$user->hasRight('facture', 'lire') || $user->socid > 0) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$limit = GETPOSTINT('limit') ?: $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma') ?: 'DESC';
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT('page');
$contextpage = 'mahnungopenlist';
$search_ref = trim(GETPOST('search_ref', 'alphanohtml'));
$search_company = trim(GETPOST('search_company', 'alphanohtml'));
$search_level = GETPOSTINT('search_level');	// -1: no level reached yet
$search_sale = GETPOSTINT('search_sale');
$search_amount = GETPOST('search_amount', 'alpha');
$search_late = GETPOSTINT('search_late');
// Columns of the list, in order, that the user can hide like in the lists of the core
$arrayfields = array(
	'ref' => array('label' => 'Ref', 'checked' => '1'),
	'socname' => array('label' => 'Customer', 'checked' => '1'),
	'datef' => array('label' => 'DateInvoice', 'checked' => '0', 'css' => 'center'),	// Hidden by default, the user shows it
	'refdate' => array('label' => 'DateDue', 'checked' => '1', 'css' => 'center'),
	'days' => array('label' => 'MahnungDaysSinceDue', 'checked' => '1', 'css' => 'right'),
	'total_ttc' => array('label' => 'AmountTTC', 'checked' => '1', 'css' => 'right'),
	'remain' => array('label' => 'RemainderToPay', 'checked' => '1', 'css' => 'right'),
	'level' => array('label' => 'MahnungLevelReached', 'checked' => '1'),
	'nextdate' => array('label' => 'MahnungNextReminder', 'checked' => '1'),
	'penalties' => array('label' => 'MahnungPenaltiesColumn', 'checked' => '1', 'css' => 'right'),
);
if (!isset($arrayfields[$sortfield])) {	// The most late first
	$sortfield = 'days';
}
// Names of the buttons of Form::showFilterButtons(), tested like the lists of the core for all browsers
$removefilter = (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha'));
if ($page < 0 || $removefilter || GETPOST('button_search_x', 'alpha') || GETPOST('button_search.x', 'alpha') || GETPOST('button_search', 'alpha')) {
	$page = 0;
}
if ($removefilter) {
	$search_ref = '';
	$search_company = '';
	$search_level = 0;
	$search_sale = 0;
	$search_amount = '';
	$search_late = 0;
}
// Same scope as the list of invoices: a sales representative only sees its customers
if (!$user->hasRight('societe', 'client', 'voir')) {
	$search_sale = $user->id;
}

$param = ($limit != $conf->liste_limit ? '&limit='.((int) $limit) : '').($search_ref !== '' ? '&search_ref='.urlencode($search_ref) : '');
$param .= ($search_company !== '' ? '&search_company='.urlencode($search_company) : '').($search_level ? '&search_level='.$search_level : '');
$param .= ($search_sale > 0 ? '&search_sale='.$search_sale : '').($search_amount !== '' ? '&search_amount='.urlencode($search_amount) : '');
$param .= ($search_late ? '&search_late=1' : '');

$mahnung = new Mahnung($db);
$hookmanager->initHooks(array('mahnungopenlist'));

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $mahnung, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}
if (empty($reshook)) {	// Columns chosen by the user
	include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';
}
// Print the PDF of the last level sent of the invoices selected, in one file: no new level, no fee
if (empty($reshook) && $massaction == 'mahnungprint' && !empty($toselect) && $user->hasRight('mahnung', 'write')) {
	$selected = $mahnung->getInvoices($user, dol_now(), array(), $search_sale, 0, true);
	$merged = (is_array($selected) ? $mahnung->buildPdfBatch($user, array_intersect_key($selected, array_flip($toselect)), $langs) : '');
	if ($merged !== '') {
		header('Location: '.DOL_URL_ROOT.'/document.php?modulepart=facture&attachment=1&file='.urlencode(substr($merged, strlen($conf->facture->dir_output) + 1)));
		exit;
	}
	setEventMessages($mahnung->error, $mahnung->errors, 'errors');
}


/*
 * View
 */

$form = new Form($db);
$formother = new FormOther($db);
$societe = new Societe($db);
$now = dol_now();
$today = dol_get_first_hour($now);

// All the invoices to pay, as a whole, even before their first level, in dispute, of a customer excluded or by direct debit
$rows = $mahnung->getInvoices($user, $now, array(), $search_sale, 0, true);
if (!is_array($rows)) {
	setEventMessages($mahnung->error, null, 'errors');
	$rows = array();
}
$lines = array();
foreach ($rows as $id => $row) {
	if (($search_ref !== '' && mb_stripos($row->ref, $search_ref) === false)
		|| ($search_company !== '' && mb_stripos(dol_string_unaccent($row->socname), dol_string_unaccent($search_company)) === false)	// Without accents, like the search of the core
		|| ($search_level > 0 && (!$row->last || $row->last->rowid != $search_level))
		|| ($search_level < 0 && $row->last)
		|| ($search_amount !== '' && $row->remain < (float) price2num($search_amount))) {
		continue;
	}
	$days = (int) round(($today - $row->refdate) / 86400);	// Negative before the due date
	if ($search_late && $days <= 0) {
		continue;
	}
	$amounts = $mahnung->getPenalties($row, $now);
	$lines[$id] = array('id' => $id, 'ref' => $row->ref, 'socid' => $row->socid, 'socname' => $row->socname, 'datef' => $row->datef, 'refdate' => $row->refdate, 'days' => $days,
		'total_ttc' => $row->total_ttc, 'remain' => $row->remain, 'levelobj' => $row->last, 'lastdate' => $row->lastdate,
		'level' => ($row->last ? (int) $row->last->nbdays : -100000),	// Sorted by the rank of the level
		'nextobj' => $row->next, 'nextdate' => ($row->next ? (int) $row->nextdate : PHP_INT_MAX), 'due' => $row->due,
		'penalties' => $amounts['penalties'] + $amounts['fees'], 'directdebit' => !empty($row->directdebit));
}
$lines = dol_sort_array($lines, $sortfield, $sortorder);
$nbtotalofrecords = count($lines);
$totals = array('total_ttc' => 0.0, 'remain' => 0.0, 'penalties' => 0.0);	// Of all the invoices of the list, not only of the page
foreach ($lines as $line) {
	foreach ($totals as $key => $total) {
		$totals[$key] += $line[$key];
	}
}
if ($limit * $page >= $nbtotalofrecords) {	// A filter reduced the list below the page asked
	$page = 0;
}
$lines = array_slice($lines, $limit * $page, $limit);
$num = count($lines);

$levellabels = array(-1 => $langs->trans('MahnungNoLevel'));
$levels = $mahnung->fetchLevels();
foreach (is_array($levels) ? $levels : array() as $level) {
	$levellabels[$level->rowid] = $level->label;
}

$title = $langs->trans('MahnungOpenInvoices');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-mahnung page-list');

print '<form method="POST" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="sortfield" value="'.dolPrintHTMLForAttribute($sortfield).'">';
print '<input type="hidden" name="sortorder" value="'.dolPrintHTMLForAttribute($sortorder).'">';
print '<input type="hidden" name="page" value="'.((int) $page).'">';

$arrayofmassactions = ($user->hasRight('mahnung', 'write') ? array('mahnungprint' => img_picto('', 'pdf', 'class="pictofixedwidth"').$langs->trans('MahnungPrintPdfMass')) : array());
$massactionbutton = $form->selectMassAction('', $arrayofmassactions);
print_barre_liste($title, $page, $_SERVER['PHP_SELF'], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'bill', 0, '', '', $limit, 0, 0, 1);

$moreforfilter = '';
if ($user->hasRight('user', 'user', 'lire')) {	// No column of its own, like in the list of invoices
	$moreforfilter = '<div class="divsearchfield">'.$langs->trans('SalesRepresentatives').': '.$formother->select_salesrepresentatives($search_sale, 'search_sale', $user, 0, 1, 'maxwidth200').'</div>';
	print '<div class="liste_titre liste_titre_bydiv centpercent">'.$moreforfilter.'</div>';
}
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $contextpage, $conf->main_checkbox_left_column);	// Also applies the choice of the user to $arrayfields
$selectedfields .= (count($arrayofmassactions) ? $form->showCheckAddButtons('checkforselect', 1) : '');
$left = $conf->main_checkbox_left_column;
$searchfields = array(
	'ref' => '<input type="text" class="flat maxwidth75" name="search_ref" value="'.dolPrintHTMLForAttribute($search_ref).'">',
	'socname' => '<input type="text" class="flat maxwidth100" name="search_company" value="'.dolPrintHTMLForAttribute($search_company).'">',
	'days' => '<input type="checkbox" id="search_late" name="search_late" value="1"'.($search_late ? ' checked' : '').'> <label for="search_late">'.$langs->trans('MahnungOnlyLate').'</label>',
	'remain' => '<input type="text" class="flat maxwidth50" name="search_amount" value="'.dolPrintHTMLForAttribute($search_amount).'" placeholder="&gt;=">',
	'level' => $form->selectarray('search_level', $levellabels, $search_level, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth150'),
);

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal noborder liste'.($moreforfilter ? ' listwithfilterbefore' : '').'">';
print '<tr class="liste_titre_filter">'.($left ? '<td class="liste_titre center maxwidthsearch">'.$form->showFilterButtons('left').'</td>' : '');
foreach ($arrayfields as $key => $field) {
	if (!empty($field['checked'])) {
		print '<td class="liste_titre'.(empty($field['css']) ? '' : ' '.$field['css']).'">'.(isset($searchfields[$key]) ? $searchfields[$key] : '').'</td>';
	}
}
print ($left ? '' : '<td class="liste_titre center maxwidthsearch">'.$form->showFilterButtons().'</td>').'</tr>';
print '<tr class="liste_titre">';
if ($left) {
	print_liste_field_titre($selectedfields, $_SERVER['PHP_SELF'], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
}
foreach ($arrayfields as $key => $field) {
	if (!empty($field['checked'])) {
		print_liste_field_titre($field['label'], $_SERVER['PHP_SELF'], $key, '', $param, '', $sortfield, $sortorder, (empty($field['css']) ? '' : $field['css'].' '));
	}
}
if (!$left) {
	print_liste_field_titre($selectedfields, $_SERVER['PHP_SELF'], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ');
}
print '</tr>';

foreach ($lines as $line) {
	$societe->id = $line['socid'];
	$societe->name = $line['socname'];
	$societe->client = 1;
	$days = $line['days'];
	$cells = array(
		'ref' => '<td class="nowraponall"><a href="'.dol_buildpath('/mahnung/invoice_mahnung.php', 1).'?id='.((int) $line['id']).'">'.img_picto('', 'bill', 'class="pictofixedwidth"').dolPrintLabel($line['ref']).'</a></td>',
		'socname' => '<td class="tdoverflowmax200">'.$societe->getNomUrl(1, 'customer').'</td>',
		'datef' => '<td class="center">'.dol_print_date($line['datef'], 'day').'</td>',
		'refdate' => '<td class="center">'.dol_print_date($line['refdate'], 'day').'</td>',
		'days' => '<td class="right">'.($days > 0 ? '<span class="'.($line['levelobj'] ? 'error' : 'warning').'">'.$days.'</span>' : '<span class="opacitymedium" title="'.dolPrintHTMLForAttribute($langs->trans('MahnungNotDueYet')).'">'.$days.'</span>').'</td>',
		'total_ttc' => '<td class="right amount">'.price($line['total_ttc'], 0, $langs, 1, -1, -1, $conf->currency).'</td>',
		'remain' => '<td class="right amount">'.price($line['remain'], 0, $langs, 1, -1, -1, $conf->currency).'</td>',
		'level' => '<td>'.($line['levelobj'] ? dolPrintLabel($line['levelobj']->label).' <span class="opacitymedium">'.dol_print_date($line['lastdate'], 'day').'</span>' : '<span class="opacitymedium">'.$langs->trans('MahnungNoLevel').'</span>').'</td>',
		'nextdate' => '<td>'.($line['nextobj'] ? ($line['due'] ? img_warning().' ' : '').dolPrintLabel($line['nextobj']->label).' <span class="opacitymedium">'.dol_print_date($line['nextdate'], 'day').'</span>' : '')
			.($line['directdebit'] ? ' <span class="opacitymedium">'.$langs->trans('MahnungDirectDebitInProgress').'</span>' : '').'</td>',
		'penalties' => '<td class="right amount">'.($line['penalties'] > 0 ? price($line['penalties'], 0, $langs, 1, -1, -1, $conf->currency) : '').'</td>',
	);
	$check = '<td class="center">';	// Only an invoice with a level sent can be printed
	if (count($arrayofmassactions) && $line['levelobj']) {
		$check .= '<input id="cb'.((int) $line['id']).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $line['id']).'"'.(in_array($line['id'], $toselect) ? ' checked' : '').'>';
	}
	$check .= '</td>';
	print '<tr class="oddeven">'.($left ? $check : '');
	foreach ($arrayfields as $key => $field) {
		print (empty($field['checked']) ? '' : $cells[$key]);
	}
	print ($left ? '' : $check).'</tr>';
}
if ($num == 0) {
	print '<tr><td colspan="'.(1 + count(array_filter(array_column($arrayfields, 'checked')))).'"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
} else {	// The label in the first cell without a total, like the lists of the core
	$label = $langs->trans('Total');
	print '<tr class="liste_total">';
	if ($left) {
		print '<td>'.$label.'</td>';
		$label = '';
	}
	foreach ($arrayfields as $key => $field) {
		if (!empty($field['checked'])) {
			print (isset($totals[$key]) ? '<td class="right amount">'.price($totals[$key], 0, $langs, 1, -1, -1, $conf->currency).'</td>' : '<td>'.$label.'</td>');
			$label = '';
		}
	}
	print ($left ? '' : '<td></td>').'</tr>';
}
print '</table>';
print '</div>';
print '<div class="opacitymedium">'.$langs->trans('MahnungOpenListHelp').'</div>';
print '</form>';

llxFooter();
$db->close();
