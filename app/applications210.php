<?php
// Candidaturas: validação, formulário e envio independente de avisos.
const CV_LIMIT = 5 * 1024 * 1024;
function ini_bytes(string $value):int {
    $value=trim($value);if($value===''||$value==='-1')return PHP_INT_MAX;
    $n=(float)$value;$suffix=strtolower(substr($value,-1));
    return (int)min(PHP_INT_MAX,$n*(['g'=>1073741824,'m'=>1048576,'k'=>1024][$suffix]??1));
}
function request_exceeds_post_limit():bool {
    $limit=ini_bytes((string)ini_get('post_max_size'));
    return $limit>0&&((int)($_SERVER['CONTENT_LENGTH']??0))>$limit;
}
function validate_pdf_file(string $file):void {
    $size=@filesize($file);
    if($size===false||$size===0)throw new InputError('O arquivo está vazio ou não pôde ser lido.');
    if($size>CV_LIMIT)throw new InputError('Seu currículo ultrapassa o limite de 5 MB.');
    $h=@fopen($file,'rb');if(!$h)throw new InputError('Não foi possível ler o PDF.');
    try{
        $head=fread($h,8);fseek($h,max(0,$size-4096));$tail=stream_get_contents($h);
        if(!is_string($head)||!preg_match('/^%PDF-[12]\.\d$/D',$head)||!is_string($tail)||!preg_match('/%%EOF[\x00\x09\x0a\x0c\x0d\x20]*$/D',$tail)||(new finfo(FILEINFO_MIME_TYPE))->file($file)!=='application/pdf')
            throw new InputError('Selecione um PDF válido e completo. Exporte novamente o documento se estiver corrompido.');
    }finally{fclose($h);}
}
function upload_cv_210():?string {
    if(!isset($_FILES['cv'])){
        if(!empty($_POST['cv_selected']))throw new InputError('O arquivo não chegou ao servidor. Selecione o PDF novamente ou confira o limite de upload.');
        return null;
    }
    $f=$_FILES['cv'];
    if(!is_array($f)||!is_int($f['error']??null))throw new InputError('Selecione apenas um currículo em PDF.');
    if($f['error']===UPLOAD_ERR_NO_FILE){if(!empty($_POST['cv_selected']))throw new InputError('O arquivo selecionado não chegou ao servidor. Selecione novamente.');return null;}
    if($f['error']!==UPLOAD_ERR_OK){
        $messages=[UPLOAD_ERR_INI_SIZE=>'O servidor recusou o arquivo pelo limite de envio. Tente um PDF menor.',UPLOAD_ERR_FORM_SIZE=>'Seu currículo ultrapassa o limite de 5 MB.',UPLOAD_ERR_PARTIAL=>'O envio foi interrompido. Selecione novamente o arquivo.',UPLOAD_ERR_NO_TMP_DIR=>'O armazenamento temporário está indisponível. Tente novamente mais tarde.',UPLOAD_ERR_CANT_WRITE=>'O servidor não conseguiu gravar o arquivo. Tente novamente mais tarde.',UPLOAD_ERR_EXTENSION=>'O servidor interrompeu o upload. Tente novamente mais tarde.'];
        error_log('Croata+ upload: código '.(int)$f['error']);throw new InputError($messages[$f['error']]??'Não foi possível receber o arquivo.');
    }
    if(!is_string($f['name']??null)||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='pdf')throw new InputError('Selecione um arquivo PDF válido.');
    validate_pdf_file($f['tmp_name']);
    try{
        $dir=storage();if(!is_writable($dir))throw new RuntimeException('storage not writable');
        $name=bin2hex(random_bytes(24)).'.pdf';$target=$dir.'/'.$name;
        if(!@move_uploaded_file($f['tmp_name'],$target))throw new RuntimeException('move failed');
        if(!@chmod($target,0600)){@unlink($target);throw new RuntimeException('chmod failed');}
        return $name;
    }catch(Throwable $ex){error_log('Croata+ upload armazenamento: '.get_class($ex).' código '.$ex->getCode());throw new InputError('Não foi possível guardar o currículo. Tente novamente mais tarde. Seus outros dados foram preservados.');}
}
function application_form_token(int $jid):string {
    $now=time();$forms=$_SESSION['application_forms']??[];
    foreach($forms as $key=>$item)if(($item['until']??0)<$now)unset($forms[$key]);
    $token=bin2hex(random_bytes(24));$forms[$token]=['job'=>$jid,'until'=>$now+7200];$_SESSION['application_forms']=array_slice($forms,-10,null,true);return $token;
}
function assert_application_form(int $jid):void {
    $token=$_POST['apply_token']??'';$forms=$_SESSION['application_forms']??[];
    if(!is_string($token)||!isset($forms[$token])||(int)$forms[$token]['job']!==$jid||$forms[$token]['until']<time())throw new InputError('O formulário expirou. Confira seus dados e tente novamente.');
    // Nome neutro, sem semântica de endereço para impedir preenchimento automático legítimo.
    if(!empty($_POST['portal_check_210']))throw new InputError('Não foi possível validar este formulário. Recarregue e tente novamente.');
}
function remember_application_fields(int $jid):void {
    // Dados apenas em sessão, uma vez, exclusivamente após CSRF válido. Nunca guardar PDFs.
    $fields=[];foreach(['name'=>120,'email'=>190,'phone'=>30,'location'=>100,'message'=>2000,'answers'=>2000] as $key=>$limit)if(is_string($_POST[$key]??null))$fields[$key]=mb_substr($_POST[$key],0,$limit);
    $_SESSION['application_retry']=['id'=>$jid,'until'=>time()+600,'fields'=>$fields];
}
function application_retry(int $jid):array {
    $draft=$_SESSION['application_retry']??[];unset($_SESSION['application_retry']);
    return ($draft['id']??0)===$jid&&($draft['until']??0)>=time()?($draft['fields']??[]):[];
}
function discard_cv(?string $cv):void {
    try{remove_cv($cv);}catch(Throwable $err){error_log('Croata+ arquivo órfão possível: '.get_class($err));}
}
function persist_application():never {
    throttle('apply',10,30);
    $id=positive_id($_POST['id']??0);assert_application_form($id);$job=public_job($id);
    if(!$job)throw new InputError('As inscrições para esta vaga estão encerradas.');
    if(($_POST['consent']??null)!=='1')throw new InputError('Confirme o consentimento para enviar seus dados à empresa.');
    $name=text_input('name');$email=email_input();$phone=phone_input();$location=text_input('location',100);$message=text_input('message',2000,false);$answers=text_input('answers',2000,false);
    if(one('SELECT id FROM applications WHERE job_id=? AND email=?',[$id,$email]))throw new InputError('Você já enviou uma candidatura para esta vaga.');
    $u=actor();$linked=$u&&$u['role']==='candidate'&&$u['email_verified_at']&&strcasecmp($u['email'],$email)===0&&!empty($_POST['link_account'])?(int)$u['id']:null;
    $cv=null;$code=bin2hex(random_bytes(24));
    try{
        $cv=save_cv();
        if(!$cv&&!empty($_POST['use_saved_cv'])){
            if(!$linked)throw new InputError('Para usar o currículo salvo, vincule a candidatura à conta confirmada e use o mesmo e-mail.');
            $p=candidate_profile($linked);$cv=duplicate_cv($p['cv_path']??'');
        }
        db()->beginTransaction();
        $locked=one("SELECT j.id,j.title,j.company_id,c.name company_name FROM jobs j JOIN companies c ON c.id=j.company_id WHERE j.id=? AND j.status='published' AND j.expires_at>=CURRENT_DATE() AND c.status='approved' FOR UPDATE",[$id]);
        if(!$locked)throw new InputError('As inscrições para esta vaga estão encerradas.');
        query('INSERT INTO applications(job_id,name,email,phone,location,message,cv_path,tracking_hash,candidate_id,answers) VALUES(?,?,?,?,?,?,?,?,?,?)',[$id,$name,$email,$phone,$location,$message,$cv,hash('sha256',$code),$linked,$answers]);
        $aid=(int)db()->lastInsertId();application_event($aid,'new');
        query('INSERT INTO application_notice_queue(application_id) VALUES(?)',[$aid]);db()->commit();
    }catch(Throwable $ex){
        if(db()->inTransaction())db()->rollBack();discard_cv($cv);
        if($ex instanceof PDOException&&$ex->getCode()==='23000'&&one('SELECT id FROM applications WHERE job_id=? AND email=?',[$id,$email]))throw new InputError('Você já enviou uma candidatura para esta vaga.');
        if($ex instanceof InputError)throw $ex;
        error_log('Croata+ candidatura: '.get_class($ex).' código '.$ex->getCode());
        throw new InputError('Não foi possível concluir o envio. Seus dados foram preservados. Tente novamente.');
    }
    unset($_SESSION['application_forms'][$_POST['apply_token']],$_SESSION['application_retry']);
    $_SESSION['applied']=$locked['title'];$_SESSION['applied_code']=$code;$_SESSION['applied_company']=$locked['company_name'];$_SESSION['applied_at']=date('Y-m-d H:i:s');
    // Nunca revogar uma candidatura confirmada por causa de aviso ou e-mail.
    try{deliver_application_notice($aid);}catch(Throwable $ex){error_log('Croata+ aviso pendente: '.get_class($ex));}
    go('success');
}
function deliver_application_notice(int $aid):void {
    global $config;
    $lock='croata_notice_'.substr(hash('sha256',(string)$config['db_name'].'|'.$aid),0,32);if((int)query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)return;
    try{
        $a=one("SELECT q.*,a.withdrawn_at,j.id job_id,j.title,j.company_id,u.email FROM application_notice_queue q JOIN applications a ON a.id=q.application_id JOIN jobs j ON j.id=a.job_id JOIN companies c ON c.id=j.company_id JOIN users u ON u.id=c.user_id WHERE q.application_id=?",[$aid]);
        if(!$a)return;
        if($a['withdrawn_at']){query("UPDATE application_notice_queue SET internal_sent=1,mail_state='skipped' WHERE application_id=?",[$aid]);return;}
        if(!$a['internal_sent']){
            company_notice((int)$a['company_id'],'application-'.$aid,'Nova candidatura',$a['title'],'candidates',(int)$a['job_id']);
            query('UPDATE application_notice_queue SET internal_sent=1 WHERE application_id=?',[$aid]);
        }
        if($a['mail_state']!=='pending'||$a['next_attempt']>date('Y-m-d H:i:s'))return;
        if(empty($config['mail_application_enabled'])){query("UPDATE application_notice_queue SET mail_state='skipped' WHERE application_id=?",[$aid]);return;}
        $success=portal_mail_ready()&&portal_send_mail($a['email'],'Nova candidatura - Croatá+','Você recebeu uma nova candidatura. Consulte o painel da empresa.');
        $attempt=(int)$a['attempts']+1;$state=$success?'sent':($attempt>=5?'failed':'pending');
        query("UPDATE application_notice_queue SET attempts=?,mail_state=?,next_attempt=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE application_id=?",[$attempt,$state,$aid]);
    }finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
}
