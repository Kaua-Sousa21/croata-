<?php
const REPORT_REASONS=['Cobrança para participar','Possível anúncio falso','Vaga inadequada ou insegura','Discriminação','Dados incorretos','Outro'];
const REPORT_STAGES=['new'=>'Nova','review'=>'Em análise','resolved'=>'Resolvida','dismissed'=>'Arquivada'];
const CONTENT_STAGES=['draft'=>'Rascunho','published'=>'Publicado','closed'=>'Encerrado'];

function checked_url(string $url,bool $required=false):string {
    if($url===''&&!$required)return '';
    $p=parse_url($url);
    if(!filter_var($url,FILTER_VALIDATE_URL)||!is_array($p)||!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass']))throw new InputError('Informe um endereço web válido.');
    return $url;
}
function public_base():string {
    global $config;
    $url=rtrim(trim((string)($config['public_base_url']??'')),'/');
    if($url===''||str_contains($url,'seudominio.com.br')||str_contains($url,'?')||str_contains($url,'#')||!str_starts_with($url,'https://'))return '';
    try{return checked_url($url,true);}catch(InputError){return '';}
}
function public_link(string $page,array $params=[]):string {
    $base=public_base();return $base?$base.'/'.href($page,$params):'';
}
function whatsapp_channel():string {
    global $config;
    $url=trim((string)($config['whatsapp_channel_url']??''));
    return preg_match('~^https://(?:www\.)?whatsapp\.com/channel/[A-Za-z0-9_-]+/?$~D',$url)?$url:'';
}
function reset_enabled():bool {
    return portal_mail_ready()&&public_base()!=='';
}
function strict_date(string $field,bool $required=true):?string {
    $s=text_input($field,10,$required);if(!$s)return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
    if(!$d||$d->format('Y-m-d')!==$s)throw new InputError('Informe datas válidas.');
    return $s;
}
function logo_exists(int $id):bool {return (bool)one('SELECT company_id FROM company_logos WHERE company_id=?',[$id]);}
function company_avatar(string $name,int $id,bool $large=false):void {
    $has=logo_exists($id);
    echo '<div class="avatar'.($large?' large':'').($has?' logo-avatar':'').'">';
    if($has)echo '<img src="'.e(href('logo',['id'=>$id])).'" alt="'.e('Logo de '.$name).'" loading="lazy" width="320" height="320">';
    else echo e(initials($name));
    echo '</div>';
}
function serve_logo():never {
    $id=positive_id($_GET['id']??0);
    $row=one('SELECT l.png,c.status,c.user_id FROM company_logos l JOIN companies c ON c.id=l.company_id WHERE c.id=?',[$id]);
    if(!$row){http_response_code(404);exit;}
    if($row['status']!=='approved'){$u=actor();if(!$u||($u['role']!=='admin'&&(int)$u['id']!==(int)$row['user_id'])){http_response_code(404);exit;}}
    header('Content-Type: image/png');header('Content-Length: '.strlen($row['png']));echo $row['png'];exit;
}
function uploaded_logo():string {
    $f=$_FILES['logo']??null;
    if(!$f || $f['error']!==UPLOAD_ERR_OK || $f['size']<5 || $f['size']>2*1024*1024 || !is_uploaded_file($f['tmp_name']))throw new InputError('Envie uma imagem PNG, JPEG ou WebP de até 2 MB.');
    if(!extension_loaded('gd'))throw new InputError('O servidor precisa da extensão GD para processar logotipos.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $size=@getimagesize($f['tmp_name']);
    if(!in_array($mime,['image/png','image/jpeg','image/webp'],true)||!$size||$size[0]<1||$size[1]<1||$size[0]>3000||$size[1]>3000||$size[0]*$size[1]>4000000)throw new InputError('Imagem inválida ou grande demais (até 4 megapixels).');
    $im=@imagecreatefromstring(file_get_contents($f['tmp_name']));
    if(!$im)throw new InputError('Não foi possível ler a imagem.');
    $canvas=imagecreatetruecolor(320,320);imagealphablending($canvas,false);imagesavealpha($canvas,true);
    imagefill($canvas,0,0,imagecolorallocatealpha($canvas,255,255,255,127));
    $scale=min(320/imagesx($im),320/imagesy($im));$w=max(1,(int)round(imagesx($im)*$scale));$h=max(1,(int)round(imagesy($im)*$scale));
    imagecopyresampled($canvas,$im,(int)((320-$w)/2),(int)((320-$h)/2),0,0,$w,$h,imagesx($im),imagesy($im));
    ob_start();imagepng($canvas);$png=ob_get_clean();imagedestroy($im);imagedestroy($canvas);
    if(!$png)throw new InputError('Falha no processamento da imagem.');
    return $png;
}
function extras_post(string $action):void {
    global $config;
    switch($action){
        case 'forgot':
            throttle('forgot',4,30);$email=email_input();
            if(!reset_enabled())throw new InputError('Recuperação por e-mail indisponível. Entre em contato com a administração.');
            $feedback='Se o e-mail estiver cadastrado, você receberá as instruções de recuperação. Confira também a caixa de spam.';
            // Limita abuso por endereço, inclusive quando não há uma conta.
            try{throttle('forgot-address',3,30,$email);}catch(InputError $ignored){flash($feedback);go('forgot');}
            $u=one('SELECT id,email FROM users WHERE email=? AND disabled_at IS NULL',[$email]);
            if($u){
                $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
                db()->beginTransaction();
                try{
                    // A ordem dos locks é a mesma de redefinição e alteração de senha.
                    query('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);
                    query('DELETE FROM password_resets WHERE user_id=? AND expires_at<NOW()',[$u['id']]);
                    query('INSERT INTO password_resets(token_hash,user_id,expires_at) VALUES(?,?,DATE_ADD(NOW(), INTERVAL 30 MINUTE))',[$hash,$u['id']]);
                    db()->commit();
                }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
                $link=public_link('reset',['token'=>$token]);
                $body="Olá!\n\nRecebemos uma solicitação para redefinir a senha da sua conta Croatá+.\nAbra este link em até 30 minutos:\n".$link."\n\nSe você não solicitou a alteração, ignore este e-mail. A sua senha atual permanece válida.\n\nEquipe Croatá+ | Kzora Labs";
                if(!portal_send_mail($u['email'],'Redefina sua senha - Croatá+',$body)){
                    query('DELETE FROM password_resets WHERE token_hash=?',[$hash]);
                    error_log('Croata+: envio de recuperacao nao aceito.');
                }
            }
            flash($feedback);go('forgot');
        case 'reset':
            throttle('reset',8,30);
            $token=$_SESSION['reset_token']??'';
            if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InputError('Link inválido ou expirado.');
            $pass=new_password_input('password',12);
            if($pass!==new_password_input('confirm_password',12))throw new InputError('As senhas precisam ser iguais.');
            $hash=hash('sha256',$token);
            $candidate=one('SELECT user_id FROM password_resets WHERE token_hash=? AND expires_at>=NOW()',[$hash]);
            if(!$candidate)throw new InputError('Link inválido ou expirado. Solicite outro.');
            db()->beginTransaction();
            try{
                $user=one('SELECT id FROM users WHERE id=? FOR UPDATE',[$candidate['user_id']]);
                $reset=one('SELECT user_id FROM password_resets WHERE token_hash=? AND user_id=? AND expires_at>=NOW() FOR UPDATE',[$hash,$candidate['user_id']]);
                if(!$user||!$reset)throw new InputError('Link inválido ou expirado. Solicite outro.');
                query('UPDATE users SET password_hash=?,auth_version=auth_version+1,email_verified_at=COALESCE(email_verified_at,NOW()) WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),$user['id']]);
                query('DELETE FROM password_resets WHERE user_id=?',[$user['id']]);
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            $_SESSION=[];session_regenerate_id(true);flash('Senha redefinida. Entre com a nova senha.');go('login');
        case 'test_mail':
            $admin=require_role('admin');throttle('test-mail',3,30);
            if(!portal_mail_ready())throw new InputError('Configure o transporte de e-mail no config.php antes de testar.');
            $ok=portal_send_mail($admin['email'],'Teste de e-mail - Croatá+',"Este é um teste do envio de e-mails da plataforma Croatá+. Se recebeu esta mensagem, o envio chegou à sua caixa de e-mail.");
            flash($ok?'O servidor aceitou o envio de teste. Confira a caixa de entrada e o spam.':'Não foi possível enviar. Confira o transporte e o log da hospedagem.',$ok?'success':'error');go('settings');
        case 'upload_logo':
            $c=company();if($c['status']==='suspended')throw new InputError('Empresa suspensa.');
            $png=uploaded_logo();
            query('INSERT INTO company_logos(company_id,png) VALUES(?,?) ON DUPLICATE KEY UPDATE png=VALUES(png)',[$c['id'],$png]);
            flash('Logotipo atualizado.');go('profile');
        case 'remove_logo':
            $c=company();query('DELETE FROM company_logos WHERE company_id=?',[$c['id']]);flash('Logotipo removido.');go('profile');
        case 'report':
            throttle('report',5,30);$id=positive_id($_POST['id']??0);
            if(!public_job($id)||!empty($_POST['address_extra']))throw new InputError('Vaga indisponível.');
            query('INSERT INTO reports(job_id,reason,details) VALUES(?,?,?)',[$id,choice('reason',REPORT_REASONS),text_input('details',1500,false)]);admin_notice('report-'.db()->lastInsertId(),'Nova denúncia','Há uma denúncia para análise.','reports_moderation');
            flash('Denúncia enviada à administração. Obrigado por ajudar a manter o portal confiável.');go('job',['id'=>$id]);
        case 'review_report':
            require_role('admin');$id=positive_id($_POST['id']??0);
            $r=one('SELECT id,job_id FROM reports WHERE id=?',[$id]);if(!$r)throw new InputError('Denúncia não localizada.');
            $status=choice('status',array_keys(REPORT_STAGES));$note=text_input('note',255,false);
            db()->beginTransaction();
            try{
                query('UPDATE reports SET status=?,admin_note=? WHERE id=?',[$status,$note,$id]);audit('report_review','report',$id,$status);
                if(!empty($_POST['close_job'])){admin_require('jobs');query("UPDATE jobs SET status='closed',review_note=? WHERE id=?",['Encerrada pela moderação após denúncia.',$r['job_id']]);job_history((int)$r['job_id'],'closed','Encerrada após denúncia.');}
                db()->commit();
            }catch(Throwable $ex){db()->rollBack();throw $ex;}
            flash('Denúncia atualizada.');go('manage_extras',['tab'=>'reports']);
        case 'save_course':
            require_role('admin');$id=positive_id($_POST['id']??0);$start=strict_date('starts_at',false);$end=strict_date('deadline');
            $status=choice('status',array_keys(CONTENT_STAGES));
            if($start && $end>$start)throw new InputError('O prazo de inscrição deve ser anterior ou igual ao início.');
            if($status==='published'&&$end<date('Y-m-d'))throw new InputError('O prazo de inscrição já passou.');
            $v=[text_input('title'),text_input('provider'),text_input('location',100),choice('modality',taxonomy('modes')),text_input('cost',100),text_input('description',6000),checked_url(text_input('url',500,false)),$start,$end,$status];
            $hours=text_input('hours',5,false);$h=$hours===''?null:positive_id($hours);if($hours!==''&&(!$h||$h>10000))throw new InputError('Carga horária inválida.');$v=array_merge($v,[optional_choice('category',taxonomy('categories')),$h,empty($_POST['certificate'])?0:1,empty($_POST['free_course'])?0:1]);
            if($id)query('UPDATE courses SET title=?,provider=?,location=?,modality=?,cost=?,description=?,url=?,starts_at=?,deadline=?,status=?,category=?,hours=?,certificate=?,free_course=? WHERE id=?',array_merge($v,[$id]));
            else{query('INSERT INTO courses(title,provider,location,modality,cost,description,url,starts_at,deadline,status,category,hours,certificate,free_course) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',$v);$id=(int)db()->lastInsertId();}
            audit('course_save','course',$id,$status);if($status==='published')query("INSERT IGNORE INTO portal_notifications(user_id,event_key,title,body,route,record_id) SELECT user_id,?,?,'Novo curso disponível.','course',? FROM candidate_profiles WHERE alert_jobs=1 AND (alert_category='' OR alert_category=?)",['course-'.$id,$v[0],$id,$v[10]]);
            flash('Curso salvo.');go('manage_extras',['tab'=>'courses','edit'=>$id]);
        case 'save_fair':
            require_role('admin');$id=positive_id($_POST['id']??0);$start=strict_date('starts_at');$end=strict_date('ends_at');
            $status=choice('status',array_keys(CONTENT_STAGES));if($end<$start||($status==='published'&&$end<date('Y-m-d')))throw new InputError('Período da feira inválido.');
            $v=[text_input('title'),text_input('description',6000),text_input('location',100),$start,$end,$status,text_input('schedule',3000,false),text_input('guidance',2000,false),checked_url(text_input('map_url',500,false))];
            $raw=$_POST['jobs']??[];if(!is_array($raw)||count($raw)>200)throw new InputError('Selecione até 200 vagas.');
            $ids=array_values(array_unique(array_filter(array_map('positive_id',$raw))));
            foreach($ids as $jid)if(!public_job($jid))throw new InputError('Selecione apenas vagas publicadas e ativas.');
            db()->beginTransaction();
            try{
                if($id){if(!one('SELECT id FROM fairs WHERE id=? FOR UPDATE',[$id]))throw new InputError('Feira não localizada.');query('UPDATE fairs SET title=?,description=?,location=?,starts_at=?,ends_at=?,status=?,schedule=?,guidance=?,map_url=? WHERE id=?',array_merge($v,[$id]));}
                else{query('INSERT INTO fairs(title,description,location,starts_at,ends_at,status,schedule,guidance,map_url) VALUES(?,?,?,?,?,?,?,?,?)',$v);$id=(int)db()->lastInsertId();}
                query('DELETE FROM fair_jobs WHERE fair_id=?',[$id]);
                foreach($ids as $jid)query('INSERT INTO fair_jobs(fair_id,job_id) VALUES(?,?)',[$id,$jid]);audit('fair_save','fair',$id,$status);if($status==='published')query("INSERT IGNORE INTO portal_notifications(user_id,event_key,title,body,route,record_id) SELECT user_id,?,?,'Nova feira divulgada.','fair',? FROM candidate_profiles WHERE alert_jobs=1",['fair-'.$id,$v[0],$id]);
                db()->commit();
            }catch(Throwable $ex){db()->rollBack();throw $ex;}
            flash('Feira salva.');go('manage_extras',['tab'=>'fairs','edit'=>$id]);
        case 'close_content':
            require_role('admin');$type=choice('kind',['courses','fairs']);$id=positive_id($_POST['id']??0);
            query("UPDATE $type SET status='closed' WHERE id=?",[$id]);flash('Publicação encerrada.');go('manage_extras',['tab'=>$type]);
        case 'mark_wa':
            $u=require_role('admin');$id=positive_id($_POST['id']??0);
            if(!public_job($id)||!whatsapp_channel()||!public_base())throw new InputError('Configure o canal e a URL pública ou selecione uma vaga ativa.');
            query('INSERT INTO wa_posts(job_id,admin_id) VALUES(?,?) ON DUPLICATE KEY UPDATE published_at=CURRENT_TIMESTAMP,admin_id=VALUES(admin_id)',[$id,$u['id']]);
            flash('Registro de divulgação atualizado.');go('manage_extras',['tab'=>'whatsapp']);
        default:throw new InputError('Ação inválida.');
    }
}

function chart_months(?int $companyId=null):array {
    $start=(new DateTimeImmutable('first day of this month'))->modify('-5 months');
    $join=$companyId?' JOIN jobs j ON j.id=a.job_id ':'';
    $params=[$start->format('Y-m-d')];
    $where=$companyId?' AND j.company_id=?':'';if($companyId)$params[]=$companyId;
    $rows=all("SELECT DATE_FORMAT(a.created_at,'%Y-%m') month_key,COUNT(*) total,SUM(a.status='selected' AND a.withdrawn_at IS NULL) selected FROM applications a $join WHERE a.created_at>=? $where GROUP BY month_key",$params);
    $map=array_column($rows,null,'month_key');$result=[];
    $names=['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'];
    for($i=0;$i<6;$i++){$d=$start->modify("+$i months");$r=$map[$d->format('Y-m')]??[];$result[]=['label'=>$names[(int)$d->format('n')-1].'/'.$d->format('y'),'total'=>(int)($r['total']??0),'selected'=>(int)($r['selected']??0)];}
    return $result;
}
function charts(?int $id=null):void {
    $rows=chart_months($id);$max=max(1,max(array_column($rows,'total')));
    ?><section class="panel chart-panel"><h2>Processo seletivo nos últimos 6 meses</h2><p class="muted tiny">Candidaturas recebidas por mês e quantas estão atualmente marcadas como selecionadas.</p><div class="chart-legend"><span><i></i> Candidaturas</span><span><i class="selected-bar"></i> Selecionadas</span></div>
    <?php foreach($rows as $r):?><div class="chart-row"><strong><?=e($r['label'])?></strong><div><meter class="total-meter" min="0" max="<?=$max?>" value="<?=$r['total']?>" aria-label="Candidaturas"></meter><meter class="selected-meter" min="0" max="<?=$max?>" value="<?=$r['selected']?>" aria-label="Selecionadas"></meter></div><span><?=$r['total']?> / <?=$r['selected']?></span></div><?php endforeach;?></section><?php
}
