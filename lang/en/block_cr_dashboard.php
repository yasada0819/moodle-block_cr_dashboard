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
 * English language strings for block_cr_dashboard
 *
 * @package   block_cr_dashboard
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname']       = 'Configurable Dashboards';
$string['createdashboard']  = 'Create dashboard';
$string['managedashboards'] = 'Manage dashboards';
$string['newdashboard']     = 'New dashboard';
$string['editdashboard']    = 'Edit dashboard';
$string['deletedashboard']  = 'Delete dashboard';
$string['dashboardname']    = 'Dashboard name';
$string['visible']          = 'Visible';
$string['layout']           = 'Layout';
$string['cache_ttl']        = 'Cache TTL';
$string['cache_ttl_help']   = 'How long to cache report fragments (seconds). 0 = manual clear only. Default 43200 = 12 hours.';
$string['clearcache']       = 'Clear cache';
$string['cacheCleared']     = 'Cache cleared.';
$string['loading']          = 'Loading...';
$string['errorreport']      = 'Could not load report (id={$a}).';
$string['nodashboards']     = 'No dashboards found.';

// Cache TTL options.
$string['ttl_30min']  = '30 minutes';
$string['ttl_1hour']  = '1 hour';
$string['ttl_6hour']  = '6 hours';
$string['ttl_12hour'] = '12 hours (default)';
$string['ttl_24hour'] = '24 hours';
$string['ttl_manual'] = 'Manual clear only';

// Table preview.
$string['table_preview_link'] = 'View all {$a} records in Configurable Reports';

// Permission plugin settings.
$string['perm_settings']        = 'Access permissions';
$string['perm_settings_help']   = 'Restrict who can view this dashboard. If no plugins are configured, access is controlled by Moodle roles only. Users with the "managereports" capability always bypass this check.';
$string['perm_plugin']          = 'Plugin';
$string['perm_summary']         = 'Condition';
$string['perm_add']             = 'Add condition';
$string['perm_confirm_delete']  = 'Remove this condition?';
$string['perm_save_first']      = 'Save the dashboard first to configure access permissions.';
$string['conditionexpr']        = 'Condition expression';
$string['conditionexpr_help']   = 'Combine conditions with "and" / "or". Example: c1 and c2, c1 or c2. If left blank, access is denied when multiple conditions are present.';

// Capabilities.
$string['block_cr_dashboard:manage']     = 'Manage CR dashboards';
$string['block_cr_dashboard:view']       = 'View CR dashboards';
$string['block_cr_dashboard:clearcache'] = 'Clear CR dashboard cache';

// Block instance settings (edit_form.php).
$string['configtitle']        = 'Block title';
$string['displaymode']        = 'Display mode';
$string['displaymode_list']   = 'Link list (default)';
$string['displaymode_embed']  = 'Embed dashboard directly';
$string['selectdashboard']    = 'Dashboard to display';
$string['choose']             = '-- Choose --';
$string['embed_notconfigured']= 'No dashboard selected. Edit the block settings.';
$string['view_fullpage']      = 'View full dashboard';
