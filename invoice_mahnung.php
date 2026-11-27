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
 * \file    mahnung/invoice_mahnung.php
 * \ingroup mahnung
 * \brief   Tab Reminders of a customer invoice: state, actions and history of the reminders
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/invoice.lib.php';
dol_include_once('/mahnung/class/mahnung.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('bills', 'companies', 'mails', 'mahnung@mahnung'));

$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');

$object = new Facture($db);
if ($object->fetch($id, $ref) <= 0) {
	recordNotFound();
}
restrictedArea($user, 'facture', $object->id);
if (!isModEnabled('mahnung') || !$user->hasRight('mahnung', 'read') || !$user->hasRight('facture', 'lire') || $user->socid > 0) {
	accessforbidden();
}
$permissiontowrite = $user->hasRight('mahnung', 'write');
$hookmanager->initHooks(array('invoicemahnung', 'globalcard'));

$mahnung = new Mahnung($db);
$permissiontosend = $mahnung->canSend($user);
$rows = $mahnung->getInvoices($user, dol_now(), array(), 0, $object->id);
$row = (is_array($rows) ? ($rows[$object->id] ?? null) : null);	// None if paid, dispute open, customer excluded or out of scope
// Closing of the dunning: the invoice of the penalties, also once the invoice is paid (interest up to its payment, fees of its reminders)
$closing = ($row ?: $mahnung->getClosingRow($user, $object->id, dol_now()));
$closing = (is_object($closing) ? $closing : null);


/*
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook) && $action == 'confirm_send' && $confirm == 'yes' && $permissiontosend && $row && $row->due) {
	$rows = $mahnung->getEmailGroup($user, $row);	// With a level of one email per customer, its other invoices due at this level too
	$result = (is_array($rows) ? $mahnung->send($user, $rows) : -1);
	$messages = array_merge($mahnung->errors, $mahnung->warnings);	// No email of the customer, missing PDF of an invoice
	setEventMessages($result < 0 ? $mahnung->error : dol_nl2br($mahnung->output), $messages, ($result ? 'errors' : ($messages ? 'warnings' : 'mesgs')));
	header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
	exit;
}
if (empty($reshook) && $action == 'printpdf' && $permissiontowrite && $row && GETPOSTINT('raise') && $row->due && $row->next) {
	// The next level is due: recorded as sent by post now (with its fee), then printed
	$result = $mahnung->recordReminder($user, $row, (int) $row->next->rowid, dol_now(), $langs->transnoentities('MahnungPrintedByPost'));
	$rows = ($result >= 0 ? $mahnung->getInvoices($user, dol_now(), array(), 0, $object->id) : -1);
	$row = (is_array($rows) ? ($rows[$object->id] ?? null) : null);
	if ($result < 0 || !$row) {
		setEventMessages($result < 0 ? $mahnung->error : $langs->trans('ErrorRecordNotFound'), null, 'errors');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
		exit;
	}
}
if (empty($reshook) && $action == 'printpdf' && $permissiontowrite && $row && $row->last) {
	// The PDF of the last level sent, opened in a new tab: no new level, no fee, interest up to today
	$outputlangs = $langs;
	if ($row->default_lang) {
		$outputlangs = new Translate('', $conf);
		$outputlangs->setDefaultLang($row->default_lang);
	}
	$file = $mahnung->buildPdf($object, $row, $row->last, $row->lastdate, false, $outputlangs);
	if ($file === '') {
		setEventMessages($mahnung->error, null, 'errors');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
		exit;
	}
	header('Location: '.DOL_URL_ROOT.'/document.php?modulepart=facture&attachment=0&entity='.((int) $object->entity).'&file='.urlencode(dol_sanitizeFileName($object->ref).'/'.dol_basename($file)));
	exit;
}
if (empty($reshook) && $action == 'confirm_promise' && $confirm == 'yes' && $permissiontowrite && $row) {
	// Noon of the day in the time zone of the server, like the dates of the reminders: the same day for every reader
	if ($mahnung->addPromise($user, array($row), GETPOSTDATE('promisedate', '12:00:00', 'tzserver'), GETPOST('promisenote', 'alphanohtml'), (float) price2num(GETPOST('promiseamount', 'alpha'))) < 0) {
		setEventMessages($mahnung->error, null, 'errors');
	} else {
		setEventMessages($langs->trans('RecordSaved'), null);
	}
	header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
	exit;
}
if (empty($reshook) && in_array($action, array('confirm_record', 'confirm_call')) && $confirm == 'yes' && $permissiontowrite && $row) {
	// Noon of the day in the time zone of the server, like the dates of the reminders: the same day for every reader
	$result = $mahnung->recordReminder($user, $row, ($action == 'confirm_record' ? GETPOSTINT('recordlevel') : 0), GETPOSTDATE('recorddate', '12:00:00', 'tzserver'), GETPOST('recordnote', 'alphanohtml'));
	setEventMessages($result < 0 ? $mahnung->error : $langs->trans($result ? 'RecordSaved' : 'MahnungAlreadyRecorded'), null, ($result < 0 ? 'errors' : 'mesgs'));
	header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
	exit;
}
if (empty($reshook) && $action == 'confirm_penaltyinvoice' && $confirm == 'yes' && $permissiontowrite && $user->hasRight('facture', 'creer') && $closing) {
	$penaltyid = $mahnung->createPenaltyInvoice($user, $closing, GETPOST('penaltyuntil', 'aZ09'));
	if ($penaltyid < 0) {
		setEventMessages($mahnung->error, null, 'errors');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
	} else {
		header('Location: '.DOL_URL_ROOT.'/compta/facture/card.php?facid='.$penaltyid);
	}
	exit;
}


/*
 * View
 */

$form = new Form($db);
$jobenabled = $mahnung->isJobEnabled();
$recipients = ($row ? $mahnung->getRecipients(array($row)) : array());
$to = (is_array($recipients) && !empty($recipients[$object->id]) ? implode(', ', $recipients[$object->id]) : '');
$events = $mahnung->getEvents(array($object->id));

llxHeader('', $langs->trans('InvoiceCustomer').' - '.$langs->trans('Mahnung'), '', '', 0, 0, '', '', '', 'mod-mahnung page-card');

$object->fetch_thirdparty();
$head = facture_prepare_head($object);
print dol_get_fiche_head($head, 'mahnung', $langs->trans('InvoiceCustomer'), -1, $object->picto);
$linkback = '<a href="'.DOL_URL_ROOT.'/compta/facture/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
$morehtmlref = '<div class="refidno">'.$object->thirdparty->getNomUrl(1, 'customer').'</div>';
dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref, '', 0, '', '', 1);
print dol_get_fiche_end();

if ($action == 'send' && $row && $row->due) {
	$group = $mahnung->getEmailGroup($user, $row);	// A level of one email per customer: the other invoices of the email
	$recipients = (is_array($group) ? $mahnung->getRecipients($group) : -1);
	$others = array();
	if (is_array($recipients)) {	// Same recipients only, as send() groups them
		$mine = $recipients[$row->id];
		sort($mine);
		foreach ($group as $id => $other) {
			$theirs = $recipients[$id];
			sort($theirs);
			if ($id != $row->id && $theirs == $mine) {
				$others[] = $other->ref;
			}
		}
	}
	$question = dolPrintLabel($langs->transnoentitiesnoconv('ConfirmMahnungRemindNow', $row->next->label, $to));
	$question .= ($others ? '<br>'.dolPrintLabel($langs->transnoentitiesnoconv('MahnungAlsoInvoices', implode(', ', $others))) : '');
	print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id, $langs->trans('SendRemindByMail'), $question, 'confirm_send', '', 0, 1);
}
if ($mahnung->isCoreJobEnabled()) {	// Nothing can be sent from the module
	print info_admin($langs->trans('MahnungCoreJobEnabled', $langs->transnoentitiesnoconv('SendEmailsRemindersOnInvoiceDueDate')), 0, 0, 'warning');
}
if ($action == 'promise' && $row) {
	$formquestion = array(
		array('type' => 'date', 'name' => 'promisedate', 'label' => $langs->trans('Date'), 'value' => dol_now()),
		array('type' => 'text', 'name' => 'promiseamount', 'label' => $langs->trans('MahnungPromiseAmount').' ('.$conf->currency.')', 'morecss' => 'width75'),
		array('type' => 'text', 'name' => 'promisenote', 'label' => $langs->trans('Note')),
	);
	print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id, $langs->trans('MahnungPromise'), '', 'confirm_promise', $formquestion, 0, 1);
}
if (in_array($action, array('record', 'call')) && $row) {
	$formquestion = array(
		array('type' => 'date', 'name' => 'recorddate', 'label' => $langs->trans('Date'), 'value' => dol_now()),
		array('type' => 'text', 'name' => 'recordnote', 'label' => $langs->trans('Note')),
	);
	if ($action == 'record') {
		$levellabels = array();
		$levels = $mahnung->fetchLevels();
		foreach (is_array($levels) ? $levels : array() as $level) {
			$levellabels[$level->rowid] = $level->label;
		}
		array_unshift($formquestion, array('type' => 'select', 'name' => 'recordlevel', 'label' => $langs->trans('MahnungLevelReached'), 'values' => $levellabels, 'default' => ($row->next ? $row->next->rowid : '')));
	}
	$title = ($action == 'record' ? 'MahnungRecordReminder' : 'MahnungRecordCall');
	print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id, $langs->trans($title), $langs->trans($title.'Help'), 'confirm_'.$action, $formquestion, 0, 1);
}
$amounts = ($row ? $mahnung->getPenalties($row, dol_now()) : array('days' => 0, 'penalties' => 0.0, 'fees' => 0.0, 'nbfees' => 0, 'rate' => 0.0));
$details = array();	// Interest up to today and up to the last reminder
if ($closing) {
	$details['today'] = $mahnung->getPenaltyDetail($closing, dol_now(), 'today');
	if ($details['today']['lastreminder']) {
		$details['lastreminder'] = $mahnung->getPenaltyDetail($closing, dol_now(), 'lastreminder');
	}
}
$cancreatepenalty = ($closing && !$closing->penaltyinvoice && max(array_column($details, 'total') ?: array(0)) > 0);
if ($action == 'penaltyinvoice' && $cancreatepenalty) {
	$choices = array();
	foreach ($details as $until => $detail) {	// The user chooses the end of the interest
		$choices[$until] = $langs->trans($until == 'today' ? 'MahnungUntilToday' : 'MahnungUntilLastReminder', dol_print_date($detail['until'], 'day'), price($detail['total'], 0, $langs, 1, -1, -1, $conf->currency));
	}
	$formquestion = array(array('type' => 'select', 'name' => 'penaltyuntil', 'label' => $langs->trans('MahnungInterestUntil'), 'values' => $choices, 'default' => 'today'));
	print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id, $langs->trans('MahnungCreatePenaltyInvoice'), $langs->trans('MahnungConfirmPenaltyInvoiceChoose'), 'confirm_penaltyinvoice', $formquestion, 0, 1);
}

print '<div class="fichecenter"><table class="border tableforfield centpercent">';
if (!$row) {	// The real reason, and the page to change it
	$reason = $mahnung->getNotRemindedReason($user, $object);
	print '<tr><td><span class="opacitymedium">'.dolPrintLabel($reason['text']).'</span>';
	print ($reason['url'] ? ' <a href="'.dolPrintHTMLForAttributeUrl($reason['url']).'">'.dolPrintLabel($reason['link']).'</a>' : '').'</td></tr>';
} else {
	print '<tr><td class="titlefield">'.$langs->trans('MahnungLevelReached').'</td><td>';
	print ($row->last ? dolPrintLabel($row->last->label).' <span class="opacitymedium">'.dol_print_date($row->lastdate, 'dayhour').'</span>' : '').'</td></tr>';
	print '<tr><td>'.$langs->trans('MahnungNextReminder').'</td><td>';
	if ($row->next) {
		print ($row->due ? img_warning().' ' : '').dolPrintLabel($row->next->label).' <span class="opacitymedium">'.dol_print_date($row->nextdate, 'day');
		print ' ('.$langs->trans($row->next->byhand ? 'MahnungByHand' : (!$row->auto ? 'MahnungBeforeFirstRun' : ($jobenabled ? 'Automatic' : 'MahnungJobOff'))).')</span>';
	}
	print '</td></tr>';
	if ($row->installment !== '') {	// Payment schedule of the module Echeances: the installment reminded
		print '<tr><td>'.$langs->trans('MahnungInstallment').'</td><td>'.dol_print_date($row->refdate, 'day').' &nbsp; '.price($row->mc_remain, 0, $langs, 1, -1, -1, $row->currency).'</td></tr>';
	}
	print '<tr><td>'.$langs->trans('MahnungPromise').'</td><td>'.($row->promise ? dol_print_date($row->promise, 'day') : '');
	if ($row->promiseamount > 0) {
		print ' &nbsp; '.price($row->promiseamount, 0, $langs, 1, -1, -1, $conf->currency).' <span class="opacitymedium">('.$langs->trans('MahnungPromise'.dol_ucfirst($row->promisestatus)).')</span>';
	}
	print '</td></tr>';
	print '<tr><td>'.$langs->trans('MailTo').'</td><td>'.($to ? dolPrintLabel($to) : '<span class="opacitymedium">'.dolPrintLabel($langs->transnoentitiesnoconv('NoRecipientEmail', $object->thirdparty->name)).'</span>').'</td></tr>';
	if ($amounts['penalties'] + $amounts['fees'] > 0 || $row->penaltyinvoice) {
		print '<tr><td>'.$langs->trans('MahnungPenalties').'</td><td>'.price($amounts['penalties'], 0, $langs, 1, -1, -1, $conf->currency);
		print ' <span class="opacitymedium">('.$langs->trans('MahnungPenaltiesDays', $amounts['days']).($amounts['penalties'] > 0 ? ', '.price($amounts['rate']).' %' : '').')</span>';
		print ' + '.$langs->trans('MahnungFees').' '.price($amounts['fees'], 0, $langs, 1, -1, -1, $conf->currency);
		print ' <span class="opacitymedium">('.$langs->trans('MahnungFeesNb', (string) $amounts['nbfees']).')</span>';
		if ($row->penaltyinvoice) {
			$penaltyinvoice = new Facture($db);
			if ($penaltyinvoice->fetch($row->penaltyinvoice) > 0) {
				print ' &nbsp; '.$penaltyinvoice->getNomUrl(1);
			}
		}
		print '</td></tr>';
	}
}
print '</table></div>';

// Detail of the interest and the fees up to today: the lines of the invoice of the penalties
if ($closing && (!empty($details['today']['total']) || $closing->penaltyinvoice)) {
	$detail = $details['today'];
	print '<br>'.load_fiche_titre($langs->trans('MahnungClosing'), '', 'bill');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('Date').'</td><td>'.$langs->trans('Description').'</td><td class="right">'.$langs->trans('Amount').'</td></tr>';
	foreach ($detail['interest'] as $segment) {
		print '<tr class="oddeven"><td class="nowraponall">'.dol_print_date($segment['from'], 'day').' - '.dol_print_date($segment['to'], 'day').'</td>';
		print '<td>'.$langs->trans('MahnungInterestPeriod', price($segment['base'], 0, $langs, 1, -1, 'MT', $conf->currency), (string) $segment['days'], price($detail['rate'])).'</td>';
		print '<td class="right nowraponall">'.price($segment['amount'], 0, $langs, 1, -1, 'MT', $conf->currency).'</td></tr>';
	}
	foreach ($detail['fees'] as $fee) {
		print '<tr class="oddeven"><td class="nowraponall">'.dol_print_date($fee['date'], 'day').'</td><td>'.$langs->trans('MahnungFeeItem', dolPrintLabel($fee['level'])).'</td>';
		print '<td class="right nowraponall">'.price($fee['amount'], 0, $langs, 1, -1, 'MT', $conf->currency).'</td></tr>';
	}
	print '<tr class="liste_total"><td colspan="2">'.$langs->trans('Total').' <span class="opacitymedium">('.$langs->trans('MahnungInterestUntilDate', dol_print_date($detail['until'], 'day')).')</span></td>';
	print '<td class="right nowraponall">'.price($detail['total'], 0, $langs, 1, -1, 'MT', $conf->currency).'</td></tr>';
	if (isset($details['lastreminder'])) {
		print '<tr><td colspan="2"><span class="opacitymedium">'.$langs->trans('MahnungTotalUntilLastReminder', dol_print_date($details['lastreminder']['until'], 'day')).'</span></td>';
		print '<td class="right nowraponall opacitymedium">'.price($details['lastreminder']['total'], 0, $langs, 1, -1, 'MT', $conf->currency).'</td></tr>';
	}
	if ($closing->penaltyinvoice) {
		$penaltyinvoice = new Facture($db);
		if ($penaltyinvoice->fetch($closing->penaltyinvoice) > 0) {
			print '<tr><td colspan="3">'.$langs->trans('MahnungPenaltyInvoiceExists').': '.$penaltyinvoice->getNomUrl(1).'</td></tr>';
		}
	}
	print '</table></div>';
}

print '<div class="tabsAction">';
if ($row && $row->next) {
	$params = ($row->due ? array() : array('attr' => array('title' => $langs->trans('MahnungNextReminder').' '.dol_print_date($row->nextdate, 'day'))));
	print dolGetButtonAction('', $langs->trans('SendRemindByMail'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=send&token='.newToken(), '', $permissiontosend && $row->due, $params);
}
if ($row) {	// The PDF of the last level sent; when the next level is due, a menu also offers to record it and print it
	$printurl = $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=printpdf&token='.newToken();
	$newtab = array('target' => '_blank', 'rel' => 'noopener');
	$choices = array();
	if ($row->last) {
		$choices[] = array('lang' => 'mahnung@mahnung', 'enabled' => true, 'label' => $langs->trans('MahnungPrintCurrent', $row->last->label), 'url' => '', 'urlraw' => $printurl, 'perm' => $permissiontowrite, 'attr' => $newtab);
	}
	if ($row->due && $row->next) {
		$choices[] = array('lang' => 'mahnung@mahnung', 'enabled' => true, 'label' => $langs->trans('MahnungPrintRaise', $row->next->label), 'url' => '', 'urlraw' => $printurl.'&raise=1', 'perm' => $permissiontowrite, 'attr' => $newtab);
	}
	if (count($choices) > 1) {
		print dolGetButtonAction($langs->trans('MahnungPrintPdf'), '', 'default', $choices, '', $permissiontowrite);
	} elseif ($choices) {
		print dolGetButtonAction('', $choices[0]['label'], 'default', $choices[0]['urlraw'], '', $permissiontowrite, array('attr' => $newtab));
	} else {
		print dolGetButtonAction('', $langs->trans('MahnungPrintPdf'), 'default', $printurl, '', 0, array('attr' => array('title' => $langs->trans('MahnungPrintNoLevel'))));
	}
	print dolGetButtonAction('', $langs->trans('MahnungPromise'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=promise&token='.newToken(), '', $permissiontowrite);
	print dolGetButtonAction('', $langs->trans('MahnungRecordReminder'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=record&token='.newToken(), '', $permissiontowrite);
	print dolGetButtonAction('', $langs->trans('MahnungRecordCall'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=call&token='.newToken(), '', $permissiontowrite);
}
if ($cancreatepenalty) {	// Also once the invoice is paid: the closing of the dunning
	print dolGetButtonAction('', $langs->trans('MahnungCreatePenaltyInvoice'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=penaltyinvoice&token='.newToken(), '', $permissiontowrite && $user->hasRight('facture', 'creer'));
}
if ($object->dispute_status != 1) {
	print dolGetButtonAction('', $langs->trans('MahnungOpenDispute'), 'default', DOL_URL_ROOT.'/compta/facture/card.php?facid='.$object->id.'&action=editdispute_status&token='.newToken(), '', $user->hasRight('facture', 'creer'));
}
print '</div>';

print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Date').'</td><td>'.$langs->trans('Event').'</td><td>'.$langs->trans('MailTo').'</td></tr>';
foreach (is_array($events) ? array_reverse($events) : array() as $event) {
	print '<tr class="oddeven"><td class="nowraponall">'.dol_print_date($event->datep, 'dayhour').'</td>';
	print '<td><a href="'.DOL_URL_ROOT.'/comm/action/card.php?id='.((int) $event->id).'">'.img_picto('', 'action', 'class="pictofixedwidth"').dolPrintLabel($event->label).'</a></td>';
	print '<td>'.dolPrintLabel((string) $event->email_to).'</td></tr>';
}
if (empty($events)) {
	print '<tr><td colspan="3"><span class="opacitymedium">'.$langs->trans('None').'</span></td></tr>';
}
print '</table></div>';

llxFooter();
$db->close();
