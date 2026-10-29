<?php
require __DIR__.'/../email_progress_helper.php';
$people=[['emp_id'=>'11','name'=>'User One'],['emp_id'=>'22','name'=>'User Two']];
$accounts=[['email'=>'two@purbanigroup.com','emp_id'=>'22'],['email'=>'one@purbanigroup.com','emp_id'=>'11']];
if(email_progress_display_beneficiary(['suggested_email'=>'one'],$people,$accounts)['emp_id']!=='11')throw new RuntimeException('Corresponding email beneficiary not resolved');
if(email_progress_display_beneficiary(['suggested_email'=>'two@purbanigroup.com'],$people,$accounts)['emp_id']!=='22')throw new RuntimeException('Full address match failed');
if(email_progress_display_beneficiary(['suggested_email'=>'unknown'],$people,$accounts)!==null)throw new RuntimeException('Ambiguous beneficiary guessed');
if(email_progress_display_beneficiary(['suggested_email'=>'unknown'],[$people[0]],[])['emp_id']!=='11')throw new RuntimeException('Single-beneficiary fallback missing');
if(email_progress_display_beneficiary(['suggested_email'=>'one','progress'=>['beneficiary'=>$people[1]]],$people,$accounts)['emp_id']!=='22')throw new RuntimeException('Explicit selection overridden');
if(email_progress_request_people([], $people, 0, 2)!==[$people[0]])throw new RuntimeException('First saved beneficiary missing');
if(email_progress_request_people([], $people, 1, 2)!==[$people[1]])throw new RuntimeException('Second saved beneficiary mixed');
if(email_progress_request_people([], $people, 0, 1)!==$people)throw new RuntimeException('Single email must show all saved beneficiaries');
if(email_progress_request_people([], [$people[0]], 2, 3)!==[$people[0]])throw new RuntimeException('Single beneficiary must apply to every email');
echo "PASS: saved requisition beneficiary order and single/multiple email mapping.\n";
