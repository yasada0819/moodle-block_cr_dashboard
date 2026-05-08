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
 * clearcache.php — ダッシュボードに紐づくレポートキャッシュを手動クリア
 *
 * GET パラメータ:
 *   id      (int) : ダッシュボードID
 *   sesskey (string) : CSRF トークン
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/blocks/configurable_reports/locallib.php');

$id = required_param('id', PARAM_INT);
require_sesskey();

$dashboard = $DB->get_record('block_cr_dashboard', ['id' => $id], '*', MUST_EXIST);

if ((int)$dashboard->courseid === SITEID) {
    require_login();
    $context = context_system::instance();
} else {
    $course = $DB->get_record('course', ['id' => $dashboard->courseid], '*', MUST_EXIST);
    require_login($course);
    $context = context_course::instance($dashboard->courseid);
}

require_capability('block/cr_dashboard:clearcache', $context);

// ---- このダッシュボードのレイアウトに含まれる全レポートのキャッシュを削除 --
$cache  = cache::make('block_cr_dashboard', 'reportfragments');
$layout = !empty($dashboard->layout) ? json_decode($dashboard->layout) : null;

if ($layout && !empty($layout->rows)) {
    foreach ($layout->rows as $row) {
        foreach ($row->cells as $cell) {
            $reportid = (int)$cell->reportid;

            // per-user エントリは全ユーザー分を削除できないため、
            // global エントリのみ確実に削除し、per-user は TTL で自然失効に任せる。
            // ただし現在のユーザーの per-user エントリは削除する。
            $cache->delete('frag_' . $reportid . '_global');
            $cache->delete('frag_' . $reportid . '_' . $USER->id);
        }
    }
}

// ---- リダイレクト ----------------------------------------------------------
$viewurl = new moodle_url('/blocks/cr_dashboard/view.php', ['id' => $id]);
redirect($viewurl, get_string('cacheCleared', 'block_cr_dashboard'), 2);
