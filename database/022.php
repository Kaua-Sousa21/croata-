<?php
function migration_220_ready():bool {
    return migration_210_ready()&&scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('commercial_settings','commercial_advertisers','commercial_plans','commercial_campaigns','commercial_campaign_positions','commercial_contracts','commercial_leads','commercial_lead_history','commercial_daily_stats','commercial_event_dedup')")===10&&scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs' AND COLUMN_NAME='publication_source'")===1;
}
function migrate_220():void {
    if(!migration_210_ready())throw new RuntimeException('Atualize para 2.1 primeiro.');
    foreach(explode(';',file_get_contents(__DIR__.'/022.sql')) as $sql)if(trim($sql)!=='')db()->exec($sql);
    if(!scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs' AND COLUMN_NAME='publication_source'"))db()->exec("ALTER TABLE jobs ADD publication_source VARCHAR(24) NOT NULL DEFAULT 'unknown'");
    db()->exec("UPDATE jobs SET publication_source='recorded' WHERE published_at IS NOT NULL AND publication_source='unknown'");
    // Versões 0.4 a 2.1 só inseriam push_events na transação de aprovação.
    // É a data de uma aprovação registrada, não necessariamente a primeira publicação absoluta.
    db()->exec("UPDATE jobs j JOIN push_events p ON p.job_id=j.id SET j.published_at=p.created_at,j.publication_source='push_approval' WHERE j.published_at IS NULL AND p.created_at IS NOT NULL AND p.created_at<=NOW() AND p.created_at>=j.created_at");
    if(!migration_220_ready())throw new RuntimeException('Migração 2.2 incompleta.');
}
