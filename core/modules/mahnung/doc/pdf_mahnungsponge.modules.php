<?php
/* Copyright (C) 2004-2024	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2008		Raphael Bertrand		<raphael.bertrand@resultic.fr>
 * Copyright (C) 2010-2014	Juanjo Menent			<jmenent@2byte.es>
 * Copyright (C) 2012		Christophe Battarel		<christophe.battarel@altairis.fr>
 * Copyright (C) 2012		Cédric Salvador			<csalvador@gpcsolutions.fr>
 * Copyright (C) 2012-2014	Raphaël Doursenaud		<rdoursenaud@gpcsolutions.fr>
 * Copyright (C) 2015		Marcos García			<marcosgdf@gmail.com>
 * Copyright (C) 2017		Ferran Marcet			<fmarcet@2byte.es>
 * Copyright (C) 2018-2026	Frédéric France			<frederic.france@free.fr>
 * Copyright (C) 2018-2024	Anthony Berton			<anthony.berton@bb2a.fr>
 * Copyright (C) 2022-2025	Alexandre Spangaro		<alexandre@inovea-conseil.com>
 * Copyright (C) 2024-2025	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025	Nick Fragoulis
 * Copyright (C) 2024		Franck Moreau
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
 * \file    mahnung/core/modules/mahnung/doc/pdf_mahnungsponge.modules.php
 * \ingroup mahnung
 * \brief   Reminder of one invoice at one level (PDF), a clone of the invoice model sponge of Dolibarr 24
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/facture/doc/pdf_sponge.modules.php';
dol_include_once('/mahnung/class/mahnung.class.php');


/**
 * Reminder of one invoice at one level: the head, the addresses and the footer of sponge, then the text of the level, the invoice,
 * the interest and the fees, the total to pay and the payment details. Stored in the documents of the invoice, never its main document.
 */
class pdf_mahnungsponge extends pdf_sponge
{
	/**
	 * Columns of the tables: translation key of the default title, default width in mm (0 = the rest of the width of the page)
	 */
	const COLUMNS = array(
		'ref' => array('Invoice', 0), 'datef' => array('DateInvoice', 26), 'datedue' => array('DateDue', 26), 'dayslate' => array('MahnungDaysLate', 26),
		'total' => array('AmountTTC', 27), 'paid' => array('AlreadyPaid', 27), 'remain' => array('RemainderToPay', 28),
		'date' => array('Date', 49), 'description' => array('Description', 0), 'amount' => array('Amount', 27),
	);

	/**
	 * @var ?stdClass Invoice as returned by Mahnung::getInvoices()
	 */
	public $row = null;

	/**
	 * @var ?stdClass Level of the reminder
	 */
	public $level = null;

	/**
	 * @var int Day of the level: the day it was sent, or today when it is about to be sent
	 */
	public $leveldate = 0;

	/**
	 * @var bool True if the level is about to be sent (not recorded yet): its fee is added
	 */
	public $sending = false;

	/**
	 * @var string Title of the document, set by write_file() for the head of the page
	 */
	protected $pdftitle = '';


	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		global $langs;

		parent::__construct($db);
		$langs->load('mahnung@mahnung');
		$this->name = 'mahnungsponge';
		$this->description = $langs->trans('MahnungPdfSpongeModel');
		$this->update_main_doc_field = 0;	// Never the main document of the invoice
		$this->option_draft_watermark = 0;
		$this->watermark = getDolGlobalString('MAHNUNG_PDF_WATERMARK');
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Write the reminder of the invoice at the level of $this->level in the directory of the invoice
	 *
	 * @param	Facture		$object				Invoice
	 * @param	Translate	$outputlangs		Language of the document
	 * @param	string		$srctemplatepath	Not used
	 * @param	int<0,1>	$hidedetails		Not used
	 * @param	int<0,1>	$hidedesc			Not used
	 * @param	int<0,1>	$hideref			Not used
	 * @return	int<-1,1>						1 if OK, <=0 if KO
	 */
	public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		// phpcs:enable
		global $conf, $langs, $user, $mysoc;

		if (!is_object($outputlangs)) {
			$outputlangs = $langs;
		}
		$outputlangs->loadLangs(array('main', 'bills', 'dict', 'companies', 'banks', 'mahnung@mahnung'));
		$row = $this->row;
		$level = $this->level;
		if (!is_object($row) || !is_object($level)) {
			$this->error = $outputlangs->transnoentities('MahnungPdfNoLevel');
			return 0;
		}
		$mahnung = new Mahnung($this->db);
		$now = dol_now();
		$date = ($this->leveldate ?: $now);
		$object->fetch_thirdparty();

		// Directory of the invoice, the name gives the day of the level, the invoice and the level
		$dir = $conf->facture->multidir_output[$object->entity ?? $conf->entity] ?? $conf->facture->dir_output;
		$file = $dir.'/SPECIMEN_'.$this->name.'.pdf';
		if (empty($object->specimen)) {
			$dir .= '/'.dol_sanitizeFileName($object->ref);
			$file = $dir.'/'.$mahnung->getPdfFileName($row, $level, $date);
		}
		if (dol_mkdir($dir) < 0) {
			$this->error = $outputlangs->transnoentities('ErrorCanNotCreateDir', $dir);
			return -1;
		}

		// Texts of the level in the language of the document, their keys replaced like in the email
		$texts = $mahnung->getPdfTexts($level, $outputlangs, $user);
		$subst = $mahnung->getReminderSubstitutions($object, array($row), $level, $outputlangs, $now, $this->sending);
		$subst['__MAHNUNG_DATE__'] = dol_print_date($date, 'day', 'tzserver', $outputlangs);
		$subst['__MAHNUNG_INVOICES__'] = '';	// The document shows its own table of the invoice
		$this->pdftitle = trim(dol_string_nohtmltag(make_substitutions($texts['title'], $subst, $outputlangs)));
		$intro = $this->toHtml($texts['intro'], $subst, $outputlangs);
		$closing = $this->toHtml($texts['closing'], $subst, $outputlangs);

		// Interest and fees, with the fee of the level being sent
		$detailrow = clone $row;
		if ($this->sending) {
			$detailrow->feeevents = array_merge((array) ($row->feeevents ?? array()), array(array((int) $level->rowid, $now)));
		}
		$detail = $mahnung->getPenaltyDetail($detailrow, $now, 'today');
		$amounts = $mahnung->getPenalties($row, $now, $this->sending ? $level : null);

		$pdf = pdf_getInstance($this->format);
		$fontsize = pdf_getPDFFontSize($outputlangs);
		$this->heightforfreetext = getDolGlobalInt('MAIN_PDF_FREETEXT_HEIGHT', 5);
		$this->heightforfooter = $this->marge_basse + (!getDolGlobalString('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS') ? 12 : 22);
		$pdf->setAutoPageBreak(true, $this->heightforfooter + $this->heightforfreetext);
		if (class_exists('TCPDF')) {
			$pdf->setPrintHeader(false);
			$pdf->setPrintFooter(false);
		}
		$pdf->SetFont(pdf_getPDFFont($outputlangs));
		$pdf->Open();
		$pdf->SetDrawColor(128, 128, 128);
		$pdf->SetTitle($outputlangs->convToOutputCharset($this->pdftitle.' '.$object->ref));
		$pdf->SetSubject($outputlangs->convToOutputCharset($this->pdftitle));
		$pdf->SetCreator('Dolibarr '.DOL_VERSION);
		$pdf->SetAuthor($outputlangs->convToOutputCharset($mysoc->name));
		$pdf->SetKeyWords($outputlangs->convToOutputCharset($object->ref.' '.$level->label.' '.$object->thirdparty->name));
		if (getDolGlobalString('MAIN_DISABLE_PDF_COMPRESSION')) {
			$pdf->SetCompression(false);
		}
		$pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);	// @phan-suppress-current-line PhanPluginSuspiciousParamOrder
		$pdf->AddPage();
		$pagehead = $this->_pagehead($pdf, $object, 1, $outputlangs);
		$posy = $this->marge_haute + 80 + $pagehead['top_shift'] + $pagehead['shipp_shift'];
		$width = $this->page_largeur - $this->marge_gauche - $this->marge_droite;

		// Letter: text of the level, the invoice, interest and fees, totals, closing
		$html = $intro.$this->getInvoiceTable($object, $row, $amounts, $outputlangs, $now);
		$html .= $this->getPenaltyTable($detail, $outputlangs);
		$html .= $this->getTotalTable($subst, $amounts, $outputlangs).$closing;
		$pdf->SetFont('', '', $fontsize - 1);
		$pdf->SetTextColor(0, 0, 0);
		$pdf->writeHTMLCell($width, 0, $this->marge_gauche, $posy, $html, 0, 1);

		// Payment details: bank account for a transfer, and the EPC QR code with the whole amount
		$total = (float) price2num($row->remain + $amounts['penalties'] + $amounts['fees'], 'MT');
		$this->writePaymentDetails($pdf, $object, $row, $total, $outputlangs, $fontsize);

		// Footer on each page
		$pdf->setAutoPageBreak(false);
		$nbpages = $pdf->getNumPages();
		for ($i = 1; $i <= $nbpages; $i++) {
			$pdf->setPage($i);
			$this->_pagefoot($pdf, $object, $outputlangs);
		}
		$pdf->Close();
		$pdf->Output($file, 'F');
		dolChmod($file);
		$this->result = array('fullpath' => $file);

		return 1;
	}

	/**
	 * Text of a level as HTML, its keys replaced
	 *
	 * @param	string					$text			Text, HTML or plain
	 * @param	array<string,string>	$subst			Substitution keys
	 * @param	Translate				$outputlangs	Language
	 * @return	string									HTML, empty if no text
	 */
	protected function toHtml($text, array $subst, Translate $outputlangs)
	{
		if (trim($text) === '') {
			return '';
		}
		if (!dol_textishtml($text)) {	// Keep the lines of a plain text
			$text = dol_htmlentitiesbr($text);
		}

		return '<div>'.make_substitutions($text, $subst, $outputlangs, 1).'</div><br>';
	}

	/**
	 * Titles of the columns of the setup in a language: the language, else the same language of another country, else none (the default titles)
	 *
	 * @param	string	$lang	Language code (de_DE)
	 * @return	array<string,string>	Titles by key of column
	 */
	public static function getColumnLabels($lang)
	{
		$all = json_decode(getDolGlobalString('MAHNUNG_PDF_COL_LABELS'), true);
		if (!is_array($all)) {
			return array();
		}
		$found = (isset($all[$lang]) && is_array($all[$lang]) ? $all[$lang] : array());
		$main = explode('_', $lang)[0].'_';
		foreach ($all as $code => $labels) {	// Another country of the language
			if (!$found && strpos((string) $code, $main) === 0 && is_array($labels)) {
				$found = $labels;
			}
		}

		$labels = array();
		foreach ($found as $key => $label) {
			if ((string) $label !== '') {
				$labels[(string) $key] = (string) $label;
			}
		}

		return $labels;
	}

	/**
	 * Widths of the columns of the setup in mm, the default ones when not set (0 = the rest of the width of the page)
	 *
	 * @return	array<string,float>	Widths by key of column
	 */
	public static function getColumnWidths()
	{
		$setup = json_decode(getDolGlobalString('MAHNUNG_PDF_COL_WIDTHS'), true);
		$widths = array();
		foreach (self::COLUMNS as $key => $column) {
			$widths[$key] = (float) (is_array($setup) && isset($setup[$key]) && is_numeric($setup[$key]) ? $setup[$key] : $column[1]);
		}

		return $widths;
	}

	/**
	 * Title and width (in % of the table) of the columns shown: the columns without width share the rest of the page;
	 * if none is left, or the widths are wider than the page, all the widths are scaled to the page
	 *
	 * @param	string[]	$keys			Keys of the columns shown, in their order
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	array<string,array{0:string,1:float}>	Title and width by key
	 */
	protected function getColumnSetup(array $keys, Translate $outputlangs)
	{
		$page = (float) ($this->page_largeur - $this->marge_gauche - $this->marge_droite);
		$labels = self::getColumnLabels((string) $outputlangs->defaultlang);
		$widths = array_intersect_key(self::getColumnWidths(), array_flip($keys));
		$free = array();
		foreach ($widths as $key => $width) {
			if ($width <= 0) {
				$free[] = $key;
			}
		}
		$rest = $page - array_sum($widths);
		foreach ($free as $key) {	// At least 10 mm each
			$widths[$key] = max(10.0, $rest / count($free));
		}
		$sum = array_sum($widths);
		$setup = array();
		foreach ($keys as $key) {
			$width = ($sum > 0 && ($sum > $page || !$free) ? $widths[$key] * $page / $sum : $widths[$key]);
			$setup[$key] = array($labels[$key] ?? $outputlangs->transnoentities(self::COLUMNS[$key][0]), round($width * 100 / $page, 2));
		}

		return $setup;
	}

	/**
	 * Colour of the titles of the tables, the one of the setup of the PDF
	 *
	 * @return	string		Colour #rrggbb
	 */
	protected function getTitleColor()
	{
		$rgb = array_map('intval', explode(',', getDolGlobalString('MAIN_PDF_TITLE_BACKGROUND_COLOR', '230,230,230')));

		return sprintf('#%02x%02x%02x', $rgb[0] ?? 230, $rgb[1] ?? 230, $rgb[2] ?? 230);
	}

	/**
	 * Table of the invoice reminded: dates, days late, amounts
	 *
	 * @param	Facture				$object			Invoice
	 * @param	stdClass			$row			Invoice as returned by Mahnung::getInvoices()
	 * @param	array{days:int,penalties:float,fees:float,nbfees:int,rate:float}	$amounts	Penalties of the invoice
	 * @param	Translate			$outputlangs	Language
	 * @param	int					$now			Date of the document
	 * @return	string								HTML
	 */
	protected function getInvoiceTable(Facture $object, stdClass $row, array $amounts, Translate $outputlangs, $now)
	{
		$installment = ((string) ($row->installment ?? '') !== '');
		$ref = dolPrintLabel($object->ref).($object->ref_client ? '<br><span style="font-size: smaller">'.dolPrintLabel($object->ref_client).'</span>' : '');
		$ref .= ($installment ? '<br>'.dolPrintLabel($outputlangs->transnoentitiesnoconv('MahnungInstallmentOf', dol_print_date($row->refdate, 'day', 'tzserver', $outputlangs))) : '');
		// Columns: value, alignment, shown; the setup hides the invoice date, the days late and the amount paid
		$columns = array(
			'ref' => array($ref, 'left', true),
			'datef' => array(dol_print_date($object->date, 'day', false, $outputlangs, true), 'left', !getDolGlobalInt('MAHNUNG_PDF_HIDE_DATEF')),
			'datedue' => array(dol_print_date($row->refdate, 'day', 'tzserver', $outputlangs), 'left', true),
			'dayslate' => array((string) max(0, $amounts['days']), 'right', !getDolGlobalInt('MAHNUNG_PDF_HIDE_DAYSLATE')),
			'total' => array(price($installment ? $row->mc_installments : $row->mc_total, 0, $outputlangs, 1, -1, 'MT', $row->currency), 'right', true),
			'paid' => array(price($installment ? $row->mc_installments - $row->mc_remain : $row->mc_paid, 0, $outputlangs, 1, -1, 'MT', $row->currency), 'right', !getDolGlobalInt('MAHNUNG_PDF_HIDE_PAID')),
			'remain' => array(price($row->mc_remain, 0, $outputlangs, 1, -1, 'MT', $row->currency), 'right', true),
		);
		/**
		 * @param array{0:string,1:string,2:bool} $column	Column
		 * @return bool										True if shown
		 */
		$shown = function (array $column) {
			return $column[2];
		};
		$columns = array_filter($columns, $shown);
		$setup = $this->getColumnSetup(array_keys($columns), $outputlangs);
		$titles = '';
		$values = '';
		foreach ($columns as $key => $column) {
			$cell = ' width="'.$setup[$key][1].'%" align="'.$column[1].'"';
			$titles .= '<td'.$cell.'>'.dolPrintLabel($setup[$key][0]).'</td>';
			$values .= '<td'.$cell.'>'.$column[0].'</td>';
		}

		return '<table cellpadding="3" border="0" style="border-bottom: 0.2px solid #808080"><tr style="background-color: '.$this->getTitleColor().'; font-weight: bold">'.$titles.'</tr><tr>'.$values.'</tr></table><br>';
	}

	/**
	 * Table of the interest by period and of the dunning fees by reminder, empty if nothing is due
	 *
	 * @param	array{until:int,lastreminder:int,rate:float,interest:array<array{from:int,to:int,base:float,days:int,amount:float}>,fees:array<array{date:int,level:string,amount:float}>,totalinterest:float,totalfees:float,total:float}	$detail	Detail of Mahnung::getPenaltyDetail()
	 * @param	Translate	$outputlangs	Language
	 * @return	string						HTML
	 */
	protected function getPenaltyTable(array $detail, Translate $outputlangs)
	{
		global $conf;

		if (getDolGlobalInt('MAHNUNG_PDF_HIDE_PENALTY_DETAIL') || (empty($detail['interest']) && empty($detail['fees']))) {
			return '';
		}
		$html = '<table cellpadding="3" border="0" style="border-bottom: 0.2px solid #808080"><tr style="background-color: '.$this->getTitleColor().'; font-weight: bold">';
		$setup = $this->getColumnSetup(array('date', 'description', 'amount'), $outputlangs);
		$html .= '<td width="'.$setup['date'][1].'%">'.dolPrintLabel($setup['date'][0]).'</td><td width="'.$setup['description'][1].'%">'.dolPrintLabel($setup['description'][0]).'</td>';
		$html .= '<td width="'.$setup['amount'][1].'%" align="right">'.dolPrintLabel($setup['amount'][0]).'</td></tr>';
		foreach ($detail['interest'] as $segment) {
			$html .= '<tr><td>'.dol_print_date($segment['from'], 'day', 'tzserver', $outputlangs).' - '.dol_print_date($segment['to'], 'day', 'tzserver', $outputlangs).'</td>';
			$html .= '<td>'.dolPrintLabel($outputlangs->transnoentitiesnoconv('MahnungInterestPeriod', price($segment['base'], 0, $outputlangs, 1, -1, 'MT', $conf->currency), (string) $segment['days'], price($detail['rate'], 0, $outputlangs))).'</td>';
			$html .= '<td align="right">'.price($segment['amount'], 0, $outputlangs, 1, -1, 'MT', $conf->currency).'</td></tr>';
		}
		foreach ($detail['fees'] as $fee) {
			$html .= '<tr><td>'.dol_print_date($fee['date'], 'day', 'tzserver', $outputlangs).'</td>';
			$html .= '<td>'.dolPrintLabel($outputlangs->transnoentitiesnoconv('MahnungFeeItem', $fee['level'])).'</td>';
			$html .= '<td align="right">'.price($fee['amount'], 0, $outputlangs, 1, -1, 'MT', $conf->currency).'</td></tr>';
		}

		return $html.'</table><br>';
	}

	/**
	 * Totals: rest to pay, interest, fees and the whole amount to pay
	 *
	 * @param	array<string,string>	$subst			Substitution keys of the reminder
	 * @param	array{days:int,penalties:float,fees:float,nbfees:int,rate:float}	$amounts	Penalties of the invoice
	 * @param	Translate				$outputlangs	Language
	 * @return	string									HTML
	 */
	protected function getTotalTable(array $subst, array $amounts, Translate $outputlangs)
	{
		$lines = array(array($outputlangs->transnoentities('RemainderToPay'), $subst['__MAHNUNG_TOTAL_REMAIN__']));
		if ($amounts['penalties'] > 0) {
			$lines[] = array($outputlangs->transnoentities('MahnungPenalties'), $subst['__MAHNUNG_PENALTIES__']);
		}
		if ($amounts['fees'] > 0) {
			$lines[] = array($outputlangs->transnoentities('MahnungFees'), $subst['__MAHNUNG_FEES__']);
		}
		$html = '<table cellpadding="3" border="0"><tr><td width="50%"></td><td width="50%"><table cellpadding="3" border="0">';
		foreach ($lines as $line) {
			$html .= '<tr><td width="65%">'.dolPrintLabel($line[0]).'</td><td width="35%" align="right">'.dolPrintLabel($line[1]).'</td></tr>';
		}
		$html .= '<tr style="background-color: '.$this->getTitleColor().'; font-weight: bold"><td>'.$outputlangs->transnoentities('MahnungPdfTotalToPay').'</td>';
		$html .= '<td align="right">'.dolPrintLabel($subst['__MAHNUNG_TOTAL_WITH_PENALTIES__'] ?: $subst['__MAHNUNG_TOTAL_REMAIN__']).'</td></tr>';

		return $html.'</table></td></tr></table><br>';
	}

	/**
	 * Bank account of the invoice for a payment by transfer, and the EPC QR code (GiroCode) with the whole amount to pay
	 *
	 * @param	TCPDF		$pdf			PDF
	 * @param	Facture		$object			Invoice
	 * @param	stdClass	$row			Invoice as returned by Mahnung::getInvoices()
	 * @param	float		$total			Whole amount to pay, in the currency of the company
	 * @param	Translate	$outputlangs	Language
	 * @param	int			$fontsize		Size of the font
	 * @return	void
	 */
	protected function writePaymentDetails(&$pdf, Facture $object, stdClass $row, $total, Translate $outputlangs, $fontsize)
	{
		global $conf;

		$accountid = ((int) $object->fk_account ?: getDolGlobalInt('FACTURE_RIB_NUMBER'));
		$bytransfer = (empty($object->mode_reglement_code) || $object->mode_reglement_code == 'VIR') && empty($row->directdebit);
		if (getDolGlobalInt('MAHNUNG_PDF_HIDE_BANK') || !isModEnabled('bank') || $accountid <= 0 || !$bytransfer) {
			return;
		}
		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
		$account = new Account($this->db);
		if ($account->fetch($accountid) <= 0) {
			return;
		}
		$withqr = (getDolGlobalInt('MAHNUNG_PDF_EPC_QR') && $conf->currency == 'EUR' && $row->currency == 'EUR' && $total > 0);
		$posy = $pdf->GetY() + 2;
		if ($posy + 30 > $this->page_hauteur - $this->heightforfooter - $this->heightforfreetext) {
			$pdf->AddPage();
			$posy = $this->marge_haute;
		}
		pdf_bank($pdf, $outputlangs, $this->marge_gauche, $posy, $account, 0, $fontsize);
		if ($withqr) {	// The string of the core, with the whole amount instead of the rest of the invoice
			$lines = explode("\n", $object->buildEPCQrCodeString());
			if (isset($lines[7])) {
				$lines[7] = 'EUR'.number_format($total, 2, '.', '');
			}
			$posx = $this->page_largeur - $this->marge_droite - 25;
			$style = array('border' => false, 'padding' => 0, 'fgcolor' => array(25, 25, 25), 'bgcolor' => false, 'module_width' => 1, 'module_height' => 1);
			$pdf->write2DBarcode(implode("\n", $lines), 'QRCODE,M', $posx, $posy, 25, 25, $style, 'N');
			$pdf->SetXY($posx - 45, $posy + 8);
			$pdf->SetFont('', '', $fontsize - 3);
			$pdf->MultiCell(43, 3, $outputlangs->transnoentitiesnoconv('MahnungPdfQrPay'), 0, 'R', false);
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Head of the page: logo, title of the level, references and dates, sender and recipient (the addresses of sponge)
	 *
	 * @param	TCPDF		$pdf			PDF
	 * @param	Facture		$object			Invoice
	 * @param	int			$showaddress	0 = no address
	 * @param	Translate	$outputlangs	Language
	 * @param	?Translate	$outputlangsbis	Not used
	 * @return	array{top_shift:float,shipp_shift:float}	Shifts of the content
	 */
	protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $outputlangsbis = null)
	{
		// phpcs:enable
		global $conf;

		$ltrdirection = ($outputlangs->trans('DIRECTION') == 'rtl' ? 'R' : 'L');
		$fontsize = pdf_getPDFFontSize($outputlangs);
		pdf_pagehead($pdf, $outputlangs, $this->page_hauteur);
		$w = 110;
		$posy = $this->marge_haute;
		$posx = $this->page_largeur - $this->marge_droite - $w;

		// Logo
		$pdf->SetXY($this->marge_gauche, $posy);
		$pdf->SetTextColor(0, 0, 60);
		$pdf->SetFont('', 'B', $fontsize + 3);
		if (!getDolGlobalInt('PDF_DISABLE_MYCOMPANY_LOGO')) {
			if ($this->emetteur->logo) {
				$logodir = $conf->mycompany->multidir_output[$object->entity ?? $conf->entity] ?? $conf->mycompany->dir_output;
				$logo = $logodir.(getDolGlobalInt('MAIN_PDF_USE_LARGE_LOGO') ? '/logos/'.$this->emetteur->logo : '/logos/thumbs/'.$this->emetteur->logo_small);
				if (is_readable($logo)) {
					$pdf->Image($logo, $this->marge_gauche, $posy, 0, pdf_getHeightForLogo($logo));
				} else {
					$pdf->SetTextColor(200, 0, 0);
					$pdf->SetFont('', 'B', $fontsize - 2);
					$pdf->MultiCell($w, 3, $outputlangs->transnoentities('ErrorLogoFileNotFound', $logo), 0, 'L');
					$pdf->MultiCell($w, 3, $outputlangs->transnoentities('ErrorGoToGlobalSetup'), 0, 'L');
				}
			} else {
				$pdf->MultiCell($w, 4, $outputlangs->convToOutputCharset($this->emetteur->name), 0, $ltrdirection);
			}
		}

		// Title of the level, then the invoice and the dates
		$pdf->SetFont('', 'B', $fontsize + 3);
		$pdf->SetXY($posx, $posy);
		$pdf->SetTextColor(0, 0, 60);
		$pdf->MultiCell($w, 3, $outputlangs->convToOutputCharset($this->pdftitle), '', 'R');
		$posy = $pdf->GetY() + 3;
		$pdf->SetFont('', '', $fontsize - 2);
		$lines = array($outputlangs->transnoentities('Invoice').' : '.$outputlangs->convToOutputCharset($object->ref));
		if ($object->ref_client) {
			$lines[] = $outputlangs->transnoentities('RefCustomer').' : '.dol_trunc($outputlangs->convToOutputCharset($object->ref_client), 65);
		}
		$lines[] = $outputlangs->transnoentities('MahnungPdfDate').' : '.dol_print_date($this->leveldate ?: dol_now(), 'day', 'tzserver', $outputlangs);
		if (!getDolGlobalInt('MAHNUNG_PDF_HIDE_DATEF')) {
			$lines[] = $outputlangs->transnoentities('DateInvoice').' : '.dol_print_date($object->date, 'day', false, $outputlangs, true);
		}
		$lines[] = $outputlangs->transnoentities('DateDue').' : '.dol_print_date($object->date_lim_reglement, 'day', false, $outputlangs, true);
		if (!getDolGlobalString('MAIN_PDF_HIDE_CUSTOMER_CODE') && $object->thirdparty->code_client) {
			$lines[] = $outputlangs->transnoentities('CustomerCode').' : '.$outputlangs->transnoentities((string) $object->thirdparty->code_client);
		}
		foreach ($lines as $line) {
			$pdf->SetXY($posx, $posy);
			$pdf->MultiCell($w, 3, $line, '', 'R');
			$posy += 3;
		}

		$top_shift = 0;
		if ($showaddress) {
			// Sender: the internal billing contact of the invoice, then the company
			$carac_emetteur = '';
			$arrayidcontact = $object->getIdContact('internal', 'BILLING');
			if (count($arrayidcontact) > 0) {
				$object->fetch_user($arrayidcontact[0]);
				$labelbeforecontactname = ($outputlangs->transnoentities('FromContactName') != 'FromContactName' ? $outputlangs->transnoentities('FromContactName') : $outputlangs->transnoentities('Name'));
				$carac_emetteur .= $labelbeforecontactname.' '.$outputlangs->convToOutputCharset($object->user->getFullName($outputlangs))."\n";
			}
			$carac_emetteur .= pdf_build_address($outputlangs, $this->emetteur, $object->thirdparty, '', 0, 'source', $object);
			$posy = (getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? $this->marge_haute + 30 : $this->marge_haute + 32);
			$posx = (getDolGlobalString('MAIN_INVERT_SENDER_RECIPIENT') ? $this->page_largeur - $this->marge_droite - 80 : $this->marge_gauche);
			$hautcadre = (getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 38 : 40);
			$widthrecbox = (getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 92 : 82);
			if (!getDolGlobalString('MAIN_PDF_NO_SENDER_FRAME')) {
				$pdf->SetTextColor(0, 0, 0);
				$pdf->SetFont('', '', $fontsize - 2);
				$pdf->SetXY($posx, $posy - 5);
				$pdf->MultiCell($widthrecbox, 5, $outputlangs->transnoentities('BillFrom'), 0, $ltrdirection);
				$pdf->SetXY($posx, $posy);
				$pdf->SetFillColor(230, 230, 230);
				$pdf->RoundedRect($posx, $posy, $widthrecbox, $hautcadre, $this->corner_radius, '1234', 'F');
				$pdf->SetTextColor(0, 0, 60);
			}
			if (!getDolGlobalString('MAIN_PDF_HIDE_SENDER_NAME')) {
				$pdf->SetXY($posx + 2, $posy + 3);
				$pdf->SetFont('', 'B', $fontsize);
				$pdf->MultiCell($widthrecbox - 2, 4, $outputlangs->convToOutputCharset($this->emetteur->name), 0, $ltrdirection);
				$posy = $pdf->getY();
			}
			$pdf->SetXY($posx + 2, $posy);
			$pdf->SetFont('', '', $fontsize - 1);
			$pdf->MultiCell($widthrecbox - 2, 4, $carac_emetteur, 0, $ltrdirection);

			// Recipient: the external billing contact of the invoice, else the customer
			$usecontact = false;
			$arrayidcontact = $object->getIdContact('external', 'BILLING');
			if (count($arrayidcontact) > 0) {
				$usecontact = true;
				$object->fetch_contact($arrayidcontact[0]);
			}
			$thirdparty = (($usecontact && $object->contact->socid != $object->thirdparty->id && (!isset($conf->global->MAIN_USE_COMPANY_NAME_OF_CONTACT) || getDolGlobalString('MAIN_USE_COMPANY_NAME_OF_CONTACT'))) ? $object->contact : $object->thirdparty);
			$carac_client_name = (is_object($thirdparty) ? pdfBuildThirdpartyName($thirdparty, $outputlangs) : '');
			$carac_client = pdf_build_address($outputlangs, $this->emetteur, $object->thirdparty, ($usecontact ? $object->contact : ''), ($usecontact ? 1 : 0), 'target', $object);
			$widthrecbox = (getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? 92 : ($this->page_largeur < 210 ? 84 : 100));
			$posy = (getDolGlobalString('MAIN_PDF_USE_ISO_LOCATION') ? $this->marge_haute + 30 : $this->marge_haute + 32);
			$posx = (getDolGlobalString('MAIN_INVERT_SENDER_RECIPIENT') ? $this->marge_gauche : $this->page_largeur - $this->marge_droite - $widthrecbox);
			if (!getDolGlobalString('MAIN_PDF_NO_RECIPENT_FRAME')) {
				$pdf->SetTextColor(0, 0, 0);
				$pdf->SetFont('', '', $fontsize - 2);
				$pdf->SetXY($posx + 2, $posy - 5);
				$pdf->MultiCell($widthrecbox - 2, 5, $outputlangs->transnoentities('BillTo'), 0, $ltrdirection);
				$pdf->RoundedRect($posx, $posy, $widthrecbox, $hautcadre, $this->corner_radius, '1234', 'D');
			}
			$pdf->SetXY($posx + 2, $posy + 3);
			$pdf->SetFont('', 'B', $fontsize);
			$pdf->MultiCell($widthrecbox - 2, 2, $carac_client_name, 0, $ltrdirection);	// @phan-suppress-current-line PhanPluginSuspiciousParamOrder
			$posy = $pdf->getY();
			$pdf->SetFont('', '', $fontsize - 1);
			$pdf->SetXY($posx + 2, $posy);
			$pdf->MultiCell($widthrecbox - 2, 4, $carac_client, 0, $ltrdirection);	// @phan-suppress-current-line PhanPluginSuspiciousParamOrder
		}
		$pdf->SetTextColor(0, 0, 0);

		return array('top_shift' => $top_shift, 'shipp_shift' => 0);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.PublicUnderscore
	/**
	 * Footer of the page: the free text of the reminders, else the one of the invoices
	 *
	 * @param	TCPDF		$pdf				PDF
	 * @param	Facture		$object				Invoice
	 * @param	Translate	$outputlangs		Language
	 * @param	int			$hidefreetext		1 = no free text
	 * @param	int			$heightforqrinvoice	Not used
	 * @return	int								Height of the footer
	 */
	protected function _pagefoot(&$pdf, $object, $outputlangs, $hidefreetext = 0, $heightforqrinvoice = 0)
	{
		// phpcs:enable
		$freetext = (getDolGlobalString('MAHNUNG_PDF_FREE_TEXT') !== '' ? 'MAHNUNG_PDF_FREE_TEXT' : 'INVOICE_FREE_TEXT');

		return pdf_pagefoot($pdf, $outputlangs, $freetext, $this->emetteur, $this->marge_basse, $this->marge_gauche, $this->page_hauteur, $object, getDolGlobalInt('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS'), $hidefreetext, $this->page_largeur, $this->watermark);
	}
}
