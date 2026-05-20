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
 * edit_form.php — ブロックインスタンス設定フォーム
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

class block_cr_dashboard_edit_form extends block_edit_form {

    protected function specific_definition($mform): void {
        global $DB, $COURSE;

        $mform->addElement('header', 'configheader',
            get_string('blocksettings', 'block'));

        // ---- ブロックタイトル ----------------------------------------------
        $mform->addElement('text', 'config_title',
            get_string('configtitle', 'block_cr_dashboard'));
        $mform->setType('config_title', PARAM_TEXT);

        // ---- 表示モード ----------------------------------------------------
        $modes = [
            'list'  => get_string('displaymode_list',  'block_cr_dashboard'),
            'embed' => get_string('displaymode_embed', 'block_cr_dashboard'),
        ];
        $mform->addElement('select', 'config_displaymode',
            get_string('displaymode', 'block_cr_dashboard'), $modes);
        $mform->setDefault('config_displaymode', 'list');

        // ---- 直接表示するダッシュボード -------------------------------------
        // コースIDはブロックが配置されているコース。
        $courseid = $COURSE->id;
        $dashboards = $DB->get_records('block_cr_dashboard',
            ['courseid' => $courseid, 'visible' => 1],
            'name ASC',
            'id, name'
        );

        $dash_options = [0 => get_string('choose', 'block_cr_dashboard')];
        foreach ($dashboards as $d) {
            $dash_options[$d->id] = format_string($d->name);
        }

        $mform->addElement('select', 'config_dashboardid',
            get_string('selectdashboard', 'block_cr_dashboard'), $dash_options);
        $mform->setDefault('config_dashboardid', 0);
        $mform->hideIf('config_dashboardid', 'config_displaymode', 'eq', 'list');

        // ---- グリッド幅（embed時のみ）--------------------------------------
        // ブロック幅に合わせたCSSを調整したいケース向け。
        // 今はシンプルに非表示にしておいて将来拡張できるよう枠だけ用意。
    }
}
