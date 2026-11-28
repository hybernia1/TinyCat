<?php
declare(strict_types=1);

// Current inbox baseline; subjects are opaque to core.
return static function (\PDO $pdo): void {
    if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') { throw new \RuntimeException('MySQL or MariaDB is required.'); }
    $pdo->exec('CREATE TABLE IF NOT EXISTS notifications (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, actor_id INT UNSIGNED NULL, subject_id BIGINT UNSIGNED NULL, type VARCHAR(40) NOT NULL, notification_key VARCHAR(190) NOT NULL, payload_json LONGTEXT NULL, read_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY notifications_key_unique(user_id, notification_key), KEY notifications_user_index(user_id, read_at, created_at), KEY notifications_actor_index(actor_id, created_at), KEY notifications_subject_index(type, subject_id), CONSTRAINT fk_notifications_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_notifications_actor FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $query = $pdo->query('SHOW INDEX FROM notifications');
    if ($query === false) { throw new \RuntimeException('Cannot inspect notification indexes.'); }
    $existing = array_column($query->fetchAll(\PDO::FETCH_ASSOC), 'Key_name');
    foreach (['notifications_user_created_id_index' => 'user_id, created_at DESC, id DESC', 'notifications_user_id_index' => 'user_id, id'] as $name => $columns) {
        if (!in_array($name, $existing, true)) { $pdo->exec('CREATE INDEX ' . $name . ' ON notifications (' . $columns . ')'); }
    }

};
