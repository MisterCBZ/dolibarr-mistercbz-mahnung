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
 * \file    mahnung/class/mahnung.class.php
 * \ingroup mahnung
 * \brief   Engine of the reminders of unpaid customer invoices: levels, selection, sending, promises
 */

// All includes are here: the scheduled job only loads master.inc.php
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/payments.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT.'/cron/class/cronjob.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';


/**
 * Reminders of unpaid customer invoices by levels.
 * The agenda events linked to the invoices are the memory of the reminders sent and of the payment promises.
 */
class Mahnung
{
	/**
	 * Code of the event of a reminder sent, followed by the rowid of its level and CODE_SENT_SUFFIX
	 */
	const CODE_PREFIX = 'AC_MAHNUNG_';

	/**
	 * End of the code of the event of a reminder sent: the agenda shows it as an email
	 */
	const CODE_SENT_SUFFIX = '_SENTBYMAIL';

	/**
	 * Code of the event of a payment promise
	 */
	const CODE_PROMISE = 'AC_MAHNUNG_PROMISE';

	/**
	 * Code of the event recorded on an invoice when its penalty invoice is created, with the id of the penalty invoice in its extraparams
	 */
	const CODE_PENALTY_INVOICE = 'AC_MAHNUNG_PENALTYINV';

	/**
	 * Code of the event recorded on a thirdparty excluded from the reminders
	 */
	const CODE_EXCLUDED = 'AC_MAHNUNG_EXCLUDED';

	/**
	 * Code of the event of a phone call recorded on an invoice: in the history, the level does not change
	 */
	const CODE_CALL = 'AC_MAHNUNG_CALL';

	/**
	 * Value of joinnotice of a level: the reminder of each invoice (PDF) and the invoice are attached to the email
	 */
	const JOIN_PDF = 3;

	/**
	 * Document model of the reminder of an invoice when the setup has none: the clone of the invoice model sponge
	 */
	const PDF_DEFAULT_MODEL = 'mahnungsponge';

	/**
	 * Type of the email templates of the module: not 'facture_send', so the reminder jobs of the core never take them.
	 * The core already knows it as a type of the invoices (FormMail::getEMailTemplate()).
	 */
	const TEMPLATE_TYPE = 'facture_relance';

	/**
	 * @var array<string,string> Ages of the aged balance and their language keys
	 */
	const AGINGS = array('aging_notdue' => 'MahnungAgingNotDue', 'aging_30' => 'MahnungAging30', 'aging_60' => 'MahnungAging60', 'aging_90' => 'MahnungAging90', 'aging_more' => 'MahnungAgingMore');

	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var int Entity, set by the scheduled job
	 */
	public $entity;

	/**
	 * @var string Error
	 */
	public $error = '';

	/**
	 * @var string[] Errors of the last sending, one per email not sent
	 */
	public $errors = array();

	/**
	 * @var string[] Warnings of the last sending: an email sent without the PDF of an invoice, a customer without email
	 */
	public $warnings = array();

	/**
	 * @var string Output of the last sending
	 */
	public $output = '';

	/**
	 * @var string[] Emails of the last sending sent without the PDF of an invoice: an error of the scheduled job, nobody reads its output at night
	 */
	private $missingfiles = array();

	/**
	 * @var array<string,CEmailTemplate|ModelMail|int> Email templates by level and language, searched once per run
	 */
	private $templates = array();

	/**
	 * @var int Id of the payment mode "direct debit", read once
	 */
	private $directdebitmode;

	/**
	 * @var ?array<int,stdClass> Levels of the last fetchLevels(), for the fees and the level of the interest
	 */
	private $levelcache = null;


	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Load the levels, active or not (a disabled level already sent keeps its rank)
	 *
	 * @return	array<int,stdClass>|int<-1,-1>	Levels by rowid sorted by number of days (template_label is empty if the template was deleted), -1 if error
	 */
	public function fetchLevels()
	{
		$sql = "SELECT l.rowid, l.label, l.nbdays, l.fk_c_type_contact, l.percustomer, l.byhand, l.joinnotice, l.fk_email_template, l.fee, l.fee_private, l.pdf_textsource, l.active, t.label as template_label";
		$sql .= " FROM ".$this->db->prefix()."mahnung_level as l";
		$sql .= " LEFT JOIN ".$this->db->prefix()."c_email_templates as t ON t.rowid = l.fk_email_template";
		$sql .= " WHERE l.entity IN (".getEntity('mahnung').")";
		$sql .= $this->db->order('l.nbdays', 'ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}
		$levels = array();
		while ($obj = $this->db->fetch_object($resql)) {
			foreach (array('rowid', 'nbdays', 'fk_c_type_contact', 'percustomer', 'byhand', 'joinnotice', 'fk_email_template', 'pdf_textsource', 'active') as $field) {
				$obj->$field = (int) $obj->$field;
			}
			$obj->fee = (float) $obj->fee;
			$obj->fee_private = (float) $obj->fee_private;
			$obj->template_label = (string) $obj->template_label;
			$levels[$obj->rowid] = $obj;
		}
		$this->levelcache = $levels;

		return $levels;
	}

	/**
	 * Create or update a level of the invoices. A level is never deleted but disabled: the events of its reminders keep its rowid.
	 *
	 * @param	User	$user		User saving, must be an administrator
	 * @param	array{rowid:int,label:string,nbdays:int,fk_c_type_contact:int,percustomer:int,byhand?:int,joinnotice?:int,fk_email_template:int,fee?:float,fee_private?:float,active:int}	$level	Values of the level, rowid 0 to create it
	 * @return	int		Rowid of the level if OK, <0 if KO
	 * @see fetchLevels()
	 */
	public function saveLevel(User $user, array $level)
	{
		global $conf, $langs;

		$langs->loadLangs(array('admin', 'bills', 'mahnung@mahnung'));
		if (!$user->admin) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if ($level['label'] === '' || $level['fk_email_template'] <= 0) {
			$this->error = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv($level['label'] === '' ? 'Label' : 'EmailTemplate'));
			return -1;
		}

		$values = array(
			'label' => "'".$this->db->escape(dol_trunc($level['label'], 128, 'right', 'UTF-8', 1))."'",
			'nbdays' => (int) $level['nbdays'],
			'fk_c_type_contact' => (int) $level['fk_c_type_contact'],
			'percustomer' => (int) $level['percustomer'],
			'byhand' => (int) ($level['byhand'] ?? 0),
			'joinnotice' => (int) ($level['joinnotice'] ?? 0),
			'fk_email_template' => (int) $level['fk_email_template'],
			'fee' => (string) (float) price2num(max(0.0, (float) ($level['fee'] ?? 0)), 'MT'),			// Dunning fee of a company at this level, a dot as decimal separator
			'fee_private' => (string) (float) price2num(max(0.0, (float) ($level['fee_private'] ?? 0)), 'MT'),	// Dunning fee of a private customer at this level
			'active' => (int) $level['active'],
		);
		$this->levelcache = null;
		// The same days as another level: refused before the unique key, whose error would abort the transaction with PostgreSQL
		$sql = "SELECT rowid FROM ".$this->db->prefix()."mahnung_level WHERE entity = ".((int) $conf->entity);
		$sql .= " AND nbdays = ".((int) $level['nbdays'])." AND rowid <> ".((int) $level['rowid']);
		$resql = $this->db->query($sql);
		if (!$resql || $this->db->num_rows($resql)) {
			$this->error = ($resql ? $langs->trans('MahnungErrorSameDays') : $this->db->lasterror());
			return -1;
		}
		if ($level['rowid'] > 0) {
			$sets = array();
			foreach ($values as $field => $value) {
				$sets[] = $field." = ".$value;
			}
			// @phan-suppress-next-line SqlInjection	(values cast or escaped above)
			$sql = "UPDATE ".$this->db->prefix()."mahnung_level SET ".implode(', ', $sets)." WHERE rowid = ".((int) $level['rowid'])." AND entity = ".((int) $conf->entity);
		} else {
			// @phan-suppress-next-line SqlInjection	(fields written above)
			$sql = "INSERT INTO ".$this->db->prefix()."mahnung_level (entity, ".implode(', ', array_keys($values)).")";
			// @phan-suppress-next-line SqlInjection	(values cast or escaped above)
			$sql .= " VALUES (".((int) $conf->entity).", ".implode(', ', $values).")";
		}
		if (!$this->db->query($sql)) {
			$this->error = ($this->db->lasterrno() == 'DB_ERROR_RECORD_ALREADY_EXISTS' ? $langs->trans('MahnungErrorSameDays') : $this->db->lasterror());
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}

		return ($level['rowid'] > 0 ? (int) $level['rowid'] : $this->db->last_insert_id($this->db->prefix().'mahnung_level'));
	}

	/**
	 * State of the reminders of one invoice. No access to the database.
	 * The next level is the first active level after the most advanced level sent: never a jump back, never two levels the same day,
	 * never a level before the due date once the invoice is due.
	 *
	 * @param	array<int,stdClass>	$levels		Levels by rowid sorted by number of days, as returned by fetchLevels()
	 * @param	int					$refdate	Reference date of the invoice (due date)
	 * @param	array<int,int>		$sent		Date of the reminder sent for each level, by rowid of level
	 * @param	int					$promise	Date of the payment promise, 0 if none
	 * @param	int					$startdate	Levels reached before this date are not sent automatically
	 * @param	int					$today		First hour of the day of the reading
	 * @param	bool				$beforedue	False for a direct debit: no level before the due date, the bank takes the money that day
	 * @return	stdClass			Object with last (level), lastdate, next (level), nextdate and auto (next level can be sent by the job: reached after the start date and not by hand)
	 */
	public function computeState(array $levels, $refdate, array $sent, $promise, $startdate, $today, $beforedue = true)
	{
		$state = (object) array('last' => null, 'lastdate' => 0, 'next' => null, 'nextdate' => 0, 'auto' => false);
		foreach ($sent as $levelid => $datep) {
			if (isset($levels[$levelid]) && (!$state->last || $levels[$levelid]->nbdays > $state->last->nbdays)) {
				$state->last = $levels[$levelid];
				$state->lastdate = $datep;
			}
		}
		foreach ($levels as $level) {
			if ($level->active && (!$state->last || $level->nbdays > $state->last->nbdays) && ($level->nbdays >= 0 || ($refdate > $today && $beforedue))) {
				$state->next = $level;
				break;
			}
		}
		if ($state->next) {
			$leveldate = dol_time_plus_duree($refdate, $state->next->nbdays, 'd', 0, 'tzserver');
			$state->nextdate = $leveldate;
			if ($state->last) {	// Wait for the gap between the two levels
				$state->nextdate = max($state->nextdate, dol_time_plus_duree(dol_get_first_hour($state->lastdate), $state->next->nbdays - $state->last->nbdays, 'd', 0, 'tzserver'));
			}
			if ($promise) {		// Nothing up to the promised day
				$state->nextdate = max($state->nextdate, dol_time_plus_duree(dol_get_first_hour($promise), 1, 'd', 0, 'tzserver'));
			}
			$state->auto = ($leveldate >= $startdate && empty($state->next->byhand));
		}

		return $state;
	}

	/**
	 * Unpaid customer invoices in the circuit of the reminders, with the state of their reminders.
	 * A missed day is caught up: an invoice is due when the date of its next level is today or before.
	 *
	 * @param	User		$user		User reading, a user without the right to see all customers only gets its own customers
	 * @param	int			$now		Date of the reading
	 * @param	int[]		$socids		Only the invoices of these thirdparties, all if empty
	 * @param	int			$saleid		Only the customers of this sales representative
	 * @param	int			$invoiceid	Only this invoice, even if no level is reached yet
	 * @param	bool		$all		All the invoices to pay, as a whole, even if no level is reached yet, disputed, excluded or by direct debit (statement of account)
	 * @return	array<int,stdClass>|int<-1,-1>	Invoices by id (see computeState() for the state, plus promise and due), -1 if error
	 */
	public function getInvoices(User $user, $now, array $socids = array(), $saleid = 0, $invoiceid = 0, $all = false)
	{
		global $conf, $langs;

		if (!$user->hasRight('mahnung', 'read') || !$user->hasRight('facture', 'lire') || $user->socid > 0) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if (!$user->hasRight('societe', 'client', 'voir')) {
			$saleid = $user->id;
		}
		$levels = $this->fetchLevels();
		if (!is_array($levels)) {
			return -1;
		}
		$first = reset($levels);	// Fewest days, active or not: computeState() chooses the next level
		if (!$first && !$all) {
			return array();
		}
		$today = dol_get_first_hour($now);
		$startdate = dol_get_first_hour(getDolGlobalInt('MAHNUNG_START_DATE') ?: $now);

		// Amounts paid, credit notes and deposits used, like Societe::getOutstandingBills()
		$sql = "SELECT f.rowid, f.ref, f.type, f.fk_soc, f.fk_projet, f.datef, COALESCE(f.date_lim_reglement, f.datef) as refdate, f.total_ttc, f.last_main_doc, f.fk_mode_reglement,";
		$sql .= " f.multicurrency_code, f.multicurrency_tx, f.multicurrency_total_ttc,";
		$sql .= " f.retained_warranty, f.retained_warranty_date_limit,";
		$sql .= " s.nom as socname, s.email, s.default_lang, s.tva_intra, s.siren, s.siret, s.ape, s.idprof4, s.idprof5, s.idprof6, s.euid, te.code as typent_code,";
		$sql .= $this->getTagSql('MAHNUNG_NOFEE_CATEGORY', 'nofee').", ".$this->getTagSql('MAHNUNG_NOINTEREST_CATEGORY', 'nointerest').",";	// Customers without fees, without interest
		$sql .= " (SELECT SUM(pf.amount) FROM ".$this->db->prefix()."paiement_facture as pf WHERE pf.fk_facture = f.rowid) as paid,";
		$sql .= " (SELECT SUM(rc.amount_ttc) FROM ".$this->db->prefix()."societe_remise_except as rc, ".$this->db->prefix()."facture as fs";
		$sql .= " WHERE rc.fk_facture_source = fs.rowid AND rc.fk_facture = f.rowid AND fs.type IN (".$this->db->sanitize(Facture::TYPE_STANDARD.", ".Facture::TYPE_CREDIT_NOTE.", ".Facture::TYPE_SITUATION).")) as creditnotes,";
		$sql .= " (SELECT SUM(rc.amount_ttc) FROM ".$this->db->prefix()."societe_remise_except as rc, ".$this->db->prefix()."facture as fs";
		$sql .= " WHERE rc.fk_facture_source = fs.rowid AND rc.fk_facture = f.rowid AND fs.type = ".((int) Facture::TYPE_DEPOSIT).") as deposits";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " LEFT JOIN ".$this->db->prefix()."c_typent as te ON te.id = s.fk_typent";
		$sql .= " WHERE f.entity IN (".getEntity('invoice', 0).")";	// One entity per run, like the reminder job of the core
		$sql .= " AND f.fk_statut = ".((int) Facture::STATUS_VALIDATED)." AND f.paye = 0";
		$sql .= " AND f.type IN (".$this->db->sanitize(Facture::TYPE_STANDARD.", ".Facture::TYPE_REPLACEMENT.", ".Facture::TYPE_DEPOSIT.", ".Facture::TYPE_SITUATION).")";
		if (!$all) {
			$sql .= " AND COALESCE(f.dispute_status, 0) <> 1";
		}
		if (getDolGlobalInt('MAHNUNG_EXCLUDED_CATEGORY') > 0 && !$all) {	// Also when the module Tags is disabled later
			$sql .= " AND NOT EXISTS (SELECT cs.fk_soc FROM ".$this->db->prefix()."categorie_societe as cs";
			$sql .= " WHERE cs.fk_soc = f.fk_soc AND cs.fk_categorie = ".getDolGlobalInt('MAHNUNG_EXCLUDED_CATEGORY').")";
		}
		if ($invoiceid > 0) {
			$sql .= " AND f.rowid = ".((int) $invoiceid);
		} elseif (!$all) {
			$sql .= " AND COALESCE(f.date_lim_reglement, f.datef) <= '".$this->db->idate(dol_time_plus_duree($today, -$first->nbdays, 'd', 0, 'tzserver'))."'";
		}
		if (!empty($socids)) {
			$sql .= " AND f.fk_soc IN (".$this->db->sanitize(implode(',', array_map('intval', $socids))).")";
		}
		if ($saleid > 0) {
			$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = f.fk_soc AND sc.fk_user = ".((int) $saleid).")";
		}
		$sql .= $this->db->order('refdate,f.rowid', 'ASC,ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}
		$rows = array();
		$companies = array();	// One answer per customer: the object of the core is heavy to build
		$decimals = getDolGlobalInt('MAIN_MAX_DECIMALS_TOT', 2);	// Rounding of price2num(..., 'MT'), which reads the language at each call: too slow for many invoices
		while ($obj = $this->db->fetch_object($resql)) {
			$paid = round((float) $obj->paid + (float) $obj->creditnotes + (float) $obj->deposits, $decimals);
			$remain = round((float) $obj->total_ttc - $paid, $decimals);
			$refdate = (int) $this->db->jdate($obj->refdate);
			$dues = array(array($refdate, (float) $obj->total_ttc));	// Amounts due by date, for the interest
			if ($remain > 0 && (float) $obj->retained_warranty > 0 && $obj->retained_warranty_date_limit) {
				// Like Facture::hasDelay(), the retained warranty is due at its own date: the rest is reminded first, then the warranty from its date
				$warranty = $this->getRetainedWarranty($obj);
				$warrantydate = (int) $this->db->jdate($obj->retained_warranty_date_limit);
				if ($warranty > 0) {
					$dues = array(array($refdate, round((float) $obj->total_ttc - $warranty, $decimals)), array(dol_get_first_hour($warrantydate), $warranty));
				}
				if ($warranty > 0 && $remain <= $warranty) {
					$refdate = max($refdate, $warrantydate);
				} elseif ($warranty > 0 && $warrantydate > $today) {
					$remain = round($remain - $warranty, $decimals);
				}
			}
			if ($remain > 0) {
				$rows[(int) $obj->rowid] = array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'socid' => (int) $obj->fk_soc, 'socname' => $obj->socname,
					'email' => (string) $obj->email, 'default_lang' => (string) $obj->default_lang, 'fk_projet' => (int) $obj->fk_projet,
					'last_main_doc' => (string) $obj->last_main_doc, 'datef' => (int) $this->db->jdate($obj->datef), 'refdate' => $refdate, 'total_ttc' => (float) $obj->total_ttc, 'paid' => $paid, 'remain' => $remain,
					'penaltysubject' => !($obj->nofee && $obj->nointerest), 'nofee' => (bool) $obj->nofee, 'nointerest' => (bool) $obj->nointerest,
					'iscompany' => ($companies[$obj->fk_soc] ??= $this->isACompany($obj)), 'penaltyinvoice' => 0,
					'currency' => $conf->currency, 'mc_rate' => 1.0, 'mc_total' => (float) $obj->total_ttc, 'mc_paid' => $paid, 'mc_remain' => $remain,
					'installment' => '', 'installments' => array(), 'directdebit' => ((int) $obj->fk_mode_reglement == $this->getDirectDebitMode()),
					'dues' => $dues, 'payments' => array());
				if ($obj->multicurrency_code && $obj->multicurrency_code != $conf->currency && (float) $obj->multicurrency_tx > 0) {	// Amounts in the currency of the invoice
					$rows[(int) $obj->rowid] = array_merge($rows[(int) $obj->rowid], array('currency' => $obj->multicurrency_code, 'mc_rate' => (float) $obj->multicurrency_tx,
						'mc_total' => (float) $obj->multicurrency_total_ttc, 'mc_remainbefore' => round((float) $obj->total_ttc - $paid, $decimals)));
				}
			}
		}
		if ($this->setForeignAmounts($rows, $decimals) < 0) {
			return -1;
		}
		if (empty($rows)) {
			return array();
		}
		if (isModEnabled('installments') && $this->applyInstallments($rows, $today, $decimals, $all) < 0) {
			return -1;	// Never reminded as a whole: the installments not due yet would be asked for
		}
		if ($this->forgetDirectDebitsInProgress($rows, $all) < 0) {
			return -1;
		}
		if (empty($rows)) {
			return array();
		}
		$this->markPenaltyInvoices($rows);
		if ($this->addTimelines($rows, $decimals) < 0) {
			return -1;
		}

		$events = $this->getEvents(array_keys($rows));
		if (!is_array($events)) {
			return -1;
		}
		$sent = array();
		$feelevels = array();	// Levels of all the reminders sent of each invoice, all installments: each reminder sent adds the fee of its level
		$feeevents = array();	// The same with their dates, for the invoice of the penalties
		$promise = array();
		$promiseamount = array();
		foreach ($events as $event) {	// In the order they were recorded: the last one wins
			$reg = array();
			if ($event->code == self::CODE_PROMISE) {
				$promise[$event->fk_element] = $event->datep;
				$promiseamount[$event->fk_element] = array((float) (json_decode((string) $event->extraparams, true)['amount'] ?? 0), $event->datec);
			} elseif ($event->code == self::CODE_PENALTY_INVOICE) {
				$rows[$event->fk_element]['penaltyinvoice'] = (int) (json_decode((string) $event->extraparams, true)['invoice'] ?? 0);
			} elseif (preg_match('/^'.self::CODE_PREFIX.'(\d+)'.self::CODE_SENT_SUFFIX.'$/', $event->code, $reg)) {
				$feelevels[$event->fk_element][] = (int) $reg[1];
				$feeevents[$event->fk_element][] = array((int) $reg[1], (int) $event->datep);
				if ($this->isSameInstallment($event, $rows[$event->fk_element]['installment'])) {
					$sent[$event->fk_element][(int) $reg[1]] = $event->datep;
				}
			}
		}
		if ($this->forgetDeletedPenaltyInvoices($rows) < 0) {
			return -1;
		}
		$promisestatus = $this->getPromiseStatus($promise, $promiseamount, $today);
		if (!is_array($promisestatus)) {
			return -1;
		}
		$result = array();
		foreach ($rows as $id => $row) {
			$state = $this->computeState($levels, $row['refdate'], $sent[$id] ?? array(), $promise[$id] ?? 0, $startdate, $today, !$row['directdebit']);
			$result[$id] = (object) array_merge($row, (array) $state, array('promise' => $promise[$id] ?? 0, 'due' => ($state->next && $state->nextdate <= $today),
				'promiseamount' => ($promiseamount[$id][0] ?? 0.0), 'promisestatus' => ($promisestatus[$id] ?? ''), 'feelevels' => ($feelevels[$id] ?? array()),
				'feeevents' => ($feeevents[$id] ?? array())));
		}

		return $result;
	}

	/**
	 * Timelines of the interest of invoices: the amounts due by date (the installments of a payment schedule of the module Echeances replace
	 * the due date of the invoice, the last one gets what the schedule misses) and the payments by date (payments, credit notes and deposits
	 * used, at the date of their discount). The interest runs on what is due and not paid yet, day by day.
	 *
	 * @param	array<int,array<string,mixed>>	$rows		Invoices with 'dues' (by the due date of the invoice) and 'total_ttc', changed in place
	 * @param	int								$decimals	Decimals of the totals
	 * @return	int											0 if OK, -1 if error
	 */
	private function addTimelines(array &$rows, $decimals)
	{
		if (empty($rows)) {
			return 0;
		}
		$in = implode(',', array_map('intval', array_keys($rows)));
		if (isModEnabled('installments')) {
			$sql = "SELECT s.fk_element, l.date_due, l.amount FROM ".$this->db->prefix()."installments_line as l";
			$sql .= " INNER JOIN ".$this->db->prefix()."installments_schedule as s ON s.rowid = l.fk_schedule";
			$sql .= " WHERE s.element = 'facture' AND s.billing = 0 AND l.status <> 9 AND s.fk_element IN (".$this->db->sanitize($in).")";
			$sql .= $this->db->order('s.fk_element,l.date_due,l.rang,l.rowid', 'ASC,ASC,ASC,ASC');
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$schedules = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$schedules[(int) $obj->fk_element][] = array(dol_get_first_hour((int) $this->db->jdate($obj->date_due)), (float) $obj->amount);
			}
			foreach ($schedules as $id => $dues) {	// Never more than the invoice (lowered after its schedule was made), what the schedule misses goes to its last one
				$left = $rows[$id]['total_ttc'];
				foreach ($dues as $key => $due) {
					$dues[$key][1] = round(min($due[1], max(0.0, $left)), $decimals);
					$left = round($left - $dues[$key][1], $decimals);
				}
				$dues[count($dues) - 1][1] = round($dues[count($dues) - 1][1] + max(0.0, $left), $decimals);
				$rows[$id]['dues'] = $dues;
			}
		}
		$sql = "SELECT pf.fk_facture as id, p.datep as datep, pf.amount as amount FROM ".$this->db->prefix()."paiement_facture as pf";
		$sql .= " INNER JOIN ".$this->db->prefix()."paiement as p ON p.rowid = pf.fk_paiement WHERE pf.fk_facture IN (".$this->db->sanitize($in).")";
		$sql2 = "SELECT rc.fk_facture as id, rc.datec as datep, rc.amount_ttc as amount FROM ".$this->db->prefix()."societe_remise_except as rc";
		$sql2 .= " INNER JOIN ".$this->db->prefix()."facture as fs ON fs.rowid = rc.fk_facture_source";
		$sql2 .= " WHERE rc.fk_facture IN (".$this->db->sanitize($in).") AND fs.type IN (".$this->db->sanitize(Facture::TYPE_STANDARD.", ".Facture::TYPE_CREDIT_NOTE.", ".Facture::TYPE_SITUATION.", ".Facture::TYPE_DEPOSIT).")";
		foreach (array($sql, $sql2) as $query) {
			$resql = $this->db->query($query);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$rows[(int) $obj->id]['payments'][] = array(dol_get_first_hour((int) $this->db->jdate($obj->datep)), (float) $obj->amount);
			}
		}

		return 0;
	}

	/**
	 * Invoice to close with its invoice of the penalties: the invoice as getInvoices() reads it while it is reminded, else (paid, in dispute,
	 * customer excluded) the parts the penalties need. A paid invoice still owes the interest up to its payment and the fees of its reminders.
	 *
	 * @param	User	$user		User reading
	 * @param	int		$invoiceid	Invoice
	 * @param	int		$now		Date of the reading
	 * @return	stdClass|int<-1,0>	Invoice, 0 if not an invoice of the module (draft, abandoned, credit note), -1 if error
	 */
	public function getClosingRow(User $user, $invoiceid, $now)
	{
		global $conf;

		$rows = $this->getInvoices($user, $now, array(), 0, $invoiceid);
		if (!is_array($rows)) {
			return -1;
		}
		if (isset($rows[$invoiceid])) {
			return $rows[$invoiceid];
		}
		$sql = "SELECT f.rowid, f.ref, f.type, f.fk_soc, f.fk_projet, COALESCE(f.date_lim_reglement, f.datef) as refdate, f.total_ttc, f.retained_warranty, f.retained_warranty_date_limit,";
		$sql .= " s.nom as socname, s.tva_intra, s.siren, s.siret, s.ape, s.idprof4, s.idprof5, s.idprof6, s.euid, te.code as typent_code,";
		$sql .= $this->getTagSql('MAHNUNG_NOFEE_CATEGORY', 'nofee').", ".$this->getTagSql('MAHNUNG_NOINTEREST_CATEGORY', 'nointerest');
		$sql .= " FROM ".$this->db->prefix()."facture as f INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " LEFT JOIN ".$this->db->prefix()."c_typent as te ON te.id = s.fk_typent";
		$sql .= " WHERE f.rowid = ".((int) $invoiceid)." AND f.entity IN (".getEntity('invoice').")";
		$sql .= " AND (f.fk_statut = ".((int) Facture::STATUS_VALIDATED)." OR (f.fk_statut = ".((int) Facture::STATUS_CLOSED)." AND f.paye = 1))";	// Not abandoned
		$sql .= " AND f.type IN (".$this->db->sanitize(Facture::TYPE_STANDARD.", ".Facture::TYPE_REPLACEMENT.", ".Facture::TYPE_DEPOSIT.", ".Facture::TYPE_SITUATION).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return 0;
		}
		$decimals = getDolGlobalInt('MAIN_MAX_DECIMALS_TOT', 2);
		$refdate = (int) $this->db->jdate($obj->refdate);
		$dues = array(array($refdate, (float) $obj->total_ttc));
		if ((float) $obj->retained_warranty > 0 && $obj->retained_warranty_date_limit) {
			$warranty = $this->getRetainedWarranty($obj);
			if ($warranty > 0) {
				$dues = array(array($refdate, round((float) $obj->total_ttc - $warranty, $decimals)), array(dol_get_first_hour((int) $this->db->jdate($obj->retained_warranty_date_limit)), $warranty));
			}
		}
		$rows = array((int) $obj->rowid => array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'socid' => (int) $obj->fk_soc, 'socname' => $obj->socname, 'fk_projet' => (int) $obj->fk_projet,
			'refdate' => $refdate, 'total_ttc' => (float) $obj->total_ttc, 'remain' => 0.0, 'penaltysubject' => !($obj->nofee && $obj->nointerest),
			'nofee' => (bool) $obj->nofee, 'nointerest' => (bool) $obj->nointerest, 'iscompany' => $this->isACompany($obj),
			'penaltyinvoice' => 0, 'currency' => $conf->currency, 'mc_rate' => 1.0, 'installment' => '', 'installments' => array(), 'dues' => $dues, 'payments' => array(),
			'last' => null, 'next' => null));
		$this->markPenaltyInvoices($rows);
		if ($this->addTimelines($rows, $decimals) < 0) {
			return -1;
		}
		$events = $this->getEvents(array((int) $obj->rowid));
		if (!is_array($events)) {
			return -1;
		}
		$row = &$rows[(int) $obj->rowid];
		$row['feelevels'] = array();
		$row['feeevents'] = array();
		foreach ($events as $event) {
			$reg = array();
			if ($event->code == self::CODE_PENALTY_INVOICE) {
				$row['penaltyinvoice'] = (int) (json_decode((string) $event->extraparams, true)['invoice'] ?? 0);
			} elseif (preg_match('/^'.self::CODE_PREFIX.'(\d+)'.self::CODE_SENT_SUFFIX.'$/', $event->code, $reg)) {
				$row['feelevels'][] = (int) $reg[1];
				$row['feeevents'][] = array((int) $reg[1], (int) $event->datep);
			}
		}
		unset($row);
		if ($this->forgetDeletedPenaltyInvoices($rows) < 0) {
			return -1;
		}
		$paid = array_sum(array_column($rows[(int) $obj->rowid]['payments'], 1));
		$rows[(int) $obj->rowid]['remain'] = max(0.0, round((float) $obj->total_ttc - $paid, $decimals));

		return (object) $rows[(int) $obj->rowid];
	}

	/**
	 * Paid and remaining amounts in the currency of the invoices in a foreign currency, like CommonInvoice::getRemainToPay(1):
	 * payments, credit notes and deposits in this currency. One query, only when such invoices are reminded.
	 *
	 * @param	array<int,array<string,mixed>>	$rows		Invoices being read by getInvoices(), changed in place
	 * @param	int								$decimals	Decimals of the totals
	 * @return	int											0 if OK, -1 if error
	 */
	private function setForeignAmounts(array &$rows, $decimals)
	{
		$ids = array();
		foreach ($rows as $id => $row) {
			if (isset($row['mc_remainbefore'])) {
				$ids[] = $id;
			}
		}
		if (empty($ids)) {
			return 0;
		}
		$sql = "SELECT f.rowid, (SELECT SUM(pf.multicurrency_amount) FROM ".$this->db->prefix()."paiement_facture as pf WHERE pf.fk_facture = f.rowid) as paid,";
		$sql .= " (SELECT SUM(rc.multicurrency_amount_ttc) FROM ".$this->db->prefix()."societe_remise_except as rc, ".$this->db->prefix()."facture as fs";	// Credit notes and deposits used
		$sql .= " WHERE rc.fk_facture_source = fs.rowid AND rc.fk_facture = f.rowid";
		$sql .= " AND fs.type IN (".$this->db->sanitize(Facture::TYPE_STANDARD.", ".Facture::TYPE_CREDIT_NOTE.", ".Facture::TYPE_SITUATION.", ".Facture::TYPE_DEPOSIT).")) as discounts";
		$sql .= " FROM ".$this->db->prefix()."facture as f WHERE f.rowid IN (".$this->db->sanitize(implode(',', $ids)).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$row = &$rows[(int) $obj->rowid];
			$row['mc_paid'] = round((float) $obj->paid + (float) $obj->discounts, $decimals);
			$remain = round($row['mc_total'] - $row['mc_paid'], $decimals);
			// A retained warranty not due yet lowers the rest in the currency of the company: the same share in the currency of the invoice
			$row['mc_remain'] = ($row['mc_remainbefore'] > 0 && $row['remain'] < $row['mc_remainbefore'] ? round($remain * $row['remain'] / $row['mc_remainbefore'], $decimals) : $remain);
			unset($row['mc_remainbefore'], $row);
		}

		return 0;
	}

	/**
	 * Invoices with a schedule of expected payments (module Echeances): reminded installment by installment. What is paid goes to the
	 * installments by date, like in the module Echeances; the reference date is the oldest unpaid installment, the rest to pay the unpaid
	 * part of the installments due (of the next one before its date), the late installments kept for the penalties. The installments never
	 * ask for more than the rest to pay of the invoice (an invoice lowered after its schedule was made), what the schedule misses goes to its last one.
	 * An installment is known by its due date: the module Echeances writes its lines again at each change of the schedule.
	 *
	 * @param	array<int,array<string,mixed>>	$rows		Invoices being read by getInvoices(), changed in place
	 * @param	int								$today		First hour of the day of the reading
	 * @param	int								$decimals	Decimals of the totals
	 * @param	bool							$whole		Statement of account: the rest to pay of the whole invoice, with its parts by date for the ages
	 * @return	int											0 if OK, -1 if the schedules could not be read (error set)
	 */
	private function applyInstallments(array &$rows, $today, $decimals, $whole = false)
	{
		global $langs;

		$sql = "SELECT s.fk_element, l.date_due, l.amount, l.fk_mode_reglement, l.fk_prelevement_demande FROM ".$this->db->prefix()."installments_line as l";
		$sql .= " INNER JOIN ".$this->db->prefix()."installments_schedule as s ON s.rowid = l.fk_schedule";
		$sql .= " WHERE s.element = 'facture' AND s.billing = 0 AND l.status <> 9";	// 9: installment abandoned
		$sql .= " AND s.fk_element IN (".$this->db->sanitize(implode(',', array_map('intval', array_keys($rows)))).")";
		$sql .= $this->db->order('s.fk_element,l.date_due,l.rang,l.rowid', 'ASC,ASC,ASC,ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			$langs->load('mahnung@mahnung');
			$this->error = $langs->trans('MahnungErrorInstallments', $this->db->lasterror());
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}
		$unpaid = array();
		$left = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$id = (int) $obj->fk_element;
			$rows[$id]['installmentdebits'][] = (int) $obj->fk_prelevement_demande;	// The requests of the module: the ones of the other installments do not stop this one
			$left[$id] ??= $rows[$id]['paid'];
			$paid = min((float) $obj->amount, max(0.0, $left[$id]));
			$left[$id] -= $paid;
			if (round((float) $obj->amount - $paid, $decimals) > 0) {
				$unpaid[$id][] = array(substr((string) $obj->date_due, 0, 10), dol_get_first_hour((int) $this->db->jdate($obj->date_due)), round((float) $obj->amount - $paid, $decimals), (float) $obj->amount,
					(int) $obj->fk_mode_reglement, (int) $obj->fk_prelevement_demande);
			}
		}
		foreach ($unpaid as $id => $installments) {
			$left = $rows[$id]['remain'];
			$parts = array();	// Unpaid part of each installment, within the rest to pay of the invoice
			foreach ($installments as $installment) {
				$part = min($installment[2], max(0.0, $left));
				$left = round($left - $part, $decimals);
				$parts[] = array($installment[1], $part);
			}
			$parts[count($parts) - 1][1] = round($parts[count($parts) - 1][1] + max(0.0, $left), $decimals);
			$due = 0.0;
			$amount = 0.0;
			$late = array();
			foreach ($installments as $i => $installment) {
				$due += ($installment[1] <= $today ? $parts[$i][1] : 0.0);
				$amount += ($installment[1] <= $today ? $installment[3] - $installment[2] + $parts[$i][1] : 0.0);	// Its paid part and its rest
				if ($installment[1] < $today && $parts[$i][1] > 0) {
					$late[] = $parts[$i];
				}
			}
			if ($whole) {	// Statement of account: the whole invoice, from its oldest unpaid installment
				$rows[$id] = array_merge($rows[$id], array('refdate' => $installments[0][1], 'installments' => $late, 'parts' => $parts));
				continue;
			}
			$remain = round($due ?: $parts[0][1], $decimals);
			$amount = ($due ? $amount : $installments[0][3] - $installments[0][2] + $parts[0][1]);	// Amount of the installments reminded, shown in the email
			$ratio = ($rows[$id]['total_ttc'] != 0 ? $rows[$id]['mc_total'] / $rows[$id]['total_ttc'] : 1.0);
			$directdebit = ($installments[0][4] ? $installments[0][4] == $this->getDirectDebitMode() : $rows[$id]['directdebit']);	// Mode of the installment, else of the invoice
			$rows[$id] = array_merge($rows[$id], array('installment' => $installments[0][0], 'refdate' => $installments[0][1], 'remain' => $remain, 'installments' => $late, 'directdebit' => $directdebit,
				'installmentdebit' => $installments[0][5],
				'mc_remain' => round($remain * $ratio, $decimals), 'mc_installments' => round($amount * $ratio, $decimals)));
		}

		return 0;
	}

	/**
	 * A penalty invoice deleted by a user (a draft) can be created again: its event stays in the agenda, but the invoice is gone
	 *
	 * @param	array<int,array<string,mixed>>	$rows	Invoices being read by getInvoices(), changed in place
	 * @return	int										0 if OK, -1 if error
	 */
	private function forgetDeletedPenaltyInvoices(array &$rows)
	{
		$ids = array_filter(array_column($rows, 'penaltyinvoice'));
		if (empty($ids)) {
			return 0;
		}
		$resql = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."facture WHERE rowid IN (".$this->db->sanitize(implode(',', array_map('intval', $ids))).")");
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$existing = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$existing[(int) $obj->rowid] = 1;
		}
		foreach ($rows as $id => $row) {
			if ($row['penaltyinvoice'] && empty($existing[$row['penaltyinvoice']])) {
				$rows[$id]['penaltyinvoice'] = 0;
			}
		}

		return 0;
	}

	/**
	 * A direct debit in progress (request waiting, or its order not credited yet): the bank takes the money, no reminder; after a rejection,
	 * the reminders go on. With a payment schedule, only the request of the installment reminded (or a request made on the invoice by hand)
	 * stops it, not the one of a later installment.
	 *
	 * @param	array<int,array<string,mixed>>	$rows		Invoices being read by getInvoices(), changed in place
	 * @param	bool							$markonly	Statement of account: the invoice stays, with the date of the request in debitinprogress
	 * @return	int											0 if OK, -1 if error
	 */
	private function forgetDirectDebitsInProgress(array &$rows, $markonly = false)
	{
		if (empty($rows)) {
			return 0;
		}
		$sql = "SELECT pd.rowid, pd.fk_facture, pd.date_demande FROM ".$this->db->prefix()."prelevement_demande as pd";
		$sql .= " LEFT JOIN ".$this->db->prefix()."prelevement_bons as pb ON pb.rowid = pd.fk_prelevement_bons";
		$sql .= " WHERE pd.fk_facture IN (".$this->db->sanitize(implode(',', array_map('intval', array_keys($rows)))).")";
		$sql .= " AND (pd.traite = 0 OR pb.statut IN (0, 1))";	// BonPrelevement::STATUS_DRAFT and STATUS_TRANSFERED: not credited yet
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$id = (int) $obj->fk_facture;
			$row = $rows[$id] ?? null;
			if ($row && ($markonly || (int) $obj->rowid == ($row['installmentdebit'] ?? 0) || !in_array((int) $obj->rowid, $row['installmentdebits'] ?? array()))) {	// Without schedule, or marked only: any request
				if ($markonly) {
					$rows[$id]['debitinprogress'] = (int) $this->db->jdate($obj->date_demande);
				} else {
					unset($rows[$id]);
				}
			}
		}

		return 0;
	}

	/**
	 * Column of an SQL query of the invoices: 1 if the customer has the tag of a setting, else 0
	 *
	 * @param	string	$setting	Setting with the id of the tag (MAHNUNG_NOFEE_CATEGORY, MAHNUNG_NOINTEREST_CATEGORY)
	 * @param	string	$alias		Name of the column
	 * @return	string				SQL of the column, for the invoices f
	 */
	private function getTagSql($setting, $alias)
	{
		if (getDolGlobalInt($setting) <= 0) {
			return " 0 as ".$alias;
		}

		return " (SELECT COUNT(cs.fk_soc) FROM ".$this->db->prefix()."categorie_societe as cs WHERE cs.fk_soc = f.fk_soc AND cs.fk_categorie = ".getDolGlobalInt($setting).") as ".$alias;
	}

	/**
	 * The invoices of penalties made by the module owe no penalties themselves: an event on their invoice of origin keeps their id
	 *
	 * @param	array<int,array<string,mixed>>	$rows	Invoices being read by getInvoices(), changed in place
	 * @return	void
	 */
	private function markPenaltyInvoices(array &$rows)
	{
		$sql = "SELECT extraparams FROM ".$this->db->prefix()."actioncomm WHERE code = '".$this->db->escape(self::CODE_PENALTY_INVOICE)."' AND entity IN (".getEntity('agenda').")";
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$id = (int) (json_decode((string) $obj->extraparams, true)['invoice'] ?? 0);
			if (isset($rows[$id])) {
				$rows[$id]['penaltysubject'] = false;
			}
		}
	}

	/**
	 * Id of the payment mode "direct debit" (code PRE)
	 *
	 * @return	int		Id, -1 if none
	 */
	private function getDirectDebitMode()
	{
		if (!isset($this->directdebitmode)) {
			$this->directdebitmode = (int) dol_getIdFromCode($this->db, 'PRE', 'c_paiement', 'code', 'id', 1);
			$this->directdebitmode = ($this->directdebitmode > 0 ? $this->directdebitmode : -1);	// Never the mode 0 of an invoice without mode
		}

		return $this->directdebitmode;
	}

	/**
	 * Tell if a reminder sent is one of an installment: without installment (no schedule, module Echeances disabled), all reminders count
	 *
	 * @param	stdClass	$event			Event of a reminder sent
	 * @param	string		$installment	Due date of the installment reminded (Y-m-d), '' for the whole invoice
	 * @return	bool						True if the event counts for it
	 */
	private function isSameInstallment(stdClass $event, $installment)
	{
		return $installment === '' || (string) (json_decode((string) $event->extraparams, true)['installment'] ?? '') === $installment;
	}

	/**
	 * State of the promises with an amount: kept when the payments received between the promise and the end of the promised day reach it,
	 * not kept when the promised day is over without them, pending before
	 *
	 * @param	array<int,int>					$promise		Promised day by invoice
	 * @param	array<int,array{0:float,1:int}>	$promiseamount	Amount promised and date of the promise by invoice
	 * @param	int								$today			First hour of the day of the reading
	 * @return	array<int,string>|int<-1,-1>	'kept', 'notkept' or 'pending' by invoice with a promised amount, -1 if error
	 */
	private function getPromiseStatus(array $promise, array $promiseamount, $today)
	{
		$ids = array();
		foreach ($promiseamount as $id => $info) {
			if ($info[0] > 0) {
				$ids[] = $id;
			}
		}
		if (empty($ids)) {
			return array();
		}
		$sql = "SELECT pf.fk_facture, p.datep, pf.amount FROM ".$this->db->prefix()."paiement_facture as pf";
		$sql .= " INNER JOIN ".$this->db->prefix()."paiement as p ON p.rowid = pf.fk_paiement";
		$sql .= " WHERE pf.fk_facture IN (".$this->db->sanitize(implode(',', $ids)).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$paid = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$id = (int) $obj->fk_facture;
			$datep = (int) $this->db->jdate($obj->datep);
			$end = dol_time_plus_duree(dol_get_first_hour($promise[$id]), 1, 'd', 0, 'tzserver');
			if ($datep >= dol_get_first_hour($promiseamount[$id][1]) && $datep < $end) {
				$paid[$id] = ($paid[$id] ?? 0) + (float) $obj->amount;
			}
		}
		$status = array();
		foreach ($ids as $id) {
			$kept = ((float) price2num($paid[$id] ?? 0, 'MT') >= $promiseamount[$id][0]);
			$status[$id] = ($kept ? 'kept' : ($today > dol_get_first_hour($promise[$id]) ? 'notkept' : 'pending'));
		}

		return $status;
	}

	/**
	 * Customers in the circuit of the reminders: one line per customer with an invoice whose level was sent, is due now, or is promised.
	 * The list of the customers to remind and the dashboard both count with it.
	 *
	 * @param	User	$user		User reading, see getInvoices()
	 * @param	int		$now		Date of the reading
	 * @param	int		$saleid		Only the customers of this sales representative
	 * @param	int		$dueonly	1 = only the customers with a reminder to send
	 * @return	array<int,array{socid:int,socname:string,nb:int,remain:float,aging_notdue:float,aging_30:float,aging_60:float,aging_90:float,aging_more:float,level:?stdClass,leveldate:int,promise:int,promisestatus:string,next:?stdClass,nextdate:int,due:bool,byhand:bool}>|int<-1,-1>	Customers by id, -1 if error
	 */
	public function getCustomers(User $user, $now, $saleid = 0, $dueonly = 0)
	{
		$rows = $this->getInvoices($user, $now, array(), $saleid);
		if (!is_array($rows)) {
			return -1;
		}
		$customers = array();
		foreach ($rows as $row) {
			if (!$row->last && !$row->due && !$row->promise) {
				continue;
			}
			$customer = $customers[$row->socid] ?? array_merge(array('socid' => $row->socid, 'socname' => $row->socname, 'nb' => 0, 'remain' => 0.0,
				'level' => null, 'leveldate' => 0, 'promise' => 0, 'promisestatus' => '', 'next' => null, 'nextdate' => 0, 'due' => false, 'byhand' => false), $this->getAging(array(), $now));
			$customer['nb']++;
			$customer['remain'] += $row->remain;
			foreach ($this->getAging(array($row), $now) as $key => $amount) {
				$customer[$key] += $amount;
			}
			if ($row->last && (!$customer['level'] || $row->last->nbdays > $customer['level']->nbdays)) {
				$customer['level'] = $row->last;
				$customer['leveldate'] = $row->lastdate;
			}
			if ($row->next && (!$customer['next'] || $row->nextdate < $customer['nextdate'])) {
				$customer['next'] = $row->next;
				$customer['nextdate'] = $row->nextdate;
			}
			$customer['promise'] = max($customer['promise'], $row->promise);
			foreach (array('notkept', 'pending', 'kept') as $status) {	// The worst state of the promises of the customer
				if ($row->promisestatus == $status || $customer['promisestatus'] == $status) {
					$customer['promisestatus'] = $status;
					break;
				}
			}
			$customer['due'] = ($customer['due'] || $row->due);
			$customer['byhand'] = ($customer['byhand'] || ($row->due && !$row->auto));
			$customers[$row->socid] = $customer;
		}
		foreach ($customers as $socid => $customer) {
			if ($dueonly && !$customer['due']) {
				unset($customers[$socid]);
			}
		}

		return $customers;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Indicator of the dashboard: customers with a reminder to send, late when it waits since before today (a level by hand, or an error)
	 *
	 * @param	User	$user	User reading, who must be allowed to act on the reminders
	 * @return	WorkboardResponse|int<-1,-1>	Indicator, -1 if KO
	 * @see getCustomers()
	 */
	public function load_board(User $user)
	{
		// phpcs:enable
		global $langs;

		if (!$user->hasRight('mahnung', 'write')) {
			return -1;
		}
		$now = dol_now();
		$customers = $this->getCustomers($user, $now, 0, 1);
		if (!is_array($customers)) {
			return -1;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/class/workboardresponse.class.php';
		$langs->load('mahnung@mahnung');
		$response = new WorkboardResponse();
		$response->warning_delay = 0;
		$response->label = $langs->trans('MahnungCustomersToRemind');
		$response->url = dol_buildpath('/mahnung/list.php', 1).'?search_due=1&mainmenu=billing&leftmenu=mahnung';
		$response->url_late = $response->url;
		$response->img = img_object('', 'bill');
		$response->nbtodo = count($customers);
		$today = dol_get_first_hour($now);
		foreach ($customers as $customer) {
			$response->nbtodolate += ($customer['nextdate'] < $today ? 1 : 0);
		}

		return $response;
	}

	/**
	 * Events of the reminders and promises of invoices: memory of the engine and history of the tab of the invoice
	 *
	 * @param	int[]	$invoiceids		Ids of invoices
	 * @return	array<int,stdClass>|int<-1,-1>	Events in the order they were recorded (id, fk_element, code, label, datep, email_to), -1 if error
	 */
	public function getEvents(array $invoiceids)
	{
		if (empty($invoiceids)) {
			return array();
		}
		$sql = "SELECT a.id, a.fk_element, a.code, a.label, a.datep, a.datec, a.email_to, a.extraparams";
		$sql .= " FROM ".$this->db->prefix()."actioncomm as a";
		$sql .= " WHERE a.entity IN (".getEntity('agenda').") AND a.elementtype = 'invoice'";
		$sql .= " AND a.fk_element IN (".$this->db->sanitize(implode(',', array_map('intval', $invoiceids))).")";
		$sql .= " AND a.code LIKE '".$this->db->escape($this->db->escapeforlike(self::CODE_PREFIX))."%'";
		$sql .= $this->db->order('a.id', 'ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}
		$events = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$obj->fk_element = (int) $obj->fk_element;
			$obj->datep = (int) $this->db->jdate($obj->datep);
			$obj->datec = (int) $this->db->jdate($obj->datec);
			$events[] = $obj;
		}

		return $events;
	}

	/**
	 * Recipients of the next level of invoices: contacts of the invoice of the type of the level,
	 * else default contacts of the thirdparty of this type, else email of the thirdparty
	 *
	 * @param	stdClass[]	$rows	Invoices as returned by getInvoices(), whatever the keys
	 * @return	array<int,string[]>|int<-1,-1>	Emails by id of invoice (empty if none), -1 if error
	 */
	public function getRecipients(array $rows)
	{
		$types = array();
		foreach ($rows as $row) {
			if ($row->next && $row->next->fk_c_type_contact > 0) {
				$types[] = $row->next->fk_c_type_contact;
			}
		}
		$emails = array();
		if (!empty($types)) {
			$sql = "SELECT 'i' as src, ec.element_id as id, ec.fk_c_type_contact as type, sp.email";
			$sql .= " FROM ".$this->db->prefix()."element_contact as ec";
			$sql .= " INNER JOIN ".$this->db->prefix()."socpeople as sp ON sp.rowid = ec.fk_socpeople";
			$sql .= " WHERE ec.element_id IN (".$this->db->sanitize(implode(',', array_map('intval', array_column($rows, 'id')))).")";
			$sql .= " AND ec.fk_c_type_contact IN (".$this->db->sanitize(implode(',', array_map('intval', $types))).")";
			$sql .= " AND sp.statut = 1 AND sp.email <> ''";
			$sql .= " UNION ALL SELECT 's', sc.fk_soc, sc.fk_c_type_contact, sp.email";
			$sql .= " FROM ".$this->db->prefix()."societe_contacts as sc";
			$sql .= " INNER JOIN ".$this->db->prefix()."socpeople as sp ON sp.rowid = sc.fk_socpeople";
			$sql .= " WHERE sc.entity IN (".getEntity('societe').") AND sc.fk_soc IN (".$this->db->sanitize(implode(',', array_map('intval', array_column($rows, 'socid')))).")";
			$sql .= " AND sc.fk_c_type_contact IN (".$this->db->sanitize(implode(',', array_map('intval', $types))).")";
			$sql .= " AND sp.statut = 1 AND sp.email <> ''";
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
				return -1;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$emails[$obj->src][(int) $obj->id][(int) $obj->type][] = $obj->email;
			}
		}
		$recipients = array();
		foreach ($rows as $row) {
			$type = ($row->next ? $row->next->fk_c_type_contact : 0);
			if (!empty($emails['i'][$row->id][$type])) {
				$recipients[$row->id] = $emails['i'][$row->id][$type];
			} elseif (!empty($emails['s'][$row->socid][$type])) {
				$recipients[$row->id] = $emails['s'][$row->socid][$type];
			} else {
				$recipients[$row->id] = ($row->email ? array($row->email) : array());
			}
		}

		return $recipients;
	}

	/**
	 * Email template of a level in the language of the thirdparty: the template with the same label in this language, else the template of the level.
	 * Only the templates of the module (column module = 'mahnung'): the page of the email templates of the core never writes this column and lets a
	 * user change only his own templates, so a user can not change the text sent to the customers by creating a template with the same label.
	 *
	 * @param	stdClass	$level			Level
	 * @param	Translate	$outputlangs	Language of the thirdparty
	 * @param	User		$user			User sending (not used: the public templates only, never the private one of the user sending)
	 * @param	bool		$bylang			False for a customer without language: the template chosen for the level, in its own language
	 * @return	CEmailTemplate|ModelMail|int<-1,-1>	Template, -1 if not found (never the generic text of the core)
	 * @see adoptTemplate()
	 */
	public function getTemplate(stdClass $level, Translate $outputlangs, User $user, $bylang = true)
	{
		$key = $level->rowid.'_'.($bylang ? $outputlangs->defaultlang : 'level');
		if (!isset($this->templates[$key])) {
			$found = $this->findTemplate($level, $bylang ? (string) $outputlangs->defaultlang : '');
			$tpl = -1;
			if ($found) {	// Read by the core, which skips the template of a disabled module: nothing is sent while the module is disabled
				$formmail = new FormMail($this->db);
				$tpl = $formmail->getEMailTemplate($this->db, $found['type'], new User($this->db), $outputlangs, $found['id']);
			}
			$this->templates[$key] = ((is_object($tpl) && $tpl->id > 0) ? $tpl : -1);	// An unknown id gives the generic text "send invoice" without id
		}

		return $this->templates[$key];
	}

	/**
	 * Template of the module of a level: the one with the label of the template of the level in the language (else in the main language, else
	 * without language), else the template of the level itself. The templates of 1.5.0 are of type 'facture_send' until the module is enabled again.
	 *
	 * @param	stdClass	$level	Level
	 * @param	string		$lang	Language of the customer, '' for the template of the level
	 * @return	array{id:int,type:string}|null	Id and type of the template, null if none
	 */
	private function findTemplate(stdClass $level, $lang)
	{
		$main = explode('_', $lang)[0];
		$main = $main.'_'.strtoupper($main);
		$sql = "SELECT rowid, type_template, label, lang FROM ".$this->db->prefix()."c_email_templates";
		$sql .= " WHERE module = 'mahnung' AND type_template IN ('".$this->db->escape(self::TEMPLATE_TYPE)."', 'facture_send')";
		$sql .= " AND private = 0 AND active = 1 AND entity IN (".getEntity('c_email_templates').")";
		$sql .= " AND (rowid = ".((int) $level->fk_email_template);
		if ($lang !== '' && $level->template_label !== '') {
			$sql .= " OR label = '".$this->db->escape($level->template_label)."'";
		}
		$sql .= ")".$this->db->order('position,rowid', 'ASC,ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return null;
		}
		$found = null;
		$best = 9;
		while ($obj = $this->db->fetch_object($resql)) {
			// Rank: the language of the customer, its main language, no language, then the template of the level
			$rank = ((int) $obj->rowid == $level->fk_email_template ? 3 : 9);
			if ($lang !== '' && $obj->label === $level->template_label) {
				$rank = min($rank, (string) $obj->lang === $lang ? 0 : ((string) $obj->lang === $main ? 1 : ((string) $obj->lang === '' ? 2 : 9)));
			}
			if ($rank < $best) {
				$best = $rank;
				$found = array('id' => (int) $obj->rowid, 'type' => (string) $obj->type_template);
			}
		}

		return $found;
	}

	/**
	 * Templates the module can send, by type: those of the module, and the public templates of its type that an administrator can adopt
	 *
	 * @return	array<int,stdClass>|int<-1,-1>	Templates by rowid (label, lang, topic, module, fk_user, type_template), -1 if error
	 * @see adoptTemplate()
	 */
	public function getModuleTemplates()
	{
		$sql = "SELECT rowid, label, lang, topic, module, fk_user, type_template FROM ".$this->db->prefix()."c_email_templates";
		$sql .= " WHERE entity IN (".getEntity('c_email_templates').") AND private = 0 AND active = 1";
		$sql .= " AND (type_template = '".$this->db->escape(self::TEMPLATE_TYPE)."' OR (module = 'mahnung' AND type_template = 'facture_send'))";
		$sql .= $this->db->order('label,lang', 'ASC,ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$templates = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$templates[(int) $obj->rowid] = $obj;
		}

		return $templates;
	}

	/**
	 * Adopt a template of the type of the module: the module sends it from then on. Its owner is removed, so only an administrator can change it.
	 *
	 * @param	User	$user	Administrator
	 * @param	int		$id		Rowid of the template
	 * @return	int				1 if adopted, 0 if not adoptable (not of the type, private, already of the module), -1 if error
	 */
	public function adoptTemplate(User $user, $id)
	{
		global $langs;

		if (!$user->admin) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		$sql = "UPDATE ".$this->db->prefix()."c_email_templates SET module = 'mahnung', fk_user = NULL";
		$sql .= " WHERE rowid = ".((int) $id)." AND entity IN (".getEntity('c_email_templates').") AND private = 0";
		$sql .= " AND type_template = '".$this->db->escape(self::TEMPLATE_TYPE)."' AND (module IS NULL OR module = '')";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return $this->db->affected_rows($resql) > 0 ? 1 : 0;
	}

	/**
	 * Substitution keys of the module for one email, and the usual keys of the remain set to the total of its invoices
	 *
	 * @param	stdClass[]	$group			Invoices of the email, the oldest first
	 * @param	stdClass	$level			Level sent
	 * @param	Translate	$outputlangs	Language of the email
	 * @param	int			$now			Date of the sending
	 * @param	bool		$sending		True if $level is about to be sent (not recorded yet): its fee is added and the interest is computed as if it was reached
	 * @return	array<string,string>		Substitution keys
	 */
	public function getSubstitutions(array $group, stdClass $level, Translate $outputlangs, $now, $sending = false)
	{
		$late = 0;
		$rate = 0.0;
		$amounts = array();
		$totals = array();	// By currency: rest to pay, interest, dunning fees
		foreach ($group as $key => $row) {
			$amounts[$key] = $this->getPenalties($row, $now, $sending ? $level : null);	// In the currency of the company: converted at the rate of the invoice
			$late = max($late, $amounts[$key]['days']);
			$rate = ($amounts[$key]['penalties'] > 0 ? $amounts[$key]['rate'] : $rate);	// One customer per email: one rate
			$total = $totals[$row->currency] ?? array('remain' => 0.0, 'penalties' => 0.0, 'fees' => 0.0);
			$total['remain'] += $row->mc_remain;
			$total['penalties'] += $amounts[$key]['penalties'] * $row->mc_rate;
			$total['fees'] += $amounts[$key]['fees'] * $row->mc_rate;
			$totals[$row->currency] = $total;
		}
		$withpenalties = ($this->formatTotals($totals, array('penalties', 'fees'), $outputlangs) !== '');	// A column only when something is due
		$withlink = $this->canPayOnline();
		$debits = 0;
		$table = '<table border="1" cellpadding="4" style="border-collapse: collapse"><tr><th>'.$outputlangs->trans('Ref').'</th><th>'.$outputlangs->trans('DateDue').'</th>';
		$table .= '<th>'.$outputlangs->trans('MahnungDaysLate').'</th><th>'.$outputlangs->trans('AmountTTC').'</th><th>'.$outputlangs->trans('AlreadyPaid').'</th><th>'.$outputlangs->trans('RemainderToPay').'</th>';
		$table .= ($withpenalties ? '<th>'.$outputlangs->trans('MahnungPenaltiesColumn').'</th>' : '').'</tr>';
		foreach ($group as $key => $row) {
			$installment = ($row->installment !== '');	// Payment schedule: the installments reminded, not the whole invoice
			$table .= '<tr><td>'.($withlink ? '<a href="'.dolPrintHTMLForAttributeUrl(getOnlinePaymentUrl(0, 'invoice', $row->ref)).'">'.dolPrintLabel($row->ref).'</a>' : dolPrintLabel($row->ref));
			$table .= ($installment ? '<br>'.dolPrintLabel($outputlangs->transnoentitiesnoconv('MahnungInstallmentOf', dol_print_date($row->refdate, 'day', 'tzserver', $outputlangs))) : '');
			if (!empty($row->debitinprogress)) {	// Statement of account: the bank takes the money, not to pay by transfer
				$table .= '<br>'.$outputlangs->trans('MahnungDirectDebitInProgress');
				$debits++;
			}
			$table .= '</td>';
			$table .= '<td>'.dol_print_date($row->refdate, 'day', 'tzserver', $outputlangs).'</td><td style="text-align: right">'.$amounts[$key]['days'].'</td>';
			$table .= '<td style="text-align: right">'.price($installment ? $row->mc_installments : $row->mc_total, 0, $outputlangs, 1, -1, -1, $row->currency).'</td>';
			$table .= '<td style="text-align: right">'.price($installment ? $row->mc_installments - $row->mc_remain : $row->mc_paid, 0, $outputlangs, 1, -1, -1, $row->currency).'</td>';	// Payments, credit notes and deposits used
			$table .= '<td style="text-align: right">'.price($row->mc_remain, 0, $outputlangs, 1, -1, -1, $row->currency).'</td>';
			$table .= ($withpenalties ? '<td style="text-align: right">'.price(($amounts[$key]['penalties'] + $amounts[$key]['fees']) * $row->mc_rate, 0, $outputlangs, 1, -1, -1, $row->currency).'</td>' : '').'</tr>';
		}
		$formatted = $this->formatTotals($totals, array('remain'), $outputlangs);
		$withall = $this->formatTotals($totals, array('remain', 'penalties', 'fees'), $outputlangs);
		$parts = array();
		if ($this->formatTotals($totals, array('penalties'), $outputlangs) !== '') {
			$parts[] = $outputlangs->transnoentitiesnoconv('MahnungPenaltiesTextPenalties', $this->formatTotals($totals, array('penalties'), $outputlangs), price($rate, 0, $outputlangs));
		}
		if ($this->formatTotals($totals, array('fees'), $outputlangs) !== '') {
			$parts[] = $outputlangs->transnoentitiesnoconv('MahnungPenaltiesTextFees', $this->formatTotals($totals, array('fees'), $outputlangs));
		}
		$text = ($parts ? $outputlangs->transnoentitiesnoconv('MahnungPenaltiesText', implode(' '.$outputlangs->transnoentitiesnoconv('and').' ', $parts), $withall) : '');
		$single = (count($totals) == 1 ? reset($totals)['remain'] : array_sum(array_column($group, 'remain')));	// Else in the currency of the company

		return array(
			'__MAHNUNG_LEVEL__' => $level->label,
			'__MAHNUNG_DAYS_LATE__' => (string) $late,
			'__MAHNUNG_INVOICES__' => $table.'</table>'.($withlink ? '<br>'.$outputlangs->trans('MahnungPayOnline') : '').($debits ? '<br>'.$outputlangs->trans('MahnungDirectDebitNoTransfer') : ''),
			'__MAHNUNG_TOTAL_REMAIN__' => $formatted,
			'__MAHNUNG_PENALTIES__' => $this->formatTotals($totals, array('penalties'), $outputlangs, true),
			'__MAHNUNG_FEES__' => $this->formatTotals($totals, array('fees'), $outputlangs, true),
			'__MAHNUNG_TOTAL_WITH_PENALTIES__' => $withall,
			'__MAHNUNG_PENALTIES_TEXT__' => $text,
			'__AMOUNT_REMAIN__' => (string) price2num($single, 'MT'),
			'__AMOUNT_REMAIN_FORMATTED__' => $formatted,
			'__AMOUNT_REMAIN_FORMATED__' => $formatted,	// Old spelling kept by the core
		);
	}

	/**
	 * Substitution keys of one reminder, for its email and its PDF: the keys of the core for the first invoice, then the keys of the module
	 *
	 * @param	Facture		$invoice		First invoice of the reminder
	 * @param	stdClass[]	$group			Invoices of the reminder, the oldest first
	 * @param	stdClass	$level			Level of the reminder
	 * @param	Translate	$outputlangs	Language
	 * @param	int			$now			Date of the reminder
	 * @param	bool		$sending		True if $level is about to be sent: its fee is added
	 * @return	array<string,string>		Substitution keys
	 */
	public function getReminderSubstitutions(Facture $invoice, array $group, stdClass $level, Translate $outputlangs, $now, $sending)
	{
		$subst = getCommonSubstitutionArray($outputlangs, 0, null, $invoice);
		complete_substitutions_array($subst, $outputlangs, $invoice);
		if (count($group) > 1) {	// Amounts and dates of one invoice are blank, the payment links are in __MAHNUNG_INVOICES__
			$subst = array_merge($subst, array_fill_keys(array_keys(getCommonSubstitutionArray($outputlangs, 0, null, $invoice, array('objectamount'))), ''));
			$subst['__REF__'] = implode(', ', array_column($group, 'ref'));
			$subst['__REF_CLIENT__'] = '';
			$subst['__ID__'] = implode(', ', array_column($group, 'id'));
			$subst['__ONLINE_PAYMENT_URL__'] = '';
			$subst['__ONLINE_PAYMENT_TEXT_AND_URL__'] = '';
		}
		$subst['__MAHNUNG_DATE__'] = dol_print_date($now, 'day', 'tzserver', $outputlangs);

		return array_merge($subst, $this->getSubstitutions($group, $level, $outputlangs, $now, $sending));
	}

	/**
	 * Texts of the PDF of the levels, in all languages
	 *
	 * @param	int		$levelid	Only the texts of this level, all if 0
	 * @return	array<int,stdClass>|int<-1,-1>	Texts by rowid (fk_level, lang, title, intro, closing), -1 if error
	 */
	public function getLevelTexts($levelid = 0)
	{
		$sql = "SELECT rowid, fk_level, lang, title, intro, closing FROM ".$this->db->prefix()."mahnung_level_text";
		$sql .= " WHERE entity IN (".getEntity('mahnung').")";
		if ($levelid > 0) {
			$sql .= " AND fk_level = ".((int) $levelid);
		}
		$sql .= $this->db->order('fk_level,lang', 'ASC,ASC');
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}
		$texts = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$obj->rowid = (int) $obj->rowid;
			$obj->fk_level = (int) $obj->fk_level;
			foreach (array('lang', 'title', 'intro', 'closing') as $field) {
				$obj->$field = (string) $obj->$field;
			}
			$texts[$obj->rowid] = $obj;
		}

		return $texts;
	}

	/**
	 * Create or replace the texts of the PDF of a level in a language
	 *
	 * @param	User	$user		Administrator
	 * @param	int		$levelid	Level
	 * @param	string	$lang		Language code (de_DE), '' for all the languages without their own texts
	 * @param	string	$title		Title, empty for the label of the level
	 * @param	string	$intro		Text before the invoice
	 * @param	string	$closing	Text after the total
	 * @return	int					Rowid if OK, <0 if KO
	 */
	public function saveLevelText(User $user, $levelid, $lang, $title, $intro, $closing)
	{
		global $conf, $langs;

		if (!$user->admin) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if ($levelid <= 0 || ($lang !== '' && !preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $lang))) {
			$this->error = $langs->trans('ErrorBadValueForParameter', $lang, 'lang');
			return -1;
		}
		$where = " WHERE entity = ".((int) $conf->entity)." AND fk_level = ".((int) $levelid)." AND lang = '".$this->db->escape($lang)."'";
		$resql = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."mahnung_level_text".$where);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$values = "title = '".$this->db->escape(dol_trunc($title, 255, 'right', 'UTF-8', 1))."', intro = '".$this->db->escape($intro)."', closing = '".$this->db->escape($closing)."'";
		if ($obj) {
			// @phan-suppress-next-line SqlInjection	(values escaped above)
			$sql = "UPDATE ".$this->db->prefix()."mahnung_level_text SET ".$values." WHERE rowid = ".((int) $obj->rowid);
		} else {
			$sql = "INSERT INTO ".$this->db->prefix()."mahnung_level_text (entity, fk_level, lang, title, intro, closing) VALUES (".((int) $conf->entity).", ".((int) $levelid);
			$sql .= ", '".$this->db->escape($lang)."', '".$this->db->escape(dol_trunc($title, 255, 'right', 'UTF-8', 1))."', '".$this->db->escape($intro)."', '".$this->db->escape($closing)."')";
		}
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}

		return ($obj ? (int) $obj->rowid : $this->db->last_insert_id($this->db->prefix().'mahnung_level_text'));
	}

	/**
	 * Delete the texts of the PDF of a level in a language: the texts of the next language found are used
	 *
	 * @param	User	$user	Administrator
	 * @param	int		$id		Rowid of the texts
	 * @return	int				1 if OK, <0 if KO
	 */
	public function deleteLevelText(User $user, $id)
	{
		global $conf, $langs;

		if (!$user->admin) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if (!$this->db->query("DELETE FROM ".$this->db->prefix()."mahnung_level_text WHERE rowid = ".((int) $id)." AND entity = ".((int) $conf->entity))) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Set where the PDF of a level takes its texts
	 *
	 * @param	User	$user		Administrator
	 * @param	int		$levelid	Level
	 * @param	int		$source		0 = texts of the PDF of the level, 1 = subject and content of the email template of the level
	 * @return	int					1 if OK, <0 if KO
	 */
	public function setTextSource(User $user, $levelid, $source)
	{
		global $conf, $langs;

		if (!$user->admin) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		$sql = "UPDATE ".$this->db->prefix()."mahnung_level SET pdf_textsource = ".($source ? 1 : 0)." WHERE rowid = ".((int) $levelid)." AND entity = ".((int) $conf->entity);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->levelcache = null;

		return 1;
	}

	/**
	 * Texts of the PDF of a level in a language, keys not replaced: the email template if the level says so, else the texts of the level in
	 * the language, else in another country of the language, else for all languages, else the default texts of the module.
	 *
	 * @param	stdClass	$level			Level
	 * @param	Translate	$outputlangs	Language of the document
	 * @param	User		$user			User (for the email template)
	 * @return	array{title:string,intro:string,closing:string}	Texts, HTML or plain
	 */
	public function getPdfTexts(stdClass $level, Translate $outputlangs, User $user)
	{
		$default = array('title' => (string) $level->label, 'intro' => $outputlangs->transnoentitiesnoconv('MahnungPdfIntroDefault'),
			'closing' => $outputlangs->transnoentitiesnoconv('MahnungPdfClosingDefault'));
		if (!empty($level->pdf_textsource) && !empty($level->rowid)) {	// The subject and the content of the email of the level
			$tpl = $this->getTemplate($level, $outputlangs, $user);
			if (is_object($tpl)) {
				return array('title' => ((string) $tpl->topic !== '' ? (string) $tpl->topic : $default['title']), 'intro' => $outputlangs->transnoentitiesnoconv((string) $tpl->content), 'closing' => '');
			}
		}
		$texts = (empty($level->rowid) ? array() : $this->getLevelTexts((int) $level->rowid));
		$lang = (string) $outputlangs->defaultlang;
		$main = explode('_', $lang)[0].'_';
		$found = null;
		$best = 9;
		foreach (is_array($texts) ? $texts : array() as $text) {	// Rank: the language, the same language of another country, all languages
			$rank = ($text->lang === $lang ? 0 : (strpos($text->lang, $main) === 0 ? 1 : ($text->lang === '' ? 2 : 9)));
			if ($rank < $best) {
				$best = $rank;
				$found = $text;
			}
		}
		if (!$found) {
			return $default;
		}

		return array('title' => ($found->title !== '' ? $found->title : $default['title']), 'intro' => $found->intro, 'closing' => $found->closing);
	}

	/**
	 * Name of the PDF of a reminder: day of the level, invoice and level, like 2026-11-27_FA2611-0012_Zahlungserinnerung.pdf
	 *
	 * @param	stdClass	$row	Invoice
	 * @param	stdClass	$level	Level
	 * @param	int			$date	Day of the level
	 * @return	string				File name
	 */
	public function getPdfFileName(stdClass $row, stdClass $level, $date)
	{
		$name = dol_print_date($date, 'dayrfc', 'tzserver').'_'.$row->ref.'_'.$level->label;

		return str_replace(' ', '_', dol_sanitizeFileName($name)).'.pdf';
	}

	/**
	 * Write the PDF of the reminder of an invoice at a level, in the documents of the invoice (the model of the setup)
	 *
	 * @param	Facture		$invoice		Invoice
	 * @param	stdClass	$row			Invoice as returned by getInvoices()
	 * @param	stdClass	$level			Level: the last one sent for a print, the next one when it is sent
	 * @param	int			$date			Day of the level: the day it was sent, or now when it is being sent
	 * @param	bool		$sending		True if the level is about to be sent: its fee is added
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	string						Full path of the file, '' if error (see error)
	 */
	public function buildPdf(Facture $invoice, stdClass $row, stdClass $level, $date, $sending, Translate $outputlangs)
	{
		global $langs;

		$model = getDolGlobalString('MAHNUNG_ADDON_PDF', self::PDF_DEFAULT_MODEL);
		if (!preg_match('/^[a-z0-9_]+$/', $model)) {
			$model = self::PDF_DEFAULT_MODEL;
		}
		dol_include_once('/mahnung/core/modules/mahnung/doc/pdf_'.$model.'.modules.php');
		$class = 'pdf_'.$model;
		if (!class_exists($class)) {
			$langs->load('errors');
			$this->error = $langs->trans('ErrorFileNotFound', 'pdf_'.$model.'.modules.php');
			return '';
		}
		$generator = new $class($this->db);
		'@phan-var-force pdf_mahnungsponge $generator';
		$generator->row = $row;
		$generator->level = $level;
		$generator->leveldate = (int) $date;
		$generator->sending = (bool) $sending;
		if ($generator->write_file($invoice, $outputlangs) <= 0) {
			$this->error = $generator->error;
			return '';
		}

		return (string) $generator->result['fullpath'];
	}

	/**
	 * Write the PDF of the last level sent of invoices, then all of them in one file to print (a mass action of the list of the open invoices)
	 *
	 * @param	User				$user		User printing
	 * @param	array<int,stdClass>	$rows		Invoices as returned by getInvoices(), the ones without a level sent are skipped
	 * @param	Translate			$langs		Language of the customers without their own
	 * @return	string							Full path of the file of all the PDF, '' if error or nothing to print (see error and errors)
	 */
	public function buildPdfBatch(User $user, array $rows, Translate $langs)
	{
		global $conf;

		$this->error = '';
		$this->errors = array();
		if (!$user->hasRight('mahnung', 'write')) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return '';
		}
		$files = array();
		foreach ($rows as $row) {	// Bounded by the invoices selected on one page
			$invoice = new Facture($this->db);
			if (!$row->last || $invoice->fetch($row->id) <= 0) {
				continue;
			}
			$outputlangs = $langs;
			if ($row->default_lang) {
				$outputlangs = new Translate('', $conf);
				$outputlangs->setDefaultLang($row->default_lang);
			}
			$file = $this->buildPdf($invoice, $row, $row->last, $row->lastdate, false, $outputlangs);
			if ($file === '') {
				$this->errors[] = $row->ref.': '.$this->error;
			} else {
				$files[] = $file;
			}
		}
		if (empty($files)) {
			$this->error = ($this->errors ? '' : $langs->trans('MahnungPrintNoLevel'));
			return '';
		}
		$dir = $conf->facture->dir_output.'/temp/massgeneration/'.$user->id;
		if (dol_mkdir($dir) < 0) {
			$this->error = $langs->trans('ErrorCanNotCreateDir', $dir);
			return '';
		}
		$pdf = pdf_getInstance();
		if (class_exists('TCPDF')) {
			$pdf->setPrintHeader(false);
			$pdf->setPrintFooter(false);
		}
		$pdf->SetFont(pdf_getPDFFont($langs));
		foreach ($files as $file) {	// The pages of each reminder, like the mass action of the core
			$pagecount = $pdf->setSourceFile($file);
			for ($i = 1; $i <= $pagecount; $i++) {
				$tplidx = $pdf->importPage($i);
				$size = $pdf->getTemplatesize($tplidx);
				$pdf->AddPage($size['h'] > $size['w'] ? 'P' : 'L');
				$pdf->useTemplate($tplidx);
			}
		}
		$merged = $dir.'/'.dol_sanitizeFileName($langs->transnoentitiesnoconv('MahnungPrintFile').'_'.dol_print_date(dol_now(), 'dayhourlog')).'.pdf';
		$pdf->Output($merged, 'F');
		dolChmod($merged);

		return $merged;
	}

	/**
	 * Invoice and level of example for the preview of the PDF in the setup: a late invoice partly paid, reminded once
	 *
	 * @param	int		$now	Date of the preview
	 * @return	array{0:stdClass,1:stdClass}	Invoice (like getInvoices()) and level
	 */
	public function getSpecimen($now)
	{
		global $conf;

		$levels = $this->getLevelCache();
		$level = (reset($levels) ?: (object) array('rowid' => 0, 'label' => 'SPECIMEN', 'nbdays' => 10, 'pdf_textsource' => 0, 'fee' => 0.0, 'fee_private' => 0.0));
		$refdate = dol_get_first_hour(dol_time_plus_duree($now, -45, 'd', 0, 'tzserver'));
		$paydate = dol_get_first_hour(dol_time_plus_duree($now, -20, 'd', 0, 'tzserver'));
		$row = (object) array('id' => 0, 'ref' => 'SPECIMEN', 'socid' => 0, 'refdate' => $refdate, 'datef' => dol_time_plus_duree($refdate, -30, 'd', 0, 'tzserver'),
			'total_ttc' => 1190.0, 'paid' => 190.0, 'remain' => 1000.0, 'currency' => $conf->currency, 'mc_rate' => 1.0, 'mc_total' => 1190.0, 'mc_paid' => 190.0, 'mc_remain' => 1000.0,
			'installment' => '', 'installments' => array(), 'directdebit' => false, 'penaltysubject' => true, 'nofee' => false, 'nointerest' => false, 'iscompany' => true, 'penaltyinvoice' => 0,
			'dues' => array(array($refdate, 1190.0)), 'payments' => array(array($paydate, 190.0)), 'last' => $level, 'lastdate' => $now,
			'feelevels' => (empty($level->rowid) ? array() : array((int) $level->rowid)), 'feeevents' => (empty($level->rowid) ? array() : array(array((int) $level->rowid, $now))));

		return array($row, $level);
	}

	/**
	 * Tell if the references of the emails link to the online payment page: an online payment module is enabled (the test of the card of an invoice)
	 * and the security key is set, else the reference of the link could be changed to open the page of the invoice of another customer
	 *
	 * @return	bool	True if the links are written
	 */
	private function canPayOnline()
	{
		return getDolGlobalString('PAYMENT_SECURITY_TOKEN') !== '' && count(getValidOnlinePaymentMethods('')) > 0;
	}

	/**
	 * Amounts of several currencies in one text: "1 200,00 € + 300,00 US$"
	 *
	 * @param	array<string,array{remain:float,penalties:float,fees:float}>		$totals		Amounts by currency
	 * @param	string[]															$fields		Fields added for each currency
	 * @param	Translate															$outputlangs	Language
	 * @param	bool																$zero		True to show a zero amount, else an empty text when everything is zero
	 * @return	string																			Text
	 */
	private function formatTotals(array $totals, array $fields, Translate $outputlangs, $zero = false)
	{
		$texts = array();
		foreach ($totals as $currency => $total) {
			$amount = 0.0;
			foreach ($fields as $field) {
				$amount += $total[$field];
			}
			if ($zero || (float) price2num($amount, 'MT') != 0) {
				$texts[] = price($amount, 0, $outputlangs, 1, -1, 'MT', (string) $currency);
			}
		}

		return implode(' + ', $texts);
	}

	/**
	 * Aged balance of invoices: rest to pay not due yet, late 1 to 30 days, 31 to 60, 61 to 90, more than 90 (currency of the company)
	 *
	 * @param	stdClass[]	$rows	Invoices as returned by getInvoices()
	 * @param	int			$now	Date of the reading
	 * @return	array{aging_notdue:float,aging_30:float,aging_60:float,aging_90:float,aging_more:float}	Amounts by age
	 */
	public function getAging(array $rows, $now)
	{
		$aging = array_fill_keys(array_keys(self::AGINGS), 0.0);
		foreach ($rows as $row) {	// An invoice of the statement with a payment schedule: each installment at its own age
			foreach (empty($row->parts) ? array(array($row->refdate, $row->remain)) : $row->parts as $part) {
				$days = $this->daysLate($part[0], $now);
				$key = ($days <= 0 ? 'aging_notdue' : ($days <= 30 ? 'aging_30' : ($days <= 60 ? 'aging_60' : ($days <= 90 ? 'aging_90' : 'aging_more'))));
				$aging[$key] += $part[1];
			}
		}

		return $aging;
	}

	/**
	 * Days late of an invoice, 0 before its reference date. Rounded, as a day lasts 23 or 25 hours at a clock change.
	 *
	 * @param	int		$refdate	Reference date of the invoice (first hour of the day)
	 * @param	int		$now		Date of the reading
	 * @return	int					Days late
	 */
	private function daysLate($refdate, $now)
	{
		return max(0, (int) round((dol_get_first_hour($now) - $refdate) / 86400));
	}

	/**
	 * Retained warranty of an invoice, computed by the core
	 *
	 * @param	stdClass	$obj	Invoice as read by getInvoices(): rowid, type, total_ttc, retained_warranty
	 * @return	float				Amount of the retained warranty, <= 0 if none
	 */
	private function getRetainedWarranty(stdClass $obj)
	{
		$invoice = new Facture($this->db);
		if ((int) $obj->type == Facture::TYPE_SITUATION && getDolGlobalString('INVOICE_RETAINED_WARRANTY_LIMITED_TO_FINAL_SITUATION')) {
			$invoice->fetch((int) $obj->rowid);	// The warranty of a final situation depends on the previous ones: one fetch per such invoice
		} else {
			$invoice->total_ttc = (float) $obj->total_ttc;
			$invoice->retained_warranty = (float) $obj->retained_warranty;
		}

		return (float) $invoice->getRetainedWarrantyAmount();
	}

	/**
	 * Tell if the customer of an invoice is a company, by the rules of the core (Societe::isACompany()): the fees and the rate of the interest of a company
	 *
	 * @param	stdClass	$obj	Invoice as read by getInvoices(): typent_code, tva_intra and the professional ids of the customer
	 * @return	bool				True if a company
	 */
	private function isACompany(stdClass $obj)
	{
		$soc = new Societe($this->db);
		$soc->typent_code = (string) $obj->typent_code;
		$soc->tva_intra = (string) $obj->tva_intra;
		$soc->euid = (string) $obj->euid;
		foreach (array('idprof1' => 'siren', 'idprof2' => 'siret', 'idprof3' => 'ape', 'idprof4' => 'idprof4', 'idprof5' => 'idprof5', 'idprof6' => 'idprof6') as $property => $field) {
			$soc->$property = (string) $obj->$field;
		}

		return $soc->isACompany() > 0;
	}

	/**
	 * Late interest and dunning fees of an invoice at a date, shown in the reminders. Any customer owes them, except a customer of the tag of
	 * the setup and an invoice whose penalty invoice exists (or a penalty invoice itself).
	 * - Dunning fees: the fee of the level of each reminder sent of the invoice (all installments, a reminder recorded by hand too), plus the fee
	 *   of the level about to be sent. The fee of a company or of a private customer, as set up on each level.
	 * - Interest: on what is due and not paid yet, day by day from the due date (of each installment) up to the date, a partial payment lowering
	 *   it from its date, once the level of the setup (MAHNUNG_INTEREST_LEVEL) is reached (from the due date whatever the level when none is set).
	 *   The rate of a company, or of a private customer (the rate of a company if empty).
	 *
	 * @param	stdClass		$row		Invoice as returned by getInvoices()
	 * @param	int				$now		Date of the computation
	 * @param	?stdClass		$sending	Level about to be sent, not recorded yet, null if none
	 * @return	array{days:int,penalties:float,fees:float,nbfees:int,rate:float}	Days late, interest, dunning fees, number of reminders with a fee, annual rate of the interest
	 */
	public function getPenalties(stdClass $row, $now, $sending = null)
	{
		$days = $this->daysLate($row->refdate, $now);
		$result = array('days' => $days, 'penalties' => 0.0, 'fees' => 0.0, 'nbfees' => 0, 'rate' => 0.0);
		if (!$row->penaltysubject || !empty($row->penaltyinvoice)) {	// Once invoiced, the penalties are asked by their own invoice
			return $result;
		}
		$levels = $this->getLevelCache();
		$company = !empty($row->iscompany);

		// Dunning fees: one per reminder sent, with the fee of its level
		$feelevels = (array) ($row->feelevels ?? array());
		if ($sending && !empty($sending->rowid)) {
			$feelevels[] = (int) $sending->rowid;
		}
		$fees = 0.0;
		foreach (empty($row->nofee) ? $feelevels : array() as $levelid) {	// None for a customer of the tag without fees
			$fee = $this->getLevelFee($levels, $levelid, $company);
			if ($fee > 0) {
				$fees += $fee;
				$result['nbfees']++;
			}
		}
		$result['fees'] = (float) price2num($fees, 'MT');

		// Interest from the due date, once the level of the setup is reached
		$rate = $this->getInterestRate($company);
		$result['rate'] = $rate;
		if ($rate > 0 && empty($row->nointerest) && $this->isInterestDue($feelevels, $levels)) {	// None for a customer of the tag without interest
			if (isset($row->dues)) {	// Day by day on what is due and not paid
				$result['penalties'] = (float) price2num(array_sum(array_column($this->computeInterestSegments($row->dues, $row->payments ?? array(), $now, $rate), 'amount')), 'MT');
			} elseif ($days > 0) {	// An invoice without its timeline: on the rest to pay
				$penalties = 0.0;
				foreach (empty($row->installments) ? array(array($row->refdate, $row->remain)) : $row->installments as $part) {
					$penalties += $part[1] * $rate / 100 * $this->daysLate($part[0], $now) / 365;
				}
				$result['penalties'] = (float) price2num($penalties, 'MT');
			}
		}

		return $result;
	}

	/**
	 * Interest by period: on what is due and not paid yet at the start of each period, from the first due date up to a date. A period ends at
	 * each due date and each payment (from its day), the interest stops once all is paid. Amounts rounded by period: their sum is the interest.
	 *
	 * @param	array<array{0:int,1:float}>		$dues		Amounts due by date (first hour of the day)
	 * @param	array<array{0:int,1:float}>		$payments	Amounts paid by date (first hour of the day)
	 * @param	int								$until		End of the interest (excluded, like the days late)
	 * @param	float							$rate		Annual rate in %
	 * @return	array<array{from:int,to:int,base:float,days:int,amount:float}>	Periods with an interest
	 */
	public function computeInterestSegments(array $dues, array $payments, $until, $rate)
	{
		$until = dol_get_first_hour($until);
		$dates = array($until);
		foreach (array_merge($dues, $payments) as $item) {
			if ($item[0] < $until) {
				$dates[] = (int) $item[0];
			}
		}
		$dates = array_values(array_unique($dates));
		sort($dates);
		$segments = array();
		$current = null;	// Period being built: its end moves while the amount stays the same
		$nbdates = count($dates);
		for ($i = 0; $i < $nbdates - 1; $i++) {
			$start = (int) $dates[$i];
			$end = (int) $dates[$i + 1];
			$base = 0.0;
			foreach ($dues as $due) {
				$base += ($due[0] <= $start ? $due[1] : 0.0);
			}
			foreach ($payments as $payment) {
				$base -= ($payment[0] <= $start ? $payment[1] : 0.0);
			}
			$base = (float) price2num(max(0.0, $base), 'MT');
			if ($current !== null && ($base <= 0 || $current['to'] != $start || abs($current['base'] - $base) >= 0.005)) {
				$segments[] = $current;
				$current = null;
			}
			if ($base <= 0) {
				continue;
			}
			if ($current === null) {
				$current = array('from' => $start, 'to' => $end, 'base' => $base, 'days' => 0, 'amount' => 0.0);
			} else {	// Same amount: one period
				$current['to'] = $end;
			}
		}
		if ($current !== null) {
			$segments[] = $current;
		}
		foreach ($segments as $key => $segment) {
			$segments[$key]['days'] = (int) round(($segment['to'] - $segment['from']) / 86400);	// A day lasts 23 or 25 hours at a clock change
			$segments[$key]['amount'] = (float) price2num($segment['base'] * $rate / 100 * $segments[$key]['days'] / 365, 'MT');
		}

		/**
		 * @param array{from:int,to:int,base:float,days:int,amount:float} $segment	Period
		 * @return bool																True if at least one day
		 */
		$withdays = function (array $segment) {
			return $segment['days'] > 0;
		};

		return array_values(array_filter($segments, $withdays));
	}

	/**
	 * Detail of the late interest and the dunning fees of an invoice, for its invoice of the penalties: each period of interest and each
	 * reminder with a fee. The interest runs up to the date of the invoice of the penalties or up to the last reminder sent, and stops once the
	 * invoice is paid.
	 *
	 * @param	stdClass	$row		Invoice as returned by getInvoices() or getClosingRow()
	 * @param	int			$now		Date of the invoice of the penalties
	 * @param	string		$until		'today': interest up to $now; 'lastreminder': up to the day of the last reminder sent
	 * @return	array{until:int,lastreminder:int,rate:float,interest:array<array{from:int,to:int,base:float,days:int,amount:float}>,fees:array<array{date:int,level:string,amount:float}>,totalinterest:float,totalfees:float,total:float}
	 */
	public function getPenaltyDetail(stdClass $row, $now, $until = 'today')
	{
		$levels = $this->getLevelCache();
		$company = !empty($row->iscompany);
		$events = (array) ($row->feeevents ?? array());
		$lastreminder = ($events ? max(array_column($events, 1)) : 0);
		$end = ($until == 'lastreminder' && $lastreminder ? $lastreminder : $now);
		$detail = array('until' => dol_get_first_hour($end), 'lastreminder' => $lastreminder, 'rate' => $this->getInterestRate($company), 'interest' => array(), 'fees' => array(),
			'totalinterest' => 0.0, 'totalfees' => 0.0, 'total' => 0.0);
		if (!$row->penaltysubject || !empty($row->penaltyinvoice)) {
			return $detail;
		}
		foreach (empty($row->nofee) ? $events : array() as $event) {
			$fee = $this->getLevelFee($levels, $event[0], $company);
			if ($fee > 0) {
				$detail['fees'][] = array('date' => (int) $event[1], 'level' => (string) $levels[$event[0]]->label, 'amount' => $fee);
			}
		}
		/**
		 * @param array{date:int,level:string,amount:float} $a	Fee
		 * @param array{date:int,level:string,amount:float} $b	Fee
		 * @return int											Order by date
		 */
		$bydate = function (array $a, array $b) {
			return $a['date'] <=> $b['date'];
		};
		usort($detail['fees'], $bydate);
		if ($detail['rate'] > 0 && empty($row->nointerest) && $this->isInterestDue(array_column($events, 0), $levels) && ($until != 'lastreminder' || $lastreminder)) {
			$dues = (isset($row->dues) ? $row->dues : array(array($row->refdate, (float) $row->remain)));
			$detail['interest'] = $this->computeInterestSegments($dues, $row->payments ?? array(), $end, $detail['rate']);
		}
		$detail['totalinterest'] = (float) price2num(array_sum(array_column($detail['interest'], 'amount')), 'MT');
		$detail['totalfees'] = (float) price2num(array_sum(array_column($detail['fees'], 'amount')), 'MT');
		$detail['total'] = (float) price2num($detail['totalinterest'] + $detail['totalfees'], 'MT');

		return $detail;
	}

	/**
	 * Dunning fee of a level for a customer
	 *
	 * @param	array<int,stdClass>	$levels		Levels by rowid
	 * @param	int					$levelid	Level
	 * @param	bool				$company	True for a company, false for a private customer
	 * @return	float							Fee, 0 if none
	 */
	private function getLevelFee(array $levels, $levelid, $company)
	{
		if (!isset($levels[$levelid])) {
			return 0.0;
		}

		return (float) ($company ? $levels[$levelid]->fee : $levels[$levelid]->fee_private);
	}

	/**
	 * Annual rate of the late interest of a customer
	 *
	 * @param	bool	$company	True for a company, false for a private customer
	 * @return	float				Rate in %, 0 if none
	 */
	private function getInterestRate($company)
	{
		if (!$company && getDolGlobalString('MAHNUNG_PENALTY_RATE_PRIVATE') !== '') {
			return $this->getSetupNumber('MAHNUNG_PENALTY_RATE_PRIVATE');
		}

		return $this->getSetupNumber('MAHNUNG_PENALTY_RATE');
	}

	/**
	 * Tell if the interest is due: a reminder of the level of the setup MAHNUNG_INTEREST_LEVEL or of a later one (more days) was sent (or is
	 * being sent). No level in the setup: the interest is due from the due date, whatever the reminders.
	 *
	 * @param	int[]					$levelids	Levels of the reminders sent, and of the one being sent
	 * @param	array<int,stdClass>		$levels		Levels by rowid
	 * @return	bool								True if the interest is due
	 */
	private function isInterestDue(array $levelids, array $levels)
	{
		$from = getDolGlobalInt('MAHNUNG_INTEREST_LEVEL');
		if ($from <= 0) {
			return true;
		}
		if (!isset($levels[$from])) {	// A level of the setup that is not found never starts the interest
			return false;
		}
		foreach ($levelids as $levelid) {
			if (isset($levels[$levelid]) && (int) $levels[$levelid]->nbdays >= (int) $levels[$from]->nbdays) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Levels, read once per object (fetchLevels() refreshes them, saveLevel() forgets them)
	 *
	 * @return	array<int,stdClass>		Levels by rowid, empty if error
	 */
	private function getLevelCache()
	{
		if ($this->levelcache === null) {
			$levels = $this->fetchLevels();
			$this->levelcache = (is_array($levels) ? $levels : array());
		}

		return $this->levelcache;
	}

	/**
	 * Number of the setup typed with a comma or a dot as decimal separator: read the same whatever the language of the reader (a job, a user)
	 *
	 * @param	string	$name	Name of the constant
	 * @return	float			Value, 0 if empty
	 */
	private function getSetupNumber($name)
	{
		return (float) str_replace(array(' ', ','), array('', '.'), getDolGlobalString($name));
	}

	/**
	 * Tell if a user can send reminders: the right of the module and, with the advanced permissions, the right to send invoices by email
	 *
	 * @param	User	$user	User
	 * @return	bool			True if allowed
	 */
	public function canSend(User $user)
	{
		return $user->hasRight('mahnung', 'write') && (!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') || $user->hasRight('facture', 'invoice_advance', 'send'));
	}

	/**
	 * Invoices sent in the same email as one invoice at its next level: the due invoices of its customer at this level if the level is per customer
	 *
	 * @param	User		$user	User reading
	 * @param	stdClass	$row	Invoice as returned by getInvoices(), with a next level
	 * @return	array<int,stdClass>|int<-1,-1>	Invoices by id, -1 if error
	 */
	public function getEmailGroup(User $user, stdClass $row)
	{
		if (!$row->next->percustomer) {
			return array($row->id => $row);
		}
		$rows = $this->getInvoices($user, dol_now(), array($row->socid));
		if (!is_array($rows)) {
			return -1;
		}
		foreach ($rows as $id => $other) {
			if (!$other->due || $other->next->rowid != $row->next->rowid) {
				unset($rows[$id]);
			}
		}

		return array($row->id => $row) + $rows;
	}

	/**
	 * Invoices a mass action of the list sends: the due ones, never a level set to be sent by hand (a formal notice is sent one by one).
	 * A level reached before the first run of the job, not set by hand, goes: it is the decision of the user who selects the customers.
	 *
	 * @param	array<int,stdClass>	$rows	Invoices as returned by getInvoices()
	 * @return	array<int,stdClass>			Invoices to send, by id
	 */
	public function getMassSendable(array $rows)
	{
		foreach ($rows as $id => $row) {
			if (!$row->due || !empty($row->next->byhand)) {
				unset($rows[$id]);
			}
		}

		return $rows;
	}

	/**
	 * Send the next level of invoices: one email per invoice, or per customer and level if the level asks for it (or $forcegroup).
	 * An event is recorded on each invoice of an email sent.
	 *
	 * @param	User				$user		User sending
	 * @param	array<int,stdClass>	$rows		Invoices with a next level, as returned by getInvoices()
	 * @param	int					$forcegroup	1 = one email per customer and level whatever the level
	 * @return	int					Number of emails not sent (see errors), 0 if all sent, -1 if not allowed
	 */
	public function send(User $user, array $rows, $forcegroup = 0)
	{
		global $langs;

		$langs->loadLangs(array('mails', 'bills', 'mahnung@mahnung'));
		$this->error = '';
		if (!$this->canSend($user)) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if ($this->isCoreJobEnabled()) {	// The same guard as the job: the reminders of the core would also go
			$this->error = ($this->error ?: $langs->trans('MahnungCoreJobEnabled', $langs->transnoentitiesnoconv('SendEmailsRemindersOnInvoiceDueDate')));
			return -1;
		}
		$recipients = $this->getRecipients($rows);
		if (!is_array($recipients)) {
			return -1;
		}
		$groups = array();
		foreach ($rows as $row) {
			$to = $recipients[$row->id];
			sort($to);	// One email per currency and per recipients: a contact only gets the invoices it receives
			$groups[($row->next->percustomer || $forcegroup) ? $row->socid.'_'.$row->next->rowid.'_'.$row->currency.'_'.implode(',', $to) : 'i'.$row->id][] = $row;
		}

		$this->output = '';
		$this->errors = array();
		$this->warnings = array();
		$this->missingfiles = array();
		$nbemails = 0;
		$nbinvoices = 0;
		foreach ($groups as $group) {	// Its queries (events read again, fetch, events recorded) are bounded by the emails of the day
			$nb = $this->sendGroup($user, $group, $recipients);
			if ($nb > 0) {
				$nbemails++;
				$nbinvoices += $nb;
			}
		}
		$this->output = $langs->trans('MahnungEmailsSent', $nbemails, $nbinvoices).$this->output;

		return count($this->errors);
	}

	/**
	 * Send one email of reminder, then record an event on each of its invoices (like the reminder job of the core)
	 *
	 * @param	User					$user			User sending
	 * @param	stdClass[]				$group			Invoices of the email, of one customer and one level, the oldest first
	 * @param	array<int,string[]>		$recipients		Emails by id of invoice
	 * @return	int						Number of invoices of the email sent, 0 if not sent (error added to errors, or level already sent)
	 */
	private function sendGroup(User $user, array $group, array $recipients)
	{
		global $conf, $langs;

		$level = $group[0]->next;
		$sentcode = self::CODE_PREFIX.$level->rowid.self::CODE_SENT_SUFFIX;
		// Events read again just before sending: another run or user may have sent this level since the invoices were read
		$events = $this->getEvents(array_column($group, 'id'));
		if (!is_array($events)) {
			$this->errors[] = implode(', ', array_column($group, 'ref')).': '.$this->error;
			return 0;
		}
		$alreadysent = array();
		foreach ($events as $event) {
			foreach ($group as $row) {
				if ($event->code == $sentcode && $event->fk_element == $row->id && $this->isSameInstallment($event, $row->installment)) {
					$alreadysent[$row->id] = 1;
				}
			}
		}
		$tosend = array();
		foreach ($group as $row) {
			if (empty($alreadysent[$row->id])) {
				$tosend[] = $row;
			}
		}
		if (empty($tosend)) {
			return 0;
		}
		$group = $tosend;
		$first = $group[0];
		$refs = implode(', ', array_column($group, 'ref'));

		$invoice = new Facture($this->db);
		if ($invoice->fetch($first->id) <= 0) {
			$this->errors[] = $refs.': '.$invoice->error;
			return 0;
		}
		$invoice->fetch_thirdparty();

		$outputlangs = $langs;
		if ($first->default_lang) {
			$outputlangs = new Translate('', $conf);
			$outputlangs->setDefaultLang($first->default_lang);
			$outputlangs->loadLangs(array('main', 'bills', 'mahnung@mahnung'));
		}

		// A customer without language gets the template of the level, not the language of the reader (a job runs in the default language)
		$tpl = $this->getTemplate($level, $outputlangs, $user, (bool) $first->default_lang);
		if (!is_object($tpl)) {
			$langs->load('errors');
			$this->errors[] = $refs.': '.dolPrintLabel($langs->transnoentitiesnoconv('ErrorFailedToFindEmailTemplate', $level->template_label));
			return 0;
		}
		if (!$first->default_lang && !empty($tpl->lang) && $tpl->lang != $outputlangs->defaultlang) {	// The table of the invoices in the language of the template
			$outputlangs = new Translate('', $conf);
			$outputlangs->setDefaultLang($tpl->lang);
			$outputlangs->loadLangs(array('main', 'bills', 'mahnung@mahnung'));
		}
		$to = array();
		foreach ($group as $row) {
			$to = array_merge($to, $recipients[$row->id]);
		}
		$to = implode(',', array_unique($to));
		if (empty($to)) {	// A warning, not an error of the job every day: the customer is reminded once it has an email
			$this->warnings[] = $refs.': '.dolPrintLabel($langs->transnoentitiesnoconv('NoRecipientEmail', $first->socname));
			return 0;
		}
		$from = ($tpl->email_from ?: getDolGlobalString('MAIN_MAIL_EMAIL_FROM'));
		if (empty($from)) {
			$langs->load('errors');
			$this->errors[] = $refs.': '.$langs->trans('ErrorSetupOfEmailsNotComplete');
			return 0;
		}

		$subst = $this->getReminderSubstitutions($invoice, $group, $level, $outputlangs, dol_now(), true);	// With the fee of this level
		$content = $outputlangs->transnoentitiesnoconv($tpl->content);
		if (!dol_textishtml($content)) {	// The email is sent as HTML: keep the lines of a text template
			$content = dol_htmlentitiesbr($content);
		}
		$content = make_substitutions($content, $subst, $outputlangs, 1);
		$topic = make_substitutions($tpl->topic ?: $outputlangs->transnoentitiesnoconv('InformationMessage'), $subst, $outputlangs, 1);

		$files = array();
		$mimes = array();
		$names = array();
		$missing = array();
		if ($tpl->joinfiles) {
			foreach ($group as $row) {
				$file = DOL_DATA_ROOT.'/'.$row->last_main_doc;
				if ($row->last_main_doc && dol_is_file($file)) {
					$files[] = $file;
					$mimes[] = dol_mimetype($file);
					$names[] = dol_basename($file);
				} else {
					$langs->load('errors');
					$missing[] = $row->ref.': '.dolPrintLabel($langs->transnoentitiesnoconv('MahnungErrorNoPdf', $row->last_main_doc));
				}
			}
		}

		if ($level->joinnotice == self::JOIN_PDF) {	// The reminder of each invoice (PDF), generated now, and the invoice itself
			foreach ($group as $row) {
				$rowinvoice = $invoice;
				if ($row->id != $invoice->id) {	// Bounded by the invoices of one email
					$rowinvoice = new Facture($this->db);
					if ($rowinvoice->fetch($row->id) <= 0) {
						$this->errors[] = $row->ref.': '.$rowinvoice->error;
						return 0;
					}
				}
				$pdffile = $this->buildPdf($rowinvoice, $row, $level, dol_now(), true, $outputlangs);
				if ($pdffile === '') {
					$this->errors[] = $row->ref.': '.$this->error;
					return 0;
				}
				$files[] = $pdffile;
				$mimes[] = 'application/pdf';
				$names[] = dol_basename($pdffile);
				$file = DOL_DATA_ROOT.'/'.$row->last_main_doc;
				if ($tpl->joinfiles) {	// Already attached with the template
					continue;
				}
				if ($row->last_main_doc && dol_is_file($file)) {
					$files[] = $file;
					$mimes[] = dol_mimetype($file);
					$names[] = dol_basename($file);
				} else {
					$langs->load('errors');
					$missing[] = $row->ref.': '.dolPrintLabel($langs->transnoentitiesnoconv('MahnungErrorNoPdf', $row->last_main_doc));
				}
			}
		} elseif ($level->joinnotice) {	// The formal notice (1) or the statement of account (2) of the customer, generated now
			dol_include_once('/mahnung/core/modules/societe/doc/pdf_mahnungnotice.modules.php');
			dol_include_once('/mahnung/core/modules/societe/doc/pdf_mahnungstatement.modules.php');
			$notice = ($level->joinnotice == 2 ? new pdf_mahnungstatement($this->db) : new pdf_mahnungnotice($this->db));
			if ($level->joinnotice != 2) {	// The formal notice asks for the invoices and the total of the email, the statement shows all
				$notice->rows = $group;
				$notice->level = $level;	// With the fee and the interest of the level sent
			}
			$thirdparty = $invoice->thirdparty;
			'@phan-var-force Societe $thirdparty';
			if ($notice->write_file($thirdparty, $outputlangs) <= 0) {
				$this->errors[] = $refs.': '.$notice->error;
				return 0;
			}
			$files[] = $notice->result['fullpath'];
			$mimes[] = 'application/pdf';
			$names[] = dol_basename($notice->result['fullpath']);
		}

		$errorsto = getDolGlobalString('MAIN_MAIL_ERRORS_TO');
		$trackid = (count($group) > 1 ? 'thi'.$first->socid : 'inv'.$first->id);
		$mail = new CMailFile($topic, $to, $from, $content, $files, $mimes, $names, $tpl->email_tocc, $tpl->email_tobcc, 0, 1, $errorsto, '', $trackid, '', 'standard');

		if (!$mail->sendfile()) {
			$this->errors[] = $refs.': '.$mail->error;
			dol_syslog(__METHOD__.' '.$refs.' '.$mail->error, LOG_WARNING);
			return 0;
		}

		$this->warnings = array_merge($this->warnings, $missing);	// Said once the email is sent
		$this->missingfiles = array_merge($this->missingfiles, $missing);
		// Then the memory of the reminder: one event per invoice of the email, each on its own (one that fails does not cancel the others)
		foreach ($group as $row) {
			$event = new ActionComm($this->db);
			$event->type_code = 'AC_OTH_AUTO';
			$event->code = $sentcode;
			$event->label = $langs->transnoentities('MahnungEventLabel', $level->label);
			$event->extraparams = ($row->installment !== '' ? array('installment' => $row->installment) : null);	// Encoded by ActionComm::create()
			$event->note_private = $content;
			$event->socid = $row->socid;
			$event->fk_project = $row->fk_projet;
			$event->elementtype = 'invoice';
			$event->elementid = $row->id;
			$event->datep = dol_now();
			$event->datef = $event->datep;
			$event->percentage = -1;
			$event->authorid = $user->id;
			$event->userownerid = $user->id;
			$event->email_msgid = $mail->msgid;
			$event->email_subject = dol_trunc($topic, 250, 'right', 'UTF-8', 1);	// varchar(255)
			$event->email_from = $from;
			$event->email_to = dol_trunc($to, 250, 'right', 'UTF-8', 1);
			$event->errors_to = $errorsto;
			if ($event->create($user) < 0) {
				$this->errors[] = $row->ref.': '.dolPrintLabel($langs->transnoentitiesnoconv('MahnungErrorNotRecorded', $event->error));
				dol_syslog(__METHOD__.' '.$row->ref.' sent but not recorded: '.$event->error, LOG_ERR);
			}
		}

		return count($group);
	}

	/**
	 * Record a payment promise on invoices: no reminder up to the promised day, then the next level
	 *
	 * @param	User				$user	User recording
	 * @param	array<int,stdClass>	$rows	Invoices as returned by getInvoices()
	 * @param	int					$date	Promised day
	 * @param	string				$note	Note of the promise
	 * @param	float				$amount	Amount promised for one invoice, 0 if none: the promise is then kept or not by the payments
	 * @return	int					Number of events created, <0 if KO
	 */
	public function addPromise(User $user, array $rows, $date, $note, $amount = 0.0)
	{
		global $langs;

		$langs->load('mahnung@mahnung');
		if (!$user->hasRight('mahnung', 'write')) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if (!$date || dol_get_first_hour((int) $date) < dol_get_first_hour(dol_now())) {	// No date, or a day before today
			$langs->load('errors');
			$this->error = $langs->trans('ErrorDateMustBeInFuture');
			return -1;
		}
		$this->db->begin();
		foreach ($rows as $row) {	// Bounded by the invoices of the customers selected on one page
			$event = new ActionComm($this->db);
			$event->type_code = 'AC_OTH';
			$event->code = self::CODE_PROMISE;
			$event->label = $langs->transnoentities('MahnungPromiseLabel', dol_print_date($date, 'day'));
			$event->note_private = $note;
			if ($amount > 0) {
				$event->extraparams = array('amount' => (string) price2num($amount, 'MT'));
			}
			$event->datep = $date;
			$event->datef = $date;
			$event->fulldayevent = 1;
			$event->percentage = -1;
			$event->socid = $row->socid;
			$event->elementtype = 'invoice';
			$event->elementid = $row->id;
			$event->authorid = $user->id;
			$event->userownerid = $user->id;
			if ($event->create($user) < 0) {
				$this->db->rollback();
				$this->error = $event->error;
				return -1;
			}
		}
		$this->db->commit();

		return count($rows);
	}

	/**
	 * Record a reminder sent outside the module (by hand, by phone, by post): the same memory as a reminder sent, without email.
	 * The reminders then go on from the next level. Without level, a phone call to the customer: in the history, the level does not change.
	 *
	 * @param	User		$user		User recording
	 * @param	stdClass	$row		Invoice as returned by getInvoices()
	 * @param	int			$levelid	Rowid of the level sent, 0 for a phone call
	 * @param	int			$date		Day it was sent, today or before
	 * @param	string		$note		Note of the event, what was said
	 * @return	int			1 if recorded, 0 if this level is already recorded for the invoice, <0 if KO
	 */
	public function recordReminder(User $user, stdClass $row, $levelid, $date, $note = '')
	{
		global $langs;

		$langs->loadLangs(array('mahnung@mahnung', 'commercial'));
		if (!$user->hasRight('mahnung', 'write')) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if (!$date || dol_get_first_hour((int) $date) > dol_get_first_hour(dol_now())) {	// No date, or a day after today
			$langs->load('errors');
			$this->error = $langs->trans('ErrorDateMustBeBeforeToday');
			return -1;
		}
		$event = new ActionComm($this->db);
		$event->type_code = 'AC_TEL';
		$event->code = self::CODE_CALL;
		$event->label = $langs->transnoentities('ActionAC_TEL').($note !== '' ? ' - '.$note : '');	// Cut by ActionComm::create(), the whole note below
		if ($levelid) {
			$levels = $this->fetchLevels();
			if (!is_array($levels)) {
				return -1;
			}
			if (!isset($levels[$levelid])) {
				$this->error = $langs->trans('ErrorRecordNotFound');
				return -1;
			}
			$event->type_code = 'AC_OTH_AUTO';
			$event->code = self::CODE_PREFIX.((int) $levelid).self::CODE_SENT_SUFFIX;
			$event->label = $langs->transnoentities('MahnungRecordedLabel', $levels[$levelid]->label);
			$events = $this->getEvents(array($row->id));
			if (!is_array($events)) {
				return -1;
			}
			foreach ($events as $sent) {
				if ($sent->code == $event->code && $this->isSameInstallment($sent, $row->installment)) {
					return 0;
				}
			}
			$event->extraparams = ($row->installment !== '' ? array('installment' => $row->installment) : null);	// Encoded by ActionComm::create()
		}
		$event->note_private = $note;
		$event->socid = $row->socid;
		$event->fk_project = $row->fk_projet;
		$event->elementtype = 'invoice';
		$event->elementid = $row->id;
		$event->datep = (int) $date;
		$event->datef = $event->datep;
		$event->percentage = -1;
		$event->authorid = $user->id;
		$event->userownerid = $user->id;
		if ($event->create($user) < 0) {
			$this->error = $event->error;
			return -1;
		}

		return 1;
	}

	/**
	 * Stop the reminders of thirdparties: add them to the excluded customer category of the setup
	 *
	 * @param	User	$user		User excluding
	 * @param	int[]	$socids		Ids of thirdparties
	 * @return	int		Number of thirdparties excluded, 0 if no category is set up, <0 if KO
	 */
	public function excludeThirdparties(User $user, array $socids)
	{
		global $langs;

		if (!$user->hasRight('mahnung', 'write') || !$user->hasRight('societe', 'creer')) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		if (!isModEnabled('category') || getDolGlobalInt('MAHNUNG_EXCLUDED_CATEGORY') <= 0) {
			return 0;
		}
		$category = new Categorie($this->db);
		if ($category->fetch(getDolGlobalInt('MAHNUNG_EXCLUDED_CATEGORY')) <= 0) {
			$this->error = $category->error;
			return -1;
		}
		$socids = array_unique(array_map('intval', $socids));
		if (empty($socids)) {
			return 0;
		}
		// The customers already excluded are skipped before the unique key, whose error would abort the transaction with PostgreSQL
		$sql = "SELECT fk_soc FROM ".$this->db->prefix()."categorie_societe WHERE fk_categorie = ".((int) $category->id);
		$sql .= " AND fk_soc IN (".$this->db->sanitize(implode(',', $socids)).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$excluded = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$excluded[] = (int) $obj->fk_soc;
		}
		$langs->load('mahnung@mahnung');
		foreach (array_diff($socids, $excluded) as $socid) {	// Bounded by the customers selected on one page
			$soc = new Societe($this->db);
			$soc->id = $socid;	// add_type() only needs the id
			if ($category->add_type($soc, Categorie::TYPE_CUSTOMER) < 0) {
				$this->error = $category->error;
				return -1;
			}
			$event = new ActionComm($this->db);	// A trace on the customer: who excluded it, when, by which tag
			$event->type_code = 'AC_OTH_AUTO';
			$event->code = self::CODE_EXCLUDED;
			$event->label = $langs->transnoentities('MahnungExcludedEvent', $category->label);
			$event->socid = $socid;
			$event->elementtype = 'societe';
			$event->elementid = $socid;
			$event->datep = dol_now();
			$event->datef = $event->datep;
			$event->percentage = -1;
			$event->authorid = $user->id;
			$event->userownerid = $user->id;
			if ($event->create($user) < 0) {
				$this->error = $event->error;
				return -1;
			}
		}

		return count($socids);
	}

	/**
	 * Create a draft invoice of the late interest and the dunning fees of an invoice, once, when the dunning is closed (an event on the invoice
	 * keeps its id): one line by period of interest and one line by reminder with a fee, without VAT. The invoice of origin can be paid already.
	 * The invoice of origin is not changed (a validated invoice can not be), the user checks and validates the new one.
	 *
	 * @param	User		$user	User creating
	 * @param	stdClass	$row	Invoice as returned by getInvoices() or getClosingRow()
	 * @param	string		$until	'today': interest up to the date of the invoice; 'lastreminder': up to the day of the last reminder sent
	 * @return	int					Id of the penalty invoice, <0 if KO
	 */
	public function createPenaltyInvoice(User $user, stdClass $row, $until = 'today')
	{
		global $conf, $langs;

		$langs->loadLangs(array('bills', 'mahnung@mahnung'));
		if (!$user->hasRight('mahnung', 'write') || !$user->hasRight('facture', 'creer')) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		$now = dol_now();
		$until = ($until == 'lastreminder' ? 'lastreminder' : 'today');
		$detail = $this->getPenaltyDetail($row, $now, $until);
		if ($row->penaltyinvoice || $detail['total'] <= 0) {
			$this->error = $langs->trans($row->penaltyinvoice ? 'MahnungPenaltyInvoiceExists' : 'MahnungNoPenalty');
			return -1;
		}

		$lines = array();
		foreach ($detail['interest'] as $segment) {
			// Translate takes 5 parameters at most: the period as one
			$period = dol_print_date($segment['from'], 'day', 'tzserver', $langs).' - '.dol_print_date($segment['to'], 'day', 'tzserver', $langs);
			$lines[] = array($langs->transnoentities('MahnungInterestPeriodLine', $row->ref, price($segment['base'], 0, $langs, 1, -1, 'MT', $conf->currency),
				$period, (string) $segment['days'], price($detail['rate'])), $segment['amount']);
		}
		foreach ($detail['fees'] as $fee) {
			$lines[] = array($langs->transnoentities('MahnungFeeItemLine', $row->ref, $fee['level'], dol_print_date($fee['date'], 'day', 'tzserver', $langs)), $fee['amount']);
		}

		$this->db->begin();
		$invoice = new Facture($this->db);
		$invoice->socid = $row->socid;
		$invoice->date = $now;
		$invoice->fk_project = $row->fk_projet;
		$invoice->linked_objects = array('facture' => $row->id);
		$invoice->note_public = $langs->transnoentities('MahnungPenaltyInvoiceNote', $row->ref, dol_print_date($detail['until'], 'day', 'tzserver', $langs));
		$id = $invoice->create($user);
		foreach ($lines as $line) {	// Service lines without VAT: late interest and dunning fees are damages, out of its scope
			if ($id > 0 && $line[1] > 0 && $invoice->addline($line[0], $line[1], 1, 0, 0, 0, 0, 0, '', '', 0, 0, 0, 'HT', 0, 1) < 0) {
				$id = -1;
			}
		}
		if ($id > 0) {
			$event = new ActionComm($this->db);
			$event->type_code = 'AC_OTH_AUTO';
			$event->code = self::CODE_PENALTY_INVOICE;
			$event->label = $langs->transnoentities('MahnungPenaltyInvoiceEvent', $invoice->ref);
			$event->extraparams = array('invoice' => (string) $id, 'until' => $until, 'untildate' => (string) $detail['until']);
			$event->socid = $row->socid;
			$event->elementtype = 'invoice';
			$event->elementid = $row->id;
			$event->datep = $now;
			$event->datef = $now;
			$event->percentage = -1;
			$event->authorid = $user->id;
			$event->userownerid = $user->id;
			$id = ($event->create($user) > 0 ? $id : -1);
		}
		if ($id <= 0) {
			$this->error = ($invoice->error ?: $this->db->lasterror());
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();

		return $id;
	}

	/**
	 * Email templates of the module, German, French and English versions with the same label: the module sends the version in the language of the customer
	 *
	 * @return array<array{0:string,1:string,2:int,3:string,4:string}>	Label, language, position, topic and content of each template
	 */
	private function getDefaultTemplates()
	{
		return array(
			array('Mahnung - 1 Zahlungserinnerung / Courtesy', 'de_DE', 10, 'Zahlungserinnerung: Rechnung(en) bald fällig',
				'Guten Tag,<br><br>wir möchten Sie freundlich daran erinnern, dass die folgenden Rechnungen bald fällig werden:<br>__MAHNUNG_INVOICES__<br>Offener Betrag: __MAHNUNG_TOTAL_REMAIN__.<br><br>Sollten Sie die Zahlung bereits veranlasst haben, betrachten Sie diese Nachricht bitte als gegenstandslos.<br><br>Mit freundlichen Grüßen<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 1 Zahlungserinnerung / Courtesy', 'fr_FR', 10, 'Rappel : facture(s) bientôt à échéance',
				'Bonjour,<br><br>Pour rappel, la ou les factures suivantes arrivent bientôt à échéance :<br>__MAHNUNG_INVOICES__<br>Total restant à payer : __MAHNUNG_TOTAL_REMAIN__.<br><br>Si votre règlement est déjà parti, merci de ne pas tenir compte de ce message.<br><br>Cordialement,<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 1 Zahlungserinnerung / Courtesy', 'en_US', 10, 'Reminder: invoice(s) due soon',
				'Hello,<br><br>As a reminder, the following invoice(s) will soon be due:<br>__MAHNUNG_INVOICES__<br>Total remaining to pay: __MAHNUNG_TOTAL_REMAIN__.<br><br>If you have already paid, please ignore this message.<br><br>Best regards,<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 2 Mahnung / Reminder', 'de_DE', 20, 'Mahnung: offene Rechnungen (__MAHNUNG_TOTAL_WITH_PENALTIES__)',
				'Guten Tag,<br><br>bei der Durchsicht unserer Buchhaltung haben wir festgestellt, dass die folgenden Rechnungen noch offen sind:<br>__MAHNUNG_INVOICES__<br>Offener Rechnungsbetrag: __MAHNUNG_TOTAL_REMAIN__.<br>__MAHNUNG_PENALTIES_TEXT__<br><br>Bitte überweisen Sie den Betrag umgehend oder teilen Sie uns mit, wann die Zahlung erfolgt. Sollten Sie die Zahlung bereits veranlasst haben, betrachten Sie diese Nachricht bitte als gegenstandslos.<br><br>Mit freundlichen Grüßen<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 2 Mahnung / Reminder', 'fr_FR', 20, 'Relance : factures impayées (__MAHNUNG_TOTAL_WITH_PENALTIES__)',
				'Bonjour,<br><br>Sauf erreur de notre part, les factures suivantes restent impayées à ce jour :<br>__MAHNUNG_INVOICES__<br>Total restant dû : __MAHNUNG_TOTAL_REMAIN__.<br>__MAHNUNG_PENALTIES_TEXT__<br><br>Merci de procéder à leur règlement dans les meilleurs délais, ou de nous indiquer la date à laquelle il interviendra. Si votre règlement est déjà parti, merci de ne pas tenir compte de ce message.<br><br>Cordialement,<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 2 Mahnung / Reminder', 'en_US', 20, 'Reminder: unpaid invoices (__MAHNUNG_TOTAL_WITH_PENALTIES__)',
				'Hello,<br><br>Unless we are mistaken, the following invoices are still unpaid:<br>__MAHNUNG_INVOICES__<br>Total remaining due: __MAHNUNG_TOTAL_REMAIN__.<br>__MAHNUNG_PENALTIES_TEXT__<br><br>Please pay them as soon as possible, or let us know when you will. If you have already paid, please ignore this message.<br><br>Best regards,<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 3 Letzte Mahnung / Final notice', 'de_DE', 30, 'Letzte Mahnung: __MAHNUNG_TOTAL_WITH_PENALTIES__',
				'Sehr geehrte Damen und Herren,<br><br>trotz unserer bisherigen Erinnerungen sind die folgenden Rechnungen weiterhin offen:<br>__MAHNUNG_INVOICES__<br>Offener Rechnungsbetrag: __MAHNUNG_TOTAL_REMAIN__.<br>__MAHNUNG_PENALTIES_TEXT__<br><br>Wir fordern Sie hiermit letztmalig auf, den Gesamtbetrag von __MAHNUNG_TOTAL_WITH_PENALTIES__ innerhalb von 8 Tagen zu begleichen. Andernfalls werden wir die Forderung ohne weitere Ankündigung an ein Inkassounternehmen übergeben bzw. gerichtlich geltend machen.<br><br>Mit freundlichen Grüßen<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 3 Letzte Mahnung / Final notice', 'fr_FR', 30, 'Mise en demeure de payer : __MAHNUNG_TOTAL_WITH_PENALTIES__',
				'Madame, Monsieur,<br><br>À ce jour, les factures suivantes restent impayées :<br>__MAHNUNG_INVOICES__<br>Total restant dû : __MAHNUNG_TOTAL_REMAIN__.<br>__MAHNUNG_PENALTIES_TEXT__<br><br>Par la présente, nous vous mettons en demeure de régler la somme de __MAHNUNG_TOTAL_WITH_PENALTIES__ sous huit jours. À défaut, nous serons contraints d\'engager une procédure de recouvrement.<br><br>Veuillez agréer, Madame, Monsieur, nos salutations distinguées.<br>__MYCOMPANY_NAME__'),
			array('Mahnung - 3 Letzte Mahnung / Final notice', 'en_US', 30, 'Final notice to pay: __MAHNUNG_TOTAL_WITH_PENALTIES__',
				'Dear Sir or Madam,<br><br>To date, the following invoices are still unpaid:<br>__MAHNUNG_INVOICES__<br>Total remaining due: __MAHNUNG_TOTAL_REMAIN__.<br>__MAHNUNG_PENALTIES_TEXT__<br><br>We hereby give you formal notice to pay the sum of __MAHNUNG_TOTAL_WITH_PENALTIES__ within eight days. Failing that, we will have to start a debt recovery procedure.<br><br>Yours faithfully,<br>__MYCOMPANY_NAME__'),
		);
	}

	/**
	 * Texts of earlier templates of the module changed since: replaced by the new ones when the user did not change them.
	 * None yet in this fork (the upgrades of the templates of Relances 1.5.0 are not needed by a new module).
	 *
	 * @return array<array{0:string,1:string,2:string,3:string}>	Label, language, field (topic or content) and old text
	 */
	private function getOldTemplateTexts()
	{
		return array();
	}

	/**
	 * At each activation: the templates of the module get its own type (the reminder jobs of the core no longer take them), and the texts
	 * of 1.5.0 that the user did not change get the texts of now. Bounded by the 6 texts of the module.
	 *
	 * @return	int		Number of changes, <0 if KO
	 */
	public function upgradeTemplates()
	{
		global $conf;

		$where = " WHERE entity = ".((int) $conf->entity)." AND module = 'mahnung'";
		$sqls = array("UPDATE ".$this->db->prefix()."c_email_templates SET type_template = '".$this->db->escape(self::TEMPLATE_TYPE)."'".$where." AND type_template = 'facture_send'");
		$new = array();
		foreach ($this->getDefaultTemplates() as $template) {
			$new[$template[0].'|'.$template[1]] = array('topic' => $template[3], 'content' => $template[4]);
		}
		foreach ($this->getOldTemplateTexts() as $old) {
			// @phan-suppress-next-line SqlInjection	(field topic or content of getOldTemplateTexts())
			$sql = "UPDATE ".$this->db->prefix()."c_email_templates SET ".$old[2]." = '".$this->db->escape($new[$old[0].'|'.$old[1]][$old[2]])."'".$where;
			// @phan-suppress-next-line SqlInjection	(field topic or content of getOldTemplateTexts())
			$sqls[] = $sql." AND label = '".$this->db->escape($old[0])."' AND lang = '".$this->db->escape($old[1])."' AND ".$old[2]." = '".$this->db->escape($old[3])."'";
		}
		$nb = 0;
		foreach ($sqls as $sql) {
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$nb += $this->db->affected_rows($resql);
		}

		// A level of 1.5.0 on a template that is not of the module (of the core, of a user): a copy of it becomes a template of the module.
		// Bounded by the levels; at the next activation, no level is left on such a template.
		$sql = "SELECT l.rowid as levelid, t.rowid, t.label, t.lang, t.topic, t.content, t.joinfiles, t.position FROM ".$this->db->prefix()."mahnung_level as l";
		$sql .= " INNER JOIN ".$this->db->prefix()."c_email_templates as t ON t.rowid = l.fk_email_template";
		$sql .= " WHERE l.entity = ".((int) $conf->entity)." AND (t.module IS NULL OR t.module <> 'mahnung')";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$copies = array();
		$levels = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$levels[(int) $obj->levelid] = $obj;
		}
		foreach ($levels as $levelid => $obj) {
			if (!isset($copies[(int) $obj->rowid])) {
				$sql = "INSERT INTO ".$this->db->prefix()."c_email_templates (entity, module, type_template, lang, private, label, position, enabled, active, topic, joinfiles, content)";
				$sql .= " VALUES (".((int) $conf->entity).", 'mahnung', '".$this->db->escape(self::TEMPLATE_TYPE)."', '".$this->db->escape((string) $obj->lang)."', 0";
				$sql .= ", '".$this->db->escape(dol_trunc((string) $obj->label, 160, 'right', 'UTF-8', 1).' (Mahnung '.((int) $obj->rowid).')')."', ".((int) $obj->position);
				$sql .= ", '1', 1, '".$this->db->escape((string) $obj->topic)."', ".((int) $obj->joinfiles).", '".$this->db->escape((string) $obj->content)."')";
				if (!$this->db->query($sql)) {
					$this->error = $this->db->lasterror();
					return -1;
				}
				$copies[(int) $obj->rowid] = (int) $this->db->last_insert_id($this->db->prefix().'c_email_templates');
			}
			if (!$this->db->query("UPDATE ".$this->db->prefix()."mahnung_level SET fk_email_template = ".((int) $copies[(int) $obj->rowid])." WHERE rowid = ".((int) $levelid))) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$nb++;
		}

		return $nb;
	}

	/**
	 * Create the email templates of the module that are not there yet, at each activation: a template already there is kept as the user changed it.
	 * Checked by a query first, not by the error of the unique key (entity, label, lang), which PostgreSQL reports too late inside a transaction.
	 *
	 * @return	int		Number of templates created, <0 if KO
	 */
	public function initTemplates()
	{
		global $conf;

		$sql = "SELECT label, lang FROM ".$this->db->prefix()."c_email_templates WHERE entity = ".((int) $conf->entity);
		$sql .= " AND label LIKE '".$this->db->escape($this->db->escapeforlike('Mahnung - '))."%'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$existing = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$existing[$obj->label.'|'.$obj->lang] = 1;
		}
		$nb = 0;
		foreach ($this->getDefaultTemplates() as $template) {	// Bounded by the 9 templates of the module
			if (isset($existing[$template[0].'|'.$template[1]])) {
				continue;
			}
			$sql = "INSERT INTO ".$this->db->prefix()."c_email_templates (entity, module, type_template, lang, private, label, position, enabled, active, topic, joinfiles, content)";
			$sql .= " VALUES (".((int) $conf->entity).", 'mahnung', '".$this->db->escape(self::TEMPLATE_TYPE)."', '".$this->db->escape($template[1])."', 0, '".$this->db->escape($template[0])."', ".((int) $template[2]);
			$sql .= ", '1', 1, '".$this->db->escape($template[3])."', 1, '".$this->db->escape($template[4])."')";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$nb++;
		}

		return $nb;
	}

	/**
	 * Tags of the customers created by the activation, by setting: German name, English name
	 */
	const DEFAULT_TAGS = array(
		'MAHNUNG_EXCLUDED_CATEGORY' => array('Mahnung: nie mahnen', 'Dunning: never'),
		'MAHNUNG_NOFEE_CATEGORY' => array('Mahnung: keine Gebühren', 'Dunning: no fees'),
		'MAHNUNG_NOINTEREST_CATEGORY' => array('Mahnung: keine Zinsen', 'Dunning: no interest'),
	);

	/**
	 * On the activation of the module, when the module of the tags is enabled: for each setting of a tag still empty, the tag of the customers of
	 * the same name in German or in English if it exists, else a new one, named in German if the default language is German, else in English
	 *
	 * @param	User	$user	Administrator enabling the module
	 * @return	int				Number of settings filled, <0 if KO
	 */
	public function initTags(User $user)
	{
		global $conf, $langs;

		if (!isModEnabled('category')) {
			return 0;
		}
		require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
		$lang = getDolGlobalString('MAIN_LANG_DEFAULT', 'auto');
		$german = (strpos($lang === 'auto' ? (string) $langs->defaultlang : $lang, 'de') === 0);
		$type = (int) (new Categorie($this->db))->MAP_ID[Categorie::TYPE_CUSTOMER];
		$filled = 0;
		foreach (self::DEFAULT_TAGS as $setting => $names) {
			if (getDolGlobalInt($setting) > 0) {	// Already chosen in the setup: kept
				continue;
			}
			$sql = "SELECT rowid FROM ".$this->db->prefix()."categorie WHERE type = ".$type." AND entity IN (".getEntity('category').")";
			$sql .= " AND label IN ('".$this->db->escape($names[0])."', '".$this->db->escape($names[1])."')".$this->db->order('rowid', 'ASC');
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$obj = $this->db->fetch_object($resql);
			$id = ($obj ? (int) $obj->rowid : 0);
			if (!$id) {
				$tag = new Categorie($this->db);
				$tag->label = $names[$german ? 0 : 1];
				$tag->type = Categorie::TYPE_CUSTOMER;
				$id = $tag->create($user);
				if ($id <= 0) {
					$this->error = $tag->error;
					return -1;
				}
			}
			if (dolibarr_set_const($this->db, $setting, (string) $id, 'chaine', 0, '', $conf->entity) <= 0) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$filled++;
		}

		return $filled;
	}

	/**
	 * Create the default levels on the first activation of the module, with the email templates of initTemplates(): nothing if a level exists
	 *
	 * @param	User	$user	Administrator enabling the module
	 * @return	int				Number of levels created, <0 if KO
	 */
	public function initDefaultLevels(User $user)
	{
		global $conf, $langs;

		$levels = $this->fetchLevels();
		if (!is_array($levels)) {
			return -1;
		}
		if (!empty($levels) || !$user->admin) {
			return 0;
		}
		$langs->load('mahnung@mahnung');
		$lang = (strpos((string) $langs->defaultlang, 'de') === 0 ? 'de_DE' : (strpos((string) $langs->defaultlang, 'fr') === 0 ? 'fr_FR' : 'en_US'));
		$sql = "SELECT t.rowid, t.label, (SELECT ct.rowid FROM ".$this->db->prefix()."c_type_contact as ct";
		$sql .= " WHERE ct.element = 'facture' AND ct.source = 'external' AND ct.code = 'BILLING' AND ct.active = 1) as billing";
		$sql .= " FROM ".$this->db->prefix()."c_email_templates as t";
		$sql .= " WHERE t.entity = ".((int) $conf->entity)." AND t.module = 'mahnung' AND t.lang = '".$this->db->escape($lang)."'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$templates = array();
		$billing = 0;
		while ($obj = $this->db->fetch_object($resql)) {
			$templates[$obj->label] = (int) $obj->rowid;
			$billing = (int) $obj->billing;
		}
		$defaults = array(
			array('Mahnung - 1 Zahlungserinnerung / Courtesy', -3, 'MahnungDefaultLevelCourtesy', 0, 0, 0),
			array('Mahnung - 2 Mahnung / Reminder', 15, 'MahnungDefaultLevelReminder', 1, 0, 0),
			array('Mahnung - 3 Letzte Mahnung / Final notice', 30, 'MahnungDefaultLevelNotice', 1, 1, 1),
		);
		$nb = 0;
		foreach ($defaults as $default) {
			if (empty($templates[$default[0]])) {	// Template deleted by the user
				continue;
			}
			$level = array('rowid' => 0, 'label' => $langs->transnoentitiesnoconv($default[2]), 'nbdays' => $default[1], 'fk_c_type_contact' => $billing,
				'percustomer' => $default[3], 'byhand' => $default[4], 'joinnotice' => $default[5], 'fk_email_template' => $templates[$default[0]], 'active' => 1);
			if ($this->saveLevel($user, $level) < 0) {
				return -1;
			}
			$nb++;
		}

		return $nb;
	}

	/**
	 * Statistics of the reminders sent between two dates, by month of the reminder and by level: reminders, invoices reminded, amount paid
	 * within 30 days after a reminder (each payment counted once, for the last reminder before it), and average days from the first reminder
	 * of an invoice to its full payment. Computed in PHP from 4 queries, the same with MySQL and PostgreSQL.
	 *
	 * @param	User	$user	User reading
	 * @param	int		$from	Start of the period
	 * @param	int		$to		End of the period
	 * @return	array{months:array<string,array{reminders:int,invoices:int,paid30:float,delay:float,closed:int}>,levels:array<int,array{label:string,reminders:int,paid30:float}>}|int<-1,-1>	Statistics, -1 if error
	 */
	public function getStatistics(User $user, $from, $to)
	{
		global $langs;

		if (!$user->hasRight('mahnung', 'read') || !$user->hasRight('facture', 'lire') || $user->socid > 0) {
			$this->error = $langs->trans('NotEnoughPermissions');
			return -1;
		}
		$levels = $this->fetchLevels();
		if (!is_array($levels)) {
			return -1;
		}
		$where = " FROM ".$this->db->prefix()."actioncomm as a WHERE a.entity IN (".getEntity('agenda').") AND a.elementtype = 'invoice'";
		if (!$user->hasRight('societe', 'client', 'voir')) {	// Like getInvoices(): a sales representative only counts its customers
			$where .= " AND EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = a.fk_soc AND sc.fk_user = ".((int) $user->id).")";
		}
		$where .= " AND a.code LIKE '".$this->db->escape($this->db->escapeforlike(self::CODE_PREFIX).'%'.$this->db->escapeforlike(self::CODE_SENT_SUFFIX))."'";
		$where .= " AND a.datep >= '".$this->db->idate($from)."' AND a.datep <= '".$this->db->idate($to)."'";
		$queries = array(
			'reminders' => "SELECT a.fk_element as id, a.code, a.datep as date".$where." ORDER BY a.datep",
			'payments' => "SELECT pf.fk_facture as id, p.datep as date, pf.amount FROM ".$this->db->prefix()."paiement_facture as pf INNER JOIN ".$this->db->prefix()."paiement as p ON p.rowid = pf.fk_paiement WHERE pf.fk_facture IN (SELECT a.fk_element".$where.")",
			'closed' => "SELECT f.rowid as id, f.date_closing as date FROM ".$this->db->prefix()."facture as f WHERE f.paye = 1 AND f.entity IN (".getEntity('invoice').") AND f.rowid IN (SELECT a.fk_element".$where.")",
		);
		$data = array();
		foreach ($queries as $name => $sql) {	// 3 queries
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$data[$name] = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$obj->id = (int) $obj->id;
				$obj->date = (int) $this->db->jdate($obj->date);
				$data[$name][] = $obj;
			}
		}

		$result = array('months' => array(), 'levels' => array());
		$byinvoice = array();
		$month = array('reminders' => 0, 'invoices' => 0, 'paid30' => 0.0, 'delay' => 0.0, 'closed' => 0);
		foreach ($data['reminders'] as $reminder) {
			$key = dol_print_date($reminder->date, '%Y-%m', 'tzserver');
			$reg = array();
			$levelid = (preg_match('/^'.self::CODE_PREFIX.'(\d+)'.self::CODE_SENT_SUFFIX.'$/', $reminder->code, $reg) ? (int) $reg[1] : 0);
			$result['months'][$key] ??= $month;
			$result['months'][$key]['reminders']++;
			$result['months'][$key]['invoices'] += (isset($byinvoice[$reminder->id]) ? 0 : 1);	// Counted in the month of its first reminder
			$result['levels'][$levelid] ??= array('label' => (isset($levels[$levelid]) ? $levels[$levelid]->label : (string) $levelid), 'reminders' => 0, 'paid30' => 0.0);
			$result['levels'][$levelid]['reminders']++;
			$byinvoice[$reminder->id][] = array($reminder->date, $key, $levelid);
		}
		foreach ($data['payments'] as $payment) {	// To the last reminder before the payment, if it is at most 30 days before
			$last = null;
			foreach ($byinvoice[$payment->id] ?? array() as $reminder) {
				$last = ($reminder[0] <= $payment->date ? $reminder : $last);
			}
			if ($last && $payment->date <= dol_time_plus_duree($last[0], 30, 'd', 0, 'tzserver')) {
				$result['months'][$last[1]]['paid30'] += (float) $payment->amount;
				$result['levels'][$last[2]]['paid30'] += (float) $payment->amount;
			}
		}
		$delays = array();
		foreach ($data['closed'] as $invoice) {	// Days from the first reminder of the invoice to its full payment
			$first = $byinvoice[$invoice->id][0];
			if ($invoice->date >= $first[0]) {
				$delays[$first[1]][] = (int) round(($invoice->date - $first[0]) / 86400);
			}
		}
		foreach ($delays as $key => $days) {
			$result['months'][$key]['delay'] = round(array_sum($days) / count($days), 1);
			$result['months'][$key]['closed'] = count($days);
		}
		ksort($result['months']);

		return $result;
	}

	/**
	 * Tell if the scheduled job of the module is enabled: else nothing is sent automatically
	 *
	 * @return	bool	True if enabled
	 */
	public function isJobEnabled()
	{
		$job = new Cronjob($this->db);

		return $job->fetch(0, 'Mahnung', 'sendReminders') > 0 && $job->status == Cronjob::STATUS_ENABLED;
	}

	/**
	 * Why an invoice is not reminded, and how to remind it again
	 *
	 * @param	User		$user		User reading
	 * @param	Facture		$invoice	Invoice not returned by getInvoices()
	 * @return	array{text:string,url:string,link:string}	Reason, and the page to change it ('' if none): texts not escaped, see dolPrintLabel()
	 */
	public function getNotRemindedReason(User $user, Facture $invoice)
	{
		global $langs;

		$langs->loadLangs(array('bills', 'mahnung@mahnung'));
		$reason = array('text' => $langs->transnoentitiesnoconv('MahnungNotReminded'), 'url' => '', 'link' => '');
		if ($invoice->status != Facture::STATUS_VALIDATED || $invoice->paye || !in_array($invoice->type, array(Facture::TYPE_STANDARD, Facture::TYPE_REPLACEMENT, Facture::TYPE_DEPOSIT, Facture::TYPE_SITUATION))) {
			return array_merge($reason, array('text' => $langs->transnoentitiesnoconv('MahnungReasonNotToPay')));
		}
		if ($invoice->dispute_status == 1) {
			return array('text' => $langs->transnoentitiesnoconv('MahnungReasonDispute'), 'url' => DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $invoice->id).'&action=editdispute_status&token='.newToken(), 'link' => $langs->transnoentitiesnoconv('MahnungCloseDispute'));
		}
		$rows = $this->getInvoices($user, dol_now(), array(), 0, (int) $invoice->id, true);	// As a whole: what the reminders leave out stays, marked
		$row = (is_array($rows) ? ($rows[$invoice->id] ?? null) : null);
		if (!is_array($rows)) {
			return array_merge($reason, array('text' => $this->error));
		}
		if (!$row) {
			return array_merge($reason, array('text' => $langs->transnoentitiesnoconv('MahnungReasonNotToPay')));
		}
		if (!empty($row->debitinprogress)) {
			$days = $this->daysLate(dol_get_first_hour($row->debitinprogress), dol_now());
			return array('text' => $langs->transnoentitiesnoconv('MahnungReasonDirectDebit', dol_print_date($row->debitinprogress, 'day'), (string) $days),
				'url' => DOL_URL_ROOT.'/compta/facture/prelevement.php?facid='.((int) $invoice->id), 'link' => $langs->transnoentitiesnoconv('MahnungSeeDirectDebits'));
		}
		$category = new Categorie($this->db);
		if (getDolGlobalInt('MAHNUNG_EXCLUDED_CATEGORY') > 0 && $category->fetch(getDolGlobalInt('MAHNUNG_EXCLUDED_CATEGORY')) > 0
			&& $category->containsObject('customer', (int) $invoice->socid) > 0) {
			return array('text' => $langs->transnoentitiesnoconv('MahnungReasonExcluded', $category->label), 'url' => DOL_URL_ROOT.'/societe/card.php?socid='.((int) $invoice->socid),
				'link' => $langs->transnoentitiesnoconv('MahnungSeeCustomer'));
		}
		$levels = $this->fetchLevels();
		if (is_array($levels) && empty($levels)) {
			return array_merge($reason, array('text' => $langs->transnoentitiesnoconv('MahnungReasonNoLevel')));
		}

		return $reason;
	}

	/**
	 * Tell if the reminder job of the core, or one of its clones, is enabled: it would send reminders twice
	 *
	 * @return	bool	True if enabled
	 */
	public function isCoreJobEnabled()
	{
		$sql = "SELECT COUNT(rowid) as nb FROM ".$this->db->prefix()."cronjob";
		$sql .= " WHERE entity IN (0, ".getEntity('cron').") AND objectname = 'Facture' AND methodename = 'sendEmailsRemindersOnInvoiceDueDate'";
		$sql .= " AND status = ".((int) Cronjob::STATUS_ENABLED);
		$resql = $this->db->query($sql);
		if (!$resql) {	// Unknown: the job stops rather than risking reminders sent twice
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return true;
		}
		$obj = $this->db->fetch_object($resql);

		return ($obj && $obj->nb > 0);
	}

	/**
	 * Send the next reminder level of unpaid customer invoices that are due and reached after the start date.
	 * CAN BE A CRON TASK. The status of this job is the switch of the reminders.
	 *
	 * @param	int		$now	Date of the run, now if 0
	 * @return	int		0 if OK, <>0 if KO (this function is used also by cron so only 0 is OK)
	 */
	public function sendReminders($now = 0)
	{
		global $conf, $langs, $user;

		$now = ($now ?: dol_now());
		$langs->loadLangs(array('bills', 'mahnung@mahnung'));
		$this->error = '';
		$this->errors = array();
		if ($this->isCoreJobEnabled()) {
			$this->error = ($this->error ?: $langs->trans('MahnungCoreJobEnabled', $langs->transnoentitiesnoconv('SendEmailsRemindersOnInvoiceDueDate')));
			return 1;
		}
		if (!$user->hasRight('societe', 'client', 'voir')) {	// A run limited to some customers would look complete
			$this->error = $langs->trans('NotEnoughPermissions');
			return 1;
		}
		if (!getDolGlobalInt('MAHNUNG_START_DATE')) {	// First run: nothing is sent for the past
			dolibarr_set_const($this->db, 'MAHNUNG_START_DATE', (string) $now, 'chaine', 0, '', $conf->entity);
		}
		$rows = $this->getInvoices($user, $now);
		if (!is_array($rows)) {
			return 1;
		}
		foreach ($rows as $id => $row) {
			if (!$row->due || !$row->auto) {
				unset($rows[$id]);
			}
		}
		$result = ($rows ? $this->send($user, $rows) : 0);
		if ($result >= 0 && $this->missingfiles) {	// An email without the PDF of an invoice: an error of the job, seen in the list of the jobs
			$this->errors = array_merge($this->errors, $this->missingfiles);
			$result = count($this->errors);
		}
		$others = array_diff($this->warnings, $this->missingfiles);	// A customer without email: in the output, not an error every day
		$this->output .= ($others ? "\n".implode("\n", $others) : '');
		if ($result > 0) {	// Read by the list of the scheduled jobs
			$this->error = implode("\n", $this->errors);
		}
		dol_syslog(__METHOD__.' '.count($rows).' invoice(s) to remind, '.count($this->errors).' error(s)', LOG_INFO);

		return $result;
	}
}
