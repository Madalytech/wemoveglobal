<?php
declare(strict_types=1);
function defaultFormOptions():array{
    return [
      'cities'=>['Karachi'=>['Abyssinia Lines','Akhtar Colony','Askari','Bahadurabad','Bahria Town','Baldia Town','Baloch Colony','Bhimpora','Clifton','DHA','Gulshan-e-Iqbal','North Nazimabad'],'Lahore'=>['Gulberg','Model Town','DHA','Johar Town'],'Islamabad'=>['F-6','F-7','G-9','I-8'],'Rawalpindi'=>['Saddar','Satellite Town'],'Faisalabad'=>['D Ground','Madina Town'],'Multan'=>['Gulgasht','Cantt'],'Peshawar'=>['Hayatabad','University Town'],'Quetta'=>['Jinnah Town','Cantt'],'Hyderabad'=>['Latifabad','Qasimabad'],'Sialkot'=>[],'Abbottabad'=>[],'Gujranwala'=>[],'Sukkur'=>[]],
      'categories'=>['Sole Proprietorship','Partnership','Private Limited','Limited Liability Corporation'],
      'taxes'=>[['label'=>'Non-Registered','strn'=>false],['label'=>'Registered','strn'=>true]]
    ];
}
function formOptions():array{
    $p=db();$q=$p->query("SELECT options_json FROM registration_options WHERE id=1");$raw=$q->fetchColumn();
    if($raw===false)return defaultFormOptions();
    return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
}
function optionName(mixed $v):string{
    if(!is_string($v))fail('Invalid option name.');
    $v=trim($v);if($v===''||strlen($v)>100||preg_match('/[\x00-\x1F\x7F]/',$v))fail('Option names must contain 1–100 bytes without control characters.');
    return $v;
}
function optionList(mixed $v,int $max=500):array{
    if(!is_array($v)||!array_is_list($v)||count($v)>$max)fail('Invalid option list.');
    $out=[];foreach($v as $name){$name=optionName($name);if(in_array($name,$out,true))fail('Duplicate option: '.$name);$out[]=$name;}return $out;
}
function validateFormOptions(mixed $v):array{
    if(!is_array($v)||!is_array($v['cities']??null)||count($v['cities'])<1||count($v['cities'])>500)fail('At least one city is required.');
    $cities=[];foreach($v['cities'] as $city=>$areas){$name=optionName($city);if(isset($cities[$name]))fail('Duplicate city.');$cities[$name]=optionList($areas);}
    $categories=optionList($v['categories']??null,100);if(!$categories)fail('At least one business category is required.');
    if(!is_array($v['taxes']??null)||!array_is_list($v['taxes'])||count($v['taxes'])>100)fail('Invalid sales tax options.');
    $taxes=[];$labels=[];foreach($v['taxes'] as $tax){if(!is_array($tax)||!is_bool($tax['strn']??null))fail('Invalid tax rule.');$label=optionName($tax['label']??null);if(in_array($label,$labels,true))fail('Duplicate tax option.');$labels[]=$label;$taxes[]=['label'=>$label,'strn'=>$tax['strn']];}
    return ['cities'=>$cities,'categories'=>$categories,'taxes'=>$taxes];
}
function optionsHash(array $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
