<?php
const AVAILABILITIES=['Integral','Meio período','Manhã','Tarde','Noite','Flexível'];
const ADMIN_SCOPES=['root'=>'Administrador geral','moderator'=>'Moderador','companies'=>'Gestor de empresas','jobs'=>'Gestor de vagas','content'=>'Gestor de cursos e eventos','support'=>'Atendimento','reports'=>'Relatórios'];
const REJECTION_REASONS=['Informações incompletas','Descrição inadequada','Dados inconsistentes','Anúncio duplicado','Necessidade de correção','Descumprimento das regras','Outro'];
function panel_route(array $u):string {return match($u['role']){'admin'=>'admin_center','candidate'=>'candidate',default=>'dashboard'};}
function admin_has(string $perm,?array $u=null):bool {
    $u=$u??actor();if(!$u||$u['role']!=='admin')return false;
    if(($u['admin_scope']??'root')==='root')return true;
    $allowed=['moderator'=>['jobs','companies','reports_moderation'],'companies'=>['companies'],'jobs'=>['jobs'],'content'=>['content'],'support'=>['reports_moderation'],'reports'=>['statistics']];
    return in_array($perm,$allowed[$u['admin_scope']]??[],true);
}
function admin_require(string $perm):array {$u=require_role('admin');if(!admin_has($perm,$u))throw new InputError('Seu perfil administrativo não tem essa permissão.');return $u;}
function audit(string $action,string $kind,?int $id=null,string $detail=''):void {
    $u=actor();query('INSERT INTO portal_audit(actor_id,action,record_type,record_id,detail) VALUES(?,?,?,?,?)',[$u['id']??null,$action,$kind,$id,mb_substr($detail,0,255)]);
}
function guard_admin_action(string $action):void {
    $map=['admin_company'=>'companies','review_company'=>'companies','review_job'=>'jobs','admin_company_edit'=>'companies','admin_job_create'=>'jobs','review_report'=>'reports_moderation','save_course'=>'content','save_fair'=>'content','close_content'=>'content','media_content'=>'content','save_portal_content'=>'content','mark_wa'=>'jobs','purge'=>'root','taxonomy_add'=>'content','talent_review'=>'companies','admin_invite'=>'root','admin_disable'=>'root','test_mail'=>'root'];
    if(isset($map[$action]))admin_require($map[$action]);
}
function guard_admin_page(string $page):void {
    if($page==='admin'){ $tab=filter_value('tab')?:'companies';if(!in_array($tab,['companies','jobs','privacy'],true))$tab='companies';admin_require(match($tab){'jobs'=>'jobs','privacy'=>'root',default=>'companies'}); }
    if($page==='manage_extras'){ $tab=filter_value('tab')?:'reports';admin_require(match($tab){'courses','fairs'=>'content','whatsapp'=>'jobs',default=>'reports_moderation'}); }
    if($page==='push_admin')admin_require('root');
}
function notice(int $uid,string $key,string $title,string $body,string $route,?int $id=null):void {
    query('INSERT IGNORE INTO portal_notifications(user_id,event_key,title,body,route,record_id) VALUES(?,?,?,?,?,?)',[$uid,mb_substr($key,0,100),mb_substr($title,0,160),mb_substr($body,0,500),$route,$id]);
}
function company_notice(int $cid,string $key,string $title,string $body,string $route='dashboard',?int $id=null):void {
    $u=one('SELECT user_id FROM companies WHERE id=?',[$cid]);if($u)notice((int)$u['user_id'],$key,$title,$body,$route,$id);
}
function admin_notice(string $key,string $title,string $body,string $scope):void {
    foreach(all("SELECT id,role,admin_scope FROM users WHERE role='admin' AND disabled_at IS NULL") as $u)if(admin_has($scope,$u))notice((int)$u['id'],$key,$title,$body,'admin_center');
}
function job_alerts(int $id):void {
    $j=public_job($id);if(!$j)return;
    // INSERT SELECT: sem loop ou envio externo por candidato, com deduplicação.
    query("INSERT IGNORE INTO portal_notifications(user_id,event_key,title,body,route,record_id)
        SELECT p.user_id,?,?,'Nova oportunidade compatível com suas preferências.','job',?
        FROM candidate_profiles p JOIN users u ON u.id=p.user_id
        WHERE p.alert_jobs=1 AND u.email_verified_at IS NOT NULL AND u.disabled_at IS NULL
        AND (p.alert_category='' OR p.alert_category=?) AND (p.alert_mode='' OR p.alert_mode=?)
        AND (p.alert_company IS NULL OR p.alert_company=?)",['job-'.$id,$j['title'],$id,$j['category'],$j['work_mode'],$j['company_id']]);
}
function candidate_user(bool $verified=false):array {
    $u=require_role('candidate');if($verified&&!$u['email_verified_at'])throw new InputError('Confirme seu e-mail antes de usar este recurso.');return $u;
}
function candidate_profile(int $id):array {
    return one('SELECT user_id,phone,city,objective,experience,education,training,skills,languages,interest,availability,cv_path,(photo IS NOT NULL) has_photo,talent_consent_at,talent_reviewed_at,talent_summary,alert_jobs,alert_category,alert_mode,alert_company FROM candidate_profiles WHERE user_id=?',[$id])??[];
}
function candidate_prefill():array {
    $u=actor();if(!$u||$u['role']!=='candidate')return [];
    return candidate_profile((int)$u['id'])+['name'=>$u['name'],'email'=>$u['email'],'verified'=>$u['email_verified_at']];
}
function send_verify(array $u):bool {
    if(!reset_enabled())return false;
    throttle('verify-email',3,30,(string)$u['id']);
    $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
    query('INSERT INTO email_verifications(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)',[$u['id'],$hash]);
    try{$ok=portal_send_mail($u['email'],'Confirme seu e-mail - Croatá+',"Confirme seu e-mail em até 30 minutos: ".public_link('verify_email',['token'=>$token])."\nSe não solicitou, ignore.");}catch(Throwable $ex){$ok=false;}
    if(!$ok)query('DELETE FROM email_verifications WHERE token_hash=?',[$hash]);return $ok;
}
function owned_application(int $id,int $companyId,bool $lock=false):?array {
    return one('SELECT a.*,j.title,j.company_id FROM applications a JOIN jobs j ON j.id=a.job_id WHERE a.id=? AND j.company_id=? AND a.withdrawn_at IS NULL'.($lock?' FOR UPDATE':''),[$id,$companyId]);
}
function event_public(int $id,string $stage,bool $visible=true):void {
    query('INSERT INTO application_events(application_id,stage,visible) VALUES(?,?,?)',[$id,$stage,$visible?1:0]);$eventId=(int)db()->lastInsertId();
    if($visible){
        query('UPDATE applications SET public_stage=? WHERE id=?',[$stage,$id]);
        $a=one('SELECT candidate_id,job_id FROM applications WHERE id=?',[$id]);
        if(!empty($a['candidate_id']))notice((int)$a['candidate_id'],'stage-'.$eventId.'-'.$id,'Atualização de candidatura',APP_STAGES[$stage]??'Candidatura atualizada','candidate');
    }
}
function view_job(int $id):void {
    if(empty($_SESSION['visit_seed']))$_SESSION['visit_seed']=bin2hex(random_bytes(24));
    $hash=hash('sha256',$_SESSION['visit_seed'].'|'.date('Y-m-d').'|'.$id);
    db()->beginTransaction();
    try{
        if(query('INSERT IGNORE INTO job_view_dedup(job_id,view_day,visitor_hash) VALUES(?,CURRENT_DATE(),?)',[$id,$hash])->rowCount()){
            query('INSERT INTO job_daily_views(job_id,view_day,views) VALUES(?,CURRENT_DATE(),1) ON DUPLICATE KEY UPDATE views=views+1',[$id]);
        }
        db()->commit();
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();error_log('Croata+ contagem de visita indisponível.');}
}
function private_pdf(string $path,string $name='curriculo.pdf',bool $inline=false):never {
    if(!preg_match('/^[a-f0-9]{48}\.pdf$/D',$path)||!is_file($file=storage().'/'.$path)){http_response_code(404);exit('Arquivo não localizado.');}
    session_write_close();header('Content-Type: application/pdf');header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.$name.'"');header('Content-Length: '.filesize($file));readfile($file);exit;
}
function duplicate_cv(string $path):string {
    if(!preg_match('/^[a-f0-9]{48}\.pdf$/D',$path)||!is_file($file=storage().'/'.$path))throw new InputError('Currículo salvo não encontrado.');
    $new=bin2hex(random_bytes(24)).'.pdf';validate_pdf_file($file);if(!copy($file,storage().'/'.$new))throw new InputError('Falha ao copiar currículo.');if(!chmod(storage().'/'.$new,0600)){discard_cv($new);throw new InputError('Não foi possível guardar o currículo.');}return $new;
}
function optimized_image(string $field,int $limit=1200):string {
    $f=$_FILES[$field]??null;
    if(!$f||!is_int($f['error'])||$f['error']!==UPLOAD_ERR_OK||$f['size']>3*1024*1024||!is_uploaded_file($f['tmp_name']))throw new InputError('Envie uma imagem PNG, JPEG ou WebP de até 3 MB.');
    $info=@getimagesize($f['tmp_name']);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$info[0]*$info[1]>12000000)throw new InputError('Imagem inválida ou dimensões muito grandes.');
    $im=@imagecreatefromstring(file_get_contents($f['tmp_name']));if(!$im)throw new InputError('Não foi possível ler a imagem.');
    $scale=min(1,$limit/max($info[0],$info[1]));$w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));$out=imagecreatetruecolor($w,$h);imagefill($out,0,0,imagecolorallocate($out,255,255,255));imagecopyresampled($out,$im,0,0,0,0,$w,$h,$info[0],$info[1]);
    ob_start();imagejpeg($out,null,85);$data=ob_get_clean();imagedestroy($out);imagedestroy($im);if(!$data)throw new InputError('Falha na imagem.');return $data;
}
function serve_media():never {
    $id=positive_id($_GET['id']??0);$kind=filter_value('kind');$u=actor();$data=null;
    if($kind==='candidate'&&$u&&$u['role']==='candidate'&&(int)$u['id']===$id){$data=one('SELECT photo image FROM candidate_profiles WHERE user_id=?',[$id]);}
    elseif($kind==='company'){$data=one("SELECT m.image FROM company_media m JOIN companies c ON c.id=m.company_id WHERE m.id=? AND (c.status='approved' OR c.user_id=?)",[$id,$u['id']??0]);}
    elseif(in_array($kind,['course','fair'],true)){
        $table=$kind==='course'?'courses':'fairs';$date=$kind==='course'?'deadline':'ends_at';
        $data=one("SELECT m.image FROM content_media m JOIN $table t ON t.id=m.record_id WHERE m.kind=? AND m.record_id=? AND (t.status='published' AND t.$date>=CURRENT_DATE() OR ?=1)",[$kind,$id,admin_has('content',$u)?1:0]);
    }
    if(empty($data['image'])){http_response_code(404);exit;}
    header('Content-Type: image/jpeg');header('Content-Length: '.strlen($data['image']));echo $data['image'];exit;
}
function csv_out(string $filename,array $head,iterable $rows):never {
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");
    $safe=static function($v){$v=(string)$v;return preg_match('/^\s*[=+@-]|^[\t\r\n]/',$v)?"'".$v:$v;};
    fputcsv($out,$head,';','"','');
    foreach($rows as $row)fputcsv($out,array_map($safe,array_values($row)),';','"','');
    fclose($out);exit;
}
function period_filter(int $default=30):array {
    $days=(int)(filter_value('days',3)?:$default);if(!in_array($days,[1,7,30,90,365],true))$days=$default;
    $to=date('Y-m-d');$from=date('Y-m-d',strtotime('-'.($days-1).' days'));
    if(filter_value('days')==='custom'){
        $f=filter_value('from',10);$t=filter_value('to',10);
        $a=DateTimeImmutable::createFromFormat('!Y-m-d',$f);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$t);
        if($a&&$b&&$a->format('Y-m-d')===$f&&$b->format('Y-m-d')===$t&&$a<=$b&&$t<=date('Y-m-d')&&$a->diff($b)->days<=366){$from=$f;$to=$t;}
    }
    return [$from,$to];
}
function notify_recruitment(array $a,string $title,string $body,string $key):void {
    if(!empty($a['candidate_id']))notice((int)$a['candidate_id'],$key,$title,$body,'candidate',(int)$a['id']);
}

function taxonomy(string $kind):array {
    static $cache=[];
    if(isset($cache[$kind]))return $cache[$kind];
    $base=match($kind){'categories'=>CATEGORIES,'contracts'=>CONTRACTS,'modes'=>MODES,'districts'=>[],default=>[]};
    if(!in_array($kind,['categories','contracts','modes','districts'],true))return [];
    return $cache[$kind]=array_values(array_unique(array_merge($base,array_column(all('SELECT label FROM portal_taxonomy WHERE kind=? ORDER BY label',[$kind]),'label'))));
}
function normalized_search(string $word):string {
    $word=mb_strtolower(trim($word));$word=preg_replace('/[\s-]+/u','',$word);
    return strtr($word,['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
}
function search_variants(string $word):array {
    $groups=[['ti','tecnologia','informatica','informática'],['dev','programador','programadora','desenvolvedor','desenvolvedora'],['frontend','front-end','front end'],['backend','back-end','back end'],['vendas','vendedor','vendedora','atendimento'],['logistica','logística','estoque','repositor'],['administrativo','administracao','administração'],['aprendiz','aprendizagem']];
    $norm=normalized_search($word);
    foreach($groups as $g)if(in_array($norm,array_map('normalized_search',$g),true))return array_values(array_unique(array_merge([$word],$g)));
    return [$word];
}
function search_suggestion(string $q):string {
    if(mb_strlen($q)<4||mb_strlen($q)>35||preg_match('/\s/u',$q))return '';
    $best='';$needle=normalized_search($q);$threshold=strlen($needle)>6?2:1;
    foreach(all("SELECT DISTINCT j.title FROM jobs j JOIN companies c ON c.id=j.company_id WHERE j.status='published' AND j.expires_at>=CURRENT_DATE() AND c.status='approved' LIMIT 120") as $r){
        foreach(preg_split('/[^\p{L}\p{N}]+/u',$r['title'],-1,PREG_SPLIT_NO_EMPTY) as $word){
            $distance=levenshtein($needle,normalized_search($word));if($distance>0&&$distance<=$threshold){$threshold=$distance-1;$best=$word;}
        }
    }
    return $best;
}
