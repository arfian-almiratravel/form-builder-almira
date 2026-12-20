-- Creates the dedicated automated-test database on first MySQL initialization.
-- The dev database (MYSQL_DATABASE) and application user are created by the
-- official mysql image entrypoint from environment variables before this runs.
CREATE DATABASE IF NOT EXISTS `form_haji_test`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON `form_haji_test`.* TO 'form_haji'@'%';
FLUSH PRIVILEGES;
