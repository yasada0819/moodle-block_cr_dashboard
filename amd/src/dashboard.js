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
 * dashboard.js
 *
 * 逐次 AJAX でレポートフラグメントを1件ずつ取得し、
 * 対応する .cr-dashboard-cell に挿入する。
 * 全件挿入後に chartrenderer.initAll() を1回呼んで全 canvas を初期化する。
 *
 * view.php から js_call_amd('block_cr_dashboard/dashboard', 'init', [config]) で呼ばれる。
 *
 * config 引数:
 *   {
 *     dashid:  number,          // ダッシュボードID
 *     ajaxurl: string,          // ajax.php の URL
 *     cells: [                  // 描画対象セルの配列（レイアウト順）
 *       { reportid: number, show: string, cellid: string },
 *       ...
 *     ]
 *   }
 *
 * @module     block_cr_dashboard/dashboard
 * @package    block_cr_dashboard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['block_configurable_reports/chartrenderer'], function(renderer) {

    /**
     * 1セル分のフラグメントを取得して DOM に挿入する。
     *
     * @param {object} cell    - { reportid, show, cellid }
     * @param {number} dashid  - ダッシュボードID
     * @param {string} ajaxurl - ajax.php の URL
     * @returns {Promise}
     */
    function loadCell(cell, dashid, ajaxurl) {
        var container = document.getElementById(cell.cellid);
        if (!container) {
            return Promise.resolve();
        }

        // ローディング表示。
        container.innerHTML = '<div class="cr-dashboard-loading">' +
            '<span class="spinner-border spinner-border-sm" role="status"></span>' +
            '</div>';

        var url = ajaxurl +
            '?reportid=' + encodeURIComponent(cell.reportid) +
            '&dashid='   + encodeURIComponent(dashid) +
            '&show='     + encodeURIComponent(cell.show || 'graphs');

        return fetch(url, {credentials: 'same-origin'})
            .then(function(response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function(data) {
                if (data.error) {
                    container.innerHTML =
                        '<div class="alert alert-warning cr-dashboard-error">' +
                        data.error + '</div>';
                } else {
                    container.innerHTML = data.html || '';
                }
            })
            .catch(function(err) {
                // eslint-disable-next-line no-console
                console.error('cr_dashboard: failed to load reportid=' + cell.reportid, err);
                container.innerHTML =
                    '<div class="alert alert-danger cr-dashboard-error">' +
                    'Error loading report ' + cell.reportid + '</div>';
            });
    }

    /**
     * セルを逐次（直列）で読み込む。
     * 全件完了後に chartrenderer.initAll() を呼ぶ。
     *
     * @param {Array}  cells
     * @param {number} dashid
     * @param {string} ajaxurl
     * @returns {Promise}
     */
    function loadCellsSequential(cells, dashid, ajaxurl) {
        // Array.reduce で Promise チェーンを構築 → 直列実行。
        return cells.reduce(function(chain, cell) {
            return chain.then(function() {
                return loadCell(cell, dashid, ajaxurl);
            });
        }, Promise.resolve()).then(function() {
            // 全セル挿入後に一括初期化。
            renderer.initAll();
        });
    }

    return {
        /**
         * エントリポイント。view.php から js_call_amd() で呼ばれる。
         *
         * @param {object} config
         */
        init: function(config) {
            if (!config || !config.cells || config.cells.length === 0) {
                return;
            }
            loadCellsSequential(config.cells, config.dashid, config.ajaxurl);
        },
    };
});
