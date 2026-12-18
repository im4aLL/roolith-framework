<?php

use Roolith\Store\Interfaces\DatabaseInterface;
use Roolith\Migration\Interfaces\MigrationInterface;

class _Migration_20261218040258_e100_CreateAdminLoginAttemptsTable implements MigrationInterface
{
    /**
     * Create the admin_login_attempts audit and rate-limit table.
     *
     * @param DatabaseInterface $db
     * @return void
     */
    public function up(DatabaseInterface $db): void
    {
        $db->execute("
            CREATE TABLE IF NOT EXISTS `admin_login_attempts` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `email` varchar(150) NOT NULL,
                `ip_address` varchar(45) NOT NULL,
                `user_agent` varchar(500) DEFAULT NULL,
                `status` enum('failed','locked','success') NOT NULL,
                `reason` varchar(100) DEFAULT NULL,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                KEY `idx_ip_status_created` (`ip_address`, `status`, `created_at`),
                KEY `idx_email_status_created` (`email`, `status`, `created_at`),
                KEY `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /**
     * Drop the admin_login_attempts table.
     *
     * @param DatabaseInterface $db
     * @return void
     */
    public function down(DatabaseInterface $db): void
    {
        $db->execute('DROP TABLE IF EXISTS `admin_login_attempts`');
    }
}
