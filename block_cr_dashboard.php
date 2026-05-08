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
 * ブロック自体はシンプルなランチャー。
 * 実際のダッシュボード表示は view.php が担う。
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
            $this->title = $this->config->title;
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

    /**
     * ブロック内にダッシュボード一覧へのリンクを表示する。
     * 実際のグラフ描画は view.php で行う。
     */
    public function get_content() {
        global $DB, $USER, $COURSE, $CFG;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content         = new stdClass();
        $this->content->text   = '';
        $this->content->footer = '';

        if (!isloggedin()) {
            return $this->content;
        }

        // このコースに紐づくダッシュボードを取得。
        $dashboards = $DB->get_records('block_cr_dashboard',
            ['courseid' => $COURSE->id, 'visible' => 1],
            'name ASC'
        );

        if (empty($dashboards)) {
            // 管理者向けに「作成」リンクを出す。
            $context = context_course::instance($COURSE->id);
            if (has_capability('block/cr_dashboard:manage', $context)) {
                $url = new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $COURSE->id]);
                $this->content->text = html_writer::link($url,
                    get_string('createdashboard', 'block_cr_dashboard'));
            }
            return $this->content;
        }

        $items = [];
        foreach ($dashboards as $dash) {
            $url = new moodle_url('/blocks/cr_dashboard/view.php', ['id' => $dash->id]);
            $items[] = html_writer::tag('li',
                html_writer::link($url, format_string($dash->name))
            );
        }
        $this->content->text = html_writer::tag('ul', implode('', $items));

        // 管理者向け「管理」リンク。
        $context = context_course::instance($COURSE->id);
        if (has_capability('block/cr_dashboard:manage', $context)) {
            $url = new moodle_url('/blocks/cr_dashboard/manage.php', ['courseid' => $COURSE->id]);
            $this->content->footer = html_writer::link($url,
                get_string('managedashboards', 'block_cr_dashboard'));
        }

        return $this->content;
    }
}
