<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/platform.php';
require __DIR__.'/../app/applications210.php';
require __DIR__.'/../database/020.php';
require __DIR__.'/../database/021.php';
try{
    if(!$config||!migration_210_ready())exit(1);
    $deadline=microtime(true)+35;
    foreach(all("SELECT application_id FROM application_notice_queue WHERE internal_sent=0 OR (mail_state='pending' AND next_attempt<=NOW()) ORDER BY application_id LIMIT 30") as $r){
        if(microtime(true)>$deadline)break;
        try{deliver_application_notice((int)$r['application_id']);}catch(Throwable $ex){error_log('Croata+ fila candidatura: falha, mantém pendente.');}
    }
    query("INSERT INTO service_health(service,state) VALUES('application_notice','ok') ON DUPLICATE KEY UPDATE last_run=NOW(),state='ok'");echo "Fila de candidaturas processada.\n";
}catch(Throwable $ex){error_log('Croata+ worker candidatura: '.get_class($ex));exit(1);}
