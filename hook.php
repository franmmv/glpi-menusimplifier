<?php

use GlpiPlugin\Menusimplifier\MenuSimplifier;

function plugin_menusimplifier_install(): bool
{
    global $DB;

    $table = MenuSimplifier::TABLE;
    if (!$DB->tableExists($table)) {
        $sql = <<<'SQL'
            CREATE TABLE %s (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `groups_id` int unsigned NOT NULL,
              `enabled` tinyint(1) NOT NULL DEFAULT 1,
              `hidden_sections` mediumtext NOT NULL,
              `hidden_items` mediumtext NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `groups_id` (`groups_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL;
        $DB->doQuery(sprintf($sql, $DB::quoteName($table)));
    }

    return $DB->tableExists($table);
}

function plugin_menusimplifier_uninstall(): bool
{
    global $DB;

    $DB->dropTable(MenuSimplifier::TABLE, true);
    return !$DB->tableExists(MenuSimplifier::TABLE);
}
