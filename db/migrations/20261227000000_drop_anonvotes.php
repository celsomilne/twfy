<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Drops anonvotes, which held the running totals of visitors' yes and no votes on a Hansard item. Nothing on the
 * Australian site fills or shows it.
 *
 * down() recreates the table empty. The rows are not restored.
 */
final class DropAnonvotes extends AbstractMigration
{
    public function up(): void
    {
        $this->table('anonvotes')->drop()->save();
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE `anonvotes` (
              `epobject_id` int unsigned NOT NULL DEFAULT '0',
              `yes_votes` int unsigned NOT NULL DEFAULT '0',
              `no_votes` int unsigned NOT NULL DEFAULT '0',
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`epobject_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }
}
