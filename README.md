# Configurable Dashboards — Moodle Block

> **This plugin is no longer developed.** Its dashboards are now part of [Configurable Reports Extension (block_cr_extension)](https://github.com/yasada0819/moodle-block_cr_extension): rows of charts, report tables and text, which can also be shown in a block. Dashboards made with this plugin are not migrated, so please recreate them there. This repository is kept read-only for reference.

[日本語](README_ja.md)

A Moodle block plugin that displays multiple [Configurable Reports](https://github.com/yasada0819/moodle-block_configurablereports/tree/chartjs) on a single dashboard page.

---

## Requirements

- Moodle 4.5 or later
- PHP 8.1+
- [block_configurable_reports (chartjs branch)](https://github.com/yasada0819/moodle-block_configurablereports/tree/chartjs) — required

---

## Installation

1. Download or clone this repository
2. Copy the `cr_dashboard` folder to `blocks/cr_dashboard/` in your Moodle installation
3. Visit `/admin/index.php` to complete the installation
4. Add the **Configurable Dashboards** block to a course page

> **Note (no-grunt environment):** `amd/build/` files are pre-built copies of `amd/src/`. No build step is required.

---

## Usage

### Creating a dashboard

1. Add the **Configurable Dashboards** block to a course
2. Click **Manage dashboards** in the block footer
3. Click **New dashboard**
4. Set a name, cache TTL, and layout
5. Click **Save** — the dashboard is now accessible via the block

### Layout editor

The layout editor works like the Configurable Reports template GUI builder.

1. Click **+ Add row** to add a row
2. Set the number of columns (1–4) for each row
3. Click **✎ Edit** on a cell to select a report and display mode
4. Click **Save** to confirm, then save the dashboard form

**Display modes per cell:**

| Value | Description |
|---|---|
| `graphs` | Graphs only (default) |
| `table` | Data table only |

### Cache

Report fragments are cached per report, so the same report placed on multiple dashboards shares a single cache entry.

| Setting | Default | Description |
|---|---|---|
| Cache TTL | 12 hours | How long to keep cached fragments. Set to 0 for manual-clear-only mode. |

Use the **Clear cache** button on the dashboard view page to force a refresh.

---

## Permissions

| Capability | Default roles |
|---|---|
| `block/cr_dashboard:view` | Student, Teacher, Editing teacher, Manager |
| `block/cr_dashboard:manage` | Editing teacher, Manager |
| `block/cr_dashboard:clearcache` | Editing teacher, Manager |

**Dashboard access is determined automatically from its contents.**  
If a dashboard contains a report that a user cannot view (based on Configurable Reports permissions), access to the entire dashboard is denied for that user. No separate permission configuration is needed — composing reports intentionally controls who can see each dashboard.

---

## Notes

- Filters configured in Configurable Reports are ignored on the dashboard. SQL parameters such as `%%USERID%%` in `WHERE` clauses are still processed normally.
- The `table` and `both` display modes are partially implemented. Full support is planned for a future release.

---

## Acknowledgements

Developed with the assistance of [Claude](https://claude.ai) (Anthropic) for code generation and design discussion. All code has been reviewed and tested by the author.
