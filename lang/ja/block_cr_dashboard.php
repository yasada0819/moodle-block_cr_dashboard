<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname']       = 'Configurable Dashboards';
$string['createdashboard']  = 'ダッシュボードを作成';
$string['managedashboards'] = 'ダッシュボードを管理';
$string['newdashboard']     = '新規ダッシュボード';
$string['editdashboard']    = 'ダッシュボードを編集';
$string['deletedashboard']  = 'ダッシュボードを削除';
$string['dashboardname']    = 'ダッシュボード名';
$string['visible']          = '表示';
$string['layout']           = 'レイアウト';
$string['cache_ttl']        = 'キャッシュ有効期間';
$string['cache_ttl_help']   = 'レポートフラグメントのキャッシュ保持時間（秒）。0 = 手動クリアのみ。デフォルト 43200 = 12時間。';
$string['clearcache']       = 'キャッシュをクリア';
$string['cacheCleared']     = 'キャッシュをクリアしました。';
$string['loading']          = '読み込み中...';
$string['errorreport']      = 'レポートを読み込めませんでした（id={$a}）。';
$string['nodashboards']     = 'ダッシュボードが見つかりません。';

// キャッシュTTL選択肢.
$string['ttl_30min']  = '30分';
$string['ttl_1hour']  = '1時間';
$string['ttl_6hour']  = '6時間';
$string['ttl_12hour'] = '12時間（デフォルト）';
$string['ttl_24hour'] = '24時間';
$string['ttl_manual'] = '手動クリアのみ';

// テーブルプレビュー.
$string['table_preview_link'] = 'Configurable Reports で全件表示（全 {$a} 件）';

// 権限プラグイン設定.
$string['perm_settings']        = 'アクセス権限';
$string['perm_settings_help']   = 'このダッシュボードの閲覧者を制限します。設定がない場合はMoodleのロールのみで制御されます。「managereports」権限を持つユーザーは常にこのチェックをスキップします。';
$string['perm_plugin']          = 'プラグイン';
$string['perm_summary']         = '条件';
$string['perm_add']             = '条件を追加';
$string['perm_confirm_delete']  = 'この条件を削除しますか？';
$string['perm_save_first']      = 'アクセス権限を設定するには、先にダッシュボードを保存してください。';
$string['conditionexpr']        = '条件式';
$string['conditionexpr_help']   = '"and" / "or" で条件を組み合わせます。例: c1 and c2, c1 or c2。複数条件がある場合に空欄のままだとアクセス拒否になります。';

$string['block_cr_dashboard:manage']     = 'Configurable Dashboardsを管理する';
$string['block_cr_dashboard:view']       = 'Configurable Dashboardsを閲覧する';
$string['block_cr_dashboard:clearcache'] = 'Configurable Dashboardsのキャッシュをクリアする';

// ブロックインスタンス設定 (edit_form.php).
$string['configtitle']        = 'ブロックタイトル';
$string['displaymode']        = '表示モード';
$string['displaymode_list']   = 'リンク一覧（デフォルト）';
$string['displaymode_embed']  = 'ダッシュボードをここに直接表示';
$string['selectdashboard']    = '表示するダッシュボード';
$string['choose']             = '-- 選択してください --';
$string['embed_notconfigured']= 'ダッシュボードが選択されていません。ブロック設定を編集してください。';
$string['view_fullpage']      = 'ダッシュボード全体を表示';
