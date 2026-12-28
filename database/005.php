<?php
// Migração aditiva para bancos na versão 0.4.6. DDL não é transacional em MySQL.
function migration_050_columns(): array {
    return [
        'jobs'=>[
            'district'=>"VARCHAR(100) NOT NULL DEFAULT ''",
            'education'=>"VARCHAR(80) NOT NULL DEFAULT ''",
            'experience_level'=>"VARCHAR(40) NOT NULL DEFAULT ''",
            'first_job'=>"TINYINT(1) NOT NULL DEFAULT 0",
            'pcd'=>"TINYINT(1) NOT NULL DEFAULT 0",
            'openings'=>"INT UNSIGNED NULL",
            'work_hours'=>"VARCHAR(100) NOT NULL DEFAULT ''",
            'salary_min'=>"DECIMAL(12,2) NULL",
            'salary_max'=>"DECIMAL(12,2) NULL",
            'published_at'=>"DATETIME NULL"
        ],
        'companies'=>['verified_at'=>"DATETIME NULL"],
        'applications'=>['tracking_hash'=>"CHAR(64) NULL", 'withdrawn_at'=>"DATETIME NULL"]
    ];
}
function migration_050_ready(): bool {
    foreach(migration_050_columns() as $table=>$columns) {
        $present=array_column(all('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]),'COLUMN_NAME');
        if(array_diff(array_keys($columns),$present))return false;
    }
    $type=one("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs' AND COLUMN_NAME='status'");
    return $type && str_contains($type['COLUMN_TYPE'],"'draft'") && str_contains($type['COLUMN_TYPE'],"'paused'") && str_contains($type['COLUMN_TYPE'],"'archived'")
        && scalar("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='applications' AND INDEX_NAME='uq_tracking_hash'")===1
        && scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('job_history','application_events')")===2;
}
function migrate_050(): void {
    foreach(migration_050_columns() as $table=>$columns) {
        foreach($columns as $column=>$definition) {
            if(!scalar('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]))
                db()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
    $status=one("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs' AND COLUMN_NAME='status'");
    if(!$status || !str_contains($status['COLUMN_TYPE'],"'archived'")){
        // Só admite o enum conhecido; nunca converte estados de versões desconhecidas.
        if(($status['COLUMN_TYPE']??'')!=="enum('pending','published','rejected','closed')")throw new RuntimeException('Enum de vagas incompatível.');
        db()->exec("ALTER TABLE jobs MODIFY status ENUM('pending','published','rejected','closed','draft','paused','archived') NOT NULL DEFAULT 'pending'");
    }
    if(!scalar("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='applications' AND INDEX_NAME='uq_tracking_hash'"))db()->exec('ALTER TABLE applications ADD UNIQUE KEY uq_tracking_hash (tracking_hash)');
    foreach(explode(';',file_get_contents(__DIR__.'/005.sql')) as $sql)if(trim($sql)!=='')db()->exec($sql);
    if(!migration_050_ready())throw new RuntimeException('Estrutura incompleta.');
}
