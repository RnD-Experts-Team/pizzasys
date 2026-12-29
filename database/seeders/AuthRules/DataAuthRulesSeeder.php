<?php

namespace Database\Seeders\AuthRules;

use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * LC_PIZZA_DATA: reports, the Perfect Day task engine, tags, goals, CSV
 * imports and dough & sauce recipes.
 */
class DataAuthRulesSeeder extends AuthRuleSeeder
{
    protected function service(): string
    {
        return 'Data';
    }

    /**
     * Every seeded role: any of them can be a report type's approver or a template's overseer, held
     * globally for every store. Named on the Perfect Day review and approval rules so a global holder
     * passes the store check; Data then shows only what that role oversees or approves.
     *
     * @return array<int, string>
     */
    private function perfectDayRoles(): array
    {
        return array_keys(RolesAndPermissionsSeeder::ROLES);
    }

    protected function rules(): array
    {
        return [
            // ── Per-store reports: /reports/{name}/{store}/{date} ────────────
            // Unified calendar feed (sales, entries): store staff their own stores;
            // every store only for Upper MGMT — sales are not a specialist's layer.
            ['GET', '/calendar/feed', 'scoped', ['reports view', 'data entry', 'keys handling'], 'roles' => ['Upper MGMT']],
            ['GET', '/reports/dspr/**', 'scoped', ['reports view']],
            ['GET', '/reports/dashboard/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/customer-count-and-sales/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/portal-weekly/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/channel-sales/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/phone-and-adjusted-sales/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/cash-control/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/lto/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/promo/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/non-negotiable-reports/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/go-to/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/cleaning-review/*/*', 'scoped', ['reports view']],
            // Also opened from a store's row on Business Reports.
            ['GET', '/reports/goer-review/*/*', 'scoped', ['reports view', 'business reports'], 'roles' => ['Department Viewer']],
            ['GET', '/reports/portioning/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/customer-service/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/transfer-in-out/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/orders-vs-sales/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/hnr-plus/*/*', 'scoped', ['reports view']],
            ['GET', '/reports/employees/*/*', 'scoped', ['reports view']],
            // Hourly sales next to the schedule builder; schedulers read it too.
            ['GET', '/reports/scheduling-insights/*', 'scoped', ['reports view', 'view schedule', 'manage schedule'], 'roles' => ['Department Viewer']],
            // Business Reports (V1 for many stores over a range), its own permission
            // (Upper MGMT): every store checked; no store → global check.
            ['POST', '/reports/business/sales', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/operations', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/menu', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/orders', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/quality', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/goer-reviews', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/debriefs', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            // Money owed also feeds the single-store Dashboard V1 / DSPR card: `reports view` at a store reads
            // that store only (body `stores` is the one place the store is read from; "all" needs it globally).
            ['POST', '/reports/business/money-owed', 'scoped', ['business reports', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer'], 'sources' => ['body' => ['stores']]],
            ['POST', '/reports/business/store-score', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/reports/business/sales-history', 'scoped', ['business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],

            // ── Exports ──────────────────────────────────────────────────────
            ['GET', '/export/*', 'none', ['export data']],
            ['GET', '/reports/lc-archive-zip/*', 'none', ['export data']],

            // ── Report builder (contract v1) ─────────────────────────────────
            // The engine routes are open to any signed-in user: templates, previews
            // and runs only ever read data through the dataset routes below, which
            // carry the real permissions (one row per dataset, literal paths).
            ['GET', '/report-datasets', 'none'],
            ['GET', '/report-builder/catalog', 'none'],
            ['POST', '/report-builder/preview', 'none'],
            ['GET', '/report-builder/templates', 'none'],
            ['POST', '/report-builder/templates', 'none'],
            ['GET', '/report-builder/templates/*', 'none'],
            ['PUT', '/report-builder/templates/*', 'none'],
            ['DELETE', '/report-builder/templates/*', 'none'],
            ['POST', '/report-builder/run', 'none'],
            ['GET', '/report-builder/runs', 'none'],
            ['GET', '/report-builder/runs/*', 'none'],
            ['GET', '/report-builder/runs/*/rows', 'none'],
            ['GET', '/report-builder/runs/*/download', 'none'],
            ['GET', '/report-builder/schedules', 'none'],
            ['POST', '/report-builder/schedules', 'none'],
            ['GET', '/report-builder/schedules/*', 'none'],
            ['PUT', '/report-builder/schedules/*', 'none'],
            ['DELETE', '/report-builder/schedules/*', 'none'],
            // Datasets: every store checked; none = global check.
            ['POST', '/report-datasets/data.daily_sales/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.employee_debriefs/query', 'scoped', ['reports view', 'data entry'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.key_values/query', 'scoped', ['reports view', 'data entry', 'keys handling'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            // Warehouse and aggregation datasets: the same data the sales, items, financial and cash reports show.
            ['POST', '/report-datasets/data.daily_items/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.hourly_sales/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.hourly_items/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.orders/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.order_lines/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.summary_items/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.summary_sales/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.summary_transactions/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.waste/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.cash/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.financials/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.transactions/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.alta_cogs/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.alta_ingredient_orders/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.alta_ingredient_usage/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.alta_waste/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            // Goals follow the /stores/*/goals rows; the app-table reports follow their /reports/... rows.
            ['POST', '/report-datasets/data.goals/query', 'scoped', ['keys handling', 'manage goals'], 'allows_empty' => true],
            ['POST', '/report-datasets/data.non_negotiables/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.go_to_calls/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.transfers/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.inventory_orders/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.cleaning_reviews/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.customer_service/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/data.hnr_plus/query', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],

            // ── Imports ──────────────────────────────────────────────────────
            ['GET', '/manual-import', 'none', ['import data']],
            ['GET', '/manual-import/**', 'none', ['import data']],
            ['POST', '/manual-import/*', 'none', ['import data']],
            ['POST', '/go-to-calls/upload-csv', 'none', ['import data']],
            ['POST', '/transfer-in-out/upload-csv', 'none', ['import data']],
            ['POST', '/inventory-orders/upload-csv', 'none', ['import data']],
            ['POST', '/hnr-plus/upload-csv', 'none', ['import data']],
            ['POST', '/cleaning-review/upload-csv', 'none', ['import data']],
            ['POST', '/customer-service/upload-csv', 'none', ['import data']],
            ['POST', '/goer-reviews/upload', 'none', ['import data']],

            // ── Engine: Perfect Day task setup (head only) ───────────────────
            // Templates with steps, choices and help, their triggers per store,
            // busy days, every store's cash settings (safe fund, float, bank) and supplier order cutoffs.
            ['GET', '/engine/task-templates', 'none', ['keys handling']],
            ['GET', '/engine/task-templates/**', 'none', ['keys handling']],
            ['POST', '/engine/task-templates', 'none', ['keys handling']],
            ['POST', '/engine/task-templates/*/help', 'none', ['keys handling']],
            ['PUT', '/engine/task-templates/*', 'none', ['keys handling']],
            ['PUT', '/engine/task-templates/*/triggers', 'none', ['keys handling']],
            // The editor's schedule preview: what a trigger draft would make at one store.
            ['POST', '/engine/task-templates/*/triggers/preview', 'none', ['keys handling']],
            // The numbers a "Yesterday's number missed its limit" trigger can check.
            ['GET', '/engine/trigger-metrics', 'none', ['keys handling']],
            ['PATCH', '/engine/task-templates/*/restore', 'none', ['keys handling']],
            ['DELETE', '/engine/task-templates/*', 'none', ['keys handling']],
            ['DELETE', '/engine/task-help/*', 'none', ['keys handling']],
            ['GET', '/engine/busy-days', 'none', ['keys handling']],
            ['POST', '/engine/busy-days', 'none', ['keys handling']],
            ['DELETE', '/engine/busy-days/*', 'none', ['keys handling']],
            ['GET', '/engine/cash-settings', 'none', ['keys handling', 'manage cash settings']],
            ['PUT', '/engine/cash-settings/*', 'none', ['keys handling', 'manage cash settings']],
            ['GET', '/engine/supplier-schedules', 'none', ['keys handling', 'manage supplier schedules']],
            ['PUT', '/engine/supplier-schedules/*', 'none', ['keys handling', 'manage supplier schedules']],

            // ── Engine: Perfect Day approvals and task review ────────────────
            // Priority 0/1 so they win over the /engine/stores/** catch-alls below (10).
            // Approving or rejecting is decided in the service by the approval role held at
            // the store; `review all tasks` holders may decide any pending approval, so
            // they pass here too. Task review: scoped overseers, or the head over every store.
            // Approvers and overseers are roles the head picks per report type and per template, and
            // a role held globally counts at every store. A scoped check only sees store-held roles,
            // so every seeded role is named: one held globally passes here, and Data decides who may
            // see or decide what (the report type's approval roles, the template's overseer roles).
            ['GET', '/engine/approvals', 'scoped', ['data entry', 'approve reports', 'review all tasks'], 'priority' => 0, 'sources' => ['query' => ['stores']], 'roles' => $this->perfectDayRoles()],
            ['POST', '/engine/stores/*/tasks/*/approve', 'scoped', ['data entry', 'approve reports', 'review all tasks'], 'priority' => 0, 'roles' => $this->perfectDayRoles()],
            ['POST', '/engine/stores/*/tasks/*/reject', 'scoped', ['data entry', 'approve reports', 'review all tasks'], 'priority' => 0, 'roles' => $this->perfectDayRoles()],
            // The reporter takes back a report filed by mistake (the service checks they filed it); same permission as skip and reopen.
            ['POST', '/engine/stores/*/tasks/*/cancel', 'scoped', ['data entry'], 'priority' => 0],
            // tasks/range matches tasks/* too; keep it on `data entry` only.
            ['GET', '/engine/stores/*/tasks/range', 'scoped', ['data entry'], 'priority' => 0],
            // An approver (`approve reports`) opens the report it decides.
            ['GET', '/engine/stores/*/tasks/*', 'scoped', ['data entry', 'view perfect day oversight', 'approve reports', 'review all tasks'], 'priority' => 1, 'roles' => $this->perfectDayRoles()],
            ['GET', '/engine/stores/*/tasks/*/steps/*/history', 'scoped', ['data entry', 'view perfect day oversight', 'approve reports', 'review all tasks'], 'priority' => 0, 'roles' => $this->perfectDayRoles()],
            ['GET', '/engine/oversight', 'scoped', ['view perfect day oversight'], 'priority' => 0, 'sources' => ['query' => ['stores']], 'roles' => $this->perfectDayRoles()],
            ['GET', '/engine/oversight/tasks', 'scoped', ['view perfect day oversight'], 'priority' => 0, 'sources' => ['query' => ['stores']], 'roles' => $this->perfectDayRoles()],
            ['GET', '/engine/oversight/all', 'none', ['review all tasks'], 'priority' => 0],
            ['GET', '/engine/oversight/all/tasks', 'none', ['review all tasks'], 'priority' => 0],

            // ── Engine: per-store Perfect Day tasks ──────────────────────────
            // Covers /engine/stores/{store}/tasks/** (list, steps, complete, skip,
            // reopen, cancel, snooze, report), /engine/stores/{store}/cash-settings and /engine/stores/{store}/supplier-schedules.
            // "Leave a task": anyone doing data entry at the store leaves one; Data lets only the one who
            // left it change or withdraw it.
            ['GET', '/engine/stores/*/handovers', 'scoped', ['data entry']],
            ['POST', '/engine/stores/*/handovers', 'scoped', ['data entry']],
            ['PATCH', '/engine/stores/*/handovers/*', 'scoped', ['data entry']],
            ['DELETE', '/engine/stores/*/handovers/*', 'scoped', ['data entry']],
            // An employee's shift ratings and notes on their profile: whoever can view the employee
            // (reports, or Hiring's employee view), at their stores. Priority 1 wins over the catch-all.
            ['GET', '/engine/stores/*/employees/*/ratings', 'scoped', ['reports view', 'hiring admin', 'hiring specialist', 'employee obsession']],

            ['GET', '/engine/stores/**', 'scoped', ['data entry']],
            ['POST', '/engine/stores/**', 'scoped', ['data entry']],

            // ── Tags and goals ───────────────────────────────────────────────
            ['GET', '/tags', 'none', ['keys handling']],
            ['POST', '/tags', 'none', ['keys handling']],
            ['DELETE', '/tags/bulk', 'none', ['keys handling']],
            ['DELETE', '/tags/*', 'none', ['keys handling']],
            ['GET', '/goal-metrics', 'none', ['keys handling', 'manage goals']],
            ['POST', '/goal-metrics', 'none', ['keys handling', 'manage goals']],
            ['DELETE', '/goal-metrics/*', 'none', ['keys handling', 'manage goals']],
            ['GET', '/stores/*/goals', 'scoped', ['keys handling', 'manage goals']],
            ['POST', '/stores/*/goals', 'scoped', ['keys handling', 'manage goals']],
            ['PUT', '/stores/*/goals/*', 'scoped', ['keys handling', 'manage goals']],
            ['DELETE', '/stores/*/goals/*', 'scoped', ['keys handling', 'manage goals']],

            // ── Store and manager KPI ────────────────────────────────────────
            // A store reads its own KPI like its dashboard; only its managers dispute its score.
            ['GET', '/stores/*/kpi/*/*', 'scoped', ['reports view'], 'roles' => ['Department Viewer']],
            ['POST', '/stores/*/score-disputes', 'scoped', ['dispute store score']],
            // Every store and person, and everything decided or picked by hand: whoever runs the KPI.
            ['GET', '/score-disputes', 'none', ['manage kpi']],
            ['PUT', '/score-disputes/*/decision', 'none', ['manage kpi']],
            ['GET', '/kpi/people', 'none', ['manage kpi']],
            ['GET', '/kpi/*/*', 'none', ['manage kpi']],
            ['PUT', '/kpi/*/*/weeks', 'none', ['manage kpi']],
            ['PUT', '/kpi/*/*/store-of-month', 'none', ['manage kpi']],
            ['PUT', '/kpi/*/*/doublers', 'none', ['manage kpi']],
            ['PUT', '/kpi/*/*/lc-audit-amounts', 'none', ['manage kpi']],
            ['PUT', '/kpi/weeks/*/stores/*/managers', 'none', ['manage kpi']],
            ['GET', '/kpi/*/*/flex-suggestions', 'none', ['manage kpi']],
            ['GET', '/kpi/*/*/payments', 'none', ['manage kpi']],
            ['POST', '/kpi/*/*/payments', 'none', ['manage kpi']],
            ['POST', '/kpi/flex-days', 'none', ['manage kpi']],
            ['DELETE', '/kpi/flex-days/*', 'none', ['manage kpi']],

            // ── Dough & sauce (b-dashboard-pizza/docs/DOUGH-SAUCE-ACCESS.md) ─
            // Only `dough and sauce`: workers hold it per store, the head through the
            // global Dough and Sauce role, which a scoped rule never sees, so the
            // role is let through by name.
            ['GET', '/stores/*/dough-sauce/daily-plan', 'scoped', ['dough and sauce'], 'roles' => ['Dough and Sauce']],
            // Every store at once (the weekly report): each store must pass,
            // so a worker is refused
            // unless they hold the permission at all of them.
            ['GET', '/dough-sauce/daily-plans', 'scoped', ['dough and sauce'], 'roles' => ['Dough and Sauce']],
            ['GET', '/dough-sauce/ingredients', 'scoped', ['dough and sauce'], 'allows_empty' => true],
            ['GET', '/dough-sauce/recipes', 'none', ['dough and sauce']],
            ['POST', '/dough-sauce/recipes', 'none', ['dough and sauce']],
            ['PUT', '/dough-sauce/recipes/*', 'none', ['dough and sauce']],
            ['DELETE', '/dough-sauce/recipes/*', 'none', ['dough and sauce']],
        ];
    }

    protected function retired(): array
    {
        return [
            // Written for a store-scoped path; the route is /dough-sauce/daily-plans.
            ['GET', '/stores/*/dough-sauce/daily-plans'],
            // Replaced by the /reports/business/* sections.
            ['POST', '/reports/multi-dashboard'],
            // Old data-entry keys, replaced by Perfect Day task templates (2026-12-17).
            ['GET', '/engine/keys'],
            ['GET', '/engine/keys/**'],
            ['POST', '/engine/keys'],
            ['PUT', '/engine/keys/**'],
            ['PATCH', '/engine/keys/*'],
            ['PATCH', '/engine/keys/*/restore'],
            ['DELETE', '/engine/keys/*'],
            ['DELETE', '/engine/keys/*/force-delete'],
            // Old employee debriefs, replaced by the Perfect Day "Employee note" report (2026-12-17).
            ['GET', '/stores/*/employee-debriefs'],
            ['GET', '/stores/*/employee-debriefs/range'],
            ['GET', '/stores/*/employee-debriefs/types'],
            ['GET', '/stores/*/employee-debriefs/employee/*'],
            ['GET', '/stores/*/employee-debriefs/*'],
            ['POST', '/stores/*/employee-debriefs'],
            ['POST', '/stores/*/employee-debriefs/bulk'],
            ['DELETE', '/stores/*/employee-debriefs/*'],
        ];
    }
}
