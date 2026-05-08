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
 * Cache definitions for block_cr_dashboard
 *
 * キャッシュキー設計:
 *   "frag_{reportid}_{userid}"   ... %%USERID%% を含むレポート（ユーザー依存）
 *   "frag_{reportid}_global"     ... 全員共通の結果になるレポート
 *
 * TTL はダッシュボード設定の cache_ttl を ajax.php 側で参照して
 * set() 時に手動で期限チェックする（MUC の TTL 機能は application store 依存のため）。
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    'reportfragments' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'staticacceleration' => true,
        'staticaccelerationsize' => 30,
    ],
];
