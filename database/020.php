<?php
function migration_200_columns(): array {
    return [
        'users'=>['email_verified_at'=>'DATETIME NULL','admin_scope'=>"VARCHAR(24) NOT NULL DEFAULT 'root'",'totp_secret'=>'VARCHAR(255) NULL','totp_last_step'=>'BIGINT UNSIGNED NULL','disabled_at'=>'DATETIME NULL'],
        'applications'=>['candidate_id'=>'BIGINT UNSIGNED NULL','public_stage'=>"VARCHAR(40) NOT NULL DEFAULT 'new'",'cv_viewed_at'=>'DATETIME NULL','hired_at'=>'DATETIME NULL','answers'=>'TEXT NULL'],
        'application_events'=>['visible'=>'TINYINT(1) NOT NULL DEFAULT 1'],
        'jobs'=>['schedule'=>"VARCHAR(100) NOT NULL DEFAULT ''",'desired'=>"TEXT NULL",'accessibility'=>"VARCHAR(500) NOT NULL DEFAULT ''",'questions'=>"TEXT NULL"],
        'companies'=>['history'=>"TEXT NULL",'culture'=>"TEXT NULL",'general_benefits'=>"TEXT NULL",'social_url'=>"VARCHAR(255) NOT NULL DEFAULT ''",'review_note'=>"VARCHAR(255) NOT NULL DEFAULT ''"],
        'courses'=>['category'=>"VARCHAR(80) NOT NULL DEFAULT ''",'hours'=>'INT UNSIGNED NULL','certificate'=>'TINYINT(1) NOT NULL DEFAULT 0','free_course'=>'TINYINT(1) NOT NULL DEFAULT 0'],
        'fairs'=>['schedule'=>"TEXT NULL",'guidance'=>"TEXT NULL",'map_url'=>"VARCHAR(500) NOT NULL DEFAULT ''"]
    ];
}
function migration_200_ready(): bool {
    $required=migration_200_columns();
    $rows=all("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','applications','application_events','jobs','companies','courses','fairs')");
    $found=[];foreach($rows as $r)$found[$r['TABLE_NAME']][$r['COLUMN_NAME']]=$r['COLUMN_TYPE'];
    foreach($required as $table=>$columns)if(array_diff(array_keys($columns),array_keys($found[$table]??[])))return false;
    if(!str_contains($found['users']['role']??'',"'candidate'")||!str_contains($found['applications']['status']??'',"'archived'")||!str_contains($found['jobs']['status']??'',"'draft'"))return false;
    if(!scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='candidate_profiles' AND COLUMN_NAME='talent_reviewed_at'"))return false;
    return scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('candidate_profiles','candidate_favorites','email_verifications','portal_notifications','recruitment_notes','recruitment_interviews','job_view_dedup','job_daily_views','company_media','content_media','portal_audit','talent_invites','portal_content','portal_taxonomy')")===14;
}
function migrate_200(): void {
    if(!migration_050_ready())migrate_050();
    foreach(migration_200_columns() as $table=>$columns)foreach($columns as $col=>$definition){
        if(!scalar('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$col])){
            db()->exec("ALTER TABLE `$table` ADD COLUMN `$col` $definition");
            // Só na primeira criação: preserve o estado público das candidaturas anteriores.
            if($table==='applications'&&$col==='public_stage')db()->exec("UPDATE applications SET public_stage=COALESCE(status,'new')");
        }
    }
    $enum=one("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='role'");
    if(($enum['COLUMN_TYPE']??'')==="enum('admin','company')")db()->exec("ALTER TABLE users MODIFY role ENUM('admin','company','candidate') NOT NULL DEFAULT 'company'");
    elseif(($enum['COLUMN_TYPE']??'')!=="enum('admin','company','candidate')")throw new RuntimeException('Enum de usuários incompatível.');
    $enum=one("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='applications' AND COLUMN_NAME='status'");
    if(($enum['COLUMN_TYPE']??'')==="enum('new','review','contacted','selected','not_selected')")db()->exec("ALTER TABLE applications MODIFY status ENUM('new','review','contacted','selected','not_selected','viewed','shortlisted','interview','archived','closed') DEFAULT 'new'");
    elseif(!str_contains($enum['COLUMN_TYPE']??'',"'archived'"))throw new RuntimeException('Enum de candidaturas incompatível.');
    if(!scalar("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='applications' AND INDEX_NAME='idx_candidate'"))db()->exec('ALTER TABLE applications ADD INDEX idx_candidate(candidate_id)');
    if(!scalar("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='applications' AND CONSTRAINT_NAME='fk_application_candidate'"))db()->exec('ALTER TABLE applications ADD CONSTRAINT fk_application_candidate FOREIGN KEY(candidate_id) REFERENCES users(id) ON DELETE SET NULL');
    foreach(explode(';',file_get_contents(__DIR__.'/020.sql')) as $sql)if(trim($sql)!=='')db()->exec($sql);
    if(!scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='candidate_profiles' AND COLUMN_NAME='talent_reviewed_at'"))db()->exec('ALTER TABLE candidate_profiles ADD COLUMN talent_reviewed_at DATETIME NULL');
    if(!migration_200_ready())throw new RuntimeException('Estrutura 2.0 incompleta.');
}
