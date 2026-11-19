-- Base dédiée aux tests automatisés (vidée par les tests d'intégration).
CREATE DATABASE IF NOT EXISTS portail_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON portail_test.* TO 'portail'@'%';
FLUSH PRIVILEGES;
