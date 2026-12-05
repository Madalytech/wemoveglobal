<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');
try{
$c=require dirname(__DIR__,2).'/wemoveglobal-config.php';
$key=base64_decode($c['key_base64']??'',true);
if(!is_string($key)||strlen($key)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES)throw new RuntimeException('Invalid encryption configuration');
if(($c['notifications_enabled']??false)!==true)throw new RuntimeException('Notifications disabled');
$url=$c['smtp_url']??'';$user=$c['smtp_user']??'';$pass=$c['smtp_password']??'';$from=$c['smtp_from']??'';
$parts=parse_url($url);
if(!is_array($parts)||!in_array($parts['scheme']??'',['smtp','smtps'],true)||empty($parts['host'])||isset($parts['user'],$parts['pass'])||isset($parts['query'])||!is_string($user)||$user===''||!is_string($pass)||$pass===''||!filter_var($from,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$from))throw new RuntimeException('SMTP configuration incomplete');
$to='info@wemoveglobal.com.pk';
$p=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if((int)$p->query("SELECT GET_LOCK('wmg_notification_worker_v1',0)")->fetchColumn()!==1){echo "WORKER_BUSY\n";exit;}
function sendNotification(array $m,string $event):bool{
global $url,$user,$pass,$from,$to;
$subject=$m['subject']??'';$body=$m['body']??'';
if(!in_array($subject,['New Shipment Quote Request','New E-commerce Account Application','WeMoveGlobal Email Test'],true)||!is_string($body))return false;
$mime="Date: ".date(DATE_RFC2822)."\r\nFrom: WeMoveGlobal <".$from.">\r\nTo: <".$to.">\r\nSubject: ".$subject."\r\nMessage-ID: <".hash('sha256',$event)."@wemoveglobal.com.pk>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($body),76,"\r\n");
$fp=fopen('php://temp','w+b');fwrite($fp,$mime);rewind($fp);$ch=curl_init($url);
curl_setopt_array($ch,[CURLOPT_USERNAME=>$user,CURLOPT_PASSWORD=>$pass,CURLOPT_MAIL_FROM=>'<'.$from.'>',CURLOPT_MAIL_RCPT=>['<'.$to.'>'],CURLOPT_USE_SSL=>CURLUSESSL_ALL,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$fp,CURLOPT_INFILESIZE=>strlen($mime),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>25]);
$result=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);fclose($fp);return $result!==false&&$code>=200&&$code<300;
}
if(in_array('--test',$argv,true)){
$ok=sendNotification(['subject'=>'WeMoveGlobal Email Test','body'=>'This is a test of the website email notification transport. No customer information is included.'],'test:'.bin2hex(random_bytes(16)));
echo $ok?"SMTP_TEST_ACCEPTED\n":"SMTP_TEST_FAILED\n";exit($ok?0:1);
}
$rows=$p->query("SELECT id,event_key,payload,attempts FROM notification_outbox WHERE sent_at IS NULL AND next_attempt<=NOW() ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$sent=0;$failed=0;
foreach($rows as $r){
$ok=false;try{$n=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;$raw=sodium_crypto_secretbox_open(substr($r['payload'],$n),substr($r['payload'],0,$n),$key);if($raw!==false)$ok=sendNotification(json_decode($raw,true,512,JSON_THROW_ON_ERROR),$r['event_key']);}catch(Throwable $e){$ok=false;}
if($ok){$q=$p->prepare('UPDATE notification_outbox SET sent_at=NOW(),attempts=attempts+1 WHERE id=?');$q->execute([$r['id']]);$sent++;}
else{$minutes=min(360,5*(2**min((int)$r['attempts'],7)));$q=$p->prepare('UPDATE notification_outbox SET attempts=attempts+1,next_attempt=DATE_ADD(NOW(),INTERVAL '.$minutes.' MINUTE) WHERE id=?');$q->execute([$r['id']]);$failed++;}
}
echo "SENT: ".$sent." RETRY: ".$failed."\n";if($failed)exit(1);
}catch(Throwable $e){fwrite(STDERR,"Notification worker unavailable. Check private configuration and database migration.\n");exit(1);}
