<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Drops mentions, which held links from a speech to other pages that mention it. Nothing on the
 * Australian site fills or shows it.
 *
 * down() recreates the table empty. The rows are not restored.
 */
final class DropMentions extends AbstractMigration
{
    public function up(): void
    {
        $this->table('mentions')->drop()->save();
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE `mentions` (
              `mention_id` int NOT NULL AUTO_INCREMENT,
              `gid` varchar(100) DEFAULT NULL,
              `type` int NOT NULL,
              `date` date DEFAULT NULL,
              `url` varchar(255) DEFAULT NULL,
              `mentioned_gid` varchar(100) DEFAULT NULL,
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`mention_id`),
              UNIQUE KEY `all_values` (`gid`,`type`,`date`,`url`,`mentioned_gid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }
}
