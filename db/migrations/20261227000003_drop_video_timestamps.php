<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Drops video_timestamps, which held volunteers' matches between speeches and video of the UK Parliament. Nothing on the
 * Australian site fills or shows it.
 *
 * down() recreates the table empty. The rows are not restored.
 */
final class DropVideoTimestamps extends AbstractMigration
{
    public function up(): void
    {
        $this->table('video_timestamps')->drop()->save();
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE `video_timestamps` (
              `id` int NOT NULL AUTO_INCREMENT,
              `gid` varchar(100) NOT NULL,
              `user_id` int DEFAULT NULL,
              `atime` time NOT NULL,
              `deleted` tinyint(1) NOT NULL DEFAULT '0',
              `whenstamped` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `gid_user_id` (`gid`,`user_id`),
              KEY `gid` (`gid`),
              KEY `deleted` (`deleted`),
              KEY `user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }
}
