<?php
declare(strict_types=1);
require_once __DIR__ . '/MpAccountReports.php';
function checkReport(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$csv="SOURCE_ID;REAL_AMOUNT;SETTLEMENT_NET_AMOUNT;IS_RELEASED;TRANSACTION_TYPE;MONEY_RELEASE_DATE\nA;79.34;100.00;FALSE;SETTLEMENT;2026-11-23T10:00:00-03:00\nB;9.99;9.99;FALSE;SETTLEMENT;2026-11-24T10:00:00-03:00\nC;-5.00;-5.00;TRUE;REFUND;\nD;;3.00;FALSE;SETTLEMENT;\n";
$parsed=MpAccountReports::parse($csv);
checkReport(count($parsed['rows'])===4,'Preserve source rows, including refunds and missing data.');
checkReport($parsed['summary']['unreleased_real_amount']==='89.33','Sum signed amounts as integer cents.');
checkReport($parsed['summary']['difference_between_fields']==='20.66','Keep REAL_AMOUNT separate from the original settlement net.');
checkReport($parsed['summary']['unconfirmed_rows']===1,'Do not turn a missing amount into a confirmed zero.');
checkReport($parsed['rows'][0]['money_release_at_utc']==='2026-11-23 13:00:00','Preserve time zones.');
checkReport(MpAccountReports::amount('0')==='0.00'&&MpAccountReports::amount('')===null,'Zero and missing data differ.');
checkReport(MpAccountReports::amount('1.234,56')==='1234.56','Parse decimal comma without floating-point drift.');
foreach(['invalid','12.345'] as $invalid){$failed=false;try{MpAccountReports::amount($invalid);}catch(RuntimeException){$failed=true;}checkReport($failed,'Reject invalid precision or invalid data.');}
$failed=false;try{MpAccountReports::parse("SOURCE_ID;REAL_AMOUNT\nA;1.00\n");}catch(RuntimeException){$failed=true;}checkReport($failed,'Reject incomplete source schemas.');
echo "Official report parser checks passed.\n";
