CREATE TABLE IF NOT EXISTS mail_outbox (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind ENUM('confirmation', 'announcement') NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    announcement_id BIGINT UNSIGNED NULL,
    confirmation_token VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
    status ENUM('queued', 'processing', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'queued',
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    last_result VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at DATETIME(6) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_outbox_announcement_user (announcement_id, user_id),
    KEY ix_outbox_pending (status, next_attempt_at, id),
    CONSTRAINT fk_outbox_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_outbox_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (id),
    CONSTRAINT chk_outbox_kind CHECK (
        (kind = 'announcement' AND announcement_id IS NOT NULL AND confirmation_token IS NULL)
        OR (kind = 'confirmation' AND announcement_id IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS mail_attempts (
    outbox_id BIGINT UNSIGNED NOT NULL,
    attempt_number SMALLINT UNSIGNED NOT NULL,
    outcome ENUM('started', 'smtp_accepted', 'retry_scheduled', 'failed', 'skipped', 'interrupted') NOT NULL,
    result_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    started_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at DATETIME(6) NULL,
    PRIMARY KEY (outbox_id, attempt_number),
    CONSTRAINT fk_attempt_outbox FOREIGN KEY (outbox_id) REFERENCES mail_outbox (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
