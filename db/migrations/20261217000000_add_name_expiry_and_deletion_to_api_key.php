<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * A name someone gives an API key, when it stops working, and when they deleted it.
 *
 * Existing keys get no expiry, so they keep working. A deleted key stays, so usage reports still name it.
 */
final class AddNameExpiryAndDeletionToApiKey extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE api_key
  ADD COLUMN name varchar(100) DEFAULT NULL AFTER api_key,
  ADD COLUMN expires_at datetime DEFAULT NULL AFTER disabled,
  ADD COLUMN deleted_at datetime DEFAULT NULL AFTER expires_at
SQL);
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE api_key DROP COLUMN name, DROP COLUMN expires_at, DROP COLUMN deleted_at');
    }
}
