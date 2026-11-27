<?php
declare(strict_types=1);
require __DIR__.'/MpAccountReports.php';
require __DIR__.'/MpBankReports.php';
function same($actual,$expected,$label){if($actual!==$expected)throw new RuntimeException($label.': '.json_encode([$actual,$expected]));}
$header="DATE,SOURCE_ID,RECORD_TYPE,DESCRIPTION,NET_CREDIT_AMOUNT,NET_DEBIT_AMOUNT,BALANCE_AMOUNT,GROSS_AMOUNT\n";
$csv=$header."2026-11-17T00:00:00-03:00,,initial_available_balance,,10.00,0.00,10.00,10.00\n".
    "2026-11-18T10:00:00-03:00,A,release,payment,100.00,0.00,110.00,100.00\n".
    "2026-11-18T10:01:00-03:00,B,release,reserve_for_debt_payment,0.00,80.00,30.00,0.00\n".
    "2026-11-18T10:02:00-03:00,C,release,reserve_for_debt_payment,80.00,0.00,110.00,0.00\n".
    "2026-11-18T10:03:00-03:00,D,release,payout,0.00,90.00,20.00,0.00\n".
    ",,available_balance,post_payout_D,0.00,0.00,999.00,0.00\n".
    ",,total,,0.00,0.00,20.00,800.00\n";
$s=MpBankReports::parse($csv,true)['summary'];
same($s['amount'],'20.00','Closing cash includes withdrawals and opening');
same($s['groups'][1]['net'],'0.00','Reserve and reversal do not double-charge debt');
same($s['debits'],'170.00','Posted debits are preserved, including reserves');
same(MpBankReports::parse($csv,false)['summary']['amount'],null,'Incomplete withdrawals must not become available balance');
same(MpBankReports::parse(str_replace('90.00,20.00','90.00,21.00',$csv),true)['summary']['amount'],null,'Balance mismatch must fail closed');
same(MpBankReports::parse(str_replace('initial_available_balance','unknown_type',$csv),true)['summary']['amount'],null,'Unknown opening cannot become zero');
$zero=$header."2026-11-17T00:00:00-03:00,,initial_available_balance,,0,0,0,0\n,,total,,0,0,0,395.38\n";
same(MpBankReports::parse($zero,true)['summary']['amount'],'0.00','Zero is a confirmed balance; total gross is not cash');
$blank=str_replace(',,initial_available_balance,,0,0,0,0',',,initial_available_balance,,,,0,0',$zero);
same(MpBankReports::parse($blank,true)['summary']['amount'],null,'Missing opening cannot become zero');
$account=$s+['company_id'=>1,'as_of'=>'2026-11-20T17:00:00Z','stale'=>false];
same(MpBankReports::combine([1=>$account],[1])['amount'],20.0,'Single known account');
same(MpBankReports::combine([1=>$account],[1,2])['amount'],null,'Missing company must not make aggregate look complete');
same(MpBankReports::combine([],[])['amount'],null,'No selected account is unknown');
$job=['provider_task_id'=>893001143,'provider_metadata'=>'{"is_reserve":true}','requested_at_utc'=>'2026-11-20 23:45:05','period_from_utc'=>'2026-11-17 03:00:00','period_to_utc'=>'2026-11-21 02:59:59'];
$generated=['id'=>68886865,'user_id'=>783717933,'account_id'=>486591479,'currency_id'=>'BRL','file_name'=>'reserve-videira-release-manual-2026-11-20-204647.csv','begin_date'=>'2026-11-17T03:00:00Z','end_date'=>'2026-11-21T02:59:59Z'];
same(MpBankReports::matchReport($job,[$generated],'783717933')['id'],68886865,'Reserve report has separate request/file IDs and account/user IDs');
same(MpBankReports::matchReport($job,[$generated],'486591479'),null,'Account ID cannot substitute another seller ID');
same(MpBankReports::matchReport($job,[$generated,$generated],'783717933'),null,'Ambiguous reserve report must stay pending');
echo "Bank balance parser and reconciliation checks passed.\n";
