<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Drops pbc_members, which held who sat on each UK Public Bill Committee and how often they came. Nothing on the
 * Australian site fills or shows it.
 *
 * down() recreates the table empty. The rows are not restored.
 */
final class DropPbcMembers extends AbstractMigration
{
    public function up(): void
    {
        $this->table('pbc_members')->drop()->save();
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE `pbc_members` (
              `id` int NOT NULL AUTO_INCREMENT,
              `member_id` int NOT NULL DEFAULT '0',
              `chairman` tinyint(1) NOT NULL DEFAULT '0',
              `bill_id` int NOT NULL DEFAULT '0',
              `sitting` varchar(4) NOT NULL DEFAULT '',
              `attending` tinyint(1) NOT NULL DEFAULT '0',
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `member_id` (`member_id`),
              KEY `bill_id` (`bill_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }
}
