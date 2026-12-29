<?php

namespace Database\Seeders\AuthRules;

/**
 * OperationsPizza: scheduling and the time clock, run by a store manager for
 * one store. Reads expose hourly rates and labor cost.
 *
 *   view schedule   — read the week, roster, availability, time off, templates,
 *                     shift presets
 *   manage schedule — everything that writes, including publishing a week,
 *                     clock punches (payroll, via TCP) and Humanity sync
 *
 * Absence reasons: why someone did not work a scheduled shift. Everyone who
 * manages the schedule reads the list (to pick one) and records call-offs, covers
 * and absences at their stores; changing the list is the head's.
 *
 * Employee skills (one star rating per employee per skill; a minor rated on
 * Dough or Landing only raises an alert):
 *   reading — whoever can view the employee in Hiring, plus `manage skills`
 *   manage skills — rate employees at your stores; held globally (the head),
 *                   also edit the skills list itself
 */
class OperationsAuthRulesSeeder extends AuthRuleSeeder
{
    private const READ = ['view schedule', 'manage schedule'];
    private const WRITE = ['manage schedule'];
    private const SKILLS_READ = ['reports view', 'hiring admin', 'hiring specialist', 'employee obsession', 'manage skills'];
    private const SKILLS_WRITE = ['manage skills'];
    // An employee's absences, on the employee profile: the schedule's readers, plus
    // whoever can view the employee in Hiring (as for their skills).
    private const ABSENCES_READ = ['view schedule', 'manage schedule', 'reports view', 'hiring admin', 'hiring specialist', 'employee obsession'];

    protected function service(): string
    {
        return 'Operations';
    }

    protected function rules(): array
    {
        return [
            // Auth-chain smoke test.
            ['GET', '/v1/health', 'none'],
            // Unified calendar feed (shifts): store staff their own stores; the
            // scheduling head, holding the role globally, every store.
            ['GET', '/v1/calendar/feed', 'scoped', ['reports view', 'view schedule', 'manage schedule'], 'roles' => ['Schedule Specialist']],

            // ── Week grid ────────────────────────────────────────────────────
            ['GET', '/v1/stores/*/schedule/week', 'scoped', self::READ],
            ['GET', '/v1/stores/*/schedule/employees', 'scoped', self::READ],
            ['GET', '/v1/stores/*/schedule/departments', 'scoped', self::READ],
            ['GET', '/v1/stores/*/schedule/insights', 'scoped', self::READ],

            // ── Planned shifts (written to Humanity) ─────────────────────────
            ['POST', '/v1/stores/*/shifts', 'scoped', self::WRITE],
            ['GET', '/v1/stores/*/shifts/*', 'scoped', self::READ],
            ['POST', '/v1/stores/*/shifts/*', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/shifts/*', 'scoped', self::WRITE],

            // ── Actual shifts (worked time, written to TCP) ──────────────────
            ['POST', '/v1/stores/*/actual-shifts', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/actual-shifts/*', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/actual-shifts/*', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/actual-shifts/*/absent', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/actual-shifts/*/merge', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/actual-shifts/*/split', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/shift-assignments/*/confirm-actual', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/shift-assignments/*/absent-actual', 'scoped', self::WRITE],

            // ── Calling off and covering a scheduled shift ───────────────────
            // Same as the absent actions: everyone who manages the schedule, at
            // their stores. On a published week they reach Humanity at once.
            ['POST', '/v1/stores/*/shift-assignments/*/call-off', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/shift-assignments/*/call-off', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/shift-assignments/*/cover', 'scoped', self::WRITE],

            // ── Absence reasons (one list for every store; edited by the head) ─
            // Read with ?stores=<store number>, like the calendar feed: a store
            // manager passes for their own store, the head (global) with none.
            ['GET', '/v1/absence-reasons', 'scoped', self::READ, 'allows_empty' => true, 'sources' => ['query' => ['stores']]],
            // Unscoped, so only a global holder: the head. Workers hold the
            // department role per store only.
            ['POST', '/v1/absence-reasons', 'none', self::WRITE],
            ['POST', '/v1/absence-reasons/*', 'none', self::WRITE],
            // One employee's absences at the store in the path, for their profile.
            ['GET', '/v1/stores/*/employees/*/absences', 'scoped', self::ABSENCES_READ],

            // ── Availability and time off ────────────────────────────────────
            ['GET', '/v1/stores/*/availability', 'scoped', self::READ],
            ['POST', '/v1/stores/*/availability-overrides', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/availability-overrides/*', 'scoped', self::WRITE],
            ['GET', '/v1/stores/*/time-off', 'scoped', self::READ],
            ['POST', '/v1/stores/*/time-off', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/time-off/*', 'scoped', self::WRITE],

            // ── Templates ────────────────────────────────────────────────────
            ['GET', '/v1/stores/*/schedule-templates', 'scoped', self::READ],
            ['POST', '/v1/stores/*/schedule-templates', 'scoped', self::WRITE],
            ['GET', '/v1/stores/*/schedule-templates/*', 'scoped', self::READ],
            ['POST', '/v1/stores/*/schedule-templates/*', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/schedule-templates/*', 'scoped', self::WRITE],

            // ── Shift presets (a store's own saved shift times) ──────────────
            ['GET', '/v1/stores/*/shift-presets', 'scoped', self::READ],
            ['POST', '/v1/stores/*/shift-presets', 'scoped', self::WRITE],
            ['DELETE', '/v1/stores/*/shift-presets/*', 'scoped', self::WRITE],

            // ── Published weeks (local snapshot + screenshot) ────────────────
            ['GET', '/v1/stores/*/published-schedules', 'scoped', self::READ],
            ['POST', '/v1/stores/*/published-schedules', 'scoped', self::WRITE],
            ['GET', '/v1/stores/*/published-schedules/*', 'scoped', self::READ],
            ['DELETE', '/v1/stores/*/published-schedules/*', 'scoped', self::WRITE],

            // ── Bulk week operations ─────────────────────────────────────────
            ['POST', '/v1/stores/*/schedule/bulk/create-shifts', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/schedule/bulk/copy-week', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/schedule/bulk/apply-template', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/schedule/bulk/clear-week', 'scoped', self::WRITE],
            ['GET', '/v1/stores/*/schedule/bulk/*', 'scoped', self::READ],
            ['POST', '/v1/stores/*/schedule/bulk/*/retry-failed', 'scoped', self::WRITE],

            // ── Time clock (a manager punching for an employee) ──────────────
            ['GET', '/v1/stores/*/on-the-clock', 'scoped', self::READ],
            ['GET', '/v1/stores/*/employees/*/clock-status', 'scoped', self::READ],
            ['POST', '/v1/stores/*/employees/*/clock-in', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/employees/*/clock-out', 'scoped', self::WRITE],
            // Only registered when TCP_BREAKS_ENABLED is on.
            ['POST', '/v1/stores/*/employees/*/break-start', 'scoped', self::WRITE],
            ['POST', '/v1/stores/*/employees/*/break-end', 'scoped', self::WRITE],

            // ── Employee skills ──────────────────────────────────────────────
            // The list is reference data; changing it is the head's (global).
            ['GET', '/v1/skills', 'none'],
            ['POST', '/v1/skills', 'none', self::SKILLS_WRITE],
            ['POST', '/v1/skills/*', 'none', self::SKILLS_WRITE],
            ['DELETE', '/v1/skills/*', 'none', self::SKILLS_WRITE],
            // Several stores at once (each one checked); none sent
            // means every store, which only a global holder passes.
            ['GET', '/v1/skills/overview', 'scoped', [...self::SKILLS_READ, 'business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['GET', '/v1/stores/*/employees/*/skills', 'scoped', self::SKILLS_READ],
            ['POST', '/v1/stores/*/employees/*/skills/*', 'scoped', self::SKILLS_WRITE],
            ['DELETE', '/v1/stores/*/employees/*/skills/*', 'scoped', self::SKILLS_WRITE],

            // ── Humanity sync for one employee ───────────────────────────────
            ['GET', '/v1/stores/*/employees/*/sync-status', 'scoped', self::READ],
            ['POST', '/v1/stores/*/employees/*/humanity-sync', 'scoped', self::WRITE],

            // ── Report builder datasets (at the API root, outside /v1) ───────
            // The catalog is code, the same for everyone. Each store is
            // checked; none sent = every store,
            // which only a global holder passes.
            ['GET', '/report-datasets', 'none'],
            ['POST', '/report-datasets/operations.actual_shifts/query', 'scoped', self::READ, 'allows_empty' => true],
            ['POST', '/report-datasets/operations.scheduled_shifts/query', 'scoped', self::READ, 'allows_empty' => true],
            ['POST', '/report-datasets/operations.time_off/query', 'scoped', self::READ, 'allows_empty' => true],
            ['POST', '/report-datasets/operations.employee_skills/query', 'scoped', self::SKILLS_READ, 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/operations.clock_segments/query', 'scoped', self::READ, 'allows_empty' => true],
            ['POST', '/report-datasets/operations.availability/query', 'scoped', self::READ, 'allows_empty' => true],
        ];
    }

    protected function retired(): array
    {
        // The draft OperationsServiceSeeder's catch-alls, replaced by the rows above.
        return [
            ['GET', '/v1/stores/{storeId}/**'],
            ['POST', '/v1/stores/{storeId}/**'],
            ['DELETE', '/v1/stores/{storeId}/**'],
            ['POST', '/v1/stores/{storeId}/published-schedules'],
            // Replaced by the store-less /v1/skills/overview.
            ['GET', '/v1/stores/*/skills/overview'],
            ['DELETE', '/v1/stores/{storeId}/published-schedules/{publishedId}'],
        ];
    }
}
