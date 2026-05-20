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
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/blocks/configurable_reports/locallib.php');
require_once($CFG->dirroot . '/blocks/configurable_reports/plugin.class.php');

$id       = optional_param('id',       0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);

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
    $dashboard->ownerid      = 0;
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

// ---- 利用可能な権限プラグイン一覧を取得 ------------------------------------
// CR本体 → Extension の順に探す。
function cr_dashboard_get_permission_plugins(): array {
    global $CFG;

    $plugins = [];
    $basedir = $CFG->dirroot . '/blocks/configurable_reports/components/permissions';

    if (is_dir($basedir)) {
        foreach (scandir($basedir) as $item) {
            if ($item[0] === '.') {
                continue;
            }
            $pluginfile = $basedir . '/' . $item . '/plugin.class.php';
            if (is_file($pluginfile)) {
                $plugins[] = $item;
            }
        }
    }

    // Extension側も確認
    if (get_config('block_configurable_reports', 'useextension')) {
        $extname = get_config('block_configurable_reports', 'activeextension') ?: 'extension';
        $extdir  = $CFG->dirroot . '/blocks/configurablereports_' . $extname . '/components/permissions';
        if (is_dir($extdir)) {
            foreach (scandir($extdir) as $item) {
                if ($item[0] === '.') {
                    continue;
                }
                $pluginfile = $extdir . '/' . $item . '/plugin.class.php';
                if (is_file($pluginfile) && !in_array($item, $plugins)) {
                    $plugins[] = $item;
                }
            }
        }
    }

    return $plugins;
}

// 権限プラグインの表示名を取得するヘルパー
function cr_dashboard_get_plugin_fullname(string $pluginname): string {
    global $CFG;

    $paths = [
        $CFG->dirroot . '/blocks/configurable_reports/components/permissions/' . $pluginname . '/plugin.class.php',
    ];
    if (get_config('block_configurable_reports', 'useextension')) {
        $extname = get_config('block_configurable_reports', 'activeextension') ?: 'extension';
        $paths[] = $CFG->dirroot . '/blocks/configurablereports_' . $extname
            . '/components/permissions/' . $pluginname . '/plugin.class.php';
    }

    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once($path);
            $classname = 'plugin_' . $pluginname;
            if (class_exists($classname)) {
                $obj = new $classname(null);
                return $obj->fullname ?? $pluginname;
            }
        }
    }

    return $pluginname;
}

$available_plugins = cr_dashboard_get_permission_plugins();

// ---- サブアクション：権限プラグインの追加フォーム表示 ----------------------
// ?action=addperm&pluginname=puserfield で呼ばれる
$action     = optional_param('action',     '', PARAM_ALPHA);
$pluginname = optional_param('pluginname', '', PARAM_ALPHANUMEXT);
$permid     = optional_param('permid',     0,  PARAM_INT);

// 権限プラグインフォームの処理（追加 or 編集）
if ($action === 'addperm' && $pluginname && $dashboard->id) {

    require_sesskey();

    // フォームクラスを読み込む
    $formpath = cr_dashboard_find_perm_form($pluginname);
    if (!$formpath) {
        redirect(new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $dashboard->id]));
    }
    require_once($formpath);
    $formclass = $pluginname . '_form';
    $mform = new $formclass(null, null, 'post', '', null, true,
        ['action' => 'addperm', 'pluginname' => $pluginname, 'id' => $dashboard->id, 'sesskey' => sesskey()]
    );

    if ($mform->is_cancelled()) {
        redirect(new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $dashboard->id]));
    }

    if ($data = $mform->get_data()) {
        // sortorder は現在の最大値+1
        $maxorder = $DB->get_field_sql(
            'SELECT COALESCE(MAX(sortorder), 0) FROM {block_cr_dashboard_perms} WHERE dashboardid = ?',
            [$dashboard->id]
        );
        $rec = new stdClass();
        $rec->dashboardid = $dashboard->id;
        $rec->pluginname  = $pluginname;
        $rec->formdata    = cr_serialize($data);
        $rec->sortorder   = (int)$maxorder + 1;
        $DB->insert_record('block_cr_dashboard_perms', $rec);

        redirect(new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $dashboard->id]));
    }
}

// 権限プラグインの削除
if ($action === 'delperm' && $permid && $dashboard->id) {
    require_sesskey();
    $DB->delete_records('block_cr_dashboard_perms', ['id' => $permid, 'dashboardid' => $dashboard->id]);
    redirect(new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $dashboard->id]));
}

// conditionexpr の保存
if ($action === 'savecondexpr' && $dashboard->id) {
    require_sesskey();
    $conditionexpr = optional_param('conditionexpr', '', PARAM_RAW);
    $conditionexpr = trim($conditionexpr);

    $existing = $DB->get_record('block_cr_dashboard_permcfg', ['dashboardid' => $dashboard->id]);
    if ($existing) {
        $existing->conditionexpr = $conditionexpr;
        $DB->update_record('block_cr_dashboard_permcfg', $existing);
    } else {
        $DB->insert_record('block_cr_dashboard_permcfg', (object)[
            'dashboardid'   => $dashboard->id,
            'conditionexpr' => $conditionexpr,
        ]);
    }
    redirect(new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $dashboard->id]));
}

// ---- メインフォーム送信処理 ------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === '') {
    require_sesskey();

    $name      = required_param('name',      PARAM_TEXT);
    $visible   = optional_param('visible',   0, PARAM_INT);
    $cache_ttl = optional_param('cache_ttl', 43200, PARAM_INT);
    $layout    = optional_param('layout',    '', PARAM_RAW);

    $layout_obj = null;
    if (!empty($layout)) {
        $layout_obj = json_decode($layout);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $layout = '';
        }
    }

    if ($dashboard->id) {
        $dashboard->name         = $name;
        $dashboard->visible      = $visible;
        $dashboard->cache_ttl    = $cache_ttl;
        $dashboard->layout       = $layout;
        $dashboard->timemodified = time();
        $DB->update_record('block_cr_dashboard', $dashboard);
    } else {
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

// ---- 権限プラグインフォームのパスを探すヘルパー ----------------------------
function cr_dashboard_find_perm_form(string $pluginname): ?string {
    global $CFG;

    $paths = [
        $CFG->dirroot . '/blocks/configurable_reports/components/permissions/' . $pluginname . '/form.php',
    ];
    if (get_config('block_configurable_reports', 'useextension')) {
        $extname = get_config('block_configurable_reports', 'activeextension') ?: 'extension';
        $paths[] = $CFG->dirroot . '/blocks/configurablereports_' . $extname
            . '/components/permissions/' . $pluginname . '/form.php';
    }

    foreach ($paths as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    return null;
}

// ---- 既存の権限プラグイン設定を取得 ----------------------------------------
$perm_elements = [];
$conditionexpr = '';
if ($dashboard->id) {
    $perm_elements = array_values($DB->get_records(
        'block_cr_dashboard_perms',
        ['dashboardid' => $dashboard->id],
        'sortorder ASC'
    ));
    $permcfg = $DB->get_record('block_cr_dashboard_permcfg', ['dashboardid' => $dashboard->id]);
    $conditionexpr = $permcfg ? ($permcfg->conditionexpr ?? '') : '';
}

// ---- レポート一覧取得 ------------------------------------------------------
$reports_raw = $DB->get_records_select(
    'block_configurable_reports',
    'courseid = :cid OR global = 1',
    ['cid' => $courseid],
    'name ASC'
);

$report_options = [];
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

// ---- 権限プラグインの追加フォームをここで表示（addperm時）-----------------
// フォームクラスが既に読み込まれていればここでレンダリングして終了
if ($action === 'addperm' && $pluginname && $dashboard->id && isset($mform)) {
    echo $OUTPUT->header();
    echo html_writer::tag('h2',
        get_string('perm_add', 'block_cr_dashboard') . ': ' . cr_dashboard_get_plugin_fullname($pluginname),
        ['class' => 'mb-4']
    );
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

// ---- 出力 ------------------------------------------------------------------
echo $OUTPUT->header();

$PAGE->requires->js_call_amd('block_cr_dashboard/dashboardbuilder', 'init');

echo html_writer::tag('h2', $title, ['class' => 'mb-4']);

// ---- メインフォーム（名前・表示・TTL・レイアウト）-------------------------
$formaction = new moodle_url('/blocks/cr_dashboard/edit.php');
echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $formaction->out(false),
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id',       'value' => $dashboard->id]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $courseid]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action',   'value' => '']);

// 基本設定カード
echo html_writer::start_tag('div', ['class' => 'card mb-4']);
echo html_writer::tag('div', get_string('editdashboard', 'block_cr_dashboard'), ['class' => 'card-header']);
echo html_writer::start_tag('div', ['class' => 'card-body']);

// 名前
echo html_writer::start_tag('div', ['class' => 'mb-3']);
echo html_writer::tag('label', get_string('dashboardname', 'block_cr_dashboard'),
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
$checked_attrs = ['type' => 'checkbox', 'id' => 'cr-db-visible', 'name' => 'visible',
    'value' => '1', 'class' => 'form-check-input'];
if ($dashboard->visible) {
    $checked_attrs['checked'] = 'checked';
}
echo html_writer::empty_tag('input', $checked_attrs);
echo html_writer::tag('label', get_string('visible', 'block_cr_dashboard'),
    ['for' => 'cr-db-visible', 'class' => 'form-check-label']);
echo html_writer::end_tag('div');

// キャッシュTTL
$ttl_options = [
    1800  => get_string('ttl_30min',  'block_cr_dashboard'),
    3600  => get_string('ttl_1hour',  'block_cr_dashboard'),
    21600 => get_string('ttl_6hour',  'block_cr_dashboard'),
    43200 => get_string('ttl_12hour', 'block_cr_dashboard'),
    86400 => get_string('ttl_24hour', 'block_cr_dashboard'),
    0     => get_string('ttl_manual', 'block_cr_dashboard'),
];
echo html_writer::start_tag('div', ['class' => 'mb-3']);
echo html_writer::tag('label', get_string('cache_ttl', 'block_cr_dashboard'),
    ['for' => 'cr-db-ttl', 'class' => 'form-label']);
$ttl_html = '';
foreach ($ttl_options as $val => $label) {
    $sel = ((int)$dashboard->cache_ttl === $val) ? ['selected' => 'selected'] : [];
    $ttl_html .= html_writer::tag('option', $label, array_merge(['value' => $val], $sel));
}
echo html_writer::tag('select', $ttl_html,
    ['id' => 'cr-db-ttl', 'name' => 'cache_ttl', 'class' => 'form-select', 'style' => 'width:auto;']);
echo html_writer::end_tag('div');

echo html_writer::end_tag('div'); // card-body
echo html_writer::end_tag('div'); // card

// レイアウトビルダーカード
echo html_writer::start_tag('div', ['class' => 'card mb-4']);
echo html_writer::tag('div', get_string('layout', 'block_cr_dashboard'), ['class' => 'card-header']);
echo html_writer::start_tag('div', ['class' => 'card-body']);

echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'layout', 'value' => '']);
$existing_layout = !empty($dashboard->layout) ? $dashboard->layout : '';
echo html_writer::tag('div', '', [
    'id'           => 'cr-db-builder',
    'data-reports' => json_encode($report_options, JSON_UNESCAPED_UNICODE),
    'data-layout'  => $existing_layout,
]);

echo html_writer::end_tag('div'); // card-body
echo html_writer::end_tag('div'); // card

// 送信ボタン
echo html_writer::start_tag('div', ['class' => 'd-flex gap-2 mb-5']);
echo html_writer::empty_tag('input', [
    'type'  => 'submit',
    'value' => get_string('savechanges'),
    'class' => 'btn btn-primary',
]);
$cancelurl = $dashboard->id
    ? new moodle_url('/blocks/cr_dashboard/view.php',   ['id' => $dashboard->id])
    : new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $courseid]);
echo html_writer::link($cancelurl->out(false), get_string('cancel'),
    ['class' => 'btn btn-outline-secondary']);
echo html_writer::end_tag('div');

echo html_writer::end_tag('form');

// ---- 権限プラグイン設定セクション（ダッシュボード保存後のみ表示）----------
if ($dashboard->id) {

    echo html_writer::start_tag('div', ['class' => 'card mb-4']);
    echo html_writer::tag('div',
        get_string('perm_settings', 'block_cr_dashboard'),
        ['class' => 'card-header']
    );
    echo html_writer::start_tag('div', ['class' => 'card-body']);

    echo html_writer::tag('p',
        get_string('perm_settings_help', 'block_cr_dashboard'),
        ['class' => 'text-muted small']
    );

    // ---- 設定済み権限プラグイン一覧 ----------------------------------------
    if (!empty($perm_elements)) {

        echo html_writer::start_tag('table', ['class' => 'table table-sm mb-3']);
        echo html_writer::start_tag('thead');
        echo html_writer::start_tag('tr');
        echo html_writer::tag('th', '#');
        echo html_writer::tag('th', get_string('perm_plugin',   'block_cr_dashboard'));
        echo html_writer::tag('th', get_string('perm_summary',  'block_cr_dashboard'));
        echo html_writer::tag('th', '');
        echo html_writer::end_tag('tr');
        echo html_writer::end_tag('thead');
        echo html_writer::start_tag('tbody');

        $ci = 1;
        foreach ($perm_elements as $p) {
            // サマリー表示
            $summary = '';
            $pluginpath = cr_dashboard_find_perm_form($p->pluginname);
            if ($pluginpath) {
                // plugin.class.php を読み込んで summary() を呼ぶ
                $classfile = dirname($pluginpath) . '/plugin.class.php';
                if (file_exists($classfile)) {
                    require_once($classfile);
                    $classname = 'plugin_' . $p->pluginname;
                    if (class_exists($classname)) {
                        $obj = new $classname(null);
                        $formdata = $p->formdata ? cr_unserialize($p->formdata) : new stdClass();
                        $summary  = $obj->summary($formdata);
                    }
                }
            }

            $delurl = new moodle_url('/blocks/cr_dashboard/edit.php', [
                'id'       => $dashboard->id,
                'action'   => 'delperm',
                'permid'   => $p->id,
                'sesskey'  => sesskey(),
            ]);

            echo html_writer::start_tag('tr');
            echo html_writer::tag('td', 'c' . $ci);
            echo html_writer::tag('td', s(cr_dashboard_get_plugin_fullname($p->pluginname)));
            echo html_writer::tag('td', s($summary));
            echo html_writer::tag('td',
                html_writer::link($delurl->out(false),
                    get_string('delete'),
                    ['class' => 'btn btn-outline-danger btn-sm',
                     'onclick' => 'return confirm(' . json_encode(get_string('perm_confirm_delete', 'block_cr_dashboard')) . ')']
                )
            );
            echo html_writer::end_tag('tr');
            $ci++;
        }

        echo html_writer::end_tag('tbody');
        echo html_writer::end_tag('table');

        // conditionexpr フォーム（2条件以上の時のみ意味がある）
        if (count($perm_elements) >= 2) {
            $condurl = new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $dashboard->id]);
            echo html_writer::start_tag('form', [
                'method' => 'post',
                'action' => $condurl->out(false),
                'class'  => 'mb-3',
            ]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action',  'value' => 'savecondexpr']);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id',      'value' => $dashboard->id]);

            echo html_writer::start_tag('div', ['class' => 'mb-2']);
            echo html_writer::tag('label',
                get_string('conditionexpr', 'block_cr_dashboard'),
                ['for' => 'cr-db-condexpr', 'class' => 'form-label']
            );
            echo html_writer::tag('small',
                get_string('conditionexpr_help', 'block_cr_dashboard'),
                ['class' => 'd-block text-muted mb-1']
            );
            echo html_writer::empty_tag('input', [
                'type'        => 'text',
                'id'          => 'cr-db-condexpr',
                'name'        => 'conditionexpr',
                'value'       => s($conditionexpr),
                'class'       => 'form-control',
                'style'       => 'width:300px; display:inline-block;',
                'placeholder' => 'c1 and c2',
            ]);
            echo html_writer::end_tag('div');

            echo html_writer::empty_tag('input', [
                'type'  => 'submit',
                'value' => get_string('savechanges'),
                'class' => 'btn btn-secondary btn-sm',
            ]);
            echo html_writer::end_tag('form');
        }
    }

    // ---- 権限プラグイン追加セレクト ----------------------------------------
    if (!empty($available_plugins)) {
        $addurl = new moodle_url('/blocks/cr_dashboard/edit.php', [
            'id'      => $dashboard->id,
            'sesskey' => sesskey(),
        ]);
        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $addurl->out(false),
            'class'  => 'd-flex align-items-center gap-2',
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id',      'value' => $dashboard->id]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action',  'value' => 'addperm']);

        $plugin_select_html = '';
        foreach ($available_plugins as $pname) {
            $plugin_select_html .= html_writer::tag('option',
                s(cr_dashboard_get_plugin_fullname($pname)),
                ['value' => $pname]
            );
        }
        echo html_writer::tag('select', $plugin_select_html,
            ['name' => 'pluginname', 'class' => 'form-select', 'style' => 'width:auto;']);
        echo html_writer::empty_tag('input', [
            'type'  => 'submit',
            'value' => get_string('perm_add', 'block_cr_dashboard'),
            'class' => 'btn btn-outline-primary btn-sm',
        ]);
        echo html_writer::end_tag('form');
    }

    echo html_writer::end_tag('div'); // card-body
    echo html_writer::end_tag('div'); // card

} else {
    // ダッシュボード未保存時
    echo html_writer::tag('p',
        html_writer::tag('em', get_string('perm_save_first', 'block_cr_dashboard')),
        ['class' => 'text-muted']
    );
}

echo $OUTPUT->footer();
