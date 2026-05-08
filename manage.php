<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * manage.php — ダッシュボード一覧・作成・削除
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$delete   = optional_param('delete',   0, PARAM_INT);
$confirm  = optional_param('confirm',  0, PARAM_INT);

// ---- コース・ログイン確認 --------------------------------------------------
if ((int)$courseid === SITEID) {
    require_login();
    $context = context_system::instance();
    $course  = $DB->get_record('course', ['id' => SITEID], '*', MUST_EXIST);
} else {
    $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
    require_login($course);
    $context = context_course::instance($courseid);
}

require_capability('block/cr_dashboard:manage', $context);

// ---- 削除処理 --------------------------------------------------------------
if ($delete && $confirm) {
    require_sesskey();
    $dash = $DB->get_record('block_cr_dashboard', ['id' => $delete], '*', MUST_EXIST);

    // このコースのダッシュボードのみ削除可
    if ((int)$dash->courseid === (int)$courseid) {
        // キャッシュをクリア
        $cache  = cache::make('block_cr_dashboard', 'reportfragments');
        $layout = !empty($dash->layout) ? json_decode($dash->layout) : null;
        if ($layout && !empty($layout->rows)) {
            foreach ($layout->rows as $row) {
                foreach ($row->cells as $cell) {
                    $rid = (int)$cell->reportid;
                    $cache->delete('frag_' . $rid . '_global');
                    $cache->delete('frag_' . $rid . '_' . $USER->id);
                }
            }
        }
        $DB->delete_records('block_cr_dashboard', ['id' => $delete]);
    }

    redirect(new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $courseid]));
}

// ---- PAGE セットアップ -----------------------------------------------------
$PAGE->set_context($context);
$PAGE->set_url('/blocks/cr_dashboard/manage.php', ['courseid' => $courseid]);
$PAGE->set_title(get_string('managedashboards', 'block_cr_dashboard'));
$PAGE->set_heading(get_string('managedashboards', 'block_cr_dashboard'));
$PAGE->set_pagelayout('incourse');

// ---- 出力 ------------------------------------------------------------------
echo $OUTPUT->header();

// 削除確認
if ($delete && !$confirm) {
    $dash = $DB->get_record('block_cr_dashboard', ['id' => $delete]);
    if ($dash && (int)$dash->courseid === (int)$courseid) {
        $deleteurl = new moodle_url('/blocks/cr_dashboard/manage.php', [
            'courseid' => $courseid,
            'delete'   => $delete,
            'confirm'  => 1,
            'sesskey'  => sesskey(),
        ]);
        $cancelurl = new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $courseid]);
        echo $OUTPUT->confirm(
            get_string('deletedashboard', 'block_cr_dashboard') . ': ' . format_string($dash->name),
            $deleteurl,
            $cancelurl
        );
        echo $OUTPUT->footer();
        die;
    }
}

// ---- ダッシュボード一覧 ----------------------------------------------------
$dashboards = $DB->get_records('block_cr_dashboard',
    ['courseid' => $courseid], 'name ASC');

// 新規作成ボタン
$newurl = new moodle_url('/blocks/cr_dashboard/edit.php', ['courseid' => $courseid]);
echo html_writer::div(
    html_writer::link($newurl,
        get_string('newdashboard', 'block_cr_dashboard'),
        ['class' => 'btn btn-primary btn-sm mb-3']
    )
);

if (empty($dashboards)) {
    echo html_writer::div(
        get_string('nodashboards', 'block_cr_dashboard'),
        'alert alert-info'
    );
} else {
    // テーブル表示
    $table          = new html_table();
    $table->head    = ['名前', '表示', 'TTL', '操作'];
    $table->attributes = ['class' => 'generaltable'];

    foreach ($dashboards as $dash) {
        $viewurl   = new moodle_url('/blocks/cr_dashboard/view.php',   ['id' => $dash->id]);
        $editurl   = new moodle_url('/blocks/cr_dashboard/edit.php',   ['id' => $dash->id]);
        $deleteurl = new moodle_url('/blocks/cr_dashboard/manage.php', [
            'courseid' => $courseid,
            'delete'   => $dash->id,
        ]);
        $clearurl  = new moodle_url('/blocks/cr_dashboard/clearcache.php', [
            'id'      => $dash->id,
            'sesskey' => sesskey(),
        ]);

        $ttl_label = $dash->cache_ttl == 0 ? '手動のみ'
                   : round($dash->cache_ttl / 3600, 1) . '時間';

        $actions = implode(' ', [
            html_writer::link($viewurl,   '表示',             ['class' => 'btn btn-sm btn-outline-primary']),
            html_writer::link($editurl,   '編集',             ['class' => 'btn btn-sm btn-outline-secondary']),
            html_writer::link($clearurl,  'キャッシュクリア', ['class' => 'btn btn-sm btn-outline-secondary']),
            html_writer::link($deleteurl, '削除',             ['class' => 'btn btn-sm btn-outline-danger']),
        ]);

        $table->data[] = [
            html_writer::link($viewurl, format_string($dash->name)),
            $dash->visible ? '✓' : '−',
            $ttl_label,
            $actions,
        ];
    }

    echo html_writer::table($table);
}

echo $OUTPUT->footer();
