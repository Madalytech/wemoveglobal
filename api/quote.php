<?php
require __DIR__.'/../backend/bootstrap.php';
require __DIR__.'/../backend/notifications.php';
if($_SERVER['REQUEST_METHOD']==='GET')respond(['ok'=>true,'enabled'=>quoteReady(),'csrf'=>$_SESSION['csrf'],'site_key'=>quoteReady()?$c['captcha_site_key']:'']);
if($_SERVER['REQUEST_METHOD']!=='POST')fail('Method not allowed.',405);
if(!quoteReady())fail('Quote requests are temporarily unavailable.',503);
csrf();limit('quote',10,3600);
$data=[];$limits=['name'=>150,'email'=>254,'phone'=>40,'service'=>80,'message'=>4000];
foreach($limits as $field=>$max){$v=$_POST[$field]??'';if(!is_string($v))fail('Invalid field.');$v=trim($v);if(strlen($v)>$max||($field!=='phone'&&$v===''))fail('Check '.$field.'.');$data[$field]=$v;}
if(!filter_var($data['email'],FILTER_VALIDATE_EMAIL))fail('Invalid email address.');
if($data['phone']!==''&&!preg_match('/^[+0-9 ()-]{7,40}$/D',$data['phone']))fail('Invalid phone number.');
if(!in_array($data['service'],['Parcel Delivery','Business Logistics','E-commerce Delivery','Other'],true))fail('Invalid service.');
verifyQuoteCaptcha($_POST['captcha_token']??null);
$reference=bin2hex(random_bytes(16));$p=db();$p->beginTransaction();
try{
$q=$p->prepare('INSERT INTO quote_requests(reference,payload) VALUES(?,?)');$q->execute([$reference,seal(json_encode($data,JSON_THROW_ON_ERROR))]);
$body="New shipment quote request\nReference: ".$reference."\n\nName: ".$data['name']."\nEmail: ".$data['email']."\nPhone: ".$data['phone']."\nService: ".$data['service']."\n\nShipment requirements:\n".$data['message']."\n";
enqueueNotification($p,'quote:'.$reference,'New Shipment Quote Request',$body);$p->commit();
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
respond(['ok'=>true,'reference'=>$reference],201);
