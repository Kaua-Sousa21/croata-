<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';require __DIR__.'/app/extras.php';require __DIR__.'/app/push.php';
header('Content-Type: application/json; charset=utf-8');
function push_reply(array $data,int $status=200):never{http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
try{
    if($_SERVER['REQUEST_METHOD']!=='POST')push_reply(['ok'=>false,'message'=>'Método não permitido.'],405);
    if((int)($_SERVER['CONTENT_LENGTH']??0)>12000)push_reply(['ok'=>false,'message'=>'Requisição grande demais.'],413);
    assert_csrf();
    if(!$config)push_reply(['ok'=>false,'message'=>'Serviço indisponível.'],503);
    $action=choice('action',['subscribe','unsubscribe','status']);
    throttle('push-'.$action,30,15);
    $endpoint=text_input('endpoint',2048);if(!push_endpoint_valid($endpoint))throw new InputError('Este serviço de notificações não é compatível com o portal.');
    $hash=hash('sha256',$endpoint);$secret=push_secret_hash(text_input('secret',64));
    $row=one('SELECT id,remove_hash FROM push_subscriptions WHERE endpoint_hash=?',[$hash]);
    if($action==='status')push_reply(['ok'=>true,'active'=>$row&&hash_equals($row['remove_hash'],$secret)]);
    if($action==='unsubscribe'){
        if($row&&hash_equals($row['remove_hash'],$secret))query('DELETE FROM push_subscriptions WHERE id=?',[$row['id']]);
        // Idempotent; avoid disclosing other subscription existence.
        push_reply(['ok'=>true]);
    }
    if(!push_configured())push_reply(['ok'=>false,'message'=>'Alertas ainda não configurados.'],503);
    if(empty($_POST['consent']))throw new InputError('Confirme que deseja receber notificações.');
    $key=text_input('p256dh',120);$auth=text_input('auth',80);
    if(!push_key_valid($key,65,true)||!push_key_valid($auth,16))throw new InputError('Chaves do navegador inválidas.');
    if($row){
        if(!hash_equals($row['remove_hash'],$secret))throw new InputError('Inscrição anterior sem credencial local. Desative no navegador e ative novamente.');
        query('UPDATE push_subscriptions SET public_key=?,auth_token=?,last_seen=NOW() WHERE id=?',[$key,$auth,$row['id']]);
    }else{
        if(scalar('SELECT COUNT(*) FROM push_subscriptions')>=10000)push_reply(['ok'=>false,'message'=>'Limite temporário de inscrições atingido.'],503);
        try{query('INSERT INTO push_subscriptions(endpoint_hash,endpoint,public_key,auth_token,remove_hash) VALUES(?,?,?,?,?)',[$hash,$endpoint,$key,$auth,$secret]);}
        catch(PDOException $ex){if($ex->getCode()==='23000')throw new InputError('Inscrição já registrada. Recarregue a página.');throw $ex;}
    }
    push_reply(['ok'=>true]);
}catch(InputError $ex){push_reply(['ok'=>false,'message'=>$ex->getMessage()],400);}
catch(Throwable $ex){error_log('Croata+ push-api: falha interna.');push_reply(['ok'=>false,'message'=>'Não foi possível concluir a operação.'],500);}
