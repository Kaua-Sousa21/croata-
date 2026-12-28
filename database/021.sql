CREATE TABLE IF NOT EXISTS application_notice_queue (
 application_id BIGINT UNSIGNED PRIMARY KEY,
 internal_sent TINYINT(1) NOT NULL DEFAULT 0,
 mail_state ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 next_attempt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE,
 INDEX idx_notice_pending(mail_state,next_attempt), INDEX idx_notice_internal(internal_sent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS company_verification (
 company_id BIGINT UNSIGNED PRIMARY KEY,
 state ENUM('requested','review','correction','verified','rejected') NOT NULL DEFAULT 'requested',
 note VARCHAR(500) NOT NULL DEFAULT '',
 requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
 INDEX(state,requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS service_health (
 service VARCHAR(40) PRIMARY KEY,
 last_run DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 state VARCHAR(40) NOT NULL DEFAULT '',
 detail VARCHAR(200) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
