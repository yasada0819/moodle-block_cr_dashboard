/**
 * Dashboard layout builder for block_cr_dashboard
 *
 * templatebuilder.js と同じ設計思想。
 * セルの内容は「レポート選択 + show モード」のみ（フェーズ1）。
 *
 * セル編集はアコーディオン方式（モーダルなし）。
 * 編集ボタンを押すとセルの下にインラインフォームが展開する。
 *
 * state:
 *   { rows: [ { cols: N, cells: [ { reportid: 0, show: 'graphs' } ] } ] }
 *
 * @module block_cr_dashboard/dashboardbuilder
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {

    /** ビルダー状態 */
    var state = { rows: [] };

    /** { id: name } のレポート一覧（PHP側から渡される） */
    var reports = {};

    /** コンテナ要素 */
    var container = null;

    /** hidden フィールド（layout JSON を保存） */
    var layoutField = null;

    /** 現在編集中のセル識別子 "rowIndex-cellIndex"、なければ null */
    var editingKey = null;

    // -----------------------------------------------------------------------
    // 状態保存
    // -----------------------------------------------------------------------

    function saveState() {
        if (layoutField) {
            layoutField.value = JSON.stringify(state);
        }
    }

    // -----------------------------------------------------------------------
    // レンダリング
    // -----------------------------------------------------------------------

    function renderCell(rowIndex, cellIndex, cell) {
        var key = rowIndex + '-' + cellIndex;
        var isEditing = (editingKey === key);

        var reportName = (cell.reportid && reports[cell.reportid])
            ? escapeHtml(reports[cell.reportid])
            : '<span style="color:var(--color-text-tertiary);font-size:12px;">未選択</span>';

        var showLabel = cell.show === 'table' ? 'テーブル'
                      : cell.show === 'both'  ? 'グラフ＋テーブル'
                      : 'グラフ';

        // 通常表示部分
        var html = '<div class="cr-db-cell card" data-row="' + rowIndex + '" data-cell="' + cellIndex + '">'
            + '<div style="padding:10px;">'
            + '<div style="font-size:12px;margin-bottom:4px;">' + reportName + '</div>'
            + '<div style="font-size:11px;color:var(--color-text-secondary);margin-bottom:8px;">'
            + showLabel + '</div>'
            + '<button type="button" class="cr-edit-cell btn btn-sm btn-outline-secondary" '
            + 'data-row="' + rowIndex + '" data-cell="' + cellIndex + '" '
            + 'style="font-size:11px;">' + (isEditing ? '✕ 閉じる' : '✎ 編集') + '</button>'
            + '</div>';

        // アコーディオン：編集フォーム
        if (isEditing) {
            var reportOptions = '<option value="0">-- レポートを選択 --</option>';
            for (var rid in reports) {
                var sel = (parseInt(rid) === cell.reportid) ? ' selected' : '';
                reportOptions += '<option value="' + escapeHtml(rid) + '"' + sel + '>'
                    + escapeHtml(reports[rid]) + '</option>';
            }

            var showOptions = [
                ['graphs', 'グラフのみ'],
                ['table',  'テーブルのみ'],
                ['both',   'グラフ＋テーブル'],
            ].map(function(opt) {
                var s = (cell.show === opt[0]) ? ' selected' : '';
                return '<option value="' + opt[0] + '"' + s + '>' + opt[1] + '</option>';
            }).join('');

            html += '<div class="cr-db-cell-form" '
                + 'style="border-top:1px solid var(--color-border-tertiary);padding:10px;'
                + 'background:var(--color-background-secondary);">'
                + '<div style="margin-bottom:8px;">'
                + '<label style="font-size:12px;display:block;margin-bottom:3px;">レポート</label>'
                + '<select class="cr-cell-report-sel form-select form-select-sm" '
                + 'data-row="' + rowIndex + '" data-cell="' + cellIndex + '">'
                + reportOptions + '</select>'
                + '</div>'
                + '<div style="margin-bottom:10px;">'
                + '<label style="font-size:12px;display:block;margin-bottom:3px;">表示内容</label>'
                + '<select class="cr-cell-show-sel form-select form-select-sm" style="width:auto;" '
                + 'data-row="' + rowIndex + '" data-cell="' + cellIndex + '">'
                + showOptions + '</select>'
                + '</div>'
                + '<div style="display:flex;gap:6px;">'
                + '<button type="button" class="cr-cell-save btn btn-sm btn-primary" '
                + 'data-row="' + rowIndex + '" data-cell="' + cellIndex + '">保存</button>'
                + '<button type="button" class="cr-cell-cancel btn btn-sm btn-outline-secondary" '
                + 'data-row="' + rowIndex + '" data-cell="' + cellIndex + '">キャンセル</button>'
                + '</div>'
                + '</div>';
        }

        html += '</div>'; // .cr-db-cell
        return html;
    }

    function renderRow(rowIndex, row) {
        var colOptions = '';
        for (var c = 1; c <= 4; c++) {
            colOptions += '<option value="' + c + '"' + (row.cols === c ? ' selected' : '') + '>'
                + c + ' 列</option>';
        }

        var cellsHtml = '';
        var colWidth = 'calc(' + (100 / row.cols) + '% - 8px)';
        for (var i = 0; i < row.cells.length; i++) {
            cellsHtml += '<div style="flex:0 0 ' + colWidth + ';min-width:0;">'
                + renderCell(rowIndex, i, row.cells[i])
                + '</div>';
        }

        var isFirst = rowIndex === 0;
        var isLast  = rowIndex === state.rows.length - 1;

        return '<div class="cr-db-row card mb-2" data-row="' + rowIndex + '">'
            + '<div class="card-header d-flex align-items-center gap-2" style="padding:6px 12px;">'
            + '<span style="font-size:12px;color:var(--color-text-secondary);">行 ' + (rowIndex + 1) + '</span>'
            + '<select class="cr-cols-select form-select form-select-sm" data-row="' + rowIndex + '" '
            + 'style="width:auto;">' + colOptions + '</select>'
            + '<div style="margin-left:auto;">'
            + '<button type="button" class="cr-move-up btn btn-sm btn-outline-secondary" '
            + 'data-row="' + rowIndex + '" title="上へ"' + (isFirst ? ' disabled' : '') + '>↑</button> '
            + '<button type="button" class="cr-move-down btn btn-sm btn-outline-secondary" '
            + 'data-row="' + rowIndex + '" title="下へ"' + (isLast ? ' disabled' : '') + '>↓</button> '
            + '<button type="button" class="cr-delete-row btn btn-sm btn-outline-danger" '
            + 'data-row="' + rowIndex + '">削除</button>'
            + '</div>'
            + '</div>'
            + '<div class="card-body" style="padding:10px;">'
            + '<div class="cr-cells-container d-flex gap-2" style="flex-wrap:nowrap;">'
            + cellsHtml
            + '</div>'
            + '</div>'
            + '</div>';
    }

    function render() {
        if (!container) { return; }

        var html = '<div class="cr-db-rows mb-3">';
        if (state.rows.length === 0) {
            html += '<p class="text-muted" style="font-size:13px;">'
                + '行がありません。「行を追加」から始めてください。</p>';
        } else {
            for (var i = 0; i < state.rows.length; i++) {
                html += renderRow(i, state.rows[i]);
            }
        }
        html += '</div>';
        html += '<button type="button" id="cr-db-add-row" class="btn btn-secondary btn-sm">+ 行を追加</button>';

        container.innerHTML = html;
        bindEvents();
        saveState();
    }

    // -----------------------------------------------------------------------
    // イベントバインド
    // -----------------------------------------------------------------------

    function bindEvents() {
        // 行追加
        var addBtn = document.getElementById('cr-db-add-row');
        if (addBtn) {
            addBtn.addEventListener('click', function() {
                editingKey = null;
                state.rows.push({ cols: 1, cells: [{ reportid: 0, show: 'graphs' }] });
                render();
            });
        }

        // 列数変更
        document.querySelectorAll('.cr-cols-select').forEach(function(sel) {
            sel.addEventListener('change', function() {
                var rowIndex = parseInt(this.dataset.row);
                var newCols  = parseInt(this.value);
                var row      = state.rows[rowIndex];
                row.cols     = newCols;
                editingKey   = null; // 列数変更時は編集フォームを閉じる
                while (row.cells.length < newCols) {
                    row.cells.push({ reportid: 0, show: 'graphs' });
                }
                if (row.cells.length > newCols) {
                    row.cells = row.cells.slice(0, newCols);
                }
                render();
            });
        });

        // 編集ボタン（トグル）
        document.querySelectorAll('.cr-edit-cell').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var key = this.dataset.row + '-' + this.dataset.cell;
                editingKey = (editingKey === key) ? null : key;
                render();
            });
        });

        // セル保存
        document.querySelectorAll('.cr-cell-save').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var rowIndex  = parseInt(this.dataset.row);
                var cellIndex = parseInt(this.dataset.cell);
                var key       = rowIndex + '-' + cellIndex;

                // 同じセルの select を取得
                var reportSel = container.querySelector(
                    '.cr-cell-report-sel[data-row="' + rowIndex + '"][data-cell="' + cellIndex + '"]');
                var showSel = container.querySelector(
                    '.cr-cell-show-sel[data-row="' + rowIndex + '"][data-cell="' + cellIndex + '"]');

                state.rows[rowIndex].cells[cellIndex] = {
                    reportid: parseInt(reportSel.value) || 0,
                    show:     showSel.value,
                };
                editingKey = null;
                render();
            });
        });

        // セルキャンセル
        document.querySelectorAll('.cr-cell-cancel').forEach(function(btn) {
            btn.addEventListener('click', function() {
                editingKey = null;
                render();
            });
        });

        // 行削除
        document.querySelectorAll('.cr-delete-row').forEach(function(btn) {
            btn.addEventListener('click', function() {
                editingKey = null;
                state.rows.splice(parseInt(this.dataset.row), 1);
                render();
            });
        });

        // 行を上へ
        document.querySelectorAll('.cr-move-up').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var i = parseInt(this.dataset.row);
                if (i > 0) {
                    editingKey = null;
                    var tmp = state.rows[i - 1];
                    state.rows[i - 1] = state.rows[i];
                    state.rows[i] = tmp;
                    render();
                }
            });
        });

        // 行を下へ
        document.querySelectorAll('.cr-move-down').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var i = parseInt(this.dataset.row);
                if (i < state.rows.length - 1) {
                    editingKey = null;
                    var tmp = state.rows[i + 1];
                    state.rows[i + 1] = state.rows[i];
                    state.rows[i] = tmp;
                    render();
                }
            });
        });
    }

    // -----------------------------------------------------------------------
    // ユーティリティ
    // -----------------------------------------------------------------------

    function escapeHtml(str) {
        if (!str && str !== 0) { return ''; }
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // -----------------------------------------------------------------------
    // 公開API
    // -----------------------------------------------------------------------

    return {
        init: function() {
            container = document.getElementById('cr-db-builder');
            if (!container) { return; }

            try {
                reports = JSON.parse(container.dataset.reports || '{}');
            } catch (e) {
                reports = {};
            }

            layoutField = document.querySelector('input[name="layout"]');

            var existingLayout = container.dataset.layout || '';
            if (existingLayout) {
                try {
                    var saved = JSON.parse(existingLayout);
                    if (saved && saved.rows) {
                        state.rows = saved.rows;
                    }
                } catch (e) {
                    state.rows = [];
                }
            }

            render();
        },
    };
});
