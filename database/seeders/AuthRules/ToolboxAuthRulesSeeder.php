<?php

namespace Database\Seeders\AuthRules;

/**
 * ToolboxPizza: breaks, tickets and workbooks. Toolbox does its own per-item
 * authorization, so most routes only need a signed-in user here:
 *
 *  - breaks act on the caller and nobody else;
 *  - a ticket's reporter, routed assignees and participants decide who may see
 *    or act on it (TicketAccessService), and those people may not hold the
 *    ticket's store, so per-ticket routes stay open;
 *  - workbook visibility tags decide who sees and edits a folder, workbook or row.
 *
 * pizzasys gates what Toolbox cannot:
 *   view tickets       (per store) — the store's whole ticket queue
 *   administer tickets (global)    — the section / level / assignment catalog
 *   create workbooks   (per store) — creating items owned by a store
 *   reports view       (per store) — the calendar feed of those stores
 *   create calendar tasks (global) — creating calendar tasks (Calendar Tasks role)
 *   administer calendar types (global) — the calendar's Type list (super admin only)
 *   manage courses     (global)    — building and assigning courses (Training Manager role)
 *   view course reports (global)   — course reports, HQ only (Training Manager role)
 *
 * Toolbox refuses employee tokens outright.
 */
class ToolboxAuthRulesSeeder extends AuthRuleSeeder
{
    protected function service(): string
    {
        return 'Toolbox';
    }

    protected function rules(): array
    {
        return [
            // ── Breaks: self-service ─────────────────────────────────────────
            ['GET', '/v1/break-types', 'none'],
            ['GET', '/v1/break-settings', 'none'],
            ['POST', '/v1/break-settings', 'none'],
            ['GET', '/v1/break-milestones', 'none'],
            ['POST', '/v1/break-milestones', 'none'],
            ['DELETE', '/v1/break-milestones/*', 'none'],
            ['GET', '/v1/breaks', 'none'],
            ['POST', '/v1/breaks', 'none'],
            ['GET', '/v1/breaks/active', 'none'],
            ['POST', '/v1/breaks/start', 'none'],
            ['GET', '/v1/breaks/day', 'none'],
            ['GET', '/v1/breaks/day/export', 'none'],
            ['GET', '/v1/breaks/*', 'none'],
            ['POST', '/v1/breaks/*', 'none'],
            ['DELETE', '/v1/breaks/*', 'none'],
            ['POST', '/v1/breaks/*/stop', 'none'],
            ['POST', '/v1/breaks/*/notes', 'none'],

            // ── Ticket catalog (HQ). The section list is every user's picker. ─
            ['GET', '/v1/ticket-sections', 'none'],
            ['POST', '/v1/ticket-sections', 'none', ['administer tickets']],
            ['POST', '/v1/ticket-sections/*', 'none', ['administer tickets']],
            ['DELETE', '/v1/ticket-sections/*', 'none', ['administer tickets']],
            ['GET', '/v1/ticket-levels', 'none', ['administer tickets']],
            ['POST', '/v1/ticket-levels', 'none', ['administer tickets']],
            ['POST', '/v1/ticket-levels/*', 'none', ['administer tickets']],
            ['DELETE', '/v1/ticket-levels/*', 'none', ['administer tickets']],
            ['POST', '/v1/ticket-levels/*/sections', 'none', ['administer tickets']],
            ['GET', '/v1/ticket-assignments', 'none', ['administer tickets']],
            ['POST', '/v1/ticket-assignments', 'none', ['administer tickets']],
            ['POST', '/v1/ticket-assignments/*', 'none', ['administer tickets']],
            ['DELETE', '/v1/ticket-assignments/*', 'none', ['administer tickets']],

            // ── Tickets ──────────────────────────────────────────────────────
            // Inbox: filtered locally to tickets the caller reported, takes part
            // in, or is routed.
            ['GET', '/v1/tickets', 'none'],
            // The store queue is NOT filtered locally.
            ['GET', '/v1/stores/*/tickets', 'scoped', ['view tickets']],
            // "Report a problem" is on every page.
            ['POST', '/v1/stores/*/tickets', 'none'],
            // One ticket: Toolbox's reporter/assignee/participant matrix decides.
            ['GET', '/v1/stores/*/tickets/*', 'none'],
            ['POST', '/v1/stores/*/tickets/*', 'none'],
            ['POST', '/v1/stores/*/tickets/*/status', 'none'],
            ['POST', '/v1/stores/*/tickets/*/reopen', 'none'],
            ['POST', '/v1/stores/*/tickets/*/responses', 'none'],
            ['POST', '/v1/stores/*/tickets/*/notes', 'none'],
            ['POST', '/v1/stores/*/tickets/*/attachments', 'none'],
            ['GET', '/v1/stores/*/tickets/*/participants', 'none'],
            ['POST', '/v1/stores/*/tickets/*/participants', 'none'],
            ['DELETE', '/v1/stores/*/tickets/*/participants/*', 'none'],
            ['GET', '/v1/stores/*/tickets/*/recipients', 'none'],

            // ── Workbooks: creating items owned by a store ───────────────────
            ['POST', '/v1/stores/*/workbook-folders', 'scoped', ['create workbooks']],
            ['POST', '/v1/stores/*/workbook-folders/*/workbooks', 'scoped', ['create workbooks']],
            ['POST', '/v1/stores/*/workbooks/*/rows', 'scoped', ['create workbooks']],

            // ── Workbooks: everything else (visibility tags decide) ──────────
            ['GET', '/v1/workbook-options', 'none'],
            ['GET', '/v1/workbook-folders', 'none'],
            ['GET', '/v1/workbook-folders/*', 'none'],
            ['POST', '/v1/workbook-folders/*', 'none'],
            ['DELETE', '/v1/workbook-folders/*', 'none'],
            ['POST', '/v1/workbook-folders/*/visibility', 'none'],
            ['GET', '/v1/workbook-folders/*/workbooks', 'none'],
            ['GET', '/v1/workbooks/*', 'none'],
            ['POST', '/v1/workbooks/*', 'none'],
            ['DELETE', '/v1/workbooks/*', 'none'],
            ['POST', '/v1/workbooks/*/visibility', 'none'],
            ['GET', '/v1/workbooks/*/columns', 'none'],
            ['POST', '/v1/workbooks/*/columns', 'none'],
            ['GET', '/v1/workbooks/*/rows', 'none'],
            ['POST', '/v1/workbooks/*/rows/reorder', 'none'],
            ['GET', '/v1/workbooks/*/rows/*', 'none'],
            ['POST', '/v1/workbooks/*/rows/*', 'none'],
            ['DELETE', '/v1/workbooks/*/rows/*', 'none'],
            ['POST', '/v1/workbooks/*/rows/*/visibility', 'none'],

            // ── Calendar ─────────────────────────────────────────────────────
            // The unified feed: each store checked (policy all).
            // The task specialists hold no store role, so their role is let through by name.
            ['GET', '/v1/calendar/feed', 'scoped', ['reports view'], 'roles' => ['Calendar Tasks']],
            // Creating a TASK: only who holds `create calendar tasks` globally (the
            // Calendar Tasks role: chosen specialists). Store managers never do.
            ['POST', '/v1/calendar/tasks', 'none', ['create calendar tasks']],
            // The store managers a task can be given to: the same people.
            ['GET', '/v1/calendar/people', 'none', ['create calendar tasks']],
            // The "Type" list: everyone reads it (the create form's dropdown); only the
            // super admin changes it — `administer calendar types` is held by no role.
            ['GET', '/v1/calendar/types', 'none'],
            ['POST', '/v1/calendar/types', 'none', ['administer calendar types']],
            ['POST', '/v1/calendar/types/*', 'none', ['administer calendar types']],
            ['DELETE', '/v1/calendar/types/*', 'none', ['administer calendar types']],
            // Events and reminders: anyone. Toolbox refuses a task sent here.
            ['POST', '/v1/calendar/events', 'none'],
            // One item / cancel: Toolbox hides what is not yours (404) and lets
            // only the creator cancel.
            ['GET', '/v1/calendar/events/*', 'none'],
            ['POST', '/v1/calendar/events/*/cancel', 'none'],
            // Task steps. Open: a task given to a person has no store to check,
            // and Toolbox lets only that person start / submit and only the
            // creator approve / return.
            ['POST', '/v1/calendar/tasks/*/*', 'none'],
            // The caller's own reminders.
            ['GET', '/v1/calendar/reminders', 'none'],
            ['POST', '/v1/calendar/reminders/*/snooze', 'none'],
            ['POST', '/v1/calendar/reminders/*/done', 'none'],
            ['POST', '/v1/calendar/reminders/*/cancel', 'none'],

            // ── Courses: HQ builds and assigns (global `manage courses`) ─────
            // The course list is also the reports overview, and the audience
            // search also finds a person for the reports: either permission.
            ['GET', '/v1/courses', 'none', ['manage courses', 'view course reports']],
            ['GET', '/v1/course-audience', 'none', ['manage courses', 'view course reports']],
            ['POST', '/v1/courses', 'none', ['manage courses']],
            ['GET', '/v1/courses/*', 'none', ['manage courses']],
            ['POST', '/v1/courses/*', 'none', ['manage courses']],
            ['POST', '/v1/courses/*/lessons', 'none', ['manage courses']],
            ['POST', '/v1/courses/*/lessons/*', 'none', ['manage courses']],
            ['DELETE', '/v1/courses/*/lessons/*', 'none', ['manage courses']],
            // Ask the transcoding server again for a video lesson's lower qualities.
            ['POST', '/v1/courses/*/lessons/*/transcode', 'none', ['manage courses']],
            // The course "Type" list (Meeting, Training, …): read by either
            // permission (the list filter), changed by `manage courses`.
            ['GET', '/v1/course-types', 'none', ['manage courses', 'view course reports']],
            ['POST', '/v1/course-types', 'none', ['manage courses']],
            ['POST', '/v1/course-types/*', 'none', ['manage courses']],
            ['DELETE', '/v1/course-types/*', 'none', ['manage courses']],
            // Video upload, the NotificationsPizza way: start, chunks, cancel.
            ['POST', '/v1/media/video/uploads', 'none', ['manage courses']],
            ['POST', '/v1/media/video/uploads/*/chunks/*', 'none', ['manage courses']],
            ['DELETE', '/v1/media/video/uploads/*', 'none', ['manage courses']],
            // Redo a lesson video's 360p/480p/720p copies.
            ['POST', '/v1/courses/*/lessons/*/transcode', 'none', ['manage courses']],
            ['POST', '/v1/courses/*/assignments', 'none', ['manage courses']],
            // Course types: the reports filter by type too, so either permission reads.
            ['GET', '/v1/course-types', 'none', ['manage courses', 'view course reports']],
            ['POST', '/v1/course-types', 'none', ['manage courses']],
            ['POST', '/v1/course-types/*', 'none', ['manage courses']],
            ['DELETE', '/v1/course-types/*', 'none', ['manage courses']],
            ['POST', '/v1/course-enrollments/*', 'none', ['manage courses']],
            ['DELETE', '/v1/course-enrollments/*', 'none', ['manage courses']],

            // ── Course reports: HQ only (global `view course reports`) ───────
            ['GET', '/v1/course-reports/*', 'none', ['view course reports']],
            ['GET', '/v1/course-reports/*/people/*', 'none', ['view course reports']],
            ['GET', '/v1/course-reports/*/export', 'none', ['view course reports']],
            ['GET', '/v1/course-people/*', 'none', ['view course reports']],

            // ── Courses: the learner. Any signed-in user; Toolbox returns 404
            // for a course (or a lesson of one) not assigned to the caller.
            ['GET', '/v1/course-learning', 'none'],
            ['GET', '/v1/course-learning/*', 'none'],
            ['POST', '/v1/lessons/*/progress', 'none'],
            ['POST', '/v1/lessons/*/quiz-attempts', 'none'],
            // The course library: public courses anyone signed in can start.
            ['GET', '/v1/course-library', 'none'],
            ['POST', '/v1/course-library/*/start', 'none'],
            // No rule for GET /media/course-videos/*: it is outside auth.token.store
            // (a <video> tag sends no bearer) and is protected by a signed URL.
            // Nor for POST /transcode/course-videos/*: the transcoding server's
            // callback, proved by the secret in its URL and our project key.
            // callback, outside auth.token.store, guarded by a one-time path secret.

            // ── Report datasets (outside /v1). No store is the global check.
            // Tickets reuse the
            // permission of the store queue. Breaks are not offered: they belong
            // to a user, not a store.
            ['GET', '/report-datasets', 'none'],
            ['POST', '/report-datasets/toolbox.tickets/query', 'scoped', ['view tickets'], 'allows_empty' => true],
        ];
    }

    /**
     * Course routes renamed after review (2026-12-07): the upload moved to
     * media/video/uploads (start / chunks / cancel) and the learner routes
     * left "my/". Deactivated wherever they were already seeded.
     */
    protected function retired(): array
    {
        return [
            ['POST', '/v1/course-videos/uploads/*/chunks/*'],
            ['GET', '/v1/my/courses'],
            ['GET', '/v1/my/courses/*'],
            ['POST', '/v1/my/courses/*/lessons/*/progress'],
            ['POST', '/v1/my/courses/*/lessons/*/quiz/attempts'],
        ];
    }
}
