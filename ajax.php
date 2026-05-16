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
 * ajax.php — レポートHTMLフラグメント返却エンドポイント
 *
 * リクエストパラメータ:
 *   reportid (int, required) : block_configurable_reports.id
 *   dashid   (int, required) : block_cr_dashboard.id（権限・TTL取得用）
 *   show     (string)        : 'graphs' / 'table' / 'both'
 *
 * レスポンス: JSON { html: string, cached: bool, chartrenderer: string, error?: string }
 *
 * キャッシュキー設計:
 *   SQLに %%USERID%% を含む → "frag_{reportid}_{show}_{userid}"
 *   含まない               → "frag_{reportid}_{show}_global"
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once('../../config.php');
require_once($CFG->dirroot . '/blocks/configurable_reports/locallib.php');
require_once($CFG->dirroot . '/blocks/configurable_reports/report.class.php');

// テーブルプレビューの最大行数。
// 将来的にダッシュボード設定やレイアウトJSONで上書きできるよう定数で管理する。
define('CR_DASHBOARD_TABLE_PREVIEW_ROWS', 10);

// ---- パラメータ取得 --------------------------------------------------------
$reportid = required_param('reportid', PARAM_INT);
$dashid   = required_param('dashid',   PARAM_INT);
$show     = optional_param('show', 'graphs', PARAM_ALPHA);

// ---- ダッシュボードレコード取得 -------------------------------------------
$dashboard = $DB->get_record('block_cr_dashboard', ['id' => $dashid], '*', MUST_EXIST);

// ---- レポートレコード取得 --------------------------------------------------
$report = $DB->get_record('block_configurable_reports', ['id' => $reportid], '*', MUST_EXIST);

// ---- コース・ログイン確認 --------------------------------------------------
if ((int)$report->courseid === SITEID) {
    require_login();
    $context = context_system::instance();
} else {
    $course = $DB->get_record('course', ['id' => $report->courseid], '*', MUST_EXIST);
    require_login($course);
    $context = context_course::instance($report->courseid);
}

require_capability('block/cr_dashboard:view', $context);

// Configurable Reports 側の権限チェックも通す。
if (!cr_check_report_permissions($report, $USER->id, $context)) {
    echo json_encode(['html' => '', 'cached' => false,
        'error' => get_string('badpermissions', 'block_configurable_reports')]);
    die;
}

// ---- $PAGE 最小セットアップ ------------------------------------------------
// フラグメント返却なのでフルページは不要。
// ただし report.class.php 内で $PAGE->requires->js_call_amd() が呼ばれるため
// $PAGE の初期化だけは必要。
$PAGE->set_context($context);
$PAGE->set_url('/blocks/cr_dashboard/ajax.php', [
    'reportid' => $reportid,
    'dashid'   => $dashid,
]);
$PAGE->set_pagelayout('embedded');

// ---- chartrenderer AMDモジュール名の決定 -----------------------------------
// Extension ON/OFF・activeextension 設定に応じて参照先を切り替える。
// dashboard.js 側はここで返した値を動的 require するため、
// Extension名が変わっても ajax.php だけ追従すればよい。
$useextension = get_config('block_configurable_reports', 'useextension');
if ($useextension) {
    $extname = get_config('block_configurable_reports', 'activeextension') ?: 'extension';
    $chartrenderer = 'block_configurablereports_' . $extname . '/chartrenderer';
} else {
    $chartrenderer = 'block_configurable_reports/chartrenderer';
}

// ---- キャッシュキー決定 ----------------------------------------------------
// SQLに %%USERID%% が含まれるかで per-user / global を切り替える。
// show の値もキーに含めることで graphs / table / both を独立してキャッシュする。
$uses_userid = false;
if ($report->type === 'sql') {
    $components = cr_unserialize($report->components);
    $sqlconfig  = $components['customsql']['config'] ?? null;
    if ($sqlconfig && !empty($sqlconfig->querysql)) {
        $uses_userid = (strpos($sqlconfig->querysql, '%%USERID%%') !== false);
    }
}

$cache_suffix = $uses_userid ? (int)$USER->id : 'global';
$cache_key    = 'frag_' . $reportid . '_' . $show . '_' . $cache_suffix;

// ---- キャッシュ確認 --------------------------------------------------------
$cache = cache::make('block_cr_dashboard', 'reportfragments');
$ttl   = (int)$dashboard->cache_ttl;

$cached_entry = null;
try {
    $cached_entry = $cache->get($cache_key);
} catch (Exception $e) {
    // キャッシュ取得失敗は無視して再生成へ。
}

if ($cached_entry !== false && $cached_entry !== null) {
    // TTL チェック（MUC application store は自動TTLを保証しないため手動チェック）。
    if ($ttl === 0 || (time() - $cached_entry['generated_at']) < $ttl) {
        echo json_encode([
            'html'          => $cached_entry['html'],
            'cached'        => true,
            'chartrenderer' => $chartrenderer,
        ]);
        die;
    }
}

// ---- レポート実行 ----------------------------------------------------------
require_once($CFG->dirroot . '/blocks/configurable_reports/reports/' . $report->type . '/report.class.php');

$reportclassname = 'report_' . $report->type;

try {
    $reportclass = new $reportclassname($report);
    $reportclass->create_report();
} catch (Exception $e) {
    echo json_encode([
        'html'          => '',
        'cached'        => false,
        'chartrenderer' => $chartrenderer,
        'error'         => $e->getMessage(),
    ]);
    die;
}

// ---- HTMLフラグメント生成 --------------------------------------------------
$html = '';

if ($show === 'graphs' || $show === 'both') {
    if (!empty($reportclass->finalreport->table->data[0])) {
        $html .= $reportclass->print_graphs(true);
    }
}

if ($show === 'table' || $show === 'both') {
    if (!empty($reportclass->finalreport->table->data)) {
        // テーブルを件数制限してプレビュー表示する。
        // ページネーションなし・ソートなしで先頭 CR_DASHBOARD_TABLE_PREVIEW_ROWS 件のみ出力。
        $tableobj        = clone $reportclass->finalreport->table;
        $totalrows       = count($tableobj->data);
        $tableobj->data  = array_slice($tableobj->data, 0, CR_DASHBOARD_TABLE_PREVIEW_ROWS);

        $html .= cr_print_table($tableobj, true);

        // 全件表示リンク（Configurable Reports の viewreport.php へ）。
        $reporturl = new moodle_url('/blocks/configurable_reports/viewreport.php', [
            'id'       => $reportid,
            'courseid' => $report->courseid,
        ]);
        $html .= html_writer::div(
            html_writer::link(
                $reporturl,
                get_string('table_preview_link', 'block_cr_dashboard', $totalrows),
                ['class' => 'cr-dashboard-table-viewall-link']
            ),
            'cr-dashboard-table-viewall'
        );
    }
}

// ---- js_call_amd の扱い ----------------------------------------------------
// print_graphs() 内で $PAGE->requires->js_call_amd() が登録される。
// フラグメント返却では PAGE output が使えないため、
// JS 初期化は dashboard.js 側で initAll() を呼ぶことで対応する。
// ここでは $PAGE->requires の内容を無視して html のみ返す。

// ---- キャッシュ保存 --------------------------------------------------------
$entry = [
    'html'         => $html,
    'generated_at' => time(),
];
try {
    $cache->set($cache_key, $entry);
} catch (Exception $e) {
    // 保存失敗は無視（次回リクエストで再生成される）。
}

// ---- レスポンス ------------------------------------------------------------
echo json_encode([
    'html'          => $html,
    'cached'        => false,
    'chartrenderer' => $chartrenderer,
]);