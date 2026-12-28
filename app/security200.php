<?php
function totp_key():?string {
    global $config;
    $raw=getenv('CROATA_TOTP_KEY')?:($config['totp_key']??'');
    $key=is_string($raw)?base64_decode($raw,true):false;return $key!==false&&strlen($key)===32?$key:null;
}
function base32_secret(string $raw):string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';
    foreach(str_split($raw) as $c)$bits.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);
    $out='';foreach(str_split($bits,5) as $bit)$out.=$alphabet[bindec(str_pad($bit,5,'0'))];return $out;
}
function totp_value(string $secret,int $step):string {
    $hash=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),$secret,true);
    $offset=ord($hash[19])&15;$n=unpack('N',substr($hash,$offset,4))[1]&0x7fffffff;
    return str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT);
}
function totp_step(string $secret,string $code,int $last=-1):?int {
    if(!preg_match('/^\d{6}$/D',$code))return null;$now=intdiv(time(),30);
    foreach([$now,$now-1,$now+1] as $step)if($step>$last&&hash_equals(totp_value($secret,$step),$code))return $step;return null;
}
function encrypt_totp(string $secret):string {
    $key=totp_key();if(!$key||!function_exists('openssl_encrypt'))throw new InputError('A chave de proteção 2FA ainda não está configurada.');
    $iv=random_bytes(12);$cipher=openssl_encrypt($secret,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'croata+totp-v1',16);
    if($cipher===false)throw new RuntimeException('Falha na proteção da chave.');return base64_encode($iv.$tag.$cipher);
}
function decrypt_totp(string $value):string {
    $key=totp_key();$raw=base64_decode($value,true);
    if(!$key||!$raw||strlen($raw)<29||!function_exists('openssl_decrypt'))throw new InputError('Autenticação indisponível. Contate a administração.');
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'croata+totp-v1');
    if($plain===false)throw new InputError('Autenticação indisponível.');return $plain;
}
function begin_login(array $u):never {
    if(!empty($u['disabled_at']))throw new InputError('E-mail ou senha incorretos.');
    if($u['role']==='admin'&&!empty($u['totp_secret'])){
        session_regenerate_id(true);$_SESSION=['pending_admin'=>(int)$u['id'],'pending_auth'=>(int)$u['auth_version'],'pending_until'=>time()+300];
        go('two_factor');
    }
    log_in($u);go(panel_route($u));
}
function complete_totp_login():never {
    throttle('totp-login',8,15);
    $uid=(int)($_SESSION['pending_admin']??0);if(!$uid||($_SESSION['pending_until']??0)<time())throw new InputError('Sessão expirada. Entre novamente.');
    db()->beginTransaction();
    try{
        $u=one("SELECT * FROM users WHERE id=? AND role='admin' AND disabled_at IS NULL FOR UPDATE",[$uid]);
        if(!$u||!$u['totp_secret']||(int)$u['auth_version']!==(int)($_SESSION['pending_auth']??0))throw new InputError('Sessão expirada.');
        $step=totp_step(decrypt_totp($u['totp_secret']),text_input('code',6),(int)($u['totp_last_step']??-1));if($step===null)throw new InputError('Código inválido, expirado ou já utilizado.');
        query('UPDATE users SET totp_last_step=? WHERE id=?',[$step,$uid]);db()->commit();
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
    log_in($u);go('admin_center');
}
function totp_settings_action(string $action):never {
    $u=require_role('admin');throttle('totp-setting',5,15,(string)$u['id']);
    $row=one('SELECT password_hash,totp_secret,auth_version,totp_last_step FROM users WHERE id=?',[$u['id']]);
    if(!$row||!password_verify(text_input('current',200),$row['password_hash']))throw new InputError('Senha atual incorreta.');
    if($action==='totp_start'){
        if($row['totp_secret'])throw new InputError('2FA já está ativado.');
        if(!totp_key())throw new InputError('Configure a chave 2FA no config.php antes de ativar.');
        $_SESSION['totp_setup']=base64_encode(random_bytes(20));$_SESSION['totp_setup_until']=time()+600;go('security');
    }
    db()->beginTransaction();
    try{
        $row=one('SELECT * FROM users WHERE id=? FOR UPDATE',[$u['id']]);
        if(!password_verify(text_input('current',200),$row['password_hash']))throw new InputError('Senha atual incorreta.');
        if($action==='totp_enable'){
            $secret=base64_decode($_SESSION['totp_setup']??'',true);
            if(!$secret||($_SESSION['totp_setup_until']??0)<time()||$row['totp_secret'])throw new InputError('Inicie a configuração novamente.');
            $step=totp_step($secret,text_input('code',6));if($step===null)throw new InputError('Código inválido.');
            query('UPDATE users SET totp_secret=?,totp_last_step=?,auth_version=auth_version+1 WHERE id=?',[encrypt_totp($secret),$step,$u['id']]);
        }else{
            if(!$row['totp_secret']||totp_step(decrypt_totp($row['totp_secret']),text_input('code',6),(int)($row['totp_last_step']??-1))===null)throw new InputError('Código inválido ou já utilizado.');
            query('UPDATE users SET totp_secret=NULL,totp_last_step=NULL,auth_version=auth_version+1 WHERE id=?',[$u['id']]);
        }
        audit($action,'user',(int)$u['id']);db()->commit();
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();throw $ex;}
    $_SESSION=[];session_regenerate_id(true);flash('Configuração de segurança atualizada. Entre novamente.');go('login');
}
