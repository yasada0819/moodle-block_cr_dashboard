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
 * block_cr_dashboard — ブロック本体
 *
 * 表示モード：
 *   list  … コースのダッシュボード一覧へのリンク（デフォルト・従来動作）
 *   embed … 指定ダッシュボードのグラフをブロック内に直接表示
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

class block_cr_dashboard extends block_base {

    public function init(): void {
        $this->title = get_string('pluginname', 'block_cr_dashboard');
    }

    public function specialization(): void {
        if (!empty($this->config->title)) {
            $this->title = format_string($this->config->title);
        }
    }

    public function instance_allow_config(): bool {
        return true;
    }

    public function applicable_formats(): array {
        return [
            'site'   => true,
            'course' => true,
            'my'     => true,
        ];
    }

    public function has_config(): bool {
        return false;
    }

    public function get_content() {
        global $DB, $USER, $COURSE, $CFG, $PAGE;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content         = new stdClass();
        $this->content->text   = '';
        $this->content->footer = '';

        if (!isloggedin()) {
            return $this->content;
        }

        $displaymode = !empty($this->config->displaymode) ? $this->config->displaymode : 'list';

        if ($displaymode === 'embed') {
            $this->content->text = $this->render_embed();
        } else {
            $this->content->text   = $this->render_list();
            $this->content->footer = $this->render_list_footer();
        }

        return $this->content;
    }

    // -----------------------------------------------------------------------
    // list モード
    // -----------------------------------------------------------------------

    private function render_list(): string {
        global $DB, $COURSE;

        $dashboards = $DB->get_records('block_cr_dashboard',
            ['courseid' => $COURSE->id, 'visible' => 1],
            'name ASC'
        );

        if (empty($dashboards)) {
            return '';
        }

        $items = [];
        foreach ($dashboards as $dash) {
            $url = new moodle_url('/blocks/cr_dashboard/view.php', ['id' => $dash->id]);
            $items[] = html_writer::tag('li',
                html_writer::link($url, format_string($dash->name))
            );
        }

        return html_writer::tag('ul', implode('', $items), ['class' => 'cr-dashboard-list']);
    }

    private function render_list_footer(): string {
        global $COURSE;

        $context = ($COURSE->id === SITEID)
            ? context_system::instance()
            : context_course::instance($COURSE->id);

        if (has_capability('block/cr_dashboard:manage', $context)) {
            $url = new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $COURSE->id]);
            return html_writer::link($url, get_string('managedashboards', 'block_cr_dashboard'));
        }

        return '';
    }

    // -----------------------------------------------------------------------
    // embed モード
    // -----------------------------------------------------------------------

    private function render_embed(): string {
        global $DB, $USER, $COURSE, $CFG, $PAGE;

        $dashid = (int)($this->config->dashboardid ?? 0);
        if (!$dashid) {
            // 設定未完了
            $context = ($COURSE->id === SITEID)
                ? context_system::instance()
                : context_course::instance($COURSE->id);
            if (has_capability('block/cr_dashboard:manage', $context)) {
                return html_writer::tag('p',
                    get_string('embed_notconfigured', 'block_cr_dashboard'),
                    ['class' => 'text-muted small']
                );
            }
            return '';
        }

        $dashboard = $DB->get_record('block_cr_dashboard', ['id' => $dashid, 'visible' => 1]);
        if (!$dashboard) {
            return '';
        }

        // ---- コンテキスト --------------------------------------------------
        if ((int)$dashboard->courseid === SITEID) {
            $context = context_system::instance();
        } else {
            $context = context_course::instance($dashboard->courseid);
        }

        // ---- view権限チェック ----------------------------------------------
        if (!has_capability('block/cr_dashboard:view', $context)) {
            return '';
        }

        // ---- ダッシュボード独自の権限プラグインチェック --------------------
        // view.php と同じロジック。managereportsはスキップ。
        if (!has_capability('block/configurable_reports:managereports', $context)) {
            if (!$this->check_dashboard_permissions($dashboard, $USER->id, $context)) {
                return '';
            }
        }

        // ---- CR権限チェック ------------------------------------------------
        require_once($CFG->dirroot . '/blocks/configurable_reports/locallib.php');

        $layout_obj = !empty($dashboard->layout) ? json_decode($dashboard->layout) : null;
        if ($layout_obj && !empty($layout_obj->rows)) {
            foreach ($layout_obj->rows as $row) {
                foreach ($row->cells as $cell) {
                    $rid = (int)$cell->reportid;
                    if (!$rid) {
                        continue;
                    }
                    $report_rec = $DB->get_record('block_configurable_reports', ['id' => $rid]);
                    if (!$report_rec) {
                        continue;
                    }
                    if (!cr_check_report_permissions($report_rec, $USER->id, $context)) {
                        return '';
                    }
                }
            }
        }

        // ---- レイアウト解析 & JS登録 --------------------------------------
        $layout = $layout_obj;
        $jscells = [];
        // ブロックインスタンスIDをグリッドIDのプレフィックスに使い、
        // 同一ページに複数ブロックを置いても id が衝突しないようにする。
        $prefix  = 'cr-db-blk-' . $this->instance->id . '-';
        $row_idx = 0;

        if ($layout && !empty($layout->rows)) {
            foreach ($layout->rows as $row) {
                $col_idx = 0;
                foreach ($row->cells as $cell) {
                    $cellid    = $prefix . $row_idx . '-' . $col_idx;
                    $jscells[] = [
                        'reportid' => (int)$cell->reportid,
                        'show'     => $cell->show ?? 'graphs',
                        'cellid'   => $cellid,
                    ];
                    $col_idx++;
                }
                $row_idx++;
            }
        }

        if (empty($jscells)) {
            return html_writer::tag('p',
                get_string('nodashboards', 'block_cr_dashboard'),
                ['class' => 'text-muted small']
            );
        }

        $ajaxurl = (new moodle_url('/blocks/cr_dashboard/ajax.php'))->out(false);
        $jsconfig = [
            'dashid'  => (int)$dashboard->id,
            'ajaxurl' => $ajaxurl,
            'cells'   => $jscells,
        ];
        $PAGE->requires->js_call_amd('block_cr_dashboard/dashboard', 'init', [$jsconfig]);

        // ---- グリッドHTML生成 ----------------------------------------------
        $gridid = 'cr-dashboard-grid-' . $this->instance->id;

        $html  = '<style>';
        $html .= '#' . $gridid . ' canvas.cr-chartjs-pending,';
        $html .= '#' . $gridid . ' canvas[data-chartjs-config] {';
        $html .= '    width:100%!important; height:auto!important; }';
        $html .= '#' . $gridid . ' [style*="position:relative"] {';
        $html .= '    width:100%!important; height:auto!important; min-height:200px; }';
        $html .= '</style>';

        $html .= html_writer::start_tag('div', [
            'class' => 'cr-dashboard-grid',
            'id'    => $gridid,
        ]);

        $row_idx = 0;
        foreach ($layout->rows as $row) {
            $cols      = (int)($row->cols ?? 1);
            $gap       = 16;
            $cellwidth = 'calc(' . (100 / $cols) . '% - ' . ($gap * ($cols - 1) / $cols) . 'px)';

            $html .= html_writer::start_tag('div', [
                'class' => 'cr-dashboard-row',
                'style' => 'display:flex; gap:' . $gap . 'px; margin-bottom:' . $gap . 'px; flex-wrap:wrap;',
            ]);

            $col_idx = 0;
            foreach ($row->cells as $cell) {
                $cellid = $prefix . $row_idx . '-' . $col_idx;

                $html .= html_writer::start_tag('div', [
                    'style' => 'flex:0 0 ' . $cellwidth . '; min-width:0; overflow:hidden;',
                ]);
                $html .= html_writer::tag('div', '', [
                    'id'    => $cellid,
                    'class' => 'cr-dashboard-cell card p-2',
                ]);
                $html .= html_writer::end_tag('div');

                $col_idx++;
            }

            $html .= html_writer::end_tag('div');
            $row_idx++;
        }

        $html .= html_writer::end_tag('div');

        // view.php へのリンクをフッターに
        $viewurl = new moodle_url('/blocks/cr_dashboard/view.php', ['id' => $dashid]);
        $this->content->footer = html_writer::link(
            $viewurl,
            get_string('view_fullpage', 'block_cr_dashboard'),
            ['class' => 'small']
        );

        return $html;
    }

    // -----------------------------------------------------------------------
    // ダッシュボード権限プラグインチェック（view.phpと同じロジック）
    // -----------------------------------------------------------------------

    private function check_dashboard_permissions(object $dashboard, int $userid, context $context): bool {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/lib/evalmath/evalmath.class.php');

        $perm_elements = $DB->get_records(
            'block_cr_dashboard_perms',
            ['dashboardid' => $dashboard->id],
            'sortorder ASC'
        );

        if (empty($perm_elements)) {
            return true; // 権限プラグイン未設定 → 通過
        }

        $i    = 1;
        $cond = [];

        foreach ($perm_elements as $p) {
            $pluginpath = $CFG->dirroot
                . '/blocks/configurable_reports/components/permissions/'
                . clean_param($p->pluginname, PARAM_ALPHANUMEXT)
                . '/plugin.class.php';

            if (!file_exists($pluginpath) && get_config('block_configurable_reports', 'useextension')) {
                $extname    = get_config('block_configurable_reports', 'activeextension') ?: 'extension';
                $pluginpath = $CFG->dirroot
                    . '/blocks/configurablereports_' . $extname
                    . '/components/permissions/'
                    . clean_param($p->pluginname, PARAM_ALPHANUMEXT)
                    . '/plugin.class.php';
            }

            if (!file_exists($pluginpath)) {
                $cond[$i] = false;
                $i++;
                continue;
            }

            require_once($pluginpath);
            $classname = 'plugin_' . $p->pluginname;
            $class     = new $classname(null);
            $formdata  = $p->formdata ? cr_unserialize($p->formdata) : new stdClass();
            $cond[$i]  = (bool)$class->execute($userid, $context, $formdata);
            $i++;
        }

        if (count($cond) === 1) {
            return $cond[1];
        }

        $permcfg = $DB->get_record('block_cr_dashboard_permcfg', ['dashboardid' => $dashboard->id]);
        $logic   = $permcfg ? trim($permcfg->conditionexpr ?? '') : '';

        if ($logic === '') {
            return false;
        }

        $logic = substr($logic, 0, count($perm_elements) * 10);
        $logic = str_replace(['and', 'or'], ['&&', '||'], strtolower($logic));
        $logic = preg_replace('/[^&c\d\s|()]/i', '', $logic);
        $logic = str_replace(['&&', '||'], ['*', '+'], $logic);

        $orig = $dest = [];
        for ($j = $i - 1; $j > 0; $j--) {
            $orig[] = 'c' . $j;
            $dest[] = ($cond[$j]) ? 1 : 0;
        }

        $m = new EvalMath;
        return (bool)$m->evaluate(str_replace($orig, $dest, $logic));
    }
}
