<?php
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store, private');
 $seo_nonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$seo_nonce'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
session_set_cookie_params([
    'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax', 'path' => '/',
]);
if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    throw new RuntimeException('Não foi possível iniciar a sessão PHP.');
}
$config = null;
if (is_file(__DIR__.'/../config.php')) {
    // Um config.php enviado sem a abertura <?php não pode vazar seu conteúdo.
    ob_start();
    try {
        $config = require __DIR__.'/../config.php';
        $configOutput = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!is_array($config) || trim($configOutput) !== '') {
        throw new RuntimeException('config.php inválido: copie o modelo e mantenha a abertura PHP e o return.');
    }
}
if(is_array($config)){
    foreach(['db_host'=>'CROATA_DB_HOST','db_name'=>'CROATA_DB_NAME','db_user'=>'CROATA_DB_USER','db_pass'=>'CROATA_DB_PASS','smtp_pass'=>'CROATA_SMTP_PASS','install_key'=>'CROATA_INSTALL_KEY'] as $k=>$env){$v=getenv($env);if($v!==false&&$v!=='')$config[$k]=$v;}
}
const CATEGORIES = ['Administrativo','Atendimento e vendas','Agro e comércio rural','Construção e manutenção','Educação','Estoque e logística','Tecnologia','Serviços gerais','Outros'];
const CONTRACTS = ['CLT','Temporário','Estágio','Aprendiz','Prestação de serviços'];
const MODES = ['Presencial','Híbrido','Remoto'];
const APP_STAGES = ['new'=>'Recebida','viewed'=>'Visualizada','review'=>'Em análise','shortlisted'=>'Pré-selecionada','contacted'=>'Contato realizado','interview'=>'Entrevista','selected'=>'Selecionada','not_selected'=>'Não selecionada','closed'=>'Processo encerrado','archived'=>'Arquivada'];
const JOB_STAGES = ['pending'=>'Em análise','published'=>'Publicada','rejected'=>'Não aprovada','closed'=>'Encerrada','draft'=>'Rascunho','paused'=>'Pausada','archived'=>'Arquivada'];
const COMPANY_STAGES = ['pending'=>'Em análise','approved'=>'Aprovada','suspended'=>'Suspensa'];

class InputError extends RuntimeException {}
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function href(string $page='home', array $params=[]): string { return 'index.php?'.http_build_query(['p'=>$page]+$params); }
function go(string $page='home',array $params=[]): never { header('Location: '.href($page,$params)); exit; }
function db(): PDO {
    global $config;
    static $pdo;
    if (!$config) throw new RuntimeException('Configuração ausente.');
    if (!$pdo) { $pdo = new PDO('mysql:host='.$config['db_host'].';port='.($config['db_port']??3306).';dbname='.$config['db_name'].';charset=utf8mb4', $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false,
    ]); $pdo->exec("SET time_zone = '-03:00'"); }
    return $pdo;
}
function query(string $sql, array $params=[]): PDOStatement { $stmt=db()->prepare($sql); $stmt->execute($params); return $stmt; }
function one(string $sql,array $params=[]): ?array { return query($sql,$params)->fetch() ?: null; }
function all(string $sql,array $params=[]): array {return query($sql,$params)->fetchAll();}
function scalar(string $sql,array $params=[]): int {return (int)query($sql,$params)->fetchColumn();}
function csrf_field(): string { if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32)); return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function assert_csrf(): void {
    if (empty($_SESSION['csrf']) || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) throw new InputError('Sua sessão expirou. Recarregue a página e tente novamente.');
}
function flash(string $s, string $type='success'):void { $_SESSION['flash']=['text'=>$s,'type'=>$type]; }
function text_input(string $key,int $max=120,bool $required=true):string {
    $raw=$_POST[$key]??''; if(!is_string($raw))throw new InputError('Campo inválido.');
    $v=trim($raw);
    if(($required && $v==='') || mb_strlen($v)>$max)throw new InputError('Confira os campos obrigatórios e os limites de caracteres.');
    return $v;
}
function new_password_input(string $key,int $min=12):string {
    $pass=$_POST[$key]??'';
    if(!is_string($pass)||strlen($pass)>72||str_contains($pass,"\0")||trim($pass)!==$pass||mb_strlen($pass)<$min){
        throw new InputError('Use pelo menos '.$min.' caracteres e no máximo 72 bytes, sem espaços no início ou fim.');
    }
    return $pass;
}
function email_input():string { $mail=strtolower(text_input('email',190)); if(!filter_var($mail,FILTER_VALIDATE_EMAIL))throw new InputError('Informe um e-mail válido.'); return $mail; }
function choice(string $k,array $allowed):string {$v=text_input($k,100);if(!in_array($v,$allowed,true))throw new InputError('Selecione uma opção válida.');return $v;}
function positive_id($value): int { return filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 0; }
function actor():?array { $id=$_SESSION['uid']??0; if(!$id)return null; $u=one('SELECT id,name,email,role,auth_version,admin_scope,email_verified_at,disabled_at FROM users WHERE id=?',[$id]); if(!$u || $u['disabled_at'] || (int)($u['auth_version'])!==(int)($_SESSION['auth_version']??0)){unset($_SESSION['uid'],$_SESSION['auth_version']);return null;} return $u; }
function require_role(string $role):array { $u=actor(); if(!$u || $u['role']!==$role){flash('Entre com uma conta autorizada.','error');go('login');} return $u; }
function company():array {
    $u=require_role('company');$c=one('SELECT * FROM companies WHERE user_id=?',[$u['id']]);
    if(!$c){http_response_code(404);exit('Empresa não localizada.');}return $c;
}
function approved_company():array { $c=company();if($c['status']!=='approved')throw new InputError('Sua empresa precisa ser aprovada para realizar esta ação.');return $c; }
function log_in(array $user):void { session_regenerate_id(true);$_SESSION=[];$_SESSION['uid']=$user['id'];$_SESSION['auth_version']=(int)($user['auth_version']??1); }
function public_job(int $id):?array {
    return one("SELECT j.*,c.name company_name,c.verified_at,c.sector,c.description company_description,c.website FROM jobs j JOIN companies c ON c.id=j.company_id WHERE j.id=? AND j.status='published' AND j.expires_at>=CURRENT_DATE() AND c.status='approved'",[$id]);
}
function storage():string {
    global $config;
    $doc=realpath($_SERVER['DOCUMENT_ROOT']??'') ?: realpath(__DIR__.'/..');
    $candidate=trim((string)($config['private_storage']??'')) ?: dirname($doc).'/croata-emprega-private';
    if(!str_starts_with($candidate,'/'))throw new RuntimeException('O armazenamento deve ter caminho absoluto.');
    // Resolva o ancestral existente antes de criar qualquer diretório.
    $ancestor=$candidate; while(!file_exists($ancestor) && dirname($ancestor)!==$ancestor)$ancestor=dirname($ancestor);
    $resolved=realpath($ancestor);
    if(!$resolved || $resolved===$doc || str_starts_with($resolved,$doc.'/'))throw new RuntimeException('Configure armazenamento fora da raiz pública.');
    if (!is_dir($candidate) && !mkdir($candidate,0700,true) && !is_dir($candidate))throw new RuntimeException('Não foi possível criar o armazenamento privado.');
    $path=realpath($candidate);
    if(!$path || $path===$doc || str_starts_with($path,$doc.'/'))throw new RuntimeException('Armazenamento público não permitido.');
    return $path;
}
function save_cv():?string {return upload_cv_210();}
function remove_cv(?string $name):void {if($name && preg_match('/^[a-f0-9]{48}\.pdf$/D',$name)){ $file=storage().'/'.$name;if(is_file($file)&&!unlink($file))throw new RuntimeException('Falha ao remover currículo.'); }}
function throttle(string $type,int $limit=8,int $minutes=15,?string $identity=null):void {
    global $config;
    $key=$identity===null
        ? hash('sha256',$type.'|'.($_SERVER['REMOTE_ADDR']??'unknown'))
        : hash_hmac('sha256',$type.'|account|'.$identity,(string)($config['install_key']??'croata-plus-rate-limit'));
    $minutes=max(1,min(60,$minutes));
    query("INSERT INTO rate_limits(bucket,hits,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL $minutes MINUTE)) ON DUPLICATE KEY UPDATE hits=IF(expires_at<NOW(),1,hits+1),expires_at=IF(expires_at<NOW(),VALUES(expires_at),expires_at)",[$key]);
    if(scalar('SELECT hits FROM rate_limits WHERE bucket=?',[$key])>$limit)throw new InputError('Muitas tentativas. Aguarde alguns minutos e tente novamente.');
}
function job_values():array {
    $date=text_input('expires_at',10);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    if(!$d || $d->format('Y-m-d')!==$date || $date<date('Y-m-d') || $date>date('Y-m-d',strtotime('+180 days')))throw new InputError('Escolha um prazo entre hoje e os próximos 180 dias.');
    if(empty($_POST['rules']))throw new InputError('Confirme as regras de publicação.');
    return [text_input('title'),choice('category',taxonomy('categories')),choice('contract_type',taxonomy('contracts')),choice('work_mode',taxonomy('modes')),text_input('location',100),text_input('salary',100,false),text_input('description',6000),text_input('requirements',4000),text_input('benefits',3000,false),$date];
}
function date_br(string $date):string {return date('d/m/Y',strtotime($date));}
function initials(string $s):string {
    $s=preg_replace('/^\s*(?:\[[^\]]*\]\s*)+/u','',$s);
    $parts=preg_split('/[^\p{L}\p{N}]+/u',trim($s),-1,PREG_SPLIT_NO_EMPTY);
    $parts=array_values(array_filter($parts,fn($p)=>!in_array(mb_strtolower($p),['de','da','do','das','dos','e'],true)));
    return mb_strtoupper(mb_substr($parts[0]??'C',0,1).(count($parts)>1?mb_substr(end($parts),0,1):mb_substr($parts[0]??'+',1,1)));
}
function status_pill(string $status,array $map):string {return '<span class="pill status-'.e($status).'">'.e($map[$status]??$status).'</span>';}
// Transportes de e-mail: PHP mail() (compatível com configurações anteriores)
// ou SMTP autenticado com PHPMailer. Nenhuma credencial sai do config.php.
function portal_mail_ready():bool {
    global $config;
    if(empty($config['mail_enabled'])||!filter_var($config['mail_from']??'',FILTER_VALIDATE_EMAIL)||str_ends_with(strtolower((string)$config['mail_from']),'@seudominio.com.br'))return false;
    $transport=$config['mail_transport']??'mail';
    if($transport==='mail')return function_exists('mail');
    if($transport!=='smtp')return false;
    $host=$config['smtp_host']??'';
    $port=(int)($config['smtp_port']??0);
    $encryption=$config['smtp_encryption']??'';
    return is_string($host)&&preg_match('/^[a-zA-Z0-9.-]+$/D',$host)===1
        && in_array($port,[465,587],true)
        && (($port===465&&$encryption==='ssl')||($port===587&&$encryption==='tls'))
        && is_string($config['smtp_user']??null)&&trim($config['smtp_user'])!==''
        && is_string($config['smtp_pass']??null)&&$config['smtp_pass']!==''
        && extension_loaded('openssl')&&is_file(__DIR__.'/../vendor/autoload.php')
        && is_file(__DIR__.'/../vendor/phpmailer/phpmailer/src/PHPMailer.php');
}
function portal_send_mail(string $to,string $subject,string $body):bool {
    global $config;
    if(!portal_mail_ready()||!filter_var($to,FILTER_VALIDATE_EMAIL))return false;
    $from=(string)$config['mail_from'];
    try {
        if(($config['mail_transport']??'mail')==='smtp'){
            require_once __DIR__.'/../vendor/autoload.php';
            $mailer=new \PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host=$config['smtp_host'];
            $mailer->Port=(int)$config['smtp_port'];
            $mailer->SMTPAuth=true;
            $mailer->Username=$config['smtp_user'];
            $mailer->Password=$config['smtp_pass'];
            $mailer->SMTPSecure=$config['smtp_encryption']==='ssl'
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->SMTPDebug=0;
            $mailer->Timeout=12;
            $mailer->CharSet='UTF-8';
            $mailer->setFrom($from,'Croatá+');
            $mailer->addAddress($to);
            $mailer->isHTML(false);
            $mailer->Subject=$subject;
            $mailer->Body=$body;
            return $mailer->send();
        }
        $headers=['From'=>'Croata+ <'.$from.'>','MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'8bit'];
        return @mail($to,mb_encode_mimeheader($subject,'UTF-8','B'),$body,$headers);
    }catch(Throwable $ex){
        // Não registre destinatários, tokens, senhas ou transcrições SMTP.
        error_log('Croata+: falha no transporte de email ('.get_class($ex).').');
        return false;
    }
}
function mail_notice(int $company_id,string $title):void {
    global $config;
    if(array_key_exists('mail_application_enabled',$config)&&empty($config['mail_application_enabled']))return;
    if(!portal_mail_ready())return;
    $u=one('SELECT u.email FROM users u JOIN companies c ON c.user_id=u.id WHERE c.id=?',[$company_id]);
    if($u)portal_send_mail($u['email'],'Nova candidatura - Croatá+',"Você recebeu uma nova candidatura. Acesse o painel para consultar.");
}
