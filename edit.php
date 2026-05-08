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
 * edit.php — ダッシュボード編集（新規作成 / 編集）
 *
 * GET パラメータ:
 *   id       (int, optional) : 編集時はダッシュボードID。省略時は新規作成。
 *   courseid (int, optional) : 新規作成時のコースID。
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/blocks/configurable_reports/locallib.php');

$id       = optional_param('id',       0,    PARAM_INT);
$courseid = optional_param('courseid', 0,    PARAM_INT);

// ---- 既存レコード取得 or 新規用オブジェクト --------------------------------
if ($id) {
    $dashboard = $DB->get_record('block_cr_dashboard', ['id' => $id], '*', MUST_EXIST);
    $courseid  = $dashboard->courseid;
} else {
    $dashboard = new stdClass();
    $dashboard->id           = 0;
    $dashboard->name         = '';
    $dashboard->visible      = 1;
    $dashboard->layout       = '';
    $dashboard->cache_ttl    = 43200;
    $dashboard->courseid     = $courseid;
    $dashboard->ownerid      = 0; // 保存時に $USER->id で上書き
}

if (!$courseid) {
    throw new moodle_exception('missingparam', '', '', 'courseid');
}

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

// ---- フォーム送信処理 ------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();

    $name      = required_param('name',      PARAM_TEXT);
    $visible   = optional_param('visible',   0, PARAM_INT);
    $cache_ttl = optional_param('cache_ttl', 43200, PARAM_INT);
    $layout    = optional_param('layout',    '', PARAM_RAW);

    // layout JSON の簡易バリデーション
    $layout_obj = null;
    if (!empty($layout)) {
        $layout_obj = json_decode($layout);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $layout = ''; // 不正なJSONはクリア
        }
    }

    if ($dashboard->id) {
        // 更新
        $dashboard->name         = $name;
        $dashboard->visible      = $visible;
        $dashboard->cache_ttl    = $cache_ttl;
        $dashboard->layout       = $layout;
        $dashboard->timemodified = time();
        $DB->update_record('block_cr_dashboard', $dashboard);

        // レイアウトが変わったかもしれないのでキャッシュは手動クリアに任せる
    } else {
        // 新規
        $dashboard->name         = $name;
        $dashboard->visible      = $visible;
        $dashboard->cache_ttl    = $cache_ttl;
        $dashboard->layout       = $layout;
        $dashboard->courseid     = $courseid;
        $dashboard->ownerid      = $USER->id;
        $dashboard->timecreated  = time();
        $dashboard->timemodified = time();
        $dashboard->id = $DB->insert_record('block_cr_dashboard', $dashboard);
    }

    redirect(new moodle_url('/blocks/cr_dashboard/view.php', ['id' => $dashboard->id]));
}

// ---- このコースで利用可能なレポート一覧を取得 ------------------------------
// グローバルレポート + このコースのレポート、権限チェックあり。
$reports_raw = $DB->get_records_select(
    'block_configurable_reports',
    'courseid = :cid OR global = 1',
    ['cid' => $courseid],
    'name ASC'
);

$report_options = []; // { id => name } — JS に渡す
foreach ($reports_raw as $r) {
    if ($r->visible && cr_check_report_permissions($r, $USER->id, $context)) {
        $report_options[$r->id] = format_string($r->name);
    }
}

// ---- PAGE セットアップ -----------------------------------------------------
$PAGE->set_context($context);
$PAGE->set_url('/blocks/cr_dashboard/edit.php', ['id' => $id, 'courseid' => $courseid]);
$title = $dashboard->id
    ? get_string('editdashboard', 'block_cr_dashboard')
    : get_string('newdashboard',  'block_cr_dashboard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->set_pagelayout('incourse');

// ---- 出力 ------------------------------------------------------------------
echo $OUTPUT->header();

// dashboardbuilder.js を AMD 呼び出し（header() の後に登録することで DOM 確保）
$PAGE->requires->js_call_amd('block_cr_dashboard/dashboardbuilder', 'init');

echo html_writer::tag('h2', $title, ['class' => 'mb-4']);

// フォーム開始
$formaction = new moodle_url('/blocks/cr_dashboard/edit.php');
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $formaction->out(false),
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id',       'value' => $dashboard->id]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid]);

// ---- 基本設定エリア --------------------------------------------------------
echo html_writer::start_tag('div', ['class' => 'card mb-4']);
echo html_writer::tag('div', get_string('editdashboard', 'block_cr_dashboard'),
    ['class' => 'card-header']);
echo html_writer::start_tag('div', ['class' => 'card-body']);

// 名前
echo html_writer::start_tag('div', ['class' => 'mb-3']);
echo html_writer::tag('label',
    get_string('dashboardname', 'block_cr_dashboard'),
    ['for' => 'cr-db-name', 'class' => 'form-label']);
echo html_writer::empty_tag('input', [
    'type'     => 'text',
    'id'       => 'cr-db-name',
    'name'     => 'name',
    'value'    => s($dashboard->name),
    'class'    => 'form-control',
    'required' => 'required',
]);
echo html_writer::end_tag('div');

// 表示設定
echo html_writer::start_tag('div', ['class' => 'mb-3 form-check']);
echo html_writer::empty_tag('input', [
    'type'    => 'checkbox',
    'id'      => 'cr-db-visible',
    'name'    => 'visible',
    'value'   => '1',
    'class'   => 'form-check-input',
    'checked' => $dashboard->visible ? 'checked' : null,
]);
echo html_writer::tag('label',
    get_string('visible', 'block_cr_dashboard'),
    ['for' => 'cr-db-visible', 'class' => 'form-check-label']);
echo html_writer::end_tag('div');

// キャッシュTTL
$ttl_options = [
    1800  => '30分',
    3600  => '1時間',
    21600 => '6時間',
    43200 => '12時間（デフォルト）',
    86400 => '24時間',
    0     => '手動クリアのみ',
];
echo html_writer::start_tag('div', ['class' => 'mb-3']);
echo html_writer::tag('label',
    get_string('cache_ttl', 'block_cr_dashboard'),
    ['for' => 'cr-db-ttl', 'class' => 'form-label']);
$ttl_html = '';
foreach ($ttl_options as $val => $label) {
    $selected = ((int)$dashboard->cache_ttl === $val) ? ['selected' => 'selected'] : [];
    $ttl_html .= html_writer::tag('option', $label,
        array_merge(['value' => $val], $selected));
}
echo html_writer::tag('select', $ttl_html, [
    'id'    => 'cr-db-ttl',
    'name'  => 'cache_ttl',
    'class' => 'form-select',
    'style' => 'width:auto;',
]);
echo html_writer::end_tag('div');

echo html_writer::end_tag('div'); // card-body
echo html_writer::end_tag('div'); // card

// ---- レイアウトビルダーエリア ----------------------------------------------
echo html_writer::start_tag('div', ['class' => 'card mb-4']);
echo html_writer::tag('div', 'レイアウト設定', ['class' => 'card-header']);
echo html_writer::start_tag('div', ['class' => 'card-body']);

// hidden フィールド（layout JSON）— 初期値は空。JS の saveState() が書き込む。
// 既存レイアウトは data-layout 属性でビルダーコンテナに渡し、
// JS 側で JSON.parse して state に読み込む（s() によるエスケープ問題を回避）。
echo html_writer::empty_tag('input', [
    'type'  => 'hidden',
    'name'  => 'layout',
    'value' => '',
]);

// ビルダーコンテナ
// data-reports : { id: name } のJSON
// data-layout  : 既存レイアウトJSON（新規時は空文字）
$existing_layout = !empty($dashboard->layout) ? $dashboard->layout : '';
echo html_writer::tag('div', '', [
    'id'           => 'cr-db-builder',
    'data-reports' => json_encode($report_options, JSON_UNESCAPED_UNICODE),
    'data-layout'  => $existing_layout,
]);

echo html_writer::end_tag('div'); // card-body
echo html_writer::end_tag('div'); // card

// ---- 送信ボタン -----------------------------------------------------------
echo html_writer::start_tag('div', ['class' => 'd-flex gap-2']);
echo html_writer::empty_tag('input', [
    'type'  => 'submit',
    'value' => get_string('savechanges'),
    'class' => 'btn btn-primary',
]);

$cancelurl = $dashboard->id
    ? new moodle_url('/blocks/cr_dashboard/view.php',   ['id' => $dashboard->id])
    : new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $courseid]);
echo html_writer::link($cancelurl->out(false),
    get_string('cancel'),
    ['class' => 'btn btn-outline-secondary']);
echo html_writer::end_tag('div');

echo html_writer::end_tag('form');

echo $OUTPUT->footer();
