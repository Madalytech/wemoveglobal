<?php
declare(strict_types=1);
function enqueueNotification(PDO $p,string $event,string $subject,string $body):void{
    $q=$p->prepare('INSERT INTO notification_outbox(event_key,payload) VALUES(?,?)');
    $q->execute([$event,seal(json_encode(['subject'=>$subject,'body'=>$body],JSON_THROW_ON_ERROR))]);
}
function quoteReady():bool{
    global $c;
    return ($c['quote_enabled']??false)===true&&!empty($c['captcha_site_key'])&&!empty($c['captcha_secret'])&&!empty($c['captcha_hostname']);
}
function verifyQuoteCaptcha(mixed $token):void{
    global $c;
    if(!is_string($token)||$token===''||strlen($token)>4096)fail('CAPTCHA required.');
    $ch=curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['secret'=>$c['captcha_secret'],'response'=>$token]),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5]);
    $result=curl_exec($ch);$http=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$r=is_string($result)?json_decode($result,true):null;
    if($http!==200||empty($r['success'])||($r['hostname']??'')!==$c['captcha_hostname'])fail('CAPTCHA verification failed.',403);
}
