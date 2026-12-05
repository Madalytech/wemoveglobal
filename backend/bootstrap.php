<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
function respond(array $body,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($body,JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function fail(string $message,int $status=400): never {respond(['ok'=>false,'message'=>$message],$status);}
set_exception_handler(function(Throwable $e){error_log('WeMoveGlobal backend error: '.get_class($e));fail('Service temporarily unavailable.',503);});
if (($_SERVER['HTTPS']??'')!=='on' && ($_SERVER['HTTPS']??'')!=='1') fail('HTTPS required.',403);
$configPath=dirname(rtrim($_SERVER['DOCUMENT_ROOT'],'/')).'/wemoveglobal-config.php';
if(!is_file($configPath)) fail('Backend is not configured.',503);
$c=require $configPath;
$key=base64_decode($c['key_base64']??'',true);
if(!is_string($key)||strlen($key)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES) fail('Backend is not configured.',503);
session_name('wmg_session');
session_set_cookie_params(['secure'=>true,'httponly'=>true,'samesite'=>'Strict','path'=>'/']);
ini_set('session.use_strict_mode','1');
session_start();
$_SESSION['csrf']??=bin2hex(random_bytes(32));
function db():PDO{global $c;static $p;if(!$p)$p=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);return $p;}
function csrf():void{if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))fail('Session expired. Refresh and retry.',403);}
function seal(string $v):string{global $key;$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return $n.sodium_crypto_secretbox($v,$n,$key);}
function unseal(string $v):string{global $key;$n=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;$p=sodium_crypto_secretbox_open(substr($v,$n),substr($v,0,$n),$key);if($p===false)throw new RuntimeException('Integrity check failed');return $p;}
function limit(string $kind,int $max,int $seconds):void{global $key;$now=time();$bucket=hash_hmac('sha256',$kind.'|'.($_SERVER['REMOTE_ADDR']??'unknown').'|'.intdiv($now,$seconds),$key);$p=db();$q=$p->prepare('INSERT INTO rate_limits(bucket,hits,expires_at) VALUES(?,1,?) ON DUPLICATE KEY UPDATE hits=hits+1');$q->execute([$bucket,$now+$seconds]);$q=$p->prepare('SELECT hits FROM rate_limits WHERE bucket=?');$q->execute([$bucket]);if((int)$q->fetchColumn()>$max)fail('Too many attempts. Try again later.',429);}
function registrationPolicy():array{
    global $c;
    $hash=hash_file('sha256',dirname(__DIR__).'/account-opening.html');
    $disabled=['enabled'=>false,'test_mode'=>false,'policy_version'=>'','policy_hash'=>''];
    if(!is_string($hash)||empty($c['captcha_secret'])||empty($c['captcha_site_key'])||empty($c['captcha_hostname']))return $disabled;
    if(($c['registration_test_enabled']??false)===true){
        if(($c['registration_enabled']??false)!==false || empty($_SESSION['admin']) || time()-(int)($_SESSION['last_seen']??0)>1800)return $disabled;
        return ['enabled'=>true,'test_mode'=>true,'policy_version'=>'TEST-ONLY-v1','policy_hash'=>$hash];
    }
    $version=$c['policy_version']??'';
    if(($c['registration_enabled']??false)!==true||!is_string($version)||$version===''||str_starts_with(strtoupper($version),'TEST-')||!hash_equals((string)($c['policy_hash']??''),$hash))return $disabled;
    return ['enabled'=>true,'test_mode'=>false,'policy_version'=>$version,'policy_hash'=>$hash];
}
function registrationReady():bool{return registrationPolicy()['enabled'];}
function admin():void{if(empty($_SESSION['admin'])||time()-(int)($_SESSION['last_seen']??0)>1800){unset($_SESSION['admin']);fail('Authentication required.',401);}$_SESSION['last_seen']=time();}
function h(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
