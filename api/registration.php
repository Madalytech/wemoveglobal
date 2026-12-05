<?php
require __DIR__.'/../backend/bootstrap.php';
require __DIR__.'/../backend/form-options.php';
require __DIR__.'/../backend/notifications.php';
$policy=registrationPolicy();
$options=formOptions();
$optionHash=optionsHash($options);
if($_SERVER['REQUEST_METHOD']==='GET')respond(['ok'=>true,'csrf'=>$_SESSION['csrf'],'site_key'=>$policy['enabled']?$c['captcha_site_key']:'','options'=>$options,'options_hash'=>$optionHash]+$policy);
if($_SERVER['REQUEST_METHOD']!=='POST')fail('Method not allowed.',405);
if(!$policy['enabled'])fail('Registration is not open yet.',503);
csrf();limit('registration',10,3600);
if(!is_string($_POST['options_hash']??null)||!hash_equals($optionHash,$_POST['options_hash']))fail('Form options changed. Refresh and retry.',409);
if(!is_string($_POST['policy_hash']??null)||!hash_equals($policy['policy_hash'],$_POST['policy_hash']))fail('Agreement changed. Refresh and review again.',409);
if(($_POST['terms']??'')!=='1'||($_POST['undertaking']??'')!=='1')fail('Both agreements must be accepted.');
$required=['company','owner','category','ntn','city','pickup','billing','mobile','email','person','designation','cnic'];
$optional=['tax','strn','area','companyphone','personphone'];
$data=[];
foreach(array_merge($required,$optional) as $field){$v=$_POST[$field]??'';if(!is_string($v))fail('Invalid field.');$v=trim($v);if(strlen($v)>500||(!strlen($v)&&in_array($field,$required,true)))fail('Check '.$field.'.');$data[$field]=$v;}
if($policy['test_mode']&&!str_starts_with($data['company'],'TEST - '))fail('Test applications must use a fictional company name beginning TEST - .');
if(strlen($data['company'])>200)fail('Company name is too long.');
if(!in_array($data['category'],$options['categories'],true))fail('Invalid business category.');
if(!array_key_exists($data['city'],$options['cities']))fail('Select a listed city.');
if($data['area']!==''&&!in_array($data['area'],$options['cities'][$data['city']],true))fail('Select a listed area or leave it blank.');
$taxRule=null;foreach($options['taxes'] as $tax){if($tax['label']===$data['tax'])$taxRule=$tax;}
if($data['tax']!==''&&$taxRule===null)fail('Invalid tax status.');
if(!empty($taxRule['strn'])&&$data['strn']==='')fail('STRN required.');
if(empty($taxRule['strn']))$data['strn']='';
if(!filter_var($data['email'],FILTER_VALIDATE_EMAIL))fail('Invalid email.');
if(!preg_match('/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/D',$data['cnic']))fail('Invalid CNIC.');
foreach(['mobile','companyphone','personphone'] as $f){if($data[$f]!==''&&!preg_match('/^[+0-9 ()-]{7,25}$/D',$data[$f]))fail('Invalid phone number.');}
$token=$_POST['captcha_token']??'';if(!is_string($token)||$token===''||strlen($token)>4096)fail('CAPTCHA required.');
$ch=curl_init('https://www.google.com/recaptcha/api/siteverify');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['secret'=>$c['captcha_secret'],'response'=>$token]),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5]);$result=curl_exec($ch);$http=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$captcha=is_string($result)?json_decode($result,true):null;
if($http!==200||empty($captcha['success'])||($captcha['hostname']??'')!==$c['captcha_hostname'])fail('CAPTCHA verification failed.',403);
function uploaded(string $name):array{$f=$_FILES[$name]??null;if(!is_array($f)||($f['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>1048576||$f['size']<1)fail('Upload both CNIC images, maximum 1 MB each.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$info=@getimagesize($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png'],true)||!$info||$info['mime']!==$mime||$info[0]*$info[1]>12000000)fail('Invalid CNIC image.');$raw=file_get_contents($f['tmp_name']);if($raw===false)fail('Unable to read upload.');return [seal($raw),$mime];}
[$front,$fm]=uploaded('front');[$back,$bm]=uploaded('back');
$reference=bin2hex(random_bytes(16));$p=db();$p->beginTransaction();
try{
$q=$p->prepare('INSERT INTO applications(reference,company,payload,cnic_front,cnic_back,front_mime,back_mime,policy_version,policy_hash) VALUES(?,?,?,?,?,?,?,?,?)');
$q->execute([$reference,$data['company'],seal(json_encode($data,JSON_THROW_ON_ERROR)),$front,$back,$fm,$bm,$policy['policy_version'],$policy['policy_hash']]);
$id=(int)$p->lastInsertId();
if(!$policy['test_mode']){
$body="A new e-commerce account application has been received.\nReference: ".$reference."\n\nReview the application securely: https://wemoveglobal.com.pk/admin/index.php?view=applications&id=".$id."\n\nIdentity documents and personal details are available only in the admin portal.\n";
enqueueNotification($p,'application:'.$reference,'New E-commerce Account Application',$body);
}
$p->commit();
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
respond(['ok'=>true,'reference'=>$reference,'test_mode'=>$policy['test_mode']],201);
