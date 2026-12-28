<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/extras.php';
require __DIR__.'/../app/push.php';

function push_heartbeat(string $state):void {try{query("INSERT INTO service_health(service,state) VALUES('push',?) ON DUPLICATE KEY UPDATE last_run=NOW(),state=VALUES(state)",[$state]);}catch(Throwable $ex){error_log('Croata+ push: diagnóstico indisponível.');}}
if(!push_configured()){push_heartbeat('not_configured');fwrite(STDERR,"Croata+: Web Push não configurado.\n");exit(0);}
require_once __DIR__.'/../vendor/autoload.php';
$lock='croata_push_'.substr(hash('sha256',$config['db_name']),0,32);
if((int)query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)exit(0);
try{
    // Expired announcements are never sent. An interrupted send is not retried to avoid duplicates.
    query("UPDATE push_deliveries SET status='failed' WHERE status='sending' AND updated_at<DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
    query("UPDATE push_deliveries d JOIN push_events e ON e.id=d.event_id SET d.status='skipped' WHERE d.status='pending' AND e.created_at<DATE_SUB(NOW(),INTERVAL 24 HOUR)");
    query("DELETE FROM push_deliveries WHERE updated_at<DATE_SUB(NOW(),INTERVAL 90 DAY) AND status IN ('sent','failed','skipped')");
    query("DELETE FROM push_subscriptions WHERE last_seen<DATE_SUB(NOW(),INTERVAL 365 DAY)");
    $client=new GuzzleHttp\Client(['timeout'=>10,'connect_timeout'=>5,'allow_redirects'=>false,'http_errors'=>false,'verify'=>true]);
    $factory=new GuzzleHttp\Psr7\HttpFactory();
    $webPush=new Minishlink\WebPush\WebPush(['VAPID'=>[
        'subject'=>$config['push_subject'],'publicKey'=>$config['push_public_key'],'privateKey'=>$config['push_private_key'],
    ]],['TTL'=>3600,'urgency'=>'normal'],$client,$factory,$factory);
    $webPush->setReuseVAPIDHeaders(true);
    $batch=all("SELECT d.id,d.attempts,d.subscription_id,e.job_id FROM push_deliveries d JOIN push_events e ON e.id=d.event_id WHERE d.status='pending' AND d.next_attempt<=NOW() ORDER BY d.id LIMIT 25");
    $deadline=microtime(true)+40;
    foreach($batch as $r){
        if(microtime(true)>$deadline)break;
        // Refresh subscription and public status immediately before attempting delivery.
        $sub=one('SELECT endpoint,public_key,auth_token FROM push_subscriptions WHERE id=?',[$r['subscription_id']]);
        $j=public_job((int)$r['job_id']);
        if(!$sub || !$j){query("UPDATE push_deliveries SET status='skipped' WHERE id=? AND status='pending'",[$r['id']]);continue;}
        if(!push_endpoint_valid($sub['endpoint'])||!push_key_valid($sub['public_key'],65,true)||!push_key_valid($sub['auth_token'],16)){
            query('DELETE FROM push_subscriptions WHERE id=?',[$r['subscription_id']]);continue;
        }
        if(query("UPDATE push_deliveries SET status='sending',attempts=attempts+1 WHERE id=? AND status='pending'",[$r['id']])->rowCount()!==1)continue;
        $payload=json_encode(['jobId'=>(int)$j['id'],'title'=>'Nova vaga no Croatá+','body'=>mb_strimwidth($j['title'].' · '.$j['company_name'].' · '.$j['location'],0,170,'…')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        try{
            $subscription=Minishlink\WebPush\Subscription::create(['endpoint'=>$sub['endpoint'],'publicKey'=>$sub['public_key'],'authToken'=>$sub['auth_token'],'contentEncoding'=>'aes128gcm']);
            $report=$webPush->sendOneNotification($subscription,$payload);
            if($report->isSuccess()){
                query("UPDATE push_deliveries SET status='sent' WHERE id=?",[$r['id']]);
            }elseif($report->isSubscriptionExpired()){
                query('DELETE FROM push_subscriptions WHERE id=?',[$r['subscription_id']]);
            }else{
                $code=$report->getResponse()?->getStatusCode();
                // Retry only explicit temporary HTTP responses, not ambiguous network failures.
                if(($code===429||($code>=500&&$code<600))&&(int)$r['attempts']<2){
                    query("UPDATE push_deliveries SET status='pending',next_attempt=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE id=?",[$r['id']]);
                }else query("UPDATE push_deliveries SET status='failed' WHERE id=?",[$r['id']]);
            }
        }catch(Throwable $ex){
            query("UPDATE push_deliveries SET status='failed' WHERE id=?",[$r['id']]);
            error_log('Croata+ push worker: falha em uma entrega.');
        }
    }
    push_heartbeat('ok');echo "Croata+: execução de fila concluída.\n";
} catch(Throwable $ex){push_heartbeat('failed');error_log('Croata+ push worker: falha na fila.');exit(1);}
finally{query('SELECT RELEASE_LOCK(?)',[$lock]);}
