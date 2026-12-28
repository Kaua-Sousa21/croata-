<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/extras.php';
require __DIR__.'/../app/evolution.php';
require __DIR__.'/../app/platform.php';
require __DIR__.'/../database/020.php';
require __DIR__.'/../database/021.php';
require __DIR__.'/../database/022.php';
require __DIR__.'/../app/applications210.php';
try{
 if(!$config||!migration_210_ready())exit(1);
 if(migration_220_ready())query('DELETE FROM commercial_event_dedup WHERE expires_at<NOW() LIMIT 10000');
 query('DELETE FROM job_view_dedup WHERE view_day<DATE_SUB(CURRENT_DATE(),INTERVAL 2 DAY)');
 query('DELETE FROM email_verifications WHERE expires_at<NOW()');
 query('DELETE FROM password_resets WHERE expires_at<NOW()');
 query('DELETE FROM rate_limits WHERE expires_at<NOW()');
 $days=max(30,min(365,(int)($config['privacy_days']??180)));
 query("DELETE FROM portal_notifications WHERE created_at<DATE_SUB(NOW(),INTERVAL $days DAY)");
 foreach(all("SELECT id,company_id,title,expires_at FROM jobs WHERE status='published' AND expires_at BETWEEN CURRENT_DATE() AND DATE_ADD(CURRENT_DATE(),INTERVAL 3 DAY)") as $j)
  company_notice((int)$j['company_id'],'expiry-'.$j['id'].'-'.$j['expires_at'],'Vaga próxima do vencimento',$j['title'].' · '.date_br($j['expires_at']));
 foreach(all("SELECT application_id FROM application_notice_queue WHERE internal_sent=0 OR (mail_state='pending' AND next_attempt<=NOW()) ORDER BY application_id LIMIT 50") as $r){try{deliver_application_notice((int)$r['application_id']);}catch(Throwable $ex){error_log('Croata+ fila de candidaturas: falha, mantém pendente.');}}
 query("INSERT INTO service_health(service,state) VALUES('maintenance','ok') ON DUPLICATE KEY UPDATE last_run=NOW(),state='ok'");
 echo "Manutenção concluída.\n";
}catch(Throwable $ex){error_log('Croata+ manutenção: '.get_class($ex).' '.$ex->getCode());exit(1);}
