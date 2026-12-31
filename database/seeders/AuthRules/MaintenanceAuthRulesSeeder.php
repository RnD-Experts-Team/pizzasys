<?php

namespace Database\Seeders\AuthRules;

/**
 * MaintenancePizza. The MOS operates everything; store managers (`reports view`
 * through their store role) raise tickets and read their own stores; the Department
 * Viewer (global role, `roles` on every read rule) reads everything and writes nothing.
 * The Maintenance Technician (global role, our own technicians) reads tickets, the
 * analytics overview and the storage, records stock movements (always saved as theirs),
 * and works the trips booked for them.
 */
class MaintenanceAuthRulesSeeder extends AuthRuleSeeder
{
    protected function service(): string
    {
        return 'Maintenance';
    }

    protected function rules(): array
    {
        return [
            // ── Tickets: lists and analytics ─────────────────────────────────
            // Across stores. Naming no store at all -- every store's tickets -- is for the MOS
            // head (MOS held as a global role) and super admins only; anyone
            // else, even holding `mos` or `reports view` globally, names their
            // stores and gets those.
            ['GET', '/tickets', 'scoped', ['mos', 'reports view'], 'roles' => ['MOS', 'Department Viewer', 'Maintenance Technician']],
            ['POST', '/tickets', 'none', ['reports view', 'mos']],
            ['GET', '/tickets/analytics', 'scoped', ['reports view', 'mos'], 'roles' => ['MOS', 'Department Viewer', 'Maintenance Technician']],
            // Unified calendar feed: every store checked (policy all).
            ['GET', '/calendar/feed', 'scoped', ['reports view', 'mos'], 'roles' => ['MOS', 'Department Viewer']],
            ['GET', '/tickets/*/issues', 'scoped', ['reports view', 'mos'], 'roles' => ['MOS', 'Department Viewer', 'Maintenance Technician']],
            // Technician coverage is the MOS head's view, not a store's: matched before
            // the store-readable wildcard below. Money is too, and Business Reports
            // also shows it: with stores it is checked per store; without, the global
            // check -- the MOS head.
            ['GET', '/maintenance-analytics/finances', 'scoped', ['mos', 'business reports'], 'allows_empty' => true, 'priority' => 0, 'roles' => ['Department Viewer']],
            ['GET', '/maintenance-analytics/coverage', 'none', ['mos'], 'priority' => 0, 'roles' => ['Department Viewer']],
            // The issues reported and what they cost: money, so the same audience as finances.
            ['GET', '/maintenance-analytics/issues', 'scoped', ['mos', 'business reports'], 'allows_empty' => true, 'priority' => 0, 'roles' => ['Department Viewer']],
            ['GET', '/maintenance-analytics/*', 'scoped', ['reports view', 'mos', 'business reports'], 'allows_empty' => true, 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/stores/*/tickets', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/stores/*/tickets', 'scoped', ['reports view', 'mos']],
            ['GET', '/stores/*/tickets/analytics', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/stores/*/issues/*/history', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            // "This fixed it": troubleshooting solved it, no ticket -- logged
            // by whoever would have raised the ticket.
            ['POST', '/stores/*/troubleshooting-fixes', 'scoped', ['reports view', 'mos']],

            // ── One ticket ───────────────────────────────────────────────────
            ['POST', '/stores/*/tickets/*/restore', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/cancel', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/final-note', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/attachments', 'scoped', ['mos']],

            // Notes. `notes` leaves locked notes out; `notes/all` includes them and is MOS only.
            ['GET', '/stores/*/tickets/*/notes', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/stores/*/tickets/*/notes/all', 'scoped', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/stores/*/tickets/*/notes', 'scoped', ['mos']],
            ['PATCH', '/stores/*/tickets/*/notes/*/privacy', 'scoped', ['mos']],
            // Edit a note / replace a file on the ticket (the old version is kept): same as adding one.
            ['POST', '/stores/*/tickets/*/notes/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/attachments/*/edit', 'scoped', ['mos']],

            // Store-level notes and files
            ['POST', '/stores/*/notes', 'scoped', ['mos']],
            ['POST', '/stores/*/attachments', 'scoped', ['mos']],

            // ── Ticket issues ────────────────────────────────────────────────
            ['GET', '/stores/*/tickets/*/issues', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/stores/*/tickets/*/issues/*', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['PATCH', '/stores/*/tickets/*/issues/*', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/cancel', 'scoped', ['mos']],

            // The issue workflow (docs/MAINTENANCE.md in MaintenancePizza). Every
            // step is the MOS's at their stores, except the two the STORE takes:
            // answering a "we need more information" request and confirming the
            // repair works. Approval has its own path so it can later be limited
            // to real approver roles without touching the rest.
            ['POST', '/stores/*/tickets/*/issues/*/review', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/info-requests', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/info-requests/*/answer', 'scoped', ['reports view', 'mos']],
            // Edits (the old version is kept, marked mistaken): the MOS, like the steps.
            ['POST', '/stores/*/tickets/*/issues/*/info-requests/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/inspections', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/inspections/*/result', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/inspections/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/approval-request', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/approvals', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/approvals/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/schedule', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/schedules/*/move', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/schedules/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/schedules/*/delays/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/work-done', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/confirmation', 'scoped', ['reports view', 'mos']],
            ['POST', '/stores/*/tickets/*/issues/*/close', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/jump', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/assigned-priority', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/notes', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/issues/*/attachments', 'scoped', ['mos']],
            // Bookings and warranties are made by the workflow steps now, but
            // notes and files can still be added to them afterwards.
            ['POST', '/stores/*/tickets/*/assignments/*/notes', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/assignments/*/attachments', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/warranties/*/notes', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/warranties/*/edit', 'scoped', ['mos']],
            ['POST', '/stores/*/tickets/*/warranties/*/attachments', 'scoped', ['mos']],

            // ── Tickets at no store ──────────────────────────────────────────
            // A ticket at one of our storage locations, or at a place written
            // in words, has no store to put in the URL: the same routes without
            // the /stores/* segment. No store, so no store role can reach them --
            // the MOS head (MOS held globally) runs them all, the answer and the
            // confirmation included (there is no Store Manager to ask).
            ['POST', '/tickets/*/restore', 'none', ['mos']],
            ['POST', '/tickets/*/cancel', 'none', ['mos']],
            ['POST', '/tickets/*/final-note', 'none', ['mos']],
            ['POST', '/tickets/*/attachments', 'none', ['mos']],
            ['GET', '/tickets/*/notes', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/tickets/*/notes/all', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/tickets/*/notes', 'none', ['mos']],
            ['PATCH', '/tickets/*/notes/*/privacy', 'none', ['mos']],
            ['POST', '/tickets/*/notes/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/attachments/*/edit', 'none', ['mos']],
            ['GET', '/tickets/*/issues/*', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['PATCH', '/tickets/*/issues/*', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/cancel', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/review', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/info-requests', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/info-requests/*/answer', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/info-requests/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/inspections', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/inspections/*/result', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/inspections/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/approval-request', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/approvals', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/approvals/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/schedule', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/schedules/*/move', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/schedules/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/schedules/*/delays/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/work-done', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/confirmation', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/close', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/jump', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/assigned-priority', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/notes', 'none', ['mos']],
            ['POST', '/tickets/*/issues/*/attachments', 'none', ['mos']],
            ['POST', '/tickets/*/assignments/*/notes', 'none', ['mos']],
            ['POST', '/tickets/*/assignments/*/attachments', 'none', ['mos']],
            ['POST', '/tickets/*/warranties/*/notes', 'none', ['mos']],
            ['POST', '/tickets/*/warranties/*/edit', 'none', ['mos']],
            ['POST', '/tickets/*/warranties/*/attachments', 'none', ['mos']],

            // ── Issue catalog and troubleshooting guides ─────────────────────
            ['GET', '/issues', 'scoped', ['reports view', 'mos'], 'allows_empty' => true, 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/issues', 'scoped', ['mos'], 'allows_empty' => true],
            ['PATCH', '/issues/*', 'none', ['mos']],
            ['DELETE', '/issues/*', 'none', ['mos']],
            ['POST', '/issues/*/restore', 'none', ['mos']],
            ['POST', '/issues/*/notes', 'none', ['mos']],
            ['POST', '/issues/*/attachments', 'none', ['mos']],
            // Guides are read by store staff before they raise a ticket.
            // Store managers (`reports view`) and MOS workers at their stores.
            // The MOS head reads without one.
            ['GET', '/troubleshooting-guides', 'scoped', ['reports view', 'mos'], 'allows_empty' => true, 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/issues/*/troubleshooting', 'scoped', ['reports view', 'mos'], 'allows_empty' => true, 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/issues/*/troubleshooting-guides', 'none', ['mos']],
            ['PUT', '/troubleshooting-guides/*', 'none', ['mos']],
            ['DELETE', '/troubleshooting-guides/*', 'none', ['mos']],
            ['POST', '/troubleshooting-guides/*/attachments', 'none', ['mos']],
            ['DELETE', '/troubleshooting-guides/*/attachments/*', 'none', ['mos']],
            ['POST', '/troubleshooting-steps/*/attachments', 'none', ['mos']],
            ['DELETE', '/troubleshooting-steps/*/attachments/*', 'none', ['mos']],

            // ── Store profile ────────────────────────────────────────────────
            // A store's providers and equipment. The MOS edits; store managers
            // read their own stores. `*` is one segment, so the MOS-only costs
            // path is never matched by the unit's wider read.
            ['GET', '/stores/*/profile', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer']],
            ['GET', '/stores/*/equipment/*', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer']],
            ['GET', '/stores/*/equipment/*/issues', 'scoped', ['reports view', 'mos'], 'roles' => ['Department Viewer']],
            ['GET', '/stores/*/equipment/*/costs', 'scoped', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/stores/*/profile', 'scoped', ['mos']],
            ['PUT', '/stores/*/providers/*', 'scoped', ['mos']],
            ['POST', '/stores/*/equipment', 'scoped', ['mos']],
            ['PATCH', '/stores/*/equipment/*', 'scoped', ['mos']],
            ['DELETE', '/stores/*/equipment/*', 'scoped', ['mos']],
            // A move names the other store in the body's `store`: both are checked.
            ['POST', '/stores/*/equipment/*/move', 'scoped', ['mos']],
            ['POST', '/stores/*/equipment/*/replace', 'scoped', ['mos']],
            ['POST', '/stores/*/equipment/*/photos', 'scoped', ['mos']],
            ['DELETE', '/stores/*/equipment/*/photos/*', 'scoped', ['mos']],
            // The two catalogs behind it, added to like the issue catalog.
            ['GET', '/utilities', 'scoped', ['mos'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/utilities', 'scoped', ['mos'], 'allows_empty' => true],
            ['PATCH', '/utilities/*', 'none', ['mos']],
            ['DELETE', '/utilities/*', 'none', ['mos']],
            ['GET', '/utility-providers', 'scoped', ['mos'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/utility-providers', 'scoped', ['mos'], 'allows_empty' => true],
            ['PATCH', '/utility-providers/*', 'none', ['mos']],
            ['DELETE', '/utility-providers/*', 'none', ['mos']],
            ['PATCH', '/equipment-groups/*', 'none', ['mos']],
            ['DELETE', '/equipment-groups/*', 'none', ['mos']],
            ['GET', '/equipment-types', 'scoped', ['mos'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
            ['POST', '/equipment-types', 'scoped', ['mos'], 'allows_empty' => true],
            ['PATCH', '/equipment-types/*', 'none', ['mos']],
            ['DELETE', '/equipment-types/*', 'none', ['mos']],

            // ── Technicians ──────────────────────────────────────────────────
            ['GET', '/technicians', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['GET', '/technicians/*', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['GET', '/technicians/*/analytics', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['GET', '/technician-analytics', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/technicians', 'none', ['mos']],
            ['PATCH', '/technicians/*', 'none', ['mos']],
            ['DELETE', '/technicians/*', 'none', ['mos']],
            ['POST', '/technicians/*/restore', 'none', ['mos']],
            ['POST', '/technicians/*/notes', 'none', ['mos']],
            ['POST', '/technicians/*/attachments', 'none', ['mos']],
            ['GET', '/technician-abilities', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['PUT', '/technicians/*/abilities/*', 'none', ['mos']],
            ['DELETE', '/technicians/*/abilities/*', 'none', ['mos']],

            // ── Categories ───────────────────────────────────────────────────
            ['GET', '/categories', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/categories', 'none', ['mos']],
            ['PATCH', '/categories/*', 'none', ['mos']],
            ['DELETE', '/categories/*', 'none', ['mos']],
            ['POST', '/categories/*/notes', 'none', ['mos']],
            ['POST', '/categories/*/attachments', 'none', ['mos']],

            // How we paid: the editable list behind a payment's method (2026-11-04).
            ['GET', '/payment-methods', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/payment-methods', 'none', ['mos']],
            ['PATCH', '/payment-methods/*', 'none', ['mos']],
            ['DELETE', '/payment-methods/*', 'none', ['mos']],

            // ── Parts and stock ──────────────────────────────────────────────
            ['GET', '/parts', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/parts/*', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/parts', 'none', ['mos']],
            ['PATCH', '/parts/*', 'none', ['mos']],
            ['DELETE', '/parts/*', 'none', ['mos']],
            ['POST', '/parts/*/restore', 'none', ['mos']],
            ['POST', '/parts/*/notes', 'none', ['mos']],
            ['POST', '/parts/*/attachments', 'none', ['mos']],
            ['GET', '/parts/*/price-history', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            // Serial-numbered units of a part, and correcting one.
            ['GET', '/parts/*/units', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['PATCH', '/part-units/*', 'none', ['mos']],

            // What parts are used for: how the storage is grouped.
            ['GET', '/part-categories', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/part-categories', 'none', ['mos']],
            ['PATCH', '/part-categories/*', 'none', ['mos']],
            ['DELETE', '/part-categories/*', 'none', ['mos']],

            ['GET', '/storage-locations', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/storage-locations', 'none', ['mos']],
            ['DELETE', '/storage-locations/*', 'none', ['mos']],
            ['POST', '/storage-locations/*/restore', 'none', ['mos']],
            ['POST', '/storage-locations/*/notes', 'none', ['mos']],
            ['POST', '/storage-locations/*/attachments', 'none', ['mos']],
            ['GET', '/storage-locations/*/place-levels', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/storage-locations/*/place-levels', 'none', ['mos']],
            ['PATCH', '/storage-locations/*/place-levels/*', 'none', ['mos']],
            ['DELETE', '/storage-locations/*/place-levels/*', 'none', ['mos']],
            ['POST', '/storage-locations/*/place-levels/*/values', 'none', ['mos']],
            ['PATCH', '/storage-locations/*/place-levels/*/values/*', 'none', ['mos']],
            ['DELETE', '/storage-locations/*/place-levels/*/values/*', 'none', ['mos']],

            // What each technician has with him: taken, not yet used or brought back.
            ['GET', '/stock-held', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/stock-movements', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/stock-movements', 'none', ['mos'], 'roles' => ['Maintenance Technician']],
            ['GET', '/stock-movements/*', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/stock-movements/*/mistaken', 'none', ['mos']],
            // Edit = mark the old one mistaken + record the new version in its place.
            ['POST', '/stock-movements/*/edit', 'none', ['mos']],
            ['POST', '/stock-movements/*/notes', 'none', ['mos']],
            ['POST', '/stock-movements/*/attachments', 'none', ['mos']],
            ['GET', '/stock-balances', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['PUT', '/stock-balances/*/place', 'none', ['mos']],
            // Stock counts: a sheet of expected vs counted, applied as one correction.
            ['GET', '/stock-counts', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['POST', '/stock-counts', 'none', ['mos']],
            ['GET', '/stock-counts/*', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['PATCH', '/stock-counts/*', 'none', ['mos']],
            ['POST', '/stock-counts/*/apply', 'none', ['mos']],
            ['DELETE', '/stock-counts/*', 'none', ['mos']],

            // ── Suppliers ────────────────────────────────────────────────────
            // Where parts are bought (Walmart, Amazon...). Paid and named, never booked.
            ['GET', '/suppliers', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/suppliers', 'none', ['mos']],
            ['GET', '/suppliers/*', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['PATCH', '/suppliers/*', 'none', ['mos']],
            ['DELETE', '/suppliers/*', 'none', ['mos']],
            ['POST', '/suppliers/*/restore', 'none', ['mos']],
            ['POST', '/suppliers/*/notes', 'none', ['mos']],
            ['POST', '/suppliers/*/attachments', 'none', ['mos']],

            // ── My trips (our own technicians, signed in) ────────────────────
            // The same actions as the trip link. Maintenance opens only trips of the
            // technician the account is linked to, so any holder reaches their own.
            ['GET', '/my/trips', 'none', ['own trips']],
            ['GET', '/my/trips/*', 'none', ['own trips']],
            ['GET', '/my/trips/*/suppliers', 'none', ['own trips']],
            ['GET', '/my/trips/*/parts', 'none', ['own trips']],
            ['POST', '/my/trips/*/clock-in', 'none', ['own trips']],
            ['POST', '/my/trips/*/clock-out', 'none', ['own trips']],
            ['POST', '/my/trips/*/events', 'none', ['own trips']],
            ['POST', '/my/trips/*/notes', 'none', ['own trips']],
            ['POST', '/my/trips/*/purchases', 'none', ['own trips']],
            ['POST', '/my/trips/*/stops', 'none', ['own trips']],
            ['POST', '/my/trips/*/stops/*/arrive', 'none', ['own trips']],
            ['POST', '/my/trips/*/stops/*/leave', 'none', ['own trips']],
            ['POST', '/my/trips/*/stops/*/not-done', 'none', ['own trips']],
            ['POST', '/my/trips/*/stops/*/issues/*/done', 'none', ['own trips']],
            ['POST', '/my/trips/*/stops/*/issues/*/not-done', 'none', ['own trips']],

            // ── Trips (technician clocking) ──────────────────────────────────
            // The specialist's side. The technician's side is the signed trip
            // link (/public/trips/{token}/...), which never reaches the auth
            // middleware and so has no rule here.
            ['GET', '/trips', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/trips', 'none', ['mos']],
            ['GET', '/trips/*', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['PATCH', '/trips/*', 'none', ['mos']],
            ['POST', '/trips/*/link', 'none', ['mos']],
            ['POST', '/trips/*/close', 'none', ['mos']],
            ['POST', '/trips/*/reopen', 'none', ['mos']],
            ['POST', '/trips/*/mistaken', 'none', ['mos']],
            ['POST', '/trips/*/stops', 'none', ['mos']],
            ['POST', '/trips/*/stops/*/mistaken', 'none', ['mos']],
            ['POST', '/trips/*/stops/*/edit', 'none', ['mos']],
            ['POST', '/trips/*/sessions', 'none', ['mos']],
            ['PATCH', '/trips/*/sessions/*', 'none', ['mos']],
            ['POST', '/trips/*/sessions/*/mistaken', 'none', ['mos']],
            ['POST', '/trips/*/sessions/*/events', 'none', ['mos']],
            ['PATCH', '/trips/*/sessions/*/events/*', 'none', ['mos']],
            ['POST', '/trips/*/sessions/*/events/*/mistaken', 'none', ['mos']],
            ['POST', '/trips/*/notes', 'none', ['mos']],
            ['POST', '/trips/*/attachments', 'none', ['mos']],
            ['GET', '/trip-sessions/unpaid', 'none', ['mos'], 'roles' => ['Department Viewer']],

            // ── Payments ─────────────────────────────────────────────────────
            // One payment = one invoice we paid, to one technician or supplier.
            ['GET', '/payments', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/payments', 'none', ['mos']],
            // Pickers: the issues a payment line or a stock movement is for, and
            // the inspections an Inspection line can pay.
            ['GET', '/ticket-issues', 'none', ['mos'], 'roles' => ['Department Viewer', 'Maintenance Technician']],
            ['GET', '/issue-inspections', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['GET', '/payments/*', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/payments/*/edit', 'none', ['mos']],
            ['POST', '/payments/*/mistaken', 'none', ['mos']],
            // Money that came back for a payment (undone by marking the refund mistaken, above).
            ['POST', '/payments/*/refunds', 'none', ['mos']],
            ['POST', '/payments/*/notes', 'none', ['mos']],
            // Edit any note / replace any file (trips, payments, suppliers, private notes...): the head.
            ['POST', '/notes/*/edit', 'none', ['mos']],
            ['POST', '/attachments/*/edit', 'none', ['mos']],
            ['POST', '/payments/*/attachments', 'none', ['mos']],
            ['GET', '/unpaid-work', 'none', ['mos'], 'roles' => ['Department Viewer']],
            // Parts a technician bought with his own money, waiting to be paid back.
            ['GET', '/technician-purchases', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/technician-purchases', 'none', ['mos']],
            ['POST', '/technician-purchases/*/mistaken', 'none', ['mos']],
            ['POST', '/technician-purchases/*/edit', 'none', ['mos']],

            // ── Settings ─────────────────────────────────────────────────────
            // Approval thresholds and how long an idle trip link lives.
            ['GET', '/maintenance-settings', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['PUT', '/maintenance-settings', 'none', ['mos']],

            // ── Report builder datasets ──────────────────────────────────────
            // The catalog is open to any signed-in user (it is code). Each
            // dataset has its own literal row. Tickets, issues and bookings have the permissions of the
            // ticket list (an empty list, every store, is the MOS head's).
            // Pay, purchases, stock and trips have the permissions of their list
            // endpoints above: the MOS head only. Storage, stock, payments and
            // a technician's clock are global (their grain has no store), so
            // the MOS head's `stores` never narrows them.
            ['GET', '/report-datasets', 'none'],
            ['POST', '/report-datasets/maintenance.ticket_issues/query', 'scoped', ['mos', 'reports view'], 'allows_empty' => true, 'roles' => ['MOS', 'Department Viewer']],
            ['POST', '/report-datasets/maintenance.assignments/query', 'scoped', ['mos', 'reports view'], 'allows_empty' => true, 'roles' => ['MOS', 'Department Viewer']],
            ['POST', '/report-datasets/maintenance.tickets/query', 'scoped', ['mos', 'reports view'], 'allows_empty' => true, 'roles' => ['MOS', 'Department Viewer']],
            ['POST', '/report-datasets/maintenance.payment_lines/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.payments/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.technician_purchases/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.stock_movements/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.stock_balances/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.stock_counts/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.trips/query', 'none', ['mos'], 'roles' => ['Department Viewer']],
            ['POST', '/report-datasets/maintenance.trip_stops/query', 'none', ['mos'], 'roles' => ['Department Viewer']],

            // ── Legacy maintenance API (attend.pnepizza.com) ─────────────────
            // No route in MaintenancePizza; the dashboard's old /maintenance page still checks these.
            ['GET', '/stores/*/maintenance-requests', 'scoped', ['reports view'], 'roles' => ['Department Viewer']],
            ['GET', '/maintenance-requests/*', 'scoped', ['reports view'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
        ];
    }

    protected function retired(): array
    {
        // An issue has several troubleshooting guides since 2026-10-08; guides
        // are written at /issues/*/troubleshooting-guides and /troubleshooting-guides/*.
        return [
            ['PUT', '/issues/*/troubleshooting'],
            ['DELETE', '/issues/*/troubleshooting'],

            // Tickets can no longer be deleted (2026-11-04).
            ['DELETE', '/stores/*/tickets/*'],

            // Maintenance refactor (2026-11): per-ticket records, hand-logged attendance,
            // daily pay sheets and the free status setter are gone. Bookings,
            // inspections, clocked trips and payments replace them.
            ['POST', '/stores/*/tickets/*/assignments'],
            ['POST', '/stores/*/tickets/*/assignments/*/delays'],
            ['POST', '/stores/*/tickets/*/assignments/*/change-technicians'],
            ['POST', '/stores/*/tickets/*/assignments/*/mistaken'],
            ['POST', '/stores/*/tickets/*/assignments/*/delays/*/mistaken'],
            ['POST', '/stores/*/tickets/*/diagnoses'],
            ['POST', '/stores/*/tickets/*/diagnoses/*/mistaken'],
            ['POST', '/stores/*/tickets/*/diagnoses/*/notes'],
            ['POST', '/stores/*/tickets/*/diagnoses/*/attachments'],
            ['POST', '/stores/*/tickets/*/attendance-entries'],
            ['POST', '/stores/*/tickets/*/attendance-entries/*/mistaken'],
            ['POST', '/stores/*/tickets/*/attendance-entries/*/notes'],
            ['POST', '/stores/*/tickets/*/attendance-entries/*/attachments'],
            ['POST', '/stores/*/tickets/*/attendance-entries/*/events'],
            ['PATCH', '/stores/*/tickets/*/attendance-entries/*/events/*'],
            ['POST', '/stores/*/tickets/*/attendance-entries/*/events/*/mistaken'],
            ['POST', '/stores/*/tickets/*/part-usages'],
            ['POST', '/stores/*/tickets/*/part-usages/*/mistaken'],
            ['POST', '/stores/*/tickets/*/part-usages/*/notes'],
            ['POST', '/stores/*/tickets/*/part-usages/*/attachments'],
            ['POST', '/stores/*/tickets/*/pay-entries'],
            ['POST', '/stores/*/tickets/*/pay-entries/*/mistaken'],
            ['POST', '/stores/*/tickets/*/pay-entries/*/notes'],
            ['POST', '/stores/*/tickets/*/pay-entries/*/attachments'],
            ['POST', '/stores/*/tickets/*/warranties'],
            ['POST', '/stores/*/tickets/*/warranties/*/mistaken'],
            ['POST', '/attendance-entries'],
            ['POST', '/attendance-entries/*/events'],
            ['PATCH', '/attendance-entries/*/events/*'],
            ['POST', '/attendance-entries/*/events/*/mistaken'],
            ['GET', '/daily-pay-entries'],
            ['POST', '/daily-pay-entries'],
            ['GET', '/daily-pay-entries/*'],
            ['POST', '/daily-pay-entries/*/edit'],
            ['POST', '/daily-pay-entries/*/recalculate'],
            ['POST', '/stores/*/tickets/*/technicians'],
            ['POST', '/stores/*/tickets/*/issues/status'],
            ['POST', '/stores/*/tickets/*/issues/*/defer'],
            ['POST', '/stores/*/tickets/*/issues/*/wait'],
            ['PATCH', '/technicians/*/rating'],
        ];
    }
}
