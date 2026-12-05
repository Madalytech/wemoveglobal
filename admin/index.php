<?php
require __DIR__.'/../backend/bootstrap.php';
$statuses=['pending'=>'Pending','under_review'=>'Under review','approved'=>'Approved','rejected'=>'Rejected'];
function param(string $key,string $default=''):string{return is_string($_GET[$key]??null)?trim($_GET[$key]):$default;}
function url(array $params=[]):string{return 'index.php'.($params?'?'.http_build_query($params):'');}
function badge(string $status):string{global $statuses;return '<span class="tag '.h($status).'">'.h($statuses[$status]??$status).'</span>';}
function dateLabel(string $v):string{return h($v).' (DB time)';}
function csvCell(string $v):string{return preg_match('/^[\s]*[=+@\-]/u',$v)||preg_match('/^[\t\r\n]/',$v)?"'".$v:$v;}
$method=$_SERVER['REQUEST_METHOD'];
if($method==='POST'){
    csrf();$action=$_POST['action']??'';$target=[];
    if($action==='login'){
        limit('admin-login',8,900);$password=$_POST['password']??'';
        if(!is_string($password)||!password_verify($password,$c['admin_password_hash']??''))fail('Invalid credentials.',403);
        session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['last_seen']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));
    }else{
        admin();
        if($action==='logout'){$_SESSION=[];session_destroy();}
        elseif($action==='review'){
            $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$status=$_POST['status']??'';
            if(!$id||!is_string($status)||!isset($statuses[$status]))fail('Invalid status.');
            $p=db();$p->beginTransaction();$q=$p->prepare('SELECT status FROM applications WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetchColumn();
            if(!$old){$p->rollBack();fail('Not found.',404);}
            if($old!==$status){$q=$p->prepare('UPDATE applications SET status=? WHERE id=?');$q->execute([$status,$id]);$q=$p->prepare('INSERT INTO review_events(application_id,old_status,new_status) VALUES(?,?,?)');$q->execute([$id,$old,$status]);}
            $p->commit();$target=['view'=>'applications','id'=>$id];$_SESSION['notice']='Application status saved.';
        }else fail('Invalid action.');
    }
    header('Location: '.url($target),true,303);exit;
}
if($method!=='GET')fail('Method not allowed.',405);
if(!empty($_SESSION['admin'])&&time()-(int)($_SESSION['last_seen']??0)>1800)unset($_SESSION['admin']);
$logged=!empty($_SESSION['admin']);if($logged)admin();
if(isset($_GET['document'])||isset($_GET['download'])){
    admin();$side=param('document',param('download'));if(!in_array($side,['front','back'],true))fail('Invalid document.');
    $q=db()->prepare("SELECT cnic_$side AS content, ${side}_mime AS mime FROM applications WHERE id=?");$q->execute([(int)param('id')]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)fail('Not found.',404);if(!in_array($row['mime'],['image/png','image/jpeg'],true))fail('Invalid document.',415);
    $raw=unseal($row['content']);header('Content-Type: '.$row['mime']);header('Content-Security-Policy: default-src \'none\'; sandbox');header('Content-Disposition: '.(isset($_GET['download'])?'attachment':'inline').'; filename="cnic-'.$side.($row['mime']==='image/png'?'.png':'.jpg').'"');echo $raw;exit;
}
$view=param('view','dashboard');if(!in_array($view,['dashboard','applications','settings','reports'],true))$view='dashboard';
$search=substr(param('q'),0,200);$filter=param('status');if(!isset($statuses[$filter]))$filter='';
$type=param('type');if(!in_array($type,['test','live'],true))$type='';
$page=max(1,min(100000,(int)param('page','1')));$per=25;$where=[];$args=[];
if($search!==''){$where[]='(company LIKE ? OR reference = ?)';$args[]='%'.$search.'%';$args[]=$search;}
if($filter!==''){$where[]='status=?';$args[]=$filter;}
if($type!=='')$where[]=$type==='test'?"policy_version LIKE 'TEST-%'":"policy_version NOT LIKE 'TEST-%'";
$sql=$where?' WHERE '.implode(' AND ',$where):'';
$filters=['view'=>'applications','q'=>$search,'status'=>$filter,'type'=>$type];
$csrf=h($_SESSION['csrf']);$rows=[];$detail=null;$data=[];$history=[];$counts=array_fill_keys(array_keys($statuses),0);$total=0;$matched=0;$pages=1;$notice='';
if($logged){
    $p=db();foreach($p->query('SELECT status,COUNT(*) AS n FROM applications GROUP BY status') as $r)$counts[$r['status']]=(int)$r['n'];$total=array_sum($counts);
    if(isset($_GET['export'])){
        $q=$p->prepare('SELECT reference,company,status,policy_version,created_at FROM applications'.$sql.' ORDER BY id DESC LIMIT 10000');$q->execute($args);
        header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="wemoveglobal-applications.csv"');$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Reference','Company','Status','Agreement version','Received (DB time)'],',','"','');while($r=$q->fetch(PDO::FETCH_ASSOC))fputcsv($out,array_map('csvCell',array_values($r)),',','"','');fclose($out);exit;
    }
    $q=$p->prepare('SELECT COUNT(*) FROM applications'.$sql);$q->execute($args);$matched=(int)$q->fetchColumn();$pages=max(1,(int)ceil($matched/$per));$page=min($page,$pages);$offset=($page-1)*$per;
    $q=$p->prepare('SELECT id,reference,company,status,policy_version,created_at FROM applications'.$sql.' ORDER BY id DESC LIMIT '.$per.' OFFSET '.$offset);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(param('id')!==''){
        $view='applications';$q=$p->prepare('SELECT id,reference,company,status,payload,policy_version,policy_hash,accepted_at,created_at FROM applications WHERE id=?');$q->execute([(int)param('id')]);$detail=$q->fetch(PDO::FETCH_ASSOC);if(!$detail)fail('Application not found.',404);
        $data=json_decode(unseal($detail['payload']),true,512,JSON_THROW_ON_ERROR);
        $q=$p->prepare('SELECT old_status,new_status,created_at FROM review_events WHERE application_id=? ORDER BY id DESC');$q->execute([$detail['id']]);$history=$q->fetchAll(PDO::FETCH_ASSOC);
    }
    $notice=$_SESSION['notice']??'';unset($_SESSION['notice']);
}
$groups=['Business information'=>['company'=>'Company name','owner'=>'Owner name','category'=>'Business category','ntn'=>'NTN','tax'=>'Sales tax status','strn'=>'STRN'],'Addresses'=>['city'=>'City','area'=>'Area','pickup'=>'Pickup address','billing'=>'Billing address'],'Contact information'=>['mobile'=>'Mobile number','companyphone'=>'Company phone','email'=>'Email','person'=>'Contact person','personphone'=>'Contact phone','designation'=>'Designation','cnic'=>'CNIC']];
function rowsTable(array $rows):void{?>
<div class="tablewrap"><table><thead><tr><th>Company / reference</th><th>Status</th><th>Type</th><th>Received</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><strong><?=h($r['company'])?></strong><br><small class="reference"><?=h($r['reference'])?></small></td><td><?=badge($r['status'])?></td><td><span class="tag <?=str_starts_with($r['policy_version'],'TEST-')?'test':''?>"><?=str_starts_with($r['policy_version'],'TEST-')?'Test':'Live'?></span></td><td><?=dateLabel($r['created_at'])?></td><td><a class="btn outline" href="<?=h(url(['view'=>'applications','id'=>$r['id']]))?>">View</a></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="5" class="empty">No applications found.</td></tr><?php endif;?></tbody></table></div><?php }
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>WeMoveGlobal | Administration</title><link rel="stylesheet" href="portal.css"></head><body>
<header><a class="brand" href="index.php">WeMove<span>Global</span></a><?php if($logged):?><div class="toolbar" style="margin:0"><span class="muted header-note">Administration workspace</span><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="outline" name="action" value="logout">Sign out</button></form></div><?php else:?><span class="muted">Secure administration</span><?php endif;?></header>
<?php if(!$logged):?><div class="card login"><h1>Welcome back</h1><p class="muted">Sign in to manage account applications.</p><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><label>Administrator password<input type="password" name="password" required autocomplete="current-password"></label><button name="action" value="login">Sign in</button></form></div>
<?php else:?><div class="shell"><aside><small>WORKSPACE</small><nav><?php foreach(['dashboard'=>'Dashboard','applications'=>'Applications','reports'=>'Reports','settings'=>'Settings','options'=>'Form Options'] as $key=>$label):?><a class="<?=$view===$key?'active':''?>" href="<?=$key==='options'?'options.php':h(url(['view'=>$key]))?>"><?=h($label)?></a><?php endforeach;?></nav><small>REGISTRATION</small><nav><a href="../account-opening.html">Open registration form</a></nav></aside><main>
<?php if($notice):?><div class="notice success" role="status"><?=h($notice)?></div><?php endif;?>
<?php if($detail):?><div class="head"><div><a href="?view=applications">← Back to applications</a><h1><?=h($detail['company'])?></h1><div class="reference"><?=h($detail['reference'])?></div></div><?=badge($detail['status'])?></div>
<?php if(str_starts_with($detail['policy_version'],'TEST-')):?><div class="notice">Test application — not a real customer account.</div><?php endif;?>
<div class="grid2"><?php foreach($groups as $group=>$fields):?><section class="card"><h2><?=h($group)?></h2><dl class="detailgrid"><?php foreach($fields as $key=>$label):?><div><dt><?=h($label)?></dt><dd><?=h((string)(($data[$key]??'')!==''?$data[$key]:'—'))?></dd></div><?php endforeach;?></dl></section><?php endforeach;?>
<section class="card"><h2>Agreement record</h2><dl class="detailgrid"><div><dt>Version</dt><dd><?=h($detail['policy_version'])?></dd></div><div><dt>Accepted</dt><dd><?=dateLabel($detail['accepted_at'])?></dd></div><div><dt>Agreement hash</dt><dd class="reference"><?=h($detail['policy_hash'])?></dd></div></dl></section></div>
<section class="card docs"><h2>Identity documents</h2><div class="grid2"><?php foreach(['front','back'] as $side):?><div><h3>CNIC <?=h(ucfirst($side))?></h3><img loading="lazy" alt="CNIC <?=h($side)?>" src="<?=h(url(['id'=>$detail['id'],'document'=>$side]))?>"><a class="btn outline" href="<?=h(url(['id'=>$detail['id'],'download'=>$side]))?>">Download <?=h($side)?></a></div><?php endforeach;?></div></section>
<div class="grid2"><section class="card"><h2>Review application</h2><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=(int)$detail['id']?>"><label class="label" for="status">Application status</label><select id="status" name="status"><?php foreach($statuses as $k=>$v):?><option value="<?=h($k)?>" <?=$k===$detail['status']?'selected':''?>><?=h($v)?></option><?php endforeach;?></select> <button name="action" value="review">Save status</button></form></section>
<section class="card"><h2>Review history</h2><div class="timeline"><?php foreach($history as $event):?><div class="event"><?=badge($event['old_status'])?> → <?=badge($event['new_status'])?><br><small><?=dateLabel($event['created_at'])?></small></div><?php endforeach;?><div class="event"><strong>Application received</strong><br><small><?=dateLabel($detail['created_at'])?></small></div></div></section></div>
<?php elseif($view==='settings'):?><h1>Settings</h1><p class="muted">Registration configuration and readiness.</p><section class="card"><h2>Registration controls</h2><dl class="detailgrid"><div><dt>Public registration flag</dt><dd><?=!empty($c['registration_enabled'])?'On':'Off'?></dd></div><div><dt>Admin test flag</dt><dd><?=!empty($c['registration_test_enabled'])?'On':'Off'?></dd></div><div><dt>CAPTCHA credentials</dt><dd><?=!empty($c['captcha_site_key'])&&!empty($c['captcha_secret'])?'Configured':'Missing'?></dd></div><div><dt>CAPTCHA hostname</dt><dd><?=h($c['captcha_hostname']??'')?></dd></div></dl></section><section class="card"><h2>Rates and agreements</h2><div class="notice">Draft content requires approval. Editing and publication controls are not available in this release.</div><a class="btn outline" href="../account-opening.html">View current registration form</a></section>
<?php elseif($view==='reports'):?><h1>Reports</h1><p class="muted">Application status overview and limited data export.</p><section class="card"><h2>Applications by status</h2><?php foreach($statuses as $k=>$v):?><p><?=badge($k)?> <strong><?=$counts[$k]?></strong></p><?php endforeach;?><a class="btn" href="?export=1">Export application summary (CSV)</a><p class="foot">Excel-compatible CSV, up to 10,000 records. Excludes identity numbers, contact details and documents.</p></section>
<?php else:?><div class="head"><div><h1><?=$view==='dashboard'?'Dashboard':'Account applications'?></h1><p class="muted">Manage and review e-commerce account applications.</p></div><a class="btn outline" href="../account-opening.html">Open registration form</a></div>
<div class="cards"><div class="stat"><small>Total applications</small><strong><?=$total?></strong></div><?php foreach($statuses as $k=>$v):?><a class="stat <?=h($k)?>" href="<?=h(url(['view'=>'applications','status'=>$k]))?>"><small><?=h($v)?></small><strong><?=$counts[$k]?></strong></a><?php endforeach;?></div>
<section class="card"><div class="head"><h2 style="margin:0"><?=$view==='dashboard'?'Recent applications':'Application register'?></h2><a class="btn outline" href="<?=h(url($filters+['export'=>1]))?>">Export CSV</a></div>
<form class="filters" method="get"><input type="hidden" name="view" value="applications"><input aria-label="Search company or exact reference" name="q" value="<?=h($search)?>" placeholder="Company or reference"><select aria-label="Status" name="status"><option value="">All statuses</option><?php foreach($statuses as $k=>$v):?><option value="<?=h($k)?>" <?=$filter===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select><select aria-label="Application type" name="type"><option value="">All types</option><option value="test" <?=$type==='test'?'selected':''?>>Test</option><option value="live" <?=$type==='live'?'selected':''?>>Live</option></select><button>Search</button><a href="?view=applications">Reset</a></form>
<?php rowsTable($rows);?><div class="pagination"><small><?=$matched?> record(s) · Page <?=$page?> of <?=$pages?></small><?php if($page>1):?><a class="btn outline" href="<?=h(url($filters+['page'=>$page-1]))?>">Previous</a><?php endif;?><?php if($page<$pages):?><a class="btn outline" href="<?=h(url($filters+['page'=>$page+1]))?>">Next</a><?php endif;?></div></section>
<?php endif;?><p class="foot">WeMoveGlobal administration · Restricted access · Dates currently shown in database timezone.</p></main></div><?php endif;?></body></html>