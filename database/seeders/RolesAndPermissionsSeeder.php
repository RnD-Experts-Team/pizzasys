<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

/**
 * The permission and role catalog. Additive: creates what is missing and adds
 * grants, never removes anything.
 *
 * A permission is checked globally or per store depending on the auth rule
 * (database/seeders/AuthRules). A role assigned to a user directly is global;
 * the same role assigned for a store (user_role_store) grants its permissions
 * at that store only.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        // pizzasys administration (Spatie middleware on pizzasys's own routes)
        'manage users',
        'manage roles',
        'manage permissions',
        'manage service clients',
        'manage auth rules',
        'manage stores',
        'manage user role assignments',
        'manage role hierarchy',
        'manage employees',
        'manage employee role assignments',
        'impersonate users',

        // Data
        'export data',
        'reports view',
        // Business Reports (many stores over any range) — Upper MGMT only.
        'business reports',
        // The Complaints and Employee Feedback cards on DSPR V1 and Business Reports (held
        // globally, or at the store shown). No role holds it yet (2026-11-07).
        'view complaints',
        // Perfect Day task setup, tags and goals (head). The three below each open one part of it on its
        // own (2026-12-29), for the specialist who runs that part: every store's cash settings, the
        // supplier order schedules, and the goals with their metrics. The first two, and the goal metrics, are
        // checked globally.
        'keys handling',
        'manage cash settings',
        'manage supplier schedules',
        'manage goals',
        'data entry',
        // Perfect Day (added 2026-12-15). `approve reports`: decide a report that waits for an OK from
        // the role its type names (held at the store, or globally for every store); held by Upper MGMT
        // (cash pulls, money owed) and Schedule Specialist (employee transfers). `view perfect day
        // oversight` (no role by seed; the head grants it on the Roles page): Task review of the
        // templates a role oversees, at the stores where it is held. `review all tasks`: Task review
        // over every template and store (head, global); may decide any pending approval.
        'approve reports',
        'view perfect day oversight',
        'review all tasks',
        'import data',
        // Store and manager KPI (added 2026-12-23). `dispute store score`: dispute a line of the
        // store's weekly score, at the stores where it is held. `manage kpi`: decide disputes and
        // see and set everything the period KPI is worked out from (global).
        'dispute store score',
        'manage kpi',

        // QA. No role holds `qa audit` or `qa admin` since the QA Manager and QA Auditor roles were
        // dropped (2026-12-29): camera forms are read with `reports view`, changed by the super admin.
        'qa audit',
        'qa admin',
        // Creating, replacing and deleting QA custom reports. No role holds it: blocked for
        // everyone (2026-11-07); grant it to re-open them.
        'manage custom reports',
        'cleaning specialist',
        'dough and sauce',

        // Hiring
        'hiring specialist',
        'hiring admin',
        'employee obsession',
        // Every active employee's weekly paystub at the stores where it is held. Added 2026-12-28.
        'paystubs view',

        // Notifications, Screens, Maintenance, Inventory
        'manage announcements',
        // Deleting someone else's comment. No role holds it: the super admin only.
        'moderate comments',
        'screens user',
        'screens manager',
        // The Drive Thru (ScreensPizza), and TIMED visits to the store's other stations:
        // 10 minutes (+5 per extension, near the end), their own identity, so nobody gets
        // kicked. Given through a role held AT the store (its rules are scoped), so it
        // works at those stores only. Without it nobody gets the Drive Thru. Added 2026-12-08.
        'drive thru',
        // The Screen Project media library ACROSS stores: one image or video sent to many stores
        // at once (the server copies it to each), made primary there, and every station's media
        // at those stores seen and controlled. Store-scoped (its rules are scoped): a holder works
        // at the stores where a role grants it; the head holds the role globally too. Added 2026-12-08.
        'screens media',
        'mos',
        // Working the maintenance trips booked for one, signed in (our own technicians). Added 2026-12-31.
        'own trips',
        'inventory handling',

        // Operations (scheduling, employee skills)
        'view schedule',
        'manage schedule',
        'manage skills',

        // Toolbox
        'view tickets',
        'administer tickets',
        'create workbooks',
        // Creating calendar tasks (POST /v1/calendar/tasks), held GLOBALLY: chosen
        // specialists, never store managers. Events and reminders need nothing.
        'create calendar tasks',
        // Adding, renaming and deleting the calendar's "Type" list. No role holds it:
        // the super admin only (2026-11-30).
        'administer calendar types',
        // Courses (video + quiz training), both held GLOBALLY. HQ builds and assigns
        // courses; the reports are HQ only. Learners need nothing: any signed-in user.
        'manage courses',
        'view course reports',
    ];

    /** Role => permissions it grants. super-admin gets everything. Public: the Data auth rules name these roles. */
    public const ROLES = [
        'Store Manager' => [
            'reports view',
            'data entry',
            'inventory handling',
            'cleaning specialist',
            'dough and sauce',
            'view tickets',
            'create workbooks',
            'screens user',
            // Store managers run their own store's schedule (2026-12-29; the Scheduling Handler role is gone).
            'view schedule',
            'manage schedule',
            'manage skills',
            'dispute store score',
            'paystubs view',
        ],
        'Hiring Manager' => ['hiring specialist', 'hiring admin'],
        'Hiring Specialist' => ['hiring specialist'],
        'MOS' => ['mos'],
        'Employee Obsession' => ['employee obsession'],
        // Also held globally: the item list and supplier schedules are checked globally.
        'Inventory Handler' => ['inventory handling', 'manage supplier schedules'],
        // Assign it for each store the person sends media to (or globally for the head).
        'Screens Media' => ['screens media'],
        'Cleaning Specialist' => ['cleaning specialist'],
        'Dough and Sauce' => ['dough and sauce', 'reports view', 'data entry', 'inventory handling'],
        // Writes announcements. Assign it to the user directly (global).
        'Announcements' => ['manage announcements'],
        // Given to the specialists who may create calendar tasks — assign it to the
        // user directly (global), not for a store: the rule checks it globally.
        'Calendar Tasks' => ['create calendar tasks'],
        // Builds, assigns and reports on courses. Assign it to the user directly
        // (global), not for a store: every courses rule checks it globally.
        // Held per store as well for `manage skills` (rating employees).
        'Training Manager' => ['manage courses', 'view course reports', 'manage skills'],
        // Responsible for the store and manager KPI. Assign it to the user directly
        // (global), not for a store: every KPI rule checks it globally.
        'KPI Specialist' => ['manage kpi'],
        // Schedule, workbooks and complaints as on live (pizza_auth dump, 2026-11-24).
        'Upper MGMT' => [
            'approve reports',
            'screens manager',
            'business reports',
            'view schedule',
            'manage schedule',
            'create workbooks',
            'view complaints',
            'paystubs view',
        ],
        // Runs scheduling for every store, and handles and OKs the "Employee transfer" reports of
        // Perfect Day. Held per store and globally: skills and absence reasons are checked globally.
        'Schedule Specialist' => ['view schedule', 'manage schedule', 'manage skills', 'approve reports'],

        // Head office specialists (2026-12-29): `Specialist` is what they all share, held at their
        // stores, plus one role for the job. They no longer hold Store Manager.
        'Specialist' => ['reports view', 'business reports', 'view complaints', 'create workbooks'],
        // Leads scheduling and people at the stores they are given.
        'Staffing Specialist' => ['view schedule', 'manage schedule', 'manage skills', 'view tickets'],
        'Store Performance' => ['view perfect day oversight', 'manage skills', 'screens manager'],
        // Also held globally: cash settings are checked globally.
        'Cash Specialist' => ['manage cash settings', 'approve reports'],
        'Finance Specialist' => ['paystubs view'],
        // Also held globally: the goal metrics are checked globally.
        'Sales Manager' => ['manage goals', 'drive thru', 'screens media'],
        // The shared access is enough for these jobs; the role names them for tasks and announcements.
        'Customer Service Specialist' => [],
        'Pricing Specialist' => [],
        'Third-Party Specialist' => [],

        // Sees, never edits: every report and analytics screen, all of Maintenance (with
        // Sensors) and all of Inventory, at every store. Granted by name on each read rule
        // (`roles` in the AuthRules seeders), never on a write; assign it globally, with
        // no store rows needed. The permissions serve the dashboard's own page checks.
        'Department Viewer' => ['business reports', 'view complaints'],
        // Our own maintenance technicians: their trips, and every store's tickets, the analytics
        // overview and the storage read-only (named on those read rules, like Department Viewer),
        // plus recording stock movements, which Maintenance always saves under their own name.
        // Assign it globally AND at every store: the store rows only fill the store lists.
        // Then put the account's email on the technician in Maintenance.
        'Maintenance Technician' => ['own trips'],
    ];

    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        foreach (self::ROLES as $role => $permissions) {
            Role::firstOrCreate(['name' => $role])->givePermissionTo($permissions);
        }

        // super-admin bypasses every rule anyway; holding every permission keeps
        // permission listings honest.
        Role::firstOrCreate(['name' => 'super-admin'])->givePermissionTo(Permission::all());

        $this->command?->info(sprintf(
            'Roles and permissions: %d permissions, %d roles.',
            count(self::PERMISSIONS),
            count(self::ROLES) + 1
        ));
    }
}
