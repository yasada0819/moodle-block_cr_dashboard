<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_block_cr_dashboard_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026052001) {

        // block_cr_dashboard_perms
        $table = new xmldb_table('block_cr_dashboard_perms');
        $table->add_field('id',          XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('dashboardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('pluginname',  XMLDB_TYPE_CHAR,    '64', null, XMLDB_NOTNULL);
        $table->add_field('formdata',    XMLDB_TYPE_TEXT,    null, null, null);
        $table->add_field('sortorder',   XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary',   XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('fk_dashid', XMLDB_KEY_FOREIGN, ['dashboardid'], 'block_cr_dashboard', ['id']);
        // インデックスは外部キーが自動生成するため明示追加不要

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // block_cr_dashboard_permcfg
        $table2 = new xmldb_table('block_cr_dashboard_permcfg');
        $table2->add_field('id',            XMLDB_TYPE_INTEGER, '10',  null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table2->add_field('dashboardid',   XMLDB_TYPE_INTEGER, '10',  null, XMLDB_NOTNULL);
        $table2->add_field('conditionexpr', XMLDB_TYPE_CHAR,    '255', null, null);
        $table2->add_key('primary',   XMLDB_KEY_PRIMARY, ['id']);
        $table2->add_key('fk_dashid', XMLDB_KEY_FOREIGN, ['dashboardid'], 'block_cr_dashboard', ['id']);
        // インデックスは外部キーが自動生成するため明示追加不要

        if (!$dbman->table_exists($table2)) {
            $dbman->create_table($table2);
        }

        upgrade_block_savepoint(true, 2026052001, 'cr_dashboard');
    }

    return true;
}
