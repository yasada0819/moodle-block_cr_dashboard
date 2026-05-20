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
 * view.php — ダッシュボード表示ページ
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/lib/evalmath/evalmath.class.php');

$id = required_param('id', PARAM_INT);

// ---- ダッシュボードレコード取得 -------------------------------------------
$dashboard = $DB->get_record('block_cr_dashboard', ['id' => $id], '*', MUST_EXIST);

// ---- コース・ログイン確認 --------------------------------------------------
if ((int)$dashboard->courseid === SITEID) {
    require_login();
    $context = context_system::instance();
    $course  = $DB->get_record('course', ['id' => SITEID], '*', MUST_EXIST);
} else {
    $course = $DB->get_record('course', ['id' => $dashboard->courseid], '*', MUST_EXIST);
    require_login($course);
    $context = context_course::instance($dashboard->courseid);
}

require_capability('block/cr_dashboard:view', $context);

// ---- CR ローカルライブラリ -------------------------------------------------
require_once($CFG->dirroot . '/blocks/configurable_reports/locallib.php');

// ---- ダッシュボード独自の権限プラグインチェック ----------------------------
// managereports を持つユーザー（管理者・manager）はスキップ（CRと同じ設計）。
if (!has_capability('block/configurable_reports:managereports', $context)) {

    $perm_elements = $DB->get_records(
        'block_cr_dashboard_perms',
        ['dashboardid' => $dashboard->id],
        'sortorder ASC'
    );

    if (!empty($perm_elements)) {
        $i    = 1;
        $cond = [];

        foreach ($perm_elements as $p) {
            $pluginpath = $CFG->dirroot
                . '/blocks/configurable_reports/components/permissions/'
                . clean_param($p->pluginname, PARAM_ALPHANUMEXT)
                . '/plugin.class.php';

            // Extension側にも探しにいく（useextension ON時）
            if (!file_exists($pluginpath)) {
                $extname    = get_config('block_configurable_reports', 'activeextension') ?: 'extension';
                $pluginpath = $CFG->dirroot
                    . '/blocks/configurablereports_' . $extname
                    . '/components/permissions/'
                    . clean_param($p->pluginname, PARAM_ALPHANUMEXT)
                    . '/plugin.class.php';
            }

            if (!file_exists($pluginpath)) {
                // プラグインが見つからない場合は安全側に倒してfalse扱い
                $cond[$i] = false;
                $i++;
                continue;
            }

            require_once($pluginpath);
            $classname = 'plugin_' . $p->pluginname;
            // plugin_baseのコンストラクタはreportオブジェクトを取るが、
            // execute()・summary()しか使わないためnullで初期化して問題ない。
            $class     = new $classname(null);
            $formdata  = $p->formdata ? cr_unserialize($p->formdata) : new stdClass();
            $cond[$i]  = (bool)$class->execute($USER->id, $context, $formdata);
            $i++;
        }

        $allowed = false;

        if (count($cond) === 1) {
            $allowed = $cond[1];
        } else {
            // conditionexpr 評価（CRと同じロジック）
            $permcfg = $DB->get_record('block_cr_dashboard_permcfg', ['dashboardid' => $dashboard->id]);
            $logic   = $permcfg ? trim($permcfg->conditionexpr ?? '') : '';

            if ($logic !== '') {
                // セキュリティ：条件数×10文字に制限、許可文字のみ
                $logic = substr($logic, 0, count($perm_elements) * 10);
                $logic = str_replace(['and', 'or'], ['&&', '||'], strtolower($logic));
                $logic = preg_replace('/[^&c\d\s|()]/i', '', $logic);
                $logic = str_replace(['&&', '||'], ['*', '+'], $logic);

                $orig = $dest = [];
                for ($j = $i - 1; $j > 0; $j--) {
                    $orig[] = 'c' . $j;
                    $dest[] = ($cond[$j]) ? 1 : 0;
                }

                $m       = new EvalMath;
                $allowed = (bool)$m->evaluate(str_replace($orig, $dest, $logic));
            }
            // conditionexprが未設定のまま複数条件 → false（CRと同じ仕様）
        }

        if (!$allowed) {
            throw new moodle_exception('badpermissions', 'block_configurable_reports');
        }
    }
    // 権限プラグイン未設定 → Moodleロールの block/cr_dashboard:view のみで制御（既存動作）
}

// ---- ダッシュボード内レポートの権限チェック（案1）--------------------------
// 含まれる全レポートに cr_check_report_permissions() を実行し、
// 1つでも弾かれたらダッシュボードごとアクセス拒否。
$layout_for_perm = !empty($dashboard->layout) ? json_decode($dashboard->layout) : null;
if ($layout_for_perm && !empty($layout_for_perm->rows)) {
    foreach ($layout_for_perm->rows as $row) {
        foreach ($row->cells as $cell) {
            $reportid = (int)$cell->reportid;
            if (!$reportid) {
                continue;
            }
            $report_rec = $DB->get_record('block_configurable_reports', ['id' => $reportid]);
            if (!$report_rec) {
                // レポートが削除済みでも弾かない（セルが空になるだけ）
                continue;
            }
            if (!cr_check_report_permissions($report_rec, $USER->id, $context)) {
                throw new moodle_exception('badpermissions', 'block_configurable_reports');
            }
        }
    }
}

// ---- PAGE セットアップ -----------------------------------------------------
$PAGE->set_context($context);
$PAGE->set_url('/blocks/cr_dashboard/view.php', ['id' => $id]);
$PAGE->set_title(format_string($dashboard->name));
$PAGE->set_heading(format_string($dashboard->name));
$PAGE->set_pagelayout('incourse');

// ---- レイアウト JSON パース ------------------------------------------------
$layout = null;
if (!empty($dashboard->layout)) {
    $layout = json_decode($dashboard->layout);
}

// ---- JS に渡すセル一覧を構築 -----------------------------------------------
$jscells  = [];
$row_idx  = 0;

if ($layout && !empty($layout->rows)) {
    foreach ($layout->rows as $row) {
        $col_idx = 0;
        foreach ($row->cells as $cell) {
            $cellid     = 'cr-dashboard-cell-' . $row_idx . '-' . $col_idx;
            $jscells[]  = [
                'reportid' => (int)$cell->reportid,
                'show'     => $cell->show ?? 'graphs',
                'cellid'   => $cellid,
            ];
            $col_idx++;
        }
        $row_idx++;
    }
}

// ---- ajax.php の URL -------------------------------------------------------
$ajaxurl = (new moodle_url('/blocks/cr_dashboard/ajax.php'))->out(false);

// ---- AMD モジュール登録 ----------------------------------------------------
$jsconfig = [
    'dashid'  => (int)$dashboard->id,
    'ajaxurl' => $ajaxurl,
    'cells'   => $jscells,
];
$PAGE->requires->js_call_amd('block_cr_dashboard/dashboard', 'init', [$jsconfig]);

// ---- 出力 ------------------------------------------------------------------
echo $OUTPUT->header();

// ---- 管理者向けツールバー --------------------------------------------------
$canmanage     = has_capability('block/cr_dashboard:manage', $context);
$canclearcache = has_capability('block/cr_dashboard:clearcache', $context);

if ($canmanage || $canclearcache) {
    $toolbar = [];

    if ($canmanage) {
        $editurl = new moodle_url('/blocks/cr_dashboard/edit.php', ['id' => $id]);
        $toolbar[] = html_writer::link($editurl,
            get_string('editdashboard', 'block_cr_dashboard'),
            ['class' => 'btn btn-secondary btn-sm']
        );
    }

    if ($canclearcache) {
        $clearurl = new moodle_url('/blocks/cr_dashboard/clearcache.php', [
            'id'      => $id,
            'sesskey' => sesskey(),
        ]);
        $toolbar[] = html_writer::link($clearurl,
            get_string('clearcache', 'block_cr_dashboard'),
            ['class' => 'btn btn-outline-secondary btn-sm']
        );
    }

    echo html_writer::div(implode(' ', $toolbar), 'cr-dashboard-toolbar mb-3');
}

// ---- グリッドHTML出力 ------------------------------------------------------
if (empty($jscells)) {
    echo html_writer::div(
        get_string('nodashboards', 'block_cr_dashboard'),
        'alert alert-info'
    );
} else if ($layout && !empty($layout->rows)) {
    $row_idx = 0;
    echo '<style>
#cr-dashboard-grid canvas.cr-chartjs-pending,
#cr-dashboard-grid canvas[data-chartjs-config] {
    width: 100% !important;
    height: auto !important;
}
#cr-dashboard-grid [style*="position:relative"] {
    width: 100% !important;
    height: auto !important;
    min-height: 200px;
}
</style>';

    echo html_writer::start_tag('div', ['class' => 'cr-dashboard-grid', 'id' => 'cr-dashboard-grid']);

    foreach ($layout->rows as $row) {
        $cols = (int)($row->cols ?? 1);
        $gap  = 16;
        $cellwidth = 'calc(' . (100 / $cols) . '% - ' . ($gap * ($cols - 1) / $cols) . 'px)';

        echo html_writer::start_tag('div', [
            'class' => 'cr-dashboard-row',
            'style' => 'display:flex; gap:' . $gap . 'px; margin-bottom:16px; flex-wrap:wrap;',
        ]);

        $col_idx = 0;
        foreach ($row->cells as $cell) {
            $cellid = 'cr-dashboard-cell-' . $row_idx . '-' . $col_idx;

            echo html_writer::start_tag('div', [
                'style' => 'flex:0 0 ' . $cellwidth . '; min-width:0; overflow:hidden;',
            ]);
            echo html_writer::tag('div', '', [
                'id'    => $cellid,
                'class' => 'cr-dashboard-cell card p-2',
            ]);
            echo html_writer::end_tag('div');

            $col_idx++;
        }

        echo html_writer::end_tag('div');
        $row_idx++;
    }

    echo html_writer::end_tag('div');
}

echo $OUTPUT->footer();
