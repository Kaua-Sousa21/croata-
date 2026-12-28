<?php
declare(strict_types=1);
// Falhas de carregamento não devem depender das próprias telas para serem exibidas.
ini_set('display_errors','0');
ini_set('log_errors','1');
function portal_unavailable($message, $status = 503): void {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Croatá+ · Configuração</title><link rel="stylesheet" href="assets/install.css"><main class="installer"><section class="panel"><h1>Croatá+</h1><p class="alert error">'.htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p><a class="button" href="upgrade-220.php">Atualizar banco existente</a><a class="button secondary" href="install.php">Instalação inicial</a></section></main></html>';
    exit;
}
if (PHP_VERSION_ID < 80200) portal_unavailable('Configure PHP 8.2 ou superior na hospedagem.');
try {
    require_once __DIR__.'/app/bootstrap.php';
    require_once __DIR__.'/app/extras.php';
    require_once __DIR__.'/app/evolution.php';
    require_once __DIR__.'/database/005.php';
    require_once __DIR__.'/database/020.php';
    require_once __DIR__.'/app/platform.php';
    require_once __DIR__.'/app/applications210.php';
    require_once __DIR__.'/app/verification210.php';
    require_once __DIR__.'/database/021.php';
    require_once __DIR__.'/database/022.php';
    require_once __DIR__.'/app/commercial.php';
    require_once __DIR__.'/app/commercial_actions.php';
    require_once __DIR__.'/app/commercial_views.php';
    require_once __DIR__.'/app/security200.php';
    require_once __DIR__.'/app/platform_actions.php';
    require_once __DIR__.'/app/platform_views.php';
    require_once __DIR__.'/app/push.php';
    require_once __DIR__.'/app/actions.php';
    require_once __DIR__.'/app/views.php';
    require_once __DIR__.'/app/extras_views.php';
} catch (Throwable $ex) {
    error_log('Croata+ carregamento: '.get_class($ex).' em '.basename($ex->getFile()).':'.$ex->getLine());
    portal_unavailable('Não foi possível carregar o portal. Execute a verificação do instalador ou confira o log da hospedagem.');
}
$page=is_string($_GET['p']??null)?$_GET['p']:'home';
if(!$config){http_response_code(503);layout_start('Configuração');echo '<main class="container narrow"><section class="panel"><h1>Configure o Croatá+</h1><p>Crie config.php a partir de config.example.php e siga o guia README.md. Depois, abra a página de instalação.</p><a class="btn" href="install.php">Instalação</a></section></main>';layout_end();exit;}
try{
    if(!migration_220_ready())portal_unavailable('Atualização do banco necessária. Abra upgrade-220.php e siga UPGRADE.md.');
    if($page==='commercial_event')ad_event();
    if($page==='commercial_image')ad_image();
    if($_SERVER['REQUEST_METHOD']==='POST'){if(request_exceeds_post_limit())throw new InputError('O envio ultrapassa o limite do servidor. Selecione um PDF menor e preencha novamente os dados.');handle_post();}
    if($page==='cv')download_cv();
    if($page==='media')serve_media();
    if($page==='candidate_pdf'){ $u=candidate_user();$p=candidate_profile((int)$u['id']);private_pdf($p['cv_path']??''); }
    if($page==='recruit_csv')recruit_export();
    if($page==='statistics_csv')statistics_export();
    if($page==='calendar')fair_calendar();
    if($page==='sitemap')sitemap_output();
    guard_admin_page($page);
    if($page==='logo')serve_logo();
    if(!commercial_render($page)&&!platform_render($page))render($page);
}catch(InputError $ex){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if($page==='apply'&&is_string($_POST['csrf']??null)&&!empty($_SESSION['csrf'])&&hash_equals($_SESSION['csrf'],$_POST['csrf']))remember_application_fields(positive_id($_GET['id']??0));
        flash($ex->getMessage(),'error');
        $back=['home','job','apply','login','register','dashboard','edit_job','profile','candidates','admin','settings','forgot','reset','report','manage_extras','track','candidate_register','candidate','application','talents','notifications','admin_center','admin_staff','admin_content','admin_create_job','admin_edit_company','security','two_factor','verify_email','statistics','recruitment','talent_review_admin','verifications','commercial','advertise'];
        $target=in_array($page,$back,true)?$page:'home';
        $params=[];if(isset($_GET['id']))$params['id']=positive_id($_GET['id']);if(isset($_GET['tab'])&&is_string($_GET['tab']))$params['tab']=$_GET['tab'];if(isset($_GET['edit']))$params['edit']=positive_id($_GET['edit']);
        go($target,$params);
    }
    http_response_code(403);layout_start('Acesso negado');echo '<main class="container narrow"><section class="panel"><h1>Não foi possível continuar</h1><p>'.e($ex->getMessage()).'</p><a href="'.e(href()).'">Voltar ao início</a></section></main>';layout_end();
}catch(Throwable $ex){
    error_log('Croata+ runtime: '.get_class($ex).' em '.basename($ex->getFile()).':'.$ex->getLine().' (codigo '.$ex->getCode().')');
    http_response_code(500);
    if(!headers_sent()) {layout_start('Indisponível',false);echo '<main class="container narrow"><section class="panel"><h1>Algo não saiu como esperado.</h1><p>Tente novamente. Se o sistema acabou de ser enviado à hospedagem, confira as configurações e execute a instalação.</p><a href="install.php">Instalação inicial</a> · <a href="upgrade-220.php">Atualizar banco existente</a></section></main>';layout_end();}
    else echo '<p class="container">Não foi possível concluir a solicitação.</p>';
}
