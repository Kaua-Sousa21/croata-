<?php
function platform_post(string $action):bool {
    switch($action){
        case 'verification_request':verification_request();
        case 'verification_review':verification_review();
        case 'candidate_register':
            if(actor())throw new InputError('Saia da conta antes de cadastrar outra.');
            throttle('candidate-register',5,30);$email=email_input();$name=text_input('name');$pw=new_password_input('password',12);
            if(empty($_POST['rules']))throw new InputError('Confirme a política de privacidade.');
            if(one('SELECT id FROM users WHERE email=?',[$email]))throw new InputError('Não foi possível criar a conta; tente entrar ou recuperar a senha.');
            db()->beginTransaction();
            try{
                query("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'candidate')",[$name,$email,password_hash($pw,PASSWORD_DEFAULT)]);
                $id=(int)db()->lastInsertId();query('INSERT INTO candidate_profiles(user_id) VALUES(?)',[$id]);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();if($ex instanceof PDOException&&$ex->getCode()==='23000')throw new InputError('Não foi possível criar a conta.');throw $ex;}
            log_in(['id'=>$id]);$sent=send_verify(['id'=>$id,'email'=>$email]);
            flash($sent?'Conta criada. Confira seu e-mail para confirmar o endereço.':'Conta criada. O envio de confirmação depende da configuração de e-mail.');go('candidate');
        case 'verify_send':
            $u=actor();if(!$u)go('login');
            if(!$u['email_verified_at']){$sent=send_verify($u);flash($sent?'Solicitação de envio aceita. Confira sua caixa de e-mail.':'E-mail indisponível. Tente novamente mais tarde.',$sent?'success':'warning');}
            go(panel_route($u));
        case 'verify_confirm':
            throttle('verify-confirm',8,15);$token=$_SESSION['verify_token']??'';
            if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InputError('Link inválido.');
            db()->beginTransaction();
            try{
                $v=one('SELECT user_id FROM email_verifications WHERE token_hash=? AND expires_at>=NOW() FOR UPDATE',[hash('sha256',$token)]);
                if(!$v)throw new InputError('Link inválido ou expirado.');
                query('UPDATE users SET email_verified_at=COALESCE(email_verified_at,NOW()) WHERE id=?',[$v['user_id']]);query('DELETE FROM email_verifications WHERE user_id=?',[$v['user_id']]);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            unset($_SESSION['verify_token']);flash('E-mail confirmado.');go('login');
        case 'candidate_save':
            $u=candidate_user();$phone=text_input('phone',30,false)!==''?phone_input():'';
            query('UPDATE candidate_profiles SET phone=?,city=?,objective=?,experience=?,education=?,training=?,skills=?,languages=?,interest=?,availability=? WHERE user_id=?',[$phone,text_input('city',100,false),text_input('objective',500,false),text_input('experience',3000,false),text_input('education',2000,false),text_input('training',2000,false),text_input('skills',1000,false),text_input('languages',500,false),optional_choice('interest',taxonomy('categories')),optional_choice('availability',AVAILABILITIES),$u['id']]);
            flash('Perfil salvo.');go('candidate',['tab'=>'profile']);
        case 'candidate_cv':
            $u=candidate_user();$file=save_cv();if(!$file)throw new InputError('Selecione um PDF.');
            try{
                db()->beginTransaction();$old=one('SELECT cv_path FROM candidate_profiles WHERE user_id=? FOR UPDATE',[$u['id']]);query('UPDATE candidate_profiles SET cv_path=? WHERE user_id=?',[$file,$u['id']]);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();remove_cv($file);throw $ex;}
            remove_cv($old['cv_path']??null);flash('Currículo armazenado de forma privada.');go('candidate',['tab'=>'profile']);
        case 'candidate_cv_remove':
            $u=candidate_user();db()->beginTransaction();
            try{$old=one('SELECT cv_path FROM candidate_profiles WHERE user_id=? FOR UPDATE',[$u['id']]);query('UPDATE candidate_profiles SET cv_path=NULL WHERE user_id=?',[$u['id']]);db()->commit();}
            catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            remove_cv($old['cv_path']??null);flash('Currículo removido.');go('candidate',['tab'=>'profile']);
        case 'candidate_photo':
        case 'candidate_photo_remove':
            $u=candidate_user();$image=$action==='candidate_photo'?optimized_image('photo',480):null;
            query('UPDATE candidate_profiles SET photo=? WHERE user_id=?',[$image,$u['id']]);flash('Foto atualizada.');go('candidate',['tab'=>'profile']);
        case 'candidate_claim':
            $u=candidate_user(true);throttle('claim',8,15);
            $code=strtolower(text_input('code',48));if(!preg_match('/^[a-f0-9]{48}$/D',$code))throw new InputError('Código inválido.');
            $n=query('UPDATE applications SET candidate_id=? WHERE tracking_hash=? AND email=? AND candidate_id IS NULL',[$u['id'],hash('sha256',$code),$u['email']])->rowCount();
            if(!$n)throw new InputError('Não foi possível vincular. Confira o código, e-mail e se já está vinculado.');
            flash('Candidatura vinculada.');go('candidate');
        case 'candidate_withdraw':
            $u=candidate_user(true);$id=positive_id($_POST['id']??null);
            db()->beginTransaction();
            try{
                $a=one('SELECT cv_path,withdrawn_at FROM applications WHERE id=? AND candidate_id=? FOR UPDATE',[$id,$u['id']]);if(!$a||$a['withdrawn_at'])throw new InputError('Candidatura indisponível.');
                query('UPDATE applications SET withdrawn_at=NOW(),cv_path=NULL WHERE id=?',[$id]);event_public($id,'withdrawn');query('DELETE FROM recruitment_interviews WHERE application_id=?',[$id]);query('DELETE FROM recruitment_notes WHERE application_id=?',[$id]);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            remove_cv($a['cv_path']);flash('Candidatura retirada.');go('candidate');
        case 'candidate_favorite':
            $u=candidate_user();$id=positive_id($_POST['id']??null);
            if(!empty($_POST['remove']))query('DELETE FROM candidate_favorites WHERE user_id=? AND job_id=?',[$u['id'],$id]);
            else{if(!public_job($id))throw new InputError('Vaga indisponível.');if(scalar('SELECT COUNT(*) FROM candidate_favorites WHERE user_id=?',[$u['id']])>=200)throw new InputError('Limite de 200 vagas salvas.');query('INSERT IGNORE INTO candidate_favorites(user_id,job_id) VALUES(?,?)',[$u['id'],$id]);}
            flash('Favoritos atualizados.');go('candidate',['tab'=>'favorites']);
        case 'candidate_sync':
            $u=candidate_user();$raw=text_input('ids',1000);$ids=array_slice(array_unique(array_filter(array_map('positive_id',explode(',',$raw)))),0,50);
            foreach($ids as $id)if(public_job($id)&&scalar('SELECT COUNT(*) FROM candidate_favorites WHERE user_id=?',[$u['id']])<200)query('INSERT IGNORE INTO candidate_favorites(user_id,job_id) VALUES(?,?)',[$u['id'],$id]);
            flash('Favoritos locais importados para a conta.');go('candidate',['tab'=>'favorites']);
        case 'candidate_alerts':
            $u=candidate_user();$cid=positive_id($_POST['company_id']??0);
            if($cid&&!one("SELECT id FROM companies WHERE id=? AND status='approved'",[$cid]))throw new InputError('Empresa indisponível.');
            query('UPDATE candidate_profiles SET alert_jobs=?,alert_category=?,alert_mode=?,alert_company=? WHERE user_id=?',[empty($_POST['enabled'])?0:1,optional_choice('category',taxonomy('categories')),optional_choice('mode',taxonomy('modes')),$cid?:null,$u['id']]);
            flash('Preferências salvas.');go('candidate',['tab'=>'alerts']);
        case 'talent_consent':
            $u=candidate_user(true);
            if(empty($_POST['enabled'])){db()->beginTransaction();try{query('UPDATE candidate_profiles SET talent_consent_at=NULL,talent_reviewed_at=NULL,talent_summary=? WHERE user_id=?',['',$u['id']]);query('DELETE FROM talent_invites WHERE candidate_id=?',[$u['id']]);query("DELETE FROM portal_notifications WHERE user_id=? AND event_key LIKE 'talent-%'",[$u['id']]);db()->commit();}catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}flash('Compartilhamento revogado.');go('candidate',['tab'=>'privacy']);}
            if(empty($_POST['adult'])||empty($_POST['consent']))throw new InputError('O banco de talentos é exclusivo para adultos com consentimento expresso.');
            $summary=text_input('summary',700);if(preg_match('/@|https?:\/\/|\d{5,}/iu',$summary))throw new InputError('Não inclua contatos, endereços ou documentos neste resumo.');
            query('UPDATE candidate_profiles SET talent_consent_at=NOW(),talent_reviewed_at=NULL,talent_summary=? WHERE user_id=?',[$summary,$u['id']]);flash('Resumo enviado para revisão antes do compartilhamento.');go('candidate',['tab'=>'privacy']);
        case 'candidate_delete':
            $u=candidate_user();throttle('candidate-delete',3,15);
            $row=one('SELECT password_hash FROM users WHERE id=?',[$u['id']]);if(!password_verify(text_input('current',200),$row['password_hash'])||empty($_POST['confirm']))throw new InputError('Confirme a senha e a exclusão.');
            db()->beginTransaction();
            try{
                $p=one('SELECT cv_path FROM candidate_profiles WHERE user_id=? FOR UPDATE',[$u['id']]);
                $files=all('SELECT cv_path FROM applications WHERE candidate_id=? FOR UPDATE',[$u['id']]);
                query('DELETE FROM applications WHERE candidate_id=?',[$u['id']]);query("DELETE FROM users WHERE id=? AND role='candidate'",[$u['id']]);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            foreach($files as $f)remove_cv($f['cv_path']);remove_cv($p['cv_path']??null);$_SESSION=[];session_regenerate_id(true);flash('Conta e candidaturas vinculadas excluídas.');go();
        case 'talent_invite':
            $c=approved_company();if(!$c['verified_at'])throw new InputError('Apenas empresas verificadas.');throttle('talent-invite',10,60,(string)$c['id']);
            $cid=positive_id($_POST['candidate_id']??null);$jid=positive_id($_POST['job_id']??null);$j=public_job($jid);
            if(!$j||(int)$j['company_id']!==(int)$c['id'])throw new InputError('Selecione uma vaga pública de sua empresa.');
            db()->beginTransaction();
            try{
                if(!one("SELECT p.user_id FROM candidate_profiles p JOIN users u ON u.id=p.user_id WHERE p.user_id=? AND p.talent_consent_at IS NOT NULL AND p.talent_reviewed_at IS NOT NULL AND u.email_verified_at IS NOT NULL AND u.disabled_at IS NULL FOR UPDATE",[$cid]))throw new InputError('Perfil indisponível.');
                if(query('INSERT IGNORE INTO talent_invites(candidate_id,job_id) VALUES(?,?)',[$cid,$jid])->rowCount())notice($cid,'talent-'.$jid,'Convite para consultar uma vaga',$j['title'],'job',$jid);
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash('Convite registrado na central do candidato.');go('talents');
        case 'read_notifications':
            $u=actor();if(!$u)go('login');$id=positive_id($_POST['id']??0);
            if($id)query('UPDATE portal_notifications SET read_at=NOW() WHERE id=? AND user_id=?',[$id,$u['id']]);
            else query('UPDATE portal_notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL',[$u['id']]);
            go('notifications');
        case 'recruit_note':
            $c=approved_company();$a=owned_application(positive_id($_POST['id']??0),(int)$c['id']);if(!$a)throw new InputError('Candidatura indisponível.');
            query('INSERT INTO recruitment_notes(application_id,author_id,note) VALUES(?,?,?)',[$a['id'],actor()['id'],text_input('note',1500)]);flash('Observação interna registrada.');go('application',['id'=>$a['id']]);
        case 'recruit_interview':
            $c=approved_company();$id=positive_id($_POST['id']??0);$dt=text_input('scheduled_at',16);$date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$dt);
            $state=choice('state',['scheduled','completed','cancelled']);$mode=choice('modality',['presential','remote']);$instructions=text_input('instructions',500,false);
            if(!$date||$date->format('Y-m-d\TH:i')!==$dt||($state==='scheduled'&&($date<new DateTimeImmutable()||$date>new DateTimeImmutable('+180 days'))))throw new InputError('Informe data e hora válidas.');
            db()->beginTransaction();
            try{
                $a=owned_application($id,(int)$c['id'],true);if(!$a)throw new InputError('Candidatura indisponível.');
                query('INSERT INTO recruitment_interviews(application_id,scheduled_at,modality,instructions,state) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE scheduled_at=VALUES(scheduled_at),modality=VALUES(modality),instructions=VALUES(instructions),state=VALUES(state)',[$id,$date->format('Y-m-d H:i:s'),$mode,$instructions,$state]);
                if($state==='scheduled'){query("UPDATE applications SET status='interview' WHERE id=?",[$id]);event_public($id,'interview');}
                if($state==='cancelled'){query("UPDATE applications SET status='contacted' WHERE id=? AND status='interview'",[$id]);if($a['status']==='interview')event_public($id,'contacted');}
                notify_recruitment($a,'Entrevista atualizada',$state==='scheduled'?'Consulte o agendamento na sua candidatura.':($state==='cancelled'?'Entrevista cancelada.':'Entrevista registrada como concluída.'),'interview-'.$id.'-'.bin2hex(random_bytes(6)));
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash('Entrevista registrada.');go('application',['id'=>$id]);
        case 'recruit_hire':
            $c=approved_company();$id=positive_id($_POST['id']??0);$a=owned_application($id,(int)$c['id']);if(!$a||$a['status']!=='selected')throw new InputError('Confirme contratação apenas de candidato selecionado.');
            query("UPDATE applications SET hired_at=IF(?=1,COALESCE(hired_at,NOW()),NULL) WHERE id=? AND withdrawn_at IS NULL AND status='selected'",[empty($_POST['confirmed'])?0:1,$id]);audit('hire_confirmation','application',$id);flash('Confirmação de contratação atualizada.');go('application',['id'=>$id]);
        case 'media_company':
            $c=company();if($c['status']==='suspended')throw new InputError('Cadastro suspenso.');
            $kind=choice('kind',['cover','gallery']);$image=optimized_image('image',1200);$caption=text_input('caption',120,false);
            db()->beginTransaction();
            try{
                query('SELECT id FROM companies WHERE id=? FOR UPDATE',[$c['id']]);
                if($kind==='cover')query("DELETE FROM company_media WHERE company_id=? AND kind='cover'",[$c['id']]);
                elseif(scalar("SELECT COUNT(*) FROM company_media WHERE company_id=? AND kind='gallery'",[$c['id']])>=6)throw new InputError('Limite de seis imagens na galeria.');
                query('INSERT INTO company_media(company_id,kind,image,caption) VALUES(?,?,?,?)',[$c['id'],$kind,$image,$caption]);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            flash('Imagem adicionada.');go('profile');
        case 'media_company_remove':
            $c=company();query('DELETE FROM company_media WHERE id=? AND company_id=?',[positive_id($_POST['id']??0),$c['id']]);flash('Imagem removida.');go('profile');
        case 'media_content':
            admin_require('content');$kind=choice('kind',['course','fair']);$id=positive_id($_POST['id']??0);$table=$kind==='course'?'courses':'fairs';
            if(!one("SELECT id FROM $table WHERE id=?",[$id]))throw new InputError('Conteúdo não localizado.');
            if(!empty($_POST['remove']))query('DELETE FROM content_media WHERE kind=? AND record_id=?',[$kind,$id]);
            else query('INSERT INTO content_media(kind,record_id,image) VALUES(?,?,?) ON DUPLICATE KEY UPDATE image=VALUES(image)',[$kind,$id,optimized_image('image')]);
            flash('Capa atualizada.');go('manage_extras',['tab'=>$table,'edit'=>$id]);
        case 'admin_company_edit':
            admin_require('companies');$id=positive_id($_POST['id']??0);$name=text_input('name');$sector=text_input('sector',80);$city=text_input('location',100);$note=text_input('note',255);
            query('UPDATE companies SET name=?,sector=?,location=?,status=?,verified_at=NULL,review_note=? WHERE id=?',[$name,$sector,$city,'pending',$note,$id]);
            audit('company_edit','company',$id,'Identidade alterada; nova análise.');company_notice($id,'company-edit-'.bin2hex(random_bytes(5)),'Cadastro atualizado','Seu cadastro está em nova análise.');flash('Empresa atualizada; nova revisão obrigatória.');go('admin',['tab'=>'companies']);
        case 'admin_job_create':
            admin_require('jobs');$cid=positive_id($_POST['company_id']??0);
            if(empty($_POST['authorized'])||!one("SELECT id FROM companies WHERE id=? AND status='approved'",[$cid]))throw new InputError('Confirme autorização e empresa aprovada.');
            $v=job_values();$v=array_merge($v,job_extended(),[$cid]);query('INSERT INTO jobs(title,category,contract_type,work_mode,location,salary,description,requirements,benefits,expires_at,district,education,experience_level,first_job,pcd,openings,work_hours,salary_min,salary_max,company_id) VALUES('.implode(',',array_fill(0,20,'?')).')',$v);
            $id=(int)db()->lastInsertId();job_history($id,'submitted','Cadastro administrativo autorizado.');audit('admin_job_create','job',$id);flash('Vaga cadastrada em análise.');go('admin',['tab'=>'jobs']);
        case 'admin_invite':
            admin_require('root');throttle('staff-invite',5,30);if(!reset_enabled())throw new InputError('Configure e-mail primeiro.');
            $scope=choice('scope',array_keys(array_diff_key(ADMIN_SCOPES,['root'=>true])));$email=email_input();$name=text_input('name');
            if(one('SELECT id FROM users WHERE email=?',[$email]))throw new InputError('E-mail já cadastrado.');
            $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
            db()->beginTransaction();
            try{
                query("INSERT INTO users(name,email,password_hash,role,admin_scope) VALUES(?,?,?,'admin',?)",[$name,$email,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),$scope]);$id=(int)db()->lastInsertId();
                query('INSERT INTO password_resets(token_hash,user_id,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))',[$hash,$id]);audit('staff_invite','user',$id,$scope);db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            try{$sent=portal_send_mail($email,'Convite administrativo Croatá+',public_link('reset',['token'=>$token]));}catch(Throwable $ex){$sent=false;}
            if(!$sent)query('DELETE FROM password_resets WHERE token_hash=?',[$hash]);flash($sent?'Convite encaminhado.':'Conta criada. Envio não aceito; utilize recuperação de senha.');go('admin_staff');
        case 'admin_disable':
            $u=admin_require('root');$id=positive_id($_POST['id']??0);if((int)$u['id']===$id)throw new InputError('Não é possível desativar sua própria conta.');
            query("UPDATE users SET disabled_at=IF(?=1,NOW(),NULL),auth_version=auth_version+1 WHERE id=? AND role='admin' AND admin_scope<>'root'",[empty($_POST['disable'])?0:1,$id]);audit('staff_state','user',$id);flash('Situação administrativa atualizada.');go('admin_staff');
        case 'save_portal_content':
            admin_require('content');$id=positive_id($_POST['id']??0);$kind=choice('kind',['announcement','faq','institutional']);$v=[$kind,text_input('title',160),text_input('body',4000),empty($_POST['published'])?0:1];
            if($id)query('UPDATE portal_content SET kind=?,title=?,body=?,published=? WHERE id=?',array_merge($v,[$id]));
            else{query('INSERT INTO portal_content(kind,title,body,published) VALUES(?,?,?,?)',$v);$id=(int)db()->lastInsertId();}
            audit('content_save','content',$id);flash('Conteúdo salvo.');go('admin_content');
        case 'taxonomy_add':
            admin_require('content');$kind=choice('kind',['categories','contracts','modes','districts']);$label=text_input('label',in_array($kind,['contracts','modes'],true)?40:80);
            if(in_array($label,taxonomy($kind),true))throw new InputError('Esta opção já existe.');
            query('INSERT INTO portal_taxonomy(kind,label) VALUES(?,?)',[$kind,$label]);audit('taxonomy_add','taxonomy',(int)db()->lastInsertId(),$kind);flash('Opção adicionada.');go('admin_content');
        case 'talent_review':
            admin_require('companies');$id=positive_id($_POST['id']??0);$accept=choice('decision',['approve','decline'])==='approve';
            if($accept&&empty($_POST['checked']))throw new InputError('Confirme a revisão antes de aprovar.');
            db()->beginTransaction();
            try{
                $pending=one('SELECT talent_summary,talent_consent_at FROM candidate_profiles WHERE user_id=? AND talent_consent_at IS NOT NULL AND talent_reviewed_at IS NULL FOR UPDATE',[$id]);
                if(!$pending||!hash_equals(hash('sha256',$pending['talent_summary'].'|'.$pending['talent_consent_at']),(string)($_POST['summary_hash']??'')))throw new InputError('O resumo mudou ou já foi revisado. Atualize a página.');
                if($accept)query('UPDATE candidate_profiles SET talent_reviewed_at=NOW() WHERE user_id=?',[$id]);
                else query("UPDATE candidate_profiles SET talent_consent_at=NULL,talent_reviewed_at=NULL,talent_summary='' WHERE user_id=?",[$id]);
                db()->commit();
            }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
            audit('talent_review','candidate',$id,$accept?'reviewed':'declined');notice($id,'talent-review-'.bin2hex(random_bytes(5)),'Revisão do banco de talentos',$accept?'Seu resumo foi aprovado.':'Seu resumo não foi aprovado. Revise as regras e envie novamente.','candidate');flash('Revisão registrada.');go('talent_review_admin');
        case 'totp_login':complete_totp_login();
        case 'totp_start':case 'totp_enable':case 'totp_disable':totp_settings_action($action);
        default:return false;
    }
}
