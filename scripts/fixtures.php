<?php
declare(strict_types=1);
// Somente banco isolado de homologação. Nunca use uma cópia com dados pessoais reais.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../database/020.php';
if(getenv('CROATA_TEST_MODE')!=='1'||!$config||!preg_match('/_(test|homolog)$/D',(string)($config['db_name']??''))||!empty($config['mail_enabled'])||!empty($config['push_enabled'])||!empty($config['mail_application_enabled'])){
    fwrite(STDERR,"Recusado: habilite CROATA_TEST_MODE=1 somente em banco separado *_test ou *_homolog com e-mail e push desativados.\n");exit(1);
}
if(!migration_200_ready()){fwrite(STDERR,"Instale 2.0 primeiro.\n");exit(1);}
$cmd=$argv[1]??'';
if($cmd==='generate'){
    $n=filter_var($argv[2]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
    if(!$n){fwrite(STDERR,"Uso: php scripts/fixtures.php generate QUANTIDADE (1-50)\n");exit(1);}
    $batch=bin2hex(random_bytes(8));$label='[TESTE '.$batch.']';$password=bin2hex(random_bytes(12));$hash=password_hash($password,PASSWORD_DEFAULT);
    db()->beginTransaction();
    try{
        for($i=1;$i<=$n;$i++){
            $ce="fixture-".$batch."-empresa-".$i."@example.invalid";$pe="fixture-".$batch."-candidato-".$i."@example.invalid";
            query("INSERT INTO users(name,email,password_hash,role,email_verified_at) VALUES(?,?,?,'company',NOW())",[$label.' Empresa '.$i,$ce,$hash]);$cu=(int)db()->lastInsertId();
            $state=['approved','pending','suspended'][($i-1)%3];
            query("INSERT INTO companies(user_id,name,sector,phone,location,description,status,verified_at) VALUES(?,?,?,?,?,?,?,?)",[$cu,$label.' Empresa '.$i,'Tecnologia','00000000000','Croatá - CE','Registro sintético e isolado.',$state,$state==='approved'?date('Y-m-d H:i:s'):null]);$cid=(int)db()->lastInsertId();
            $jobstate=['published','pending','draft','closed','rejected','paused'][($i-1)%6];
            query("INSERT INTO jobs(company_id,title,category,contract_type,work_mode,location,description,requirements,expires_at,status,first_job,published_at) VALUES(?,?,?,?,?,?,?,?,DATE_ADD(CURRENT_DATE(), INTERVAL 30 DAY),?,?,?)",[$cid,$label.' Auxiliar '.$i,'Tecnologia','Aprendiz','Presencial','Croatá - CE','Vaga fictícia para homologação.','Sem experiência.',$jobstate,1,$jobstate==='published'?date('Y-m-d H:i:s'):null]);$jid=(int)db()->lastInsertId();
            query("INSERT INTO users(name,email,password_hash,role,email_verified_at) VALUES(?,?,?,'candidate',NOW())",[$label.' Candidato '.$i,$pe,$hash]);$pid=(int)db()->lastInsertId();
            query("INSERT INTO candidate_profiles(user_id,city,objective,interest) VALUES(?,?,?,?)",[$pid,'Croatá - CE','Perfil sintético','Tecnologia']);
            $stage=['new','review','shortlisted','interview','selected','not_selected','archived'][($i-1)%7];
            query("INSERT INTO applications(job_id,candidate_id,name,email,phone,location,message,status,public_stage) VALUES(?,?,?,?,?,?,?,?,?)",[$jid,$pid,$label.' Candidato '.$i,$pe,'00000000000','Croatá - CE','Candidatura sintética.',$stage,$stage]);
            $aid=(int)db()->lastInsertId();query('INSERT INTO application_events(application_id,stage) VALUES(?,?)',[$aid,$stage]);
            query("INSERT INTO courses(title,provider,location,modality,cost,description,deadline,status) VALUES(?,?,?,?,?,?,DATE_ADD(CURRENT_DATE(), INTERVAL 30 DAY),?)",[$label.' Curso '.$i,$label.' Entidade','Croatá - CE','Presencial','Gratuito','Curso sintético.',($i%2?'published':'draft')]);
            query("INSERT INTO fairs(title,description,location,starts_at,ends_at,status) VALUES(?,?,?,DATE_ADD(CURRENT_DATE(), INTERVAL 7 DAY),DATE_ADD(CURRENT_DATE(), INTERVAL 8 DAY),?)",[$label.' Feira '.$i,'Feira sintética.','Croatá - CE',($i%2?'published':'draft')]);
            query("INSERT INTO portal_notifications(user_id,event_key,title,body,route,record_id) VALUES(?,?,?,?,?,?)",[$pid,'fixture-'.$batch.'-'.$i,$label.' Notificação','Aviso local simulado.','job',$jid]);
        }
        db()->commit();echo "Lote: $batch\nContas por lote: $n empresas + $n candidatos.\nSenha temporária exclusiva do lote: $password\nEmails terminam em @example.invalid (não entregáveis).\n";
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();fwrite(STDERR,"Geração não concluída. Confira o log PHP.\n");exit(1);}
}elseif(in_array($cmd,['preview','cleanup'],true)){
    $batch=$argv[2]??'';if(!preg_match('/^[a-f0-9]{16}$/D',$batch)){fwrite(STDERR,"Informe o identificador exato do lote.\n");exit(1);}
    $label='[TESTE '.$batch.']%';$pattern='fixture-'.$batch.'-%@example.invalid';
    $counts=[
        'users'=>scalar('SELECT COUNT(*) FROM users WHERE name LIKE ? AND email LIKE ?',[$label,$pattern]),
        'companies'=>scalar('SELECT COUNT(*) FROM companies c JOIN users u ON u.id=c.user_id WHERE u.email LIKE ?',[$pattern]),
        'jobs'=>scalar('SELECT COUNT(*) FROM jobs j JOIN companies c ON c.id=j.company_id JOIN users u ON u.id=c.user_id WHERE u.email LIKE ?',[$pattern]),
        'applications'=>scalar('SELECT COUNT(*) FROM applications WHERE name LIKE ? AND email LIKE ?',[$label,$pattern]),
        'courses'=>scalar('SELECT COUNT(*) FROM courses WHERE title LIKE ? AND provider LIKE ?',[$label,$label]),
        'fairs'=>scalar('SELECT COUNT(*) FROM fairs WHERE title LIKE ?',[$label])
    ];
    echo json_encode($counts,JSON_PRETTY_PRINT).PHP_EOL;
    if($cmd==='preview'){echo "Prévia somente. Dependências por FK incluem eventos, favoritos e avisos.
";exit;}
    if(($argv[3]??'')!=='--confirm' || ($argv[4]??'')!=='--backup-confirmed'){fwrite(STDERR,"Recusado: execute preview, faça backup e confirme --confirm --backup-confirmed.
");exit(1);}
    db()->beginTransaction();
    try{
        // Não apague um lote que ganhou candidaturas externas ou vínculos com registros não sintéticos.
        if(scalar("SELECT COUNT(*) FROM applications a JOIN jobs j ON j.id=a.job_id JOIN companies c ON c.id=j.company_id JOIN users u ON u.id=c.user_id WHERE u.email LIKE ? AND a.email NOT LIKE ?",[$pattern,$pattern])||
           scalar("SELECT COUNT(*) FROM jobs j JOIN companies c ON c.id=j.company_id JOIN users u ON u.id=c.user_id WHERE u.email LIKE ? AND j.title NOT LIKE ?",[$pattern,$label])||
           scalar("SELECT COUNT(*) FROM applications WHERE email LIKE ? AND cv_path IS NOT NULL",[$pattern])){
            throw new RuntimeException('Há vínculos adicionais ou arquivos de currículo; revisão manual necessária.');
        }
        query('DELETE FROM applications WHERE name LIKE ? AND email LIKE ?',[$label,$pattern]);
        query('DELETE FROM courses WHERE title LIKE ? AND provider LIKE ?',[$label,$label]);
        query('DELETE FROM fairs WHERE title LIKE ?',[$label]);
        query('DELETE FROM users WHERE name LIKE ? AND email LIKE ?',[$label,$pattern]);
        db()->commit();error_log("Croata+ homologação: limpeza de lote sintético ".$batch);echo "Limpeza seletiva do lote concluída.\n";
    }catch(Throwable $ex){if(db()->inTransaction())db()->rollBack();fwrite(STDERR,"Limpeza recusada. Revise o lote e seus vínculos manualmente.\n");exit(1);}
}else{fwrite(STDERR,"Uso: php scripts/fixtures.php generate 10 | php scripts/fixtures.php cleanup ID_DO_LOTE\n");exit(1);}
