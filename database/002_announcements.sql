CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY categories_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS announcements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('draft', 'scheduled', 'published') NOT NULL DEFAULT 'draft',
    scheduled_at DATETIME(6) NULL,
    published_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY announcements_public_feed (status, published_at DESC, id DESC),
    KEY announcements_category_feed (category_id, status, published_at DESC, id DESC),
    KEY announcements_schedule (status, scheduled_at, id),
    KEY announcements_recent_activity (updated_at DESC, id DESC),
    CONSTRAINT announcements_category_fk FOREIGN KEY (category_id) REFERENCES categories (id),
    CONSTRAINT announcements_author_fk FOREIGN KEY (author_id) REFERENCES users (id),
    CONSTRAINT announcements_status_dates CHECK (
        (status = 'draft' AND scheduled_at IS NULL AND published_at IS NULL)
        OR (status = 'scheduled' AND scheduled_at IS NOT NULL AND published_at IS NULL)
        OR (status = 'published' AND scheduled_at IS NULL AND published_at IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO categories (slug, name) VALUES
    ('updates', 'Обновления'),
    ('tournaments', 'Турниры'),
    ('community', 'Сообщество')
ON DUPLICATE KEY UPDATE slug = categories.slug;
