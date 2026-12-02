<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Per-collection switch controlling whether the entry menu is injected into
 * the panel sidebar.
 */
final class AddShowInMenuToCmsCollections extends AbstractMigration
{
    public function up(): void
    {
        $table = panelTable('cms_collections');

        if (!$this->hasTable($table)) {
            return;
        }

        if (!$this->table($table)->hasColumn('show_in_menu')) {
            $this->table($table)
                ->addColumn('show_in_menu', 'boolean', ['default' => true, 'null' => false, 'after' => 'timestamps_enabled'])
                ->update();
        }
    }

    public function down(): void
    {
        $table = panelTable('cms_collections');

        if ($this->hasTable($table) && $this->table($table)->hasColumn('show_in_menu')) {
            $this->table($table)->removeColumn('show_in_menu')->update();
        }
    }
}
