<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;
use Phinx\Util\Literal;

/**
 * Audit trail storage for the MySQL driver.
 *
 * The SQLite driver does not need this migration: each monthly SQLite file
 * creates its own `audit_logs` table lazily on first write.
 */
final class CreateAuditLogsTable extends AbstractMigration
{
    public function up(): void
    {
        $table = panelTable('audit_logs');

        if ($this->hasTable($table)) {
            return;
        }

        $adapterType = $this->getAdapter()->getAdapterType();
        $isMysql     = in_array($adapterType, ['mysql', 'mariadb'], true);

        $options = [
            'id'          => false,
            'primary_key' => ['id'],
        ];
        if ($isMysql) {
            $options['engine']    = 'InnoDB';
            $options['collation'] = 'utf8mb4_general_ci';
        }

        $this->table($table, $options)
            ->addColumn('id', 'integer', ['identity' => true, 'null' => false])
            ->addColumn('trace_id', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('actor_id', 'biginteger', ['null' => true])
            ->addColumn('actor_type', 'string', ['limit' => 32, 'default' => 'user'])
            ->addColumn('action', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('subject_type', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('subject_id', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'success'])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('metadata', $isMysql ? 'json' : 'text', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => Literal::from('CURRENT_TIMESTAMP')])
            ->addIndex(['actor_id'], ['name' => 'audit_logs_actor_id_idx'])
            ->addIndex(['action'], ['name' => 'audit_logs_action_idx'])
            ->addIndex(['created_at'], ['name' => 'audit_logs_created_at_idx'])
            ->create();
    }

    public function down(): void
    {
        $table = panelTable('audit_logs');

        if ($this->hasTable($table)) {
            $this->table($table)->drop()->save();
        }
    }
}
