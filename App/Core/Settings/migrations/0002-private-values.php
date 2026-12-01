<?php
declare(strict_types=1);

return static function (\PDO $pdo): void {
    $pdo->exec("UPDATE settings SET autoload = 0 WHERE setting_key IN ('cron.token', 'security.captcha.secret_key', 'email.smtp')");
};
