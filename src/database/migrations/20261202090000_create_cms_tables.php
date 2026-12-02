<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;
use Phinx\Util\Literal;

/**
 * Headless CMS storage:
 *  - collections & their field definitions (schema builder)
 *  - per-client API keys for the auto-generated REST API
 */
final class CreateCmsTables extends AbstractMigration
{
    public function up(): void
    {
        $collections = panelTable('cms_collections');
        $fields      = panelTable('cms_fields');
        $apiKeys     = panelTable('cms_api_keys');

        if (!$this->hasTable($collections)) {
            $this->table($collections, [
                'id'      => false,
                'primary_key' => ['id'],
                'engine'  => 'InnoDB',
                'charset' => 'utf8mb3',
            ])
                ->addColumn('id', 'integer', ['identity' => true, 'null' => false])
                ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('slug', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('table_name', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('description', 'text', ['null' => true])
                ->addColumn('icon', 'string', ['limit' => 50, 'default' => 'bi bi-collection'])
                ->addColumn('source', 'string', ['limit' => 20, 'default' => 'db'])
                ->addColumn('schema_file', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('is_api_enabled', 'boolean', ['default' => true])
                ->addColumn('soft_delete', 'boolean', ['default' => true])
                ->addColumn('timestamps_enabled', 'boolean', ['default' => true])
                ->addColumn('sort_field', 'string', ['limit' => 64, 'default' => 'id'])
                ->addColumn('sort_dir', 'string', ['limit' => 4, 'default' => 'desc'])
                ->addColumn('schema_version', 'integer', ['default' => 1])
                ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => Literal::from('CURRENT_TIMESTAMP')])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null])
                ->addIndex(['slug'], ['unique' => true, 'name' => 'cms_collections_slug'])
                ->addIndex(['table_name'], ['unique' => true, 'name' => 'cms_collections_table'])
                ->create();
        }

        if (!$this->hasTable($fields)) {
            $this->table($fields, [
                'id'      => false,
                'primary_key' => ['id'],
                'engine'  => 'InnoDB',
                'charset' => 'utf8mb3',
            ])
                ->addColumn('id', 'integer', ['identity' => true, 'null' => false])
                ->addColumn('collection_id', 'integer', ['null' => false])
                ->addColumn('field', 'string', ['limit' => 64, 'null' => false])
                ->addColumn('label', 'string', ['limit' => 150, 'default' => ''])
                ->addColumn('type', 'string', ['limit' => 30, 'default' => 'text'])
                ->addColumn('db_type', 'string', ['limit' => 30, 'default' => 'string'])
                ->addColumn('length', 'integer', ['null' => true])
                ->addColumn('scale', 'integer', ['null' => true])
                ->addColumn('is_required', 'boolean', ['default' => false])
                ->addColumn('is_unique', 'boolean', ['default' => false])
                ->addColumn('is_index', 'boolean', ['default' => false])
                ->addColumn('default_value', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('options', 'text', ['null' => true])
                ->addColumn('relation', 'text', ['null' => true])
                ->addColumn('showif', 'text', ['null' => true])
                ->addColumn('placeholder', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('searchable', 'boolean', ['default' => false])
                ->addColumn('table_display', 'boolean', ['default' => true])
                ->addColumn('sort_order', 'integer', ['default' => 0])
                ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => Literal::from('CURRENT_TIMESTAMP')])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null])
                ->addIndex(['collection_id', 'field'], ['unique' => true, 'name' => 'cms_fields_collection_field'])
                ->create();
        }

        if (!$this->hasTable($apiKeys)) {
            $this->table($apiKeys, [
                'id'      => false,
                'primary_key' => ['id'],
                'engine'  => 'InnoDB',
                'charset' => 'utf8mb3',
            ])
                ->addColumn('id', 'integer', ['identity' => true, 'null' => false])
                ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('key_prefix', 'string', ['limit' => 16, 'null' => false])
                ->addColumn('key_hash', 'string', ['limit' => 64, 'null' => false])
                ->addColumn('scope', 'string', ['limit' => 50, 'default' => 'read'])
                ->addColumn('collections', 'text', ['null' => true])
                ->addColumn('is_active', 'boolean', ['default' => true])
                ->addColumn('expires_at', 'datetime', ['null' => true])
                ->addColumn('last_used_at', 'datetime', ['null' => true])
                ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => Literal::from('CURRENT_TIMESTAMP')])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => null])
                ->addIndex(['key_hash'], ['unique' => true, 'name' => 'cms_api_keys_hash'])
                ->addIndex(['key_prefix'], ['name' => 'cms_api_keys_prefix'])
                ->create();
        }
    }

    public function down(): void
    {
        foreach ([panelTable('cms_api_keys'), panelTable('cms_fields'), panelTable('cms_collections')] as $table) {
            if ($this->hasTable($table)) {
                $this->table($table)->drop()->save();
            }
        }
    }
}
