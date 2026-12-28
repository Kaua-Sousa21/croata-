<?php
declare(strict_types=1);
function push_b64decode(string $value):string|false{
    if(!preg_match('/^[A-Za-z0-9_-]+={0,2}$/D',$value))return false;
    $s=rtrim(strtr($value,'-_','+/'),'=');
    return base64_decode($s.str_repeat('=',(4-strlen($s)%4)%4),true);
}
function push_key_valid(string $key,int $length,bool $point=false):bool{
    $raw=push_b64decode($key);
    return $raw!==false&&strlen($raw)===$length&&(!$point||$raw[0]==="\x04");
}
function push_dependencies_ready():bool {
    static $ready=null;
    if($ready!==null)return $ready;
    if(!is_file(__DIR__.'/../vendor/autoload.php')||!extension_loaded('curl')||!extension_loaded('openssl'))return $ready=false;
    try{require_once __DIR__.'/../vendor/autoload.php';return $ready=class_exists('Minishlink\WebPush\WebPush')&&class_exists('GuzzleHttp\Client')&&class_exists('GuzzleHttp\Psr7\HttpFactory');}
    catch(Throwable $x){error_log('Croata+ Push: dependências não carregadas.');return $ready=false;}
}
function push_configured():bool {
    global $config;
    $subject=trim((string)($config['push_subject']??''));
    $validSubject=(str_starts_with($subject,'mailto:')&&filter_var(substr($subject,7),FILTER_VALIDATE_EMAIL))||(str_starts_with($subject,'https://')&&filter_var($subject,FILTER_VALIDATE_URL));
    return !empty($config['push_enabled']) && public_base()!=='' && $validSubject
      && push_key_valid((string)($config['push_public_key']??''),65,true)
      && push_key_valid((string)($config['push_private_key']??''),32)
      && push_dependencies_ready();
}
function push_endpoint_valid(string $endpoint):bool {
    if($endpoint===''||strlen($endpoint)>2048||!filter_var($endpoint,FILTER_VALIDATE_URL))return false;
    $p=parse_url($endpoint);
    if(!is_array($p)||($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||(isset($p['port'])&&$p['port']!==443))return false;
    $host=strtolower($p['host']);
    // Only recognized browser push providers. Never send requests to arbitrary user URLs.
    return in_array($host,['fcm.googleapis.com','updates.push.services.mozilla.com','web.push.apple.com','push.services.mozilla.com','android.googleapis.com'],true)
       ||preg_match('/^[a-z0-9-]+\.notify\.windows\.com$/D',$host)===1
       ||preg_match('/^[a-z0-9-]+\.web\.push\.apple\.com$/D',$host)===1;
}
function push_secret_hash(string $secret):string {
    if(!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new InputError('Identificador de inscrição inválido.');
    return hash('sha256',$secret);
}
function push_enqueue(int $jobId):void {
    // Called inside the approval transaction. UNIQUE(job_id) prevents repeat alerts on edits.
    $event=query('INSERT IGNORE INTO push_events(job_id) VALUES(?)',[$jobId]);
    if($event->rowCount()!==1)return;
    $eventId=(int)db()->lastInsertId();
    query('INSERT INTO push_deliveries(event_id,subscription_id) SELECT ?,id FROM push_subscriptions',[$eventId]);
}
function push_preferences():void {
    global $config;
    $ready=push_configured();
    ?><section class="panel push-panel"><div class="push-heading"><span class="resource-icon" aria-hidden="true">●</span><div><h2>Notificações de novas vagas</h2><p class="muted">Receba um aviso assim que uma vaga for aprovada e publicada, mesmo fora desta página, quando o navegador permitir.</p></div></div>
    <div id="push-preferences" data-ready="<?=$ready?'1':'0'?>" data-key="<?=e($ready?$config['push_public_key']:'')?>" data-api="push-api.php"><?=csrf_field()?><p id="push-status" role="status" aria-live="polite"><?=$ready?'Verificando suporte do navegador…':'Notificações de vagas temporariamente indisponíveis. Consulte as vagas no portal.'?></p><div class="manage-actions"><button type="button" class="btn" id="push-enable" disabled <?=$ready?'':'hidden'?>>Ativar notificações</button><button type="button" class="btn secondary" id="push-disable" hidden>Desativar notificações</button></div></div>
    <p class="tiny muted">Você pode desativar quando quiser. Não precisa criar conta, informar telefone ou e-mail. A permissão é solicitada apenas quando você toca em ativar.</p></section><?php
}
function push_admin():void {
    require_role('admin');dashboard_start('Notificações','push_admin',true);
    $ready=push_configured();$heartbeat=one("SELECT * FROM service_health WHERE service='push'");$last=one("SELECT MAX(updated_at) last_sent FROM push_deliveries WHERE status='sent'");$subs=scalar('SELECT COUNT(*) FROM push_subscriptions');
    $pending=scalar("SELECT COUNT(*) FROM push_deliveries WHERE status IN ('pending','sending')");
    $sent=scalar("SELECT COUNT(*) FROM push_deliveries WHERE status='sent'");
    $fail=scalar("SELECT COUNT(*) FROM push_deliveries WHERE status='failed'");
    $recent=all("SELECT j.title,j.id,e.created_at,COUNT(d.id) total,COALESCE(SUM(d.status='sent'),0) sent,COALESCE(SUM(d.status='failed'),0) failed,COALESCE(SUM(d.status IN ('pending','sending')),0) pending FROM push_events e JOIN jobs j ON j.id=e.job_id LEFT JOIN push_deliveries d ON d.event_id=e.id GROUP BY e.id,j.id,j.title,e.created_at ORDER BY e.id DESC LIMIT 30");
    ?><div class="section-heading"><div><h1>Notificações de vagas</h1><p>Gerencie os alertas automáticos dos inscritos.</p></div></div><div class="alert <?=$ready?'success':'warning'?>"><?=$ready?'Configuração Web Push detectada. Confirme que o cron está executando e teste o recebimento.':'Ativação pendente: instale dependências e configure VAPID, URL HTTPS e cron conforme o README.'?></div><div class="metrics"><div class="panel metric"><small>Inscrições</small><strong><?=$subs?></strong></div><div class="panel metric"><small>Pendentes</small><strong><?=$pending?></strong></div><div class="panel metric"><small>Aceitas pelo serviço</small><strong><?=$sent?></strong></div></div><section class="panel"><h2>Diagnóstico do serviço</h2><dl><dt>Dependências (autoload)</dt><dd><?=is_file(__DIR__.'/../vendor/autoload.php')?'Detectado':'Ausente'?></dd><dt>Configuração</dt><dd><?=$ready?'Detectada':'Pendente'?></dd><dt>Última execução do cron</dt><dd><?=e($heartbeat?date('d/m/Y H:i',strtotime($heartbeat['last_run'])):'Sem registro')?><?=$heartbeat?' · '.e($heartbeat['state']):''?></dd><dt>Última entrega aceita</dt><dd><?=e(!empty($last['last_sent'])?date('d/m/Y H:i',strtotime($last['last_sent'])):'Sem registro')?></dd></dl><p>Falhas definitivas registradas: <strong><?=$fail?></strong>. A aceitação pelo serviço de push não garante visualização pelo candidato.</p><h2>Últimas aprovações registradas na fila</h2><?php if(!$recent)empty_state('Sem publicações','As novas vagas aprovadas aparecem aqui.');?><?php foreach($recent as $r):?><div class="manage-row"><div><h3><?=e($r['title'])?></h3><p><?=date_br($r['created_at'])?></p></div><div class="tags"><span class="pill status-published"><?=$r['sent']?> aceitas</span><span class="pill status-pending"><?=$r['pending']?> pendentes</span><span class="pill status-rejected"><?=$r['failed']?> falhas</span></div></div><?php endforeach;?></section><?php dashboard_end();
}
