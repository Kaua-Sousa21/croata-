<?php
function handle_post():void {
    global $config;
    assert_csrf();
    $action=is_string($_POST['action']??null)?$_POST['action']:'';
    guard_admin_action($action);
    if(commercial_post($action))return;
    if(platform_post($action))return;
    switch($action){
        case 'login':
            throttle('login',10,15);
            $email=email_input();$pass=text_input('password',200);
            $user=one('SELECT * FROM users WHERE email=?',[$email]);
            if(!$user || !password_verify($pass,$user['password_hash']))throw new InputError('E-mail ou senha incorretos.');
            begin_login($user);
        case 'register':
            if(actor())throw new InputError('Saia da conta antes de efetuar um cadastro público. A administração pode usar convites.');
            throttle('register',5,30);
            $email=email_input();$pass=new_password_input('password',10);
            if(empty($_POST['rules']))throw new InputError('Aceite as regras da plataforma.');
            $name=text_input('name');$business=text_input('business');$sector=text_input('sector',80);$phone=phone_input();$location=text_input('location',100);
            if(one('SELECT id FROM users WHERE email=?',[$email]))throw new InputError('Este e-mail já está cadastrado.');
            db()->beginTransaction();
            try{
                query("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'company')",[$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);
                $id=(int)db()->lastInsertId();
                query('INSERT INTO companies(user_id,name,sector,phone,location) VALUES(?,?,?,?,?)',[$id,$business,$sector,$phone,$location]);
                db()->commit();
            }catch(Throwable $ex){db()->rollBack();if($ex instanceof PDOException && $ex->getCode()==='23000')throw new InputError('Não foi possível cadastrar esse e-mail.');throw $ex;}
            admin_notice('company-register-'.$id,'Nova empresa','Cadastro de empresa aguardando análise.','companies');
            log_in(['id'=>$id]);try{send_verify(['id'=>$id,'email'=>$email]);}catch(Throwable $ignored){}flash('Cadastro recebido! Aguarde a aprovação da equipe.');go('dashboard');
        case 'logout':
            $_SESSION=[];session_regenerate_id(true);go();
        case 'save_profile':
            $c=company();if($c['status']==='suspended')throw new InputError('Cadastro suspenso.');
            $website=text_input('website',255,false);
            if($website && (!filter_var($website,FILTER_VALIDATE_URL)||!in_array(parse_url($website,PHP_URL_SCHEME),['http','https'],true)))throw new InputError('Informe uma URL válida com http ou https.');
            // Identidade da empresa não pode ser alterada após aprovação sem nova revisão.
            query('UPDATE companies SET description=?,website=?,phone=?,history=?,culture=?,general_benefits=?,social_url=? WHERE id=?',[text_input('description',3000,false),$website,phone_input(),text_input('history',2500,false),text_input('culture',2000,false),text_input('general_benefits',1500,false),checked_url(text_input('social_url',255,false)),$c['id']]);
            flash('Perfil atualizado.');go('profile');
        case 'save_job':
            $c=company();if($c['status']==='suspended')throw new InputError('Cadastro suspenso.');
            $id=positive_id($_POST['id']??0);
            $draft=($_POST['intent']??'')==='draft';
            if($draft){
                $date=text_input('expires_at',10,false);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
                if(!$d||$d->format('Y-m-d')!==$date)$date=date('Y-m-d');
                $v=[text_input('title'),optional_choice('category',taxonomy('categories')),optional_choice('contract_type',taxonomy('contracts')),optional_choice('work_mode',taxonomy('modes')),text_input('location',100,false),text_input('salary',100,false),text_input('description',6000,false),text_input('requirements',4000,false),text_input('benefits',3000,false),$date];
            }else{$v=job_values();}
            $v=array_merge($v,job_extended(),[text_input('schedule',100,false),text_input('desired',2000,false),text_input('accessibility',500,false),text_input('questions',1000,false),$draft?'draft':'pending']);
            db()->beginTransaction();
            try{
                if($id){
                    if(!one('SELECT id FROM jobs WHERE id=? AND company_id=? FOR UPDATE',[$id,$c['id']]))throw new InputError('Vaga não localizada.');
                    query("UPDATE jobs SET title=?,category=?,contract_type=?,work_mode=?,location=?,salary=?,description=?,requirements=?,benefits=?,expires_at=?,district=?,education=?,experience_level=?,first_job=?,pcd=?,openings=?,work_hours=?,salary_min=?,salary_max=?,schedule=?,desired=?,accessibility=?,questions=?,status=?,review_note=NULL WHERE id=? AND company_id=?",array_merge($v,[$id,$c['id']]));
                }else{
                    query('INSERT INTO jobs (title,category,contract_type,work_mode,location,salary,description,requirements,benefits,expires_at,district,education,experience_level,first_job,pcd,openings,work_hours,salary_min,salary_max,schedule,desired,accessibility,questions,status,company_id) VALUES ('.implode(',',array_fill(0,25,'?')).')',array_merge($v,[$c['id']]));
                    $id=(int)db()->lastInsertId();
                }
                job_history($id,$draft?'draft':'submitted');if(!$draft)admin_notice('job-submit-'.$id.'-'.bin2hex(random_bytes(5)),'Vaga para análise','Uma vaga foi enviada para moderação.','jobs');db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash($draft?'Rascunho salvo. Não está público.':'Vaga enviada para análise. Ela ficará pública após aprovação.');go('dashboard');
        case 'duplicate_job':
            $c=company();if($c['status']==='suspended')throw new InputError('Cadastro suspenso.');
            $id=positive_id($_POST['id']??0);
            db()->beginTransaction();
            try{
                $cols='title,category,contract_type,work_mode,location,salary,description,requirements,benefits,expires_at,district,education,experience_level,first_job,pcd,openings,work_hours,salary_min,salary_max,schedule,desired,accessibility,questions,company_id';
                $insert=query("INSERT INTO jobs ($cols,status) SELECT $cols,'draft' FROM jobs WHERE id=? AND company_id=?",[$id,$c['id']]);
                if(!$insert->rowCount())throw new InputError('Vaga não localizada.');
                $new=(int)db()->lastInsertId();job_history($new,'duplicated');db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash('Cópia criada como rascunho. Revise o prazo antes de enviar.');go('edit_job',['id'=>$new]);
        case 'close_job':
        case 'pause_job':
        case 'archive_job':
            $c=company();$id=positive_id($_POST['id']??0);
            if($c['status']==='suspended')throw new InputError('Cadastro suspenso.');
            $next=['close_job'=>'closed','pause_job'=>'paused','archive_job'=>'archived'][$action];
            db()->beginTransaction();
            try{
                $job=one('SELECT status FROM jobs WHERE id=? AND company_id=? FOR UPDATE',[$id,$c['id']]);
                if(!$job||($next==='paused'&&$job['status']!=='published'))throw new InputError('Ação indisponível para esta vaga.');
                query('UPDATE jobs SET status=? WHERE id=? AND company_id=?',[$next,$id,$c['id']]);
                job_history($id,$next);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash('Situação atualizada. Para publicar novamente, edite e envie para aprovação.');go('dashboard');
        case 'apply':
            persist_application();
        case 'stage':
            $c=approved_company();$id=positive_id($_POST['id']??0);$stage=choice('status',array_keys(APP_STAGES));
            db()->beginTransaction();
            try{
                $a=one('SELECT a.id,a.status,a.withdrawn_at,j.id job_id FROM applications a JOIN jobs j ON j.id=a.job_id WHERE a.id=? AND j.company_id=? FOR UPDATE',[$id,$c['id']]);
                if(!$a||$a['withdrawn_at'])throw new InputError('Candidatura indisponível.');
                if($a['status']!==$stage){query("UPDATE applications SET status=?,hired_at=IF(?='selected',hired_at,NULL) WHERE id=?",[$stage,$stage,$id]);event_public($id,$stage,!empty($_POST['visible']));}
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash('Etapa atualizada.');if(!empty($_POST['return_application']))go('application',['id'=>$id]);if(!empty($_POST['return_recruitment']))go('recruitment',['id'=>positive_id($_GET['id']??0),'q'=>filter_value('q'),'stage'=>filter_value('stage'),'view'=>filter_value('view'),'order'=>filter_value('order'),'n'=>positive_id($_GET['n']??1)?:1]);go('candidates',['id'=>$a['job_id']]);
        case 'track':
            throttle('track',12,15);$code=strtolower(text_input('code',48));
            if(!tracking_lookup($code))throw new InputError('Código inválido ou candidatura indisponível.');
            $_SESSION['tracking_code']=$code;go('track');
        case 'withdraw':
            throttle('track',12,15);$code=strtolower(text_input('code',48));$a=tracking_lookup($code);
            if(!$a)throw new InputError('Código inválido ou candidatura indisponível.');
            db()->beginTransaction();
            try{
                $row=one('SELECT cv_path,withdrawn_at FROM applications WHERE id=? AND tracking_hash=? FOR UPDATE',[$a['id'],hash('sha256',$code)]);
                if(!$row)throw new InputError('Candidatura indisponível.');
                if(!$row['withdrawn_at']){
                    query('UPDATE applications SET withdrawn_at=NOW(),cv_path=NULL WHERE id=?',[$a['id']]);event_public((int)$a['id'],'withdrawn');query('DELETE FROM recruitment_interviews WHERE application_id=?',[$a['id']]);query('DELETE FROM recruitment_notes WHERE application_id=?',[$a['id']]);
                }
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            discard_cv($row['cv_path']??null);$_SESSION['tracking_code']=$code;flash('Candidatura retirada.');go('track');
        case 'admin_company':
            require_role('admin');throttle('admin-company',10,30);
            if(!reset_enabled())throw new InputError('Configure o envio de e-mails antes de cadastrar por convite.');
            if(empty($_POST['rules']))throw new InputError('Confirme a autorização da empresa.');
            $email=email_input();$name=text_input('name');$business=text_input('business');$sector=text_input('sector',80);$phone=phone_input();$location=text_input('location',100);
            if(one('SELECT id FROM users WHERE email=?',[$email]))throw new InputError('E-mail já cadastrado.');
            $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
            db()->beginTransaction();
            try{
                query("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'company')",[$name,$email,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
                $id=(int)db()->lastInsertId();
                query('INSERT INTO companies(user_id,name,sector,phone,location) VALUES(?,?,?,?,?)',[$id,$business,$sector,$phone,$location]);
                query('INSERT INTO password_resets(token_hash,user_id,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))',[$hash,$id]);
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();if($ex instanceof PDOException&&$ex->getCode()==='23000')throw new InputError('E-mail já cadastrado.');throw $ex;}
            try{$sent=portal_send_mail($email,'Convite Croatá+',"Uma conta empresarial foi cadastrada com sua autorização. Defina sua própria senha em até 30 minutos: ".public_link('reset',['token'=>$token])." Se não esperava este convite, ignore.");}catch(Throwable $ex){$sent=false;error_log('Croata+: erro no envio de convite.');}
            if(!$sent)query('DELETE FROM password_resets WHERE token_hash=?',[$hash]);
            flash($sent?'Empresa cadastrada em análise. Convite aceito pelo servidor de e-mail.':'Empresa cadastrada em análise, mas o e-mail não foi enviado. O responsável pode solicitar recuperação de senha.',$sent?'success':'error');
            go('admin',['tab'=>'companies']);
        case 'delete_application':
            $c=approved_company();$id=positive_id($_POST['id']??0);
            $a=one('SELECT a.* FROM applications a JOIN jobs j ON j.id=a.job_id WHERE a.id=? AND j.company_id=?',[$id,$c['id']]);
            if($a){query('DELETE FROM applications WHERE id=?',[$a['id']]);discard_cv($a['cv_path']);}
            flash('Candidatura excluída.');go('candidates',['id'=>positive_id($_POST['job_id']??0)]);
        case 'review_company':
            require_role('admin');$id=positive_id($_POST['id']??0);$status=choice('status',['approved','suspended','pending']);$reason=text_input('reason',255,false);
            query("UPDATE companies SET status=?,verified_at=IF(?='approved',verified_at,NULL),review_note=? WHERE id=?",[$status,$status,$reason,$id]);audit('company_review','company',$id,$status);company_notice($id,'company-review-'.bin2hex(random_bytes(6)),'Situação da empresa',COMPANY_STAGES[$status]);flash('Situação da empresa atualizada.');go('admin',['tab'=>'companies']);
        case 'review_job':
            require_role('admin');$id=positive_id($_POST['id']??0);$status=choice('status',['published','rejected','closed','paused','archived']);$note=text_input('note',255,false);$reason=optional_choice('reason',REJECTION_REASONS);if($reason)$note=mb_substr($reason.($note?' — '.$note:''),0,255);
            if($status==='rejected' && !$note)throw new InputError('Informe o motivo da recusa.');
            db()->beginTransaction();
            try{
                if($status==='published'){
                    $j=one("SELECT j.id FROM jobs j JOIN companies c ON c.id=j.company_id WHERE j.id=? AND j.expires_at>=CURRENT_DATE() AND j.status='pending' AND c.status='approved' FOR UPDATE",[$id]);
                    if(!$j)throw new InputError('A vaga precisa estar em análise, dentro do prazo e vinculada a uma empresa aprovada.');
                }
                $current=one('SELECT status FROM jobs WHERE id=? FOR UPDATE',[$id]);if(!$current||in_array($current['status'],['draft'],true))throw new InputError('Vaga indisponível para moderação.');
                query("UPDATE jobs SET status=?,review_note=?,publication_source=IF(?='published' AND published_at IS NULL,'approval',publication_source),published_at=IF(?='published',COALESCE(published_at,NOW()),published_at) WHERE id=?",[$status,$note,$status,$status,$id]);
                job_history($id,$status,$note);
                if($status==='published'){push_enqueue($id);job_alerts($id);}
                $owner=one('SELECT company_id FROM jobs WHERE id=?',[$id]);company_notice((int)$owner['company_id'],'job-review-'.$id.'-'.bin2hex(random_bytes(5)),'Situação da vaga',JOB_STAGES[$status],'dashboard');audit('job_review','job',$id,$status);
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash($status==='published'?'Vaga publicada. Alertas dos inscritos encaminhados para a fila de notificações.':'Vaga moderada.');go('admin',['tab'=>'jobs']);
        case 'purge':
            require_role('admin');$days=max(30,min(365,(int)($config['privacy_days']??180)));
            $old=all("SELECT id,cv_path FROM applications WHERE created_at<DATE_SUB(NOW(),INTERVAL $days DAY)");
            foreach($old as $a){query('DELETE FROM applications WHERE id=?',[$a['id']]);discard_cv($a['cv_path']);}
            query('DELETE FROM rate_limits WHERE expires_at<NOW()');
            query('DELETE FROM password_resets WHERE expires_at<NOW()');query('DELETE FROM email_verifications WHERE expires_at<NOW()');query('DELETE FROM job_view_dedup WHERE view_day<DATE_SUB(CURRENT_DATE(),INTERVAL 2 DAY)');query("DELETE FROM portal_notifications WHERE created_at<DATE_SUB(NOW(),INTERVAL $days DAY)");
            query("DELETE FROM reports WHERE status IN ('resolved','dismissed') AND created_at<DATE_SUB(NOW(),INTERVAL $days DAY)");
            flash(count($old).' candidaturas antigas removidas.');go('admin',['tab'=>'privacy']);
        case 'password':
            $u=actor();if(!$u)go('login');
            $current=text_input('current',200);$new=new_password_input('password',10);
            db()->beginTransaction();
            try{
                $user=one('SELECT password_hash,auth_version FROM users WHERE id=? FOR UPDATE',[$u['id']]);
                if(!$user||!password_verify($current,$user['password_hash']))throw new InputError('Senha atual incorreta.');
                query('UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$u['id']]);
                query('DELETE FROM password_resets WHERE user_id=?',[$u['id']]);
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            $_SESSION['auth_version']=(int)$user['auth_version']+1;session_regenerate_id(true);flash('Senha atualizada.');go('settings');
        default:extras_post($action);
    }
}
function download_cv():never {
    $c=approved_company();$a=one('SELECT a.id,a.cv_path FROM applications a JOIN jobs j ON j.id=a.job_id WHERE a.id=? AND j.company_id=? AND a.withdrawn_at IS NULL',[positive_id($_GET['id']??0),$c['id']]);
    if(!$a || !$a['cv_path'] || !preg_match('/^[a-f0-9]{48}\.pdf$/D',$a['cv_path'])){http_response_code(404);exit('Currículo não localizado.');}
    $path=storage().'/'.$a['cv_path'];if(!is_file($path)){http_response_code(404);exit('Currículo não localizado.');}
    db()->beginTransaction();try{$record=owned_application((int)$a['id'],(int)$c['id'],true);if(!$record)throw new InputError('Candidatura indisponível.');if(!$record['cv_viewed_at']){query('UPDATE applications SET cv_viewed_at=NOW() WHERE id=?',[$a['id']]);if($record['status']==='new'){query("UPDATE applications SET status='viewed' WHERE id=?",[$a['id']]);event_public((int)$a['id'],'viewed');}else application_event((int)$a['id'],'viewed');}db()->commit();}catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}private_pdf($a['cv_path'],'curriculo.pdf',($_GET['view']??'')==='1');
}
