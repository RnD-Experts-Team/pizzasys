<?php

namespace Database\Seeders\AuthRules;

/**
 * AuditApp: camera audits, QA catalog, custom reports, cleaning chart and
 * dough & sauce plans.
 */
class QaAuthRulesSeeder extends AuthRuleSeeder
{
    protected function service(): string
    {
        return 'QA';
    }

    protected function rules(): array
    {
        return [
            // ── Camera audits (the dashboard sends the store as X-Store-Id) ──
            // Unified calendar feed (cleaning, dough): store staff their own stores; the
            // cleaning / dough / QA specialists, holding their role globally, every store.
            ['GET', '/cleaning/calendar/feed', 'scoped', ['reports view', 'cleaning specialist', 'dough and sauce', 'qa audit'], 'sources' => ['query' => ['stores']], 'roles' => ['Cleaning Specialist', 'Dough and Sauce', 'QA Manager', 'QA Auditor']],
            ['GET', '/camera-forms', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true],
            ['POST', '/camera-forms', 'scoped', ['qa audit'], 'allows_empty' => true],
            ['GET', '/camera-forms/*', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            // The update route is POST (multipart), not PUT/PATCH.
            ['POST', '/camera-forms/*', 'scoped', ['qa audit'], 'allows_empty' => true],
            ['DELETE', '/camera-forms/*', 'scoped', ['qa audit'], 'allows_empty' => true],
            ['GET', '/camera-reports', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/camera-reports/export', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/camera-reports/exportExcel', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/camera-reports/exportImages', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/audits', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/audits/*', 'scoped', ['qa audit', 'reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/audits/ratings-summary/**', 'scoped', ['reports view', 'qa audit'], 'roles' => ['Department Viewer']],

            // ── Report builder datasets (each has its own literal route) ─────
            // The catalog is code, the same for everyone; each dataset reuses the
            // permissions of the list endpoint that already shows the same data.
            // The body's `stores` are store codes; an empty list is head office.
            ['GET', '/report-datasets', 'none'],
            ['POST', '/report-datasets/audit.cleaning/query', 'scoped', ['cleaning specialist'], 'allows_empty' => true, 'sources' => ['body' => ['stores']], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/audit.evaluations/query', 'scoped', ['cleaning specialist'], 'allows_empty' => true, 'sources' => ['body' => ['stores']], 'roles' => ['Department Viewer']],

            // ── QA catalog: entities and categories ──────────────────────────
            ['GET', '/entities', 'none', ['qa audit', 'qa admin'], 'roles' => ['Department Viewer']],
            ['POST', '/entities', 'none', ['qa admin']],
            ['PUT', '/entities/*', 'none', ['qa admin']],
            ['PATCH', '/entities/*', 'none', ['qa admin']],
            ['DELETE', '/entities/*', 'none', ['qa admin']],
            ['POST', '/categories', 'none', ['qa admin']],
            ['PUT', '/categories/*', 'none', ['qa admin']],
            ['PATCH', '/categories/*', 'none', ['qa admin']],
            ['DELETE', '/categories/*', 'none', ['qa admin']],

            // ── Custom reports (QA admins only) ──────────────────────────────
            ['GET', '/custom-reports', 'none', ['qa admin'], 'roles' => ['Department Viewer']],
            // Creating, replacing and deleting custom reports are blocked for everyone (owner,
            // 2026-11-07): `manage custom reports` is held by no role. A rule switched off would
            // OPEN the route instead (allow_if_no_rule). PATCH and the reads stay with qa admin.
            ['POST', '/custom-reports', 'none', ['manage custom reports']],
            ['GET', '/custom-reports/*', 'none', ['qa admin'], 'roles' => ['Department Viewer']],
            ['PUT', '/custom-reports/*', 'none', ['manage custom reports']],
            ['PATCH', '/custom-reports/*', 'none', ['qa admin']],
            ['DELETE', '/custom-reports/*', 'none', ['manage custom reports']],

            // ── Cleaning: store due lists (store managers, per store) ────────
            ['GET', '/cleaning/stores/*/dates/*/due', 'scoped', ['cleaning specialist']],
            ['GET', '/cleaning/stores/*/due-range', 'scoped', ['cleaning specialist']],
            ['POST', '/cleaning/stores/*/tasks/*/complete', 'scoped', ['cleaning specialist']],
            ['POST', '/cleaning/stores/*/tasks/*/uncomplete', 'scoped', ['cleaning specialist']],
            ['GET', '/cleaning/stores/*/tasks/*/history', 'scoped', ['cleaning specialist']],
            // The task record itself, read by the store that runs it. Head office
            // reads the same task through '/cleaning/tasks/*' (global) instead.
            ['GET', '/cleaning/stores/*/tasks/*', 'scoped', ['cleaning specialist']],
            // The manager declares a task will not be done, with a reason: the same
            // hand and the same screen as complete/uncomplete.
            ['POST', '/cleaning/stores/*/tasks/*/not-done', 'scoped', ['cleaning specialist']],

            // ── Cleaning: the manager's assignment grid (who does what) ──────
            // Advisory only: it never gates a completion. The CSV is the same
            // grid, exported so the manager can send it on.
            ['GET', '/cleaning/stores/*/assignments', 'scoped', ['cleaning specialist']],
            ['POST', '/cleaning/stores/*/assignments', 'scoped', ['cleaning specialist']],
            ['GET', '/cleaning/stores/*/assignments/csv', 'scoped', ['cleaning specialist']],

            // ── Cleaning: auditor → store manager feedback ───────────────────
            // The store manager reads and answers for his own store (scoped); the
            // cleaning specialist writes the remark holding the role globally, which
            // a scoped rule never sees, so the role is let through by name.
            ['GET', '/cleaning/stores/*/feedback', 'scoped', ['cleaning specialist'], 'roles' => ['Cleaning Specialist']],
            ['POST', '/cleaning/stores/*/feedback', 'scoped', ['cleaning specialist'], 'roles' => ['Cleaning Specialist']],
            // Marking one read carries no store in the path: the dashboard's X-Store-Id
            // gets the per-store check, and the global role holder passes by name.
            ['POST', '/cleaning/feedback/*/read', 'scoped', ['cleaning specialist'], 'allows_empty' => true, 'roles' => ['Cleaning Specialist']],

            // ── Cleaning: specialist setup, evaluations and reports ──────────
            ['GET', '/cleaning/tasks', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/tasks', 'none', ['cleaning specialist']],
            ['GET', '/cleaning/tasks/*', 'none', ['cleaning specialist']],
            ['PUT', '/cleaning/tasks/*', 'none', ['cleaning specialist']],
            ['DELETE', '/cleaning/tasks/*', 'none', ['cleaning specialist']],
            ['GET', '/cleaning/inspection-items', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/inspection-items', 'none', ['cleaning specialist']],
            ['PUT', '/cleaning/inspection-items/*', 'none', ['cleaning specialist']],
            ['DELETE', '/cleaning/inspection-items/*', 'none', ['cleaning specialist']],
            // Store managers read their store's evaluations ("My Store" tab, X-Store-Id).
            ['GET', '/cleaning/evaluations', 'scoped', ['cleaning specialist'], 'allows_empty' => true],
            ['POST', '/cleaning/evaluations', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/evaluations/finalize', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/evaluations/reopen', 'none', ['cleaning specialist']],
            ['GET', '/cleaning/evaluations/allocations', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/evaluations/allocations', 'none', ['cleaning specialist']],
            ['DELETE', '/cleaning/evaluations/allocations', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/evaluations/allocations/copy', 'none', ['cleaning specialist']],
            ['POST', '/cleaning/evaluations/allocations/remove', 'none', ['cleaning specialist']],
            ['GET', '/cleaning/periods', 'scoped', ['cleaning specialist'], 'allows_empty' => true],
            ['GET', '/cleaning/settings', 'none', ['cleaning specialist']],
            ['PUT', '/cleaning/settings', 'none', ['cleaning specialist']],
            ['GET', '/cleaning/reports/data', 'none', ['cleaning specialist'], 'roles' => ['Department Viewer']],
            ['GET', '/cleaning/reports/csv', 'none', ['cleaning specialist'], 'roles' => ['Department Viewer']],
            // Storage totals across every store: head office, like the reports above.
            ['GET', '/cleaning/media/usage', 'none', ['cleaning specialist']],

            // ── Dough & sauce (b-dashboard-pizza/docs/DOUGH-SAUCE-ACCESS.md) ─
            // Only `dough and sauce`: workers hold it per store, the head through the
            // global Dough and Sauce role, which a scoped rule never sees, so the
            // role is let through by name. `reports view` (Store Manager) does not
            // open dough & sauce.
            ['GET', '/stores/*/dough-sauce/plan', 'scoped', ['dough and sauce'], 'roles' => ['Dough and Sauce']],
            ['POST', '/stores/*/dough-sauce/plan', 'scoped', ['dough and sauce'], 'roles' => ['Dough and Sauce']],
            ['GET', '/stores/*/dough-sauce/week', 'scoped', ['dough and sauce'], 'roles' => ['Dough and Sauce']],
            ['PUT', '/stores/*/dough-sauce/judgement', 'scoped', ['dough and sauce'], 'roles' => ['Dough and Sauce']],
            ['GET', '/dough-sauce/plans', 'none', ['dough and sauce']],
        ];
    }

    protected function retired(): array
    {
        return [
            // The camera-form update route is POST; these never matched anything.
            ['PUT', '/camera-forms/*'],
            ['PATCH', '/camera-forms/*'],
        ];
    }
}
