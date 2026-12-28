<?php
function migration_210_ready():bool {
    return migration_200_ready()&&scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('application_notice_queue','company_verification','service_health')")===3;
}
function migrate_210():void {
    if(!migration_200_ready())throw new RuntimeException('Atualize para 2.0 primeiro.');
    foreach(explode(';',file_get_contents(__DIR__.'/021.sql')) as $sql)if(trim($sql)!=='')db()->exec($sql);
    // Preserva verificações existentes; não concede nova verificação.
    db()->exec("INSERT IGNORE INTO company_verification(company_id,state,note) SELECT id,'verified','Verificação existente, preservada na migração' FROM companies WHERE verified_at IS NOT NULL AND status='approved'");
    // Somente eventos de publicação explícitos no histórico. Não usar created_at/updated_at como data de publicação.
    db()->exec("UPDATE jobs j JOIN (SELECT job_id,MIN(created_at) published FROM job_history WHERE event='published' GROUP BY job_id) h ON h.job_id=j.id SET j.published_at=h.published WHERE j.published_at IS NULL");
    if(!scalar("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs' AND INDEX_NAME='idx_jobs_publication'"))db()->exec('ALTER TABLE jobs ADD INDEX idx_jobs_publication(published_at,company_id)');
    if(!migration_210_ready())throw new RuntimeException('Migração 2.1 incompleta.');
}
