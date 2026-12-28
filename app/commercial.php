<?php
const AD_POSITIONS=['home_inline'=>'Início · entre vagas','home_partners'=>'Início · parceiros','home_sidebar'=>'Início · lateral desktop','job_related'=>'Vaga · após relacionadas','courses'=>'Cursos','fair'=>'Feira vinculada','footer'=>'Rodapé · parceiros','companies'=>'Empresas'];
const AD_CATEGORIES=['Tecnologia e informática','Educação','Comércio de bens gerais','Alimentação sem álcool','Serviços profissionais','Artes e cultura','Esportes e lazer seguro','Agricultura e jardinagem','Serviços de manutenção'];
const AD_STATES=['draft'=>'Rascunho','review'=>'Em análise','payment'=>'Aguardando pagamento','scheduled'=>'Agendada','active'=>'Ativa','paused'=>'Pausada','closed'=>'Encerrada','expired'=>'Expirada','rejected'=>'Recusada','archived'=>'Arquivada'];
const AD_LEAD_STATES=['new'=>'Novo','service'=>'Em atendimento','proposal'=>'Proposta','negotiation'=>'Negociação','contracted'=>'Contratado','closed'=>'Encerrado'];
function ad_settings():array {
    static $settings=null;
    if($settings!==null)return $settings;
    $defaults=['ads'=>0,'partners'=>0,'page'=>0,'positions'=>[],'max_slots'=>4,'rotate'=>12,'show_prices'=>0,'email'=>'','phone'=>'','intro'=>'Divulgue sua empresa no portal de oportunidades de Croatá.'];
    $row=one('SELECT settings_json FROM commercial_settings WHERE id=1');
    return $settings=array_replace($defaults,json_decode($row['settings_json']??'{}',true)?:[]);
}
function ad_choice(string $name,array $allowed):string {
    $v=text_input($name,100);if(!in_array($v,$allowed,true))throw new InputError('Opção inválida.');return $v;
}
function ad_int(string $name,int $min,int $max):int {
    $val=filter_var($_POST[$name]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if($val===false)throw new InputError('Número inválido: '.$name);return (int)$val;
}
function ad_money(string $name):int {
    $v=str_replace(',','.',text_input($name,12));
    if(!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$v))throw new InputError('Valor inválido.');
    return (int)round((float)$v*100);
}
function ad_date(string $key,bool $time=false):string {
    $v=text_input($key,20);$format=$time?'Y-m-d\TH:i':'Y-m-d';
    $d=DateTimeImmutable::createFromFormat('!'.$format,$v);
    if(!$d||$d->format($format)!==$v)throw new InputError('Data inválida.');
    return $time?$d->format('Y-m-d H:i:s'):$v;
}
function ad_email(string $field,bool $required=false):string {
    $v=text_input($field,180,$required);if($v&&!filter_var($v,FILTER_VALIDATE_EMAIL))throw new InputError('E-mail inválido.');return $v;
}
function ad_phone(string $key,bool $required=false):string {
    $v=text_input($key,30,$required);if($v&&!preg_match('/^[0-9+() .-]{8,30}$/D',$v))throw new InputError('Telefone inválido.');return $v;
}
function ad_policy(string $value):void {
    $v=mb_strtolower($value);
    if(preg_match('/\b(cassino|casino|bet|bets|apostas?|jogo do tigrinho|vodka|whisky|cerveja|destilad[oa]s?|vinhos?|bebidas? alco[oó]licas?|cigarros?|tabaco|vape|pod descart[aá]vel|nicotina|maconha|cannabis|porn[oô]|armas?|muni[cç][aã]o)\b/iu',$v))throw new InputError('Conteúdo fora da política comercial. Anúncios de produtos ou serviços impróprios para menores não são permitidos.');
}
function ad_url(string $value,?string $site=null):string {
    $p=parse_url($value);$h=strtolower($p['host']??'');
    if(!filter_var($value,FILTER_VALIDATE_URL)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||!filter_var($h,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||!str_contains($h,'.')||filter_var($h,FILTER_VALIDATE_IP)||preg_match('/(?:^|\.)(?:localhost|local|test|internal)$/D',$h)||in_array($h,['bit.ly','t.co','tinyurl.com','linktr.ee','is.gd'],true))throw new InputError('Use uma URL HTTPS direta do site da empresa.');
    if($site!==null){$base=strtolower(parse_url($site,PHP_URL_HOST)??'');if(!$base||($h!==$base&&!str_ends_with($h,'.'.$base)))throw new InputError('O destino precisa pertencer ao domínio cadastrado do anunciante.');}
    ad_policy(rawurldecode($value));return $value;
}
function ad_positions_input():array {
    $v=$_POST['positions']??[];if(!is_array($v)||count(array_filter($v,'is_string'))!==count($v)||array_diff($v,array_keys(AD_POSITIONS)))throw new InputError('Posição inválida.');
    return array_values(array_unique($v));
}
function ad_file(string $field,int $size):?string {
    if(!isset($_FILES[$field])||($_FILES[$field]['error']??null)===UPLOAD_ERR_NO_FILE)return null;
    if(!extension_loaded('gd')||!extension_loaded('fileinfo'))throw new InputError('Ative GD e Fileinfo para receber imagens.');
    $f=$_FILES[$field];if(!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']),['image/jpeg','image/png','image/webp'],true))throw new InputError('Tipo de imagem inválido.');
    return optimized_image($field,$size);
}
function ad_eligible_sql():string {
    return "c.status IN ('active','scheduled') AND c.approved_at IS NOT NULL AND c.starts_at<=NOW() AND c.ends_at>NOW() AND a.status='active' AND a.category IN ('Tecnologia e informática','Educação','Comércio de bens gerais','Alimentação sem álcool','Serviços profissionais','Artes e cultura','Esportes e lazer seguro','Agricultura e jardinagem','Serviços de manutenção') AND k.payment_status IN ('paid','courtesy') AND (c.impression_cap IS NULL OR c.impressions<c.impression_cap) AND (c.click_cap IS NULL OR c.clicks<c.click_cap)";
}
function ad_position_enabled(string $p):bool {
    $s=ad_settings();return isset(AD_POSITIONS[$p])&&in_array($p,$s['positions'],true)&&($p==='footer'||$p==='home_partners'?$s['partners']:$s['ads']);
}
function ad_position_valid(string $p,?int $fair):bool {
    return ad_position_enabled($p)&&($p!=='fair'||($fair&&scalar("SELECT COUNT(*) FROM fairs WHERE id=? AND status='published' AND ends_at>=CURRENT_DATE()",[$fair])===1));
}
function ad_campaign_rows(string $position,?int $fair=null,?int $id=null):array {
    if(!ad_position_valid($position,$fair))return [];
    $sql="SELECT c.id,c.title,c.description,c.alt_text,c.cta,c.target_url,c.ends_at,c.priority,c.weight,c.exclusive,c.frequency,c.fair_id,c.desktop_image IS NOT NULL AS desktop,c.mobile_image IS NOT NULL AS mobile,a.name advertiser,a.logo IS NOT NULL AS logo FROM commercial_campaigns c JOIN commercial_advertisers a ON a.id=c.advertiser_id JOIN commercial_contracts k ON k.campaign_id=c.id JOIN commercial_campaign_positions p ON p.campaign_id=c.id WHERE ".ad_eligible_sql()." AND p.position=? AND c.desktop_image IS NOT NULL";
    $args=[$position];if($position==='fair'){$sql.=' AND c.fair_id=?';$args[]=$fair;}if($id){$sql.=' AND c.id=?';$args[]=$id;}
    return all($sql.' ORDER BY c.priority DESC,c.id DESC LIMIT 100',$args);
}
function ad_render_token(int $id,string $position,?int $fair):string {
    if(empty($_SESSION['ad_render_key']))$_SESSION['ad_render_key']=bin2hex(random_bytes(32));
    $data=implode('.',[$id,$position,$fair??0,time()+1800,bin2hex(random_bytes(12))]);
    return $data.'.'.hash_hmac('sha256',$data,$_SESSION['ad_render_key']);
}
function ad_decode_token(string $token):?array {
    if(strlen($token)>200||empty($_SESSION['ad_render_key']))return null;
    $a=explode('.',$token);if(count($a)!==6)return null;[$id,$pos,$fair,$exp,$nonce,$sig]=$a;
    if(!ctype_digit($id)||!ctype_digit($fair)||!ctype_digit($exp)||(int)$exp<time()||!isset(AD_POSITIONS[$pos])||!hash_equals(hash_hmac('sha256',implode('.',array_slice($a,0,5)),$_SESSION['ad_render_key']),$sig))return null;
    return [(int)$id,$pos,(int)$fair?:null,(int)$exp];
}
function ad_event():never {
    header('Cache-Control: no-store');header('Content-Type: application/json');
    if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
    $token=is_string($_POST['token']??null)?$_POST['token']:'';$d=ad_decode_token($token);$event=$_POST['event']??'';$device=$_POST['device']??'';
    if(!$d||!in_array($event,['impression','click'],true)||!in_array($device,['mobile','desktop'],true)){http_response_code(400);exit;}
    [$id,$position,$fair,$exp]=$d;
    $minute=(int)floor(time()/60);$rate=$_SESSION['ad_event_rate']??[$minute,0];if($rate[0]!==$minute)$rate=[$minute,0];if(++$rate[1]>90){http_response_code(429);exit;}$_SESSION['ad_event_rate']=$rate;
    $hash=hash('sha256',$token.'|'.$event);$column=$event==='click'?'clicks':'impressions';
    db()->beginTransaction();
    try{
        one('SELECT id FROM commercial_campaigns WHERE id=? FOR UPDATE',[$id]);
        if(ad_campaign_rows($position,$fair,$id)){
            query('DELETE FROM commercial_event_dedup WHERE expires_at<NOW() LIMIT 100');
            if(query('INSERT IGNORE INTO commercial_event_dedup(event_hash,expires_at) VALUES(?,FROM_UNIXTIME(?))',[$hash,$exp])->rowCount()===1){
                query("UPDATE commercial_campaigns SET $column=$column+1 WHERE id=?",[$id]);
                query("INSERT INTO commercial_daily_stats(campaign_id,position,day,device,$column) VALUES(?,?,CURRENT_DATE(),?,1) ON DUPLICATE KEY UPDATE $column=$column+1",[$id,$position,$device]);
            }
        }
        db()->commit();echo '{"ok":true}';
    }catch(Throwable $x){if(db()->inTransaction())db()->rollBack();http_response_code(503);}
    exit;
}
function ad_image():never {
    $id=positive_id($_GET['id']??0);$kind=filter_value('kind');$position=filter_value('position');$fair=positive_id($_GET['fair']??0)?:null;
    $column=['desktop'=>'desktop_image','mobile'=>'mobile_image','logo'=>'logo'][$kind]??null;
    if(!$column||(!admin_has('root')&&!ad_campaign_rows($position,$fair,$id))){http_response_code(404);exit;}
    $row=$kind==='logo'?one('SELECT a.logo image FROM commercial_campaigns c JOIN commercial_advertisers a ON a.id=c.advertiser_id WHERE c.id=?',[$id]):one("SELECT $column image FROM commercial_campaigns WHERE id=?",[$id]);
    if(empty($row['image'])){http_response_code(404);exit;}
    header('Content-Type: image/jpeg');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($row['image']));echo $row['image'];exit;
}
function ad_slot(string $position,?int $fair=null):void {
    if(!function_exists('migration_220_ready')||empty($GLOBALS['config'])||http_response_code()>=400)return;
    static $slots=0;$s=ad_settings();if($slots>=$s['max_slots'])return;
    $rows=ad_campaign_rows($position,$fair);if(!$rows)return;
    // Priority first; weighted ordering within each priority group. Exclusivity belongs to highest eligible priority.
    $scores=[];foreach($rows as $r)$scores[$r['id']]=-log(max(.000001,random_int(1,1000000)/1000000))/max(1,(int)$r['weight']);
    usort($rows,fn($a,$b)=>((int)$b['priority']<=>(int)$a['priority'])?:($scores[$a['id']]<=>$scores[$b['id']]));
    $exclusive=array_values(array_filter($rows,fn($a)=>$a['exclusive']&&(int)$a['priority']===(int)$rows[0]['priority']));
    if($exclusive)$rows=[$exclusive[0]];
    $rows=array_slice($rows,0,4);$slots++;$partners=in_array($position,['footer','home_partners'],true);
    ?><section class="commercial-slot commercial-<?=e($position)?>" data-ad-slot data-rotate="<?=(int)$s['rotate']?>" aria-label="<?=$partners?'Parceiros do Croatá+':'Publicidade'?>"><div class="ad-slot-header"><span><?=$partners?'Parceiros do Croatá+ · Patrocínio':'Publicidade'?></span><?php if(count($rows)>1):?><div class="ad-controls"><button type="button" data-ad-prev aria-label="Anúncio anterior">‹</button><button type="button" data-ad-next aria-label="Próximo anúncio">›</button><button type="button" data-ad-pause aria-label="Pausar rotação">Ⅱ</button></div><?php endif;?></div><?php foreach($rows as $i=>$r):$params=['id'=>$r['id'],'position'=>$position,'fair'=>$fair??0];$image=href('commercial_image',$params+['kind'=>$partners&&$r['logo']?'logo':'desktop']);?>
    <article class="ad-creative" data-ad-token="<?=e(ad_render_token((int)$r['id'],$position,$fair))?>" data-ad-id="<?=(int)$r['id']?>" data-ad-frequency="<?=(int)$r['frequency']?>" data-ad-end="<?=strtotime($r['ends_at'])?>" <?=$i?'hidden':''?>><a href="<?=e($r['target_url'])?>" target="_blank" rel="sponsored noopener noreferrer" data-ad-link><picture><?php if($r['mobile']&&!$partners):?><source media="(max-width: 640px)" srcset="<?=e(href('commercial_image',$params+['kind'=>'mobile']))?>"><?php endif;?><img src="<?=e($image)?>" alt="<?=e($r['alt_text'])?>" loading="lazy" decoding="async"></picture><div class="ad-copy"><small><?=e($r['advertiser'])?></small><strong><?=e($r['title'])?></strong><p><?=e($r['description'])?></p><span><?=e($r['cta'])?> →</span></div></a></article><?php endforeach;?></section><?php
}
function plural_count(int $n,string $singular,string $plural):string{return $n.' '.($n===1?$singular:$plural);}
