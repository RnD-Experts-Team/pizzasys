<?php

namespace Tests\Feature;

use App\Models\AuthRule;
use App\Models\Employee;
use App\Models\Store;
use App\Models\User;
use App\Services\V1\Auth\AuthorizationResolver;
use Database\Seeders\AuthRulesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthRulesSeederTest extends TestCase
{
    use RefreshDatabase;

    private Store $storeA;
    private Store $storeB;

    protected function setUp(): void
    {
        parent::setUp();

        // The resolver caches through the redis store explicitly.
        config(['cache.stores.redis' => ['driver' => 'array']]);

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AuthRulesSeeder::class);

        $this->storeA = Store::create(['store_id' => '03795-00001', 'name' => 'Store A', 'is_active' => true]);
        $this->storeB = Store::create(['store_id' => '03795-00002', 'name' => 'Store B', 'is_active' => true]);
    }

    public function test_seeding_again_changes_nothing(): void
    {
        $before = AuthRule::orderBy('id')->get(['id', 'permissions_any', 'store_scope_mode', 'is_active'])->toArray();

        $this->seed(AuthRulesSeeder::class);

        $this->assertSame($before, AuthRule::orderBy('id')->get(['id', 'permissions_any', 'store_scope_mode', 'is_active'])->toArray());
    }

    public function test_duplicate_rows_for_one_route_are_deactivated_not_deleted(): void
    {
        AuthRule::create(['service' => 'QA', 'method' => 'PATCH', 'path_dsl' => '/custom-reports/*', 'permissions_any' => ['qa audit'], 'store_scope_mode' => 'scoped']);

        $this->seed(AuthRulesSeeder::class);

        $rows = AuthRule::where('service', 'QA')->where('method', 'PATCH')->where('path_dsl', '/custom-reports/*')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(1, $rows->where('is_active', true)->count());
        $this->assertSame(['qa admin'], $rows->firstWhere('is_active', true)->permissions_any);
    }

    public function test_no_rule_names_roles_without_a_permission(): void
    {
        // Such a rule is open to every signed-in user: the roles only add to the permissions.
        $open = AuthRule::where('is_active', true)->get()
            ->filter(fn ($rule) => !empty($rule->roles_any) && empty($rule->permissions_any))
            ->map(fn ($rule) => "{$rule->service} {$rule->method} {$rule->path_dsl}")->values()->all();

        $this->assertSame([], $open);
    }

    public function test_only_the_super_admin_deletes_someone_elses_comment(): void
    {
        config(['authz.super_roles' => ['super-admin']]);
        $path = '/announcements/admin/comments/7';
        $writer = User::factory()->create();
        $writer->assignRole('Announcements');
        $super = User::factory()->create();
        $super->assignRole('super-admin');

        $this->assertFalse($this->allows(User::factory()->create(), 'Notifications', 'DELETE', $path));
        $this->assertFalse($this->allows($this->userWithStoreRole('Store Manager', $this->storeA), 'Notifications', 'DELETE', $path));
        $this->assertFalse($this->allows($writer, 'Notifications', 'DELETE', $path));
        $this->assertTrue($this->allows($super, 'Notifications', 'DELETE', $path));
    }

    public function test_cash_supplier_and_goal_setup_each_open_only_their_own_part(): void
    {
        $setup = [
            'Cash Specialist' => ['GET', '/engine/cash-settings'],
            'Inventory Handler' => ['PUT', '/engine/supplier-schedules/3'],
            'Sales Manager' => ['POST', '/goal-metrics'],
        ];

        foreach ($setup as $role => $_) {
            $head = User::factory()->create();
            $head->assignRole($role);
            foreach ($setup as $owner => [$method, $path]) {
                $this->assertSame($owner === $role, $this->allows($head, 'Data', $method, $path), "$role: $method $path");
            }
            $this->assertFalse($this->allows($head, 'Data', 'GET', '/engine/task-templates'), "$role: not the task setup");
            $this->assertFalse($this->allows($this->userWithStoreRole($role, $this->storeA), 'Data', ...$setup[$role]), "$role at a store only");
        }

        $sales = $this->userWithStoreRole('Sales Manager', $this->storeA);
        $this->assertTrue($this->allows($sales, 'Data', 'POST', '/stores/03795-00001/goals', ['store_id' => '03795-00001']));
        $this->assertFalse($this->allows($sales, 'Data', 'POST', '/stores/03795-00002/goals', ['store_id' => '03795-00002']));
    }

    public function test_a_specialist_reads_a_store_without_working_it(): void
    {
        $specialist = $this->userWithStoreRole('Specialist', $this->storeA);
        $atA = ['store_id' => '03795-00001', 'storeId' => '03795-00001'];

        $this->assertTrue($this->allows($specialist, 'Data', 'GET', '/reports/dashboard/03795-00001/2026-12-28', $atA));
        $this->assertTrue($this->allowsWith($specialist, 'POST', '/reports/business/sales', ['body' => ['stores' => ['03795-00001']]], 'Data'));
        $this->assertFalse($this->allows($specialist, 'Data', 'POST', '/engine/stores/03795-00001/tasks/7/complete', $atA));
        $this->assertFalse($this->allows($specialist, 'Operations', 'GET', '/v1/stores/03795-00001/schedule/week', $atA));

        $staffing = $this->userWithStoreRole('Staffing Specialist', $this->storeA);
        $this->assertTrue($this->allows($staffing, 'Operations', 'POST', '/v1/stores/03795-00001/shift-assignments/12/cover', $atA));
        $this->assertFalse($this->allows($staffing, 'Operations', 'POST', '/v1/stores/03795-00002/shift-assignments/12/cover', ['storeId' => '03795-00002']));
    }

    public function test_store_manager_runs_the_schedule_of_their_own_store_only(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);

        $this->assertTrue($this->allows($manager, 'Operations', 'GET', '/v1/stores/03795-00001/schedule/week', ['storeId' => '03795-00001']));
        $this->assertTrue($this->allows($manager, 'Operations', 'POST', '/v1/stores/03795-00001/employees/7/clock-in', ['storeId' => '03795-00001']));
        $this->assertFalse($this->allows($manager, 'Operations', 'GET', '/v1/stores/03795-00002/schedule/week', ['storeId' => '03795-00002']));
    }

    public function test_skills_are_rated_by_store_managers_and_seen_by_hiring(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $hiring = $this->userWithStoreRole('Hiring Manager', $this->storeA);
        $head = $this->userWithStoreRole('Schedule Specialist', $this->storeA);
        $head->assignRole('Schedule Specialist');
        $atA = ['storeId' => '03795-00001'];

        $this->assertTrue($this->allows($manager, 'Operations', 'POST', '/v1/stores/03795-00001/employees/7/skills/3', $atA));
        $this->assertFalse($this->allows($manager, 'Operations', 'POST', '/v1/stores/03795-00002/employees/7/skills/3', ['storeId' => '03795-00002']));

        // Hiring sees an employee's skills but cannot change them.
        $this->assertTrue($this->allows($hiring, 'Operations', 'GET', '/v1/stores/03795-00001/employees/7/skills', $atA));
        $this->assertTrue($this->allowsWith($hiring, 'GET', '/v1/skills/overview', ['query' => ['storeIds' => ['03795-00001']]], 'Operations'));
        $this->assertFalse($this->allowsWith($hiring, 'GET', '/v1/skills/overview', ['query' => ['storeIds' => ['03795-00001', '03795-00002']]], 'Operations'));
        $this->assertFalse($this->allowsWith($hiring, 'GET', '/v1/skills/overview', [], 'Operations'), 'no store = every store, the head only');
        $this->assertFalse($this->allows($hiring, 'Operations', 'POST', '/v1/stores/03795-00001/employees/7/skills/3', $atA));

        // The list itself is the head's: `manage skills` held globally.
        $this->assertTrue($this->allows($manager, 'Operations', 'GET', '/v1/skills'));
        $this->assertFalse($this->allows($manager, 'Operations', 'POST', '/v1/skills'));
        $this->assertTrue($this->allows($head, 'Operations', 'POST', '/v1/skills'));
        $this->assertTrue($this->allows($head, 'Operations', 'DELETE', '/v1/skills/3'));
    }

    public function test_call_offs_and_covers_are_the_managers_and_the_reasons_list_is_the_heads(): void
    {
        // Schedule Specialist: held per store, and also globally by the head.
        $manager = $this->userWithStoreRole('Schedule Specialist', $this->storeA);
        $hiring = $this->userWithStoreRole('Hiring Manager', $this->storeA);
        $head = $this->userWithStoreRole('Schedule Specialist', $this->storeA);
        $head->assignRole('Schedule Specialist');
        $atA = ['storeId' => '03795-00001'];
        $atB = ['storeId' => '03795-00002'];

        // Call off, undo and cover: whoever manages the schedule, at their stores.
        foreach ([['POST', 'call-off'], ['DELETE', 'call-off'], ['POST', 'cover']] as [$method, $action]) {
            $path = "/v1/stores/03795-00001/shift-assignments/12/{$action}";

            $this->assertTrue($this->allows($manager, 'Operations', $method, $path, $atA), "{$method} {$action}");
            $this->assertFalse($this->allows($manager, 'Operations', $method, "/v1/stores/03795-00002/shift-assignments/12/{$action}", $atB), "{$method} {$action} at another store");
            $this->assertFalse($this->allows($hiring, 'Operations', $method, $path, $atA), "{$method} {$action} by hiring");
        }

        // An employee's absences: the schedule's readers and Hiring's employee view, at their store.
        $absences = '/v1/stores/03795-00001/employees/7/absences';
        $employeeObsession = $this->userWithStoreRole('Employee Obsession', $this->storeA);
        $this->assertTrue($this->allows($manager, 'Operations', 'GET', $absences, $atA));
        $this->assertTrue($this->allows($hiring, 'Operations', 'GET', $absences, $atA));
        $this->assertTrue($this->allows($employeeObsession, 'Operations', 'GET', $absences, $atA));
        $this->assertFalse($this->allows($manager, 'Operations', 'GET', '/v1/stores/03795-00002/employees/7/absences', $atB));
        $this->assertFalse($this->allows($hiring, 'Operations', 'GET', '/v1/stores/03795-00002/employees/7/absences', $atB));

        // Reading the list needs the store in ?stores=; the head may ask with none.
        $list = fn ($actor, array $stores) => $this->allowsWith($actor, 'GET', '/v1/absence-reasons', ['query' => ['stores' => $stores]], 'Operations');

        $this->assertTrue($list($manager, ['03795-00001']));
        $this->assertFalse($list($manager, ['03795-00002']));
        $this->assertFalse($list($manager, []), 'no store: a global holder only');
        $this->assertFalse($list($hiring, ['03795-00001']));
        $this->assertTrue($list($head, []));

        // Changing the list is unscoped (`none`): the head only.
        foreach ([['POST', '/v1/absence-reasons'], ['POST', '/v1/absence-reasons/3']] as [$method, $path]) {
            $this->assertFalse($this->allows($manager, 'Operations', $method, $path), "{$method} {$path} by a manager");
            $this->assertFalse($this->allowsWith($manager, $method, $path, ['query' => ['stores' => ['03795-00001']]], 'Operations'), "{$method} {$path} by a manager with a store");
            $this->assertTrue($this->allows($head, 'Operations', $method, $path), "{$method} {$path} by the head");
        }
    }

    public function test_hiring_roles_create_and_decide_requests_at_their_stores(): void
    {
        foreach (['Hiring Manager', 'Hiring Specialist'] as $role) {
            $hiring = $this->userWithStoreRole($role, $this->storeA);

            foreach (['hiring-requests', 'separation-requests'] as $kind) {
                $this->assertTrue($this->allows($hiring, 'Hiring', 'POST', "/v1/stores/03795-00001/{$kind}", ['store' => '03795-00001']), "{$role} creates {$kind}");
                $this->assertTrue($this->allows($hiring, 'Hiring', 'POST', "/v1/stores/03795-00001/{$kind}/7/decision", ['store' => '03795-00001']), "{$role} decides {$kind}");
                $this->assertFalse($this->allows($hiring, 'Hiring', 'POST', "/v1/stores/03795-00002/{$kind}", ['store' => '03795-00002']), "{$role} creates {$kind} elsewhere");
            }
        }

        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $this->assertTrue($this->allows($manager, 'Hiring', 'POST', '/v1/stores/03795-00001/hiring-requests', ['store' => '03795-00001']));
        $this->assertFalse($this->allows($manager, 'Hiring', 'POST', '/v1/stores/03795-00001/hiring-requests/7/decision', ['store' => '03795-00001']));
    }

    public function test_locked_maintenance_notes_are_mos_only(): void
    {
        $mos = $this->userWithStoreRole('MOS', $this->storeA);
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $path = ['store' => $this->storeA->id];

        $this->assertTrue($this->allows($mos, 'Maintenance', 'GET', "/stores/{$this->storeA->id}/tickets/5/notes/all", $path));
        $this->assertTrue($this->allows($manager, 'Maintenance', 'GET', "/stores/{$this->storeA->id}/tickets/5/notes", $path));
        $this->assertFalse($this->allows($manager, 'Maintenance', 'GET', "/stores/{$this->storeA->id}/tickets/5/notes/all", $path));
    }

    public function test_our_technicians_work_their_trips_and_read_tickets_overview_and_storage_and_record_stock(): void
    {
        $technician = $this->userWithStoreRole('Maintenance Technician', $this->storeA);
        $technician->assignRole('Maintenance Technician');
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $b = '/stores/03795-00002';
        $at = ['store' => '03795-00002'];

        foreach ([
            ['GET', '/my/trips'], ['GET', '/my/trips/4'], ['POST', '/my/trips/4/clock-in'], ['POST', '/my/trips/4/purchases'],
            ['POST', '/my/trips/4/stops/2/issues/9/done'], ['GET', '/my/trips/4/parts'],
        ] as [$method, $path]) {
            $this->assertTrue($this->allows($technician, 'Maintenance', $method, $path), "$method $path");
            $this->assertFalse($this->allows($manager, 'Maintenance', $method, $path), "manager: $method $path");
        }

        foreach (["$b/tickets", "$b/tickets/5/issues/9", "$b/tickets/5/notes"] as $path) {
            $this->assertTrue($this->allows($technician, 'Maintenance', 'GET', $path, $at), $path);
        }
        foreach (['/tickets', '/maintenance-analytics/overview', '/parts', '/part-categories', '/stock-balances', '/stock-movements', '/storage-locations', '/stock-counts', '/stock-held', '/ticket-issues'] as $path) {
            $this->assertTrue($this->allows($technician, 'Maintenance', 'GET', $path), $path);
        }

        // The other analytics, the locked notes, the office's trips, technicians and payments.
        foreach (['/maintenance-analytics/finances', '/maintenance-analytics/issues', '/trips', '/technicians', '/technician-analytics', '/payments'] as $path) {
            $this->assertFalse($this->allows($technician, 'Maintenance', 'GET', $path), $path);
        }
        $this->assertFalse($this->allows($technician, 'Maintenance', 'GET', "$b/tickets/5/notes/all", $at));

        // Every write the service has, except on their own trips: only recording stock.
        // Editing or undoing an entry stays the office's.
        $open = AuthRule::where('service', 'Maintenance')->where('is_active', true)->where('method', '!=', 'GET')->get()
            ->reject(fn ($rule) => str_starts_with($rule->path_dsl, '/my/trips/'))
            ->filter(fn ($rule) => $this->allows($technician, 'Maintenance', $rule->method, str_replace('*', '03795-00002', $rule->path_dsl), $at))
            ->map(fn ($rule) => "{$rule->method} {$rule->path_dsl}")->values()->all();
        $this->assertSame(['POST /stock-movements'], $open);
    }

    public function test_announcements_are_a_global_permission_and_the_feed_is_open(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo('manage announcements');
        $plain = User::factory()->create();

        $this->assertTrue($this->allows($admin, 'Notifications', 'POST', '/announcements'));
        $this->assertFalse($this->allows($plain, 'Notifications', 'POST', '/announcements'));
        $this->assertTrue($this->allows($plain, 'Notifications', 'GET', '/announcements/visible'));
    }

    public function test_toolbox_leaves_tickets_to_toolbox_but_gates_the_queue_and_catalog(): void
    {
        $plain = User::factory()->create();
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $queue = ['storeId' => '03795-00001'];

        $this->assertTrue($this->allows($plain, 'Toolbox', 'GET', '/v1/tickets'));
        $this->assertTrue($this->allows($plain, 'Toolbox', 'POST', '/v1/stores/03795-00001/tickets/9/responses', $queue));
        $this->assertFalse($this->allows($plain, 'Toolbox', 'GET', '/v1/stores/03795-00001/tickets', $queue));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'GET', '/v1/stores/03795-00001/tickets', $queue));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'POST', '/v1/stores/03795-00001/workbook-folders', $queue));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'POST', '/v1/stores/03795-00002/workbook-folders', ['storeId' => '03795-00002']));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'POST', '/v1/ticket-levels'));
    }

    public function test_calendar_tasks_are_created_only_by_the_calendar_tasks_role(): void
    {
        $specialist = User::factory()->create();
        $specialist->assignRole('Calendar Tasks');
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $atA = ['body' => ['stores' => ['03795-00001']]];

        // Creating a task: the role held globally, never a store manager.
        $this->assertTrue($this->allowsWith($specialist, 'POST', '/v1/calendar/tasks', $atA, 'Toolbox'));
        $this->assertTrue($this->allowsWith($specialist, 'POST', '/v1/calendar/tasks', [], 'Toolbox'), 'people / private / public: no stores');
        $this->assertFalse($this->allowsWith($manager, 'POST', '/v1/calendar/tasks', $atA, 'Toolbox'));
        $this->assertFalse($this->allowsWith($manager, 'POST', '/v1/calendar/tasks', [], 'Toolbox'));
        $this->assertTrue($this->allows($specialist, 'Toolbox', 'GET', '/v1/calendar/people'));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'GET', '/v1/calendar/people'));

        // The role given for a store only does not count: the check is global.
        $atStoreOnly = $this->userWithStoreRole('Calendar Tasks', $this->storeA);
        $this->assertFalse($this->allowsWith($atStoreOnly, 'POST', '/v1/calendar/tasks', $atA, 'Toolbox'));

        // Events, reminders and the task steps stay open to everyone.
        $this->assertTrue($this->allowsWith($manager, 'POST', '/v1/calendar/events', $atA, 'Toolbox'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'POST', '/v1/calendar/tasks/12/start'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'POST', '/v1/calendar/events/12/cancel'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'GET', '/v1/calendar/reminders'));

        // The feed: the manager's own stores; the specialists by role.
        $this->assertTrue($this->allowsWith($manager, 'GET', '/v1/calendar/feed', ['query' => ['stores' => '03795-00001']], 'Toolbox'));
        $this->assertFalse($this->allowsWith($manager, 'GET', '/v1/calendar/feed', ['query' => ['stores' => '03795-00001,03795-00002']], 'Toolbox'));
        $this->assertTrue($this->allowsWith($specialist, 'GET', '/v1/calendar/feed', ['query' => ['stores' => '03795-00001,03795-00002']], 'Toolbox'));
    }

    public function test_courses_are_built_by_the_training_manager_and_watched_by_everyone(): void
    {
        $trainer = User::factory()->create();
        $trainer->assignRole('Training Manager');
        $reportsOnly = User::factory()->create();
        $reportsOnly->givePermissionTo('view course reports');
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);

        // Building and assigning: `manage courses`, held globally.
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'POST', '/v1/courses'));
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'POST', '/v1/courses/4/lessons/9'));
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'POST', '/v1/media/video/uploads'));
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'POST', '/v1/media/video/uploads/2f6a1c3e-9b7d-4e2a-8c1f-5d3b7a9e0c42/chunks/0'));
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'DELETE', '/v1/media/video/uploads/2f6a1c3e-9b7d-4e2a-8c1f-5d3b7a9e0c42'));
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'POST', '/v1/courses/4/assignments'));
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'DELETE', '/v1/course-enrollments/12'));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'POST', '/v1/courses'));
        $this->assertFalse($this->allows($reportsOnly, 'Toolbox', 'POST', '/v1/courses/4/assignments'));

        // Reports: HQ only.
        $this->assertTrue($this->allows($trainer, 'Toolbox', 'GET', '/v1/course-reports/4'));
        $this->assertTrue($this->allows($reportsOnly, 'Toolbox', 'GET', '/v1/course-reports/4/export'));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'GET', '/v1/course-reports/4'));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'GET', '/v1/course-people/7'));

        // The course list and the audience search serve both screens: either permission.
        $this->assertTrue($this->allows($reportsOnly, 'Toolbox', 'GET', '/v1/courses'));
        $this->assertTrue($this->allows($reportsOnly, 'Toolbox', 'GET', '/v1/course-audience'));
        $this->assertFalse($this->allows($reportsOnly, 'Toolbox', 'GET', '/v1/courses/4'));
        $this->assertFalse($this->allows($manager, 'Toolbox', 'GET', '/v1/courses'));

        // The role given for a store only does not count: the check is global.
        $atStoreOnly = $this->userWithStoreRole('Training Manager', $this->storeA);
        $this->assertFalse($this->allows($atStoreOnly, 'Toolbox', 'POST', '/v1/courses'));

        // Learning: any signed-in user; Toolbox hides what is not assigned (404).
        $this->assertTrue($this->allows($manager, 'Toolbox', 'GET', '/v1/course-learning'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'GET', '/v1/course-learning/4'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'POST', '/v1/lessons/9/progress'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'POST', '/v1/lessons/9/quiz-attempts'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'GET', '/v1/course-library'));
        $this->assertTrue($this->allows($manager, 'Toolbox', 'POST', '/v1/course-library/4/start'));
    }

    /**
     * Every Toolbox course route, against four kinds of caller. Mirrors
     * ToolboxPizza's CourseRouteMatrixTest (which pins the routes themselves).
     */
    public function test_every_course_route_admits_exactly_the_right_people(): void
    {
        $manageOnly = User::factory()->create();
        $manageOnly->givePermissionTo('manage courses');
        $reportsOnly = User::factory()->create();
        $reportsOnly->givePermissionTo('view course reports');
        $plain = User::factory()->create();

        // path => [manage-only, reports-only, plain signed-in user]
        $matrix = [
            ['GET', '/v1/courses', [true, true, false]],
            ['POST', '/v1/courses', [true, false, false]],
            ['GET', '/v1/courses/4', [true, false, false]],
            ['POST', '/v1/courses/4', [true, false, false]],
            ['POST', '/v1/courses/4/lessons', [true, false, false]],
            ['POST', '/v1/courses/4/lessons/9', [true, false, false]],
            ['DELETE', '/v1/courses/4/lessons/9', [true, false, false]],
            ['POST', '/v1/courses/4/lessons/9/transcode', [true, false, false]],
            ['GET', '/v1/course-types', [true, true, false]],
            ['POST', '/v1/course-types', [true, false, false]],
            ['POST', '/v1/course-types/3', [true, false, false]],
            ['DELETE', '/v1/course-types/3', [true, false, false]],
            ['POST', '/v1/media/video/uploads', [true, false, false]],
            ['POST', '/v1/media/video/uploads/2f6a1c3e-9b7d-4e2a-8c1f-5d3b7a9e0c42/chunks/3', [true, false, false]],
            ['DELETE', '/v1/media/video/uploads/2f6a1c3e-9b7d-4e2a-8c1f-5d3b7a9e0c42', [true, false, false]],
            ['GET', '/v1/course-audience', [true, true, false]],
            ['POST', '/v1/courses/4/assignments', [true, false, false]],
            ['POST', '/v1/course-enrollments/12', [true, false, false]],
            ['DELETE', '/v1/course-enrollments/12', [true, false, false]],
            ['GET', '/v1/course-reports/4', [false, true, false]],
            ['GET', '/v1/course-reports/4/people/7', [false, true, false]],
            ['GET', '/v1/course-reports/4/export', [false, true, false]],
            ['GET', '/v1/course-people/7', [false, true, false]],
            ['GET', '/v1/course-learning', [true, true, true]],
            ['GET', '/v1/course-learning/4', [true, true, true]],
            ['POST', '/v1/lessons/9/progress', [true, true, true]],
            ['POST', '/v1/lessons/9/quiz-attempts', [true, true, true]],
            ['GET', '/v1/course-library', [true, true, true]],
            ['POST', '/v1/course-library/4/start', [true, true, true]],
        ];

        foreach ($matrix as [$method, $path, [$manage, $reports, $anyone]]) {
            $this->assertSame($manage, $this->allows($manageOnly, 'Toolbox', $method, $path), "manage courses: {$method} {$path}");
            $this->assertSame($reports, $this->allows($reportsOnly, 'Toolbox', $method, $path), "view course reports: {$method} {$path}");
            $this->assertSame($anyone, $this->allows($plain, 'Toolbox', $method, $path), "signed-in: {$method} {$path}");
        }

        // The 29 rules are exactly these: nothing else under the course paths.
        $courseRules = AuthRule::query()->where('service', 'Toolbox')->where('is_active', true)
            ->where(fn ($q) => $q->where('path_dsl', 'like', '/v1/course%')
                ->orWhere('path_dsl', 'like', '/v1/lessons/%')
                ->orWhere('path_dsl', 'like', '/v1/media/video/%'))
            ->count();
        $this->assertSame(29, $courseRules);

        // The renamed paths are gone: nothing active is left under "my/" or the old upload path.
        $this->assertSame(0, AuthRule::query()->where('service', 'Toolbox')->where('is_active', true)
            ->where(fn ($q) => $q->where('path_dsl', 'like', '/v1/my/%')->orWhere('path_dsl', 'like', '/v1/course-videos/%'))
            ->count());
    }

    public function test_calendar_types_are_read_by_everyone_and_changed_by_the_super_admin_only(): void
    {
        $super = User::factory()->create();
        $super->assignRole('super-admin');
        $tasks = User::factory()->create();
        $tasks->assignRole('Calendar Tasks');
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);

        foreach ([$super, $tasks, $manager] as $who) {
            $this->assertTrue($this->allows($who, 'Toolbox', 'GET', '/v1/calendar/types'));
        }
        foreach ([['POST', '/v1/calendar/types'], ['POST', '/v1/calendar/types/3'], ['DELETE', '/v1/calendar/types/3']] as [$method, $path]) {
            $this->assertTrue($this->allows($super, 'Toolbox', $method, $path), "super admin: $method $path");
            $this->assertFalse($this->allows($tasks, 'Toolbox', $method, $path), "Calendar Tasks: $method $path");
            $this->assertFalse($this->allows($manager, 'Toolbox', $method, $path), "Store Manager: $method $path");
        }
        // No role holds the permission.
        $this->assertSame(['super-admin'], Role::whereHas('permissions', fn ($q) => $q->where('name', 'administer calendar types'))->pluck('name')->all());
    }

    public function test_calendar_feeds_store_staff_their_stores_specialists_their_own_layer_everywhere(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $plain = User::factory()->create();
        $own = ['query' => ['stores' => '03795-00001']];
        $both = ['query' => ['stores' => '03795-00001,03795-00002']];

        // service => feed path, and a specialist role (held globally) that sees it in every store
        $feeds = [
            'Inventory' => ['/inventory/calendar/feed', 'Inventory Handler'],
            'QA' => ['/cleaning/calendar/feed', 'Cleaning Specialist'],
            'Maintenance' => ['/calendar/feed', 'MOS'],
            'Hiring' => ['/v1/calendar/feed', 'Hiring Specialist'],
            'Operations' => ['/v1/calendar/feed', 'Schedule Specialist'],
            'Data' => ['/calendar/feed', 'Upper MGMT'],
            'Toolbox' => ['/v1/calendar/feed', 'Calendar Tasks'],
        ];

        foreach ($feeds as $service => [$path, $role]) {
            $this->assertTrue($this->allowsWith($manager, 'GET', $path, $own, $service), "$service: a manager, own store");
            $this->assertFalse($this->allowsWith($manager, 'GET', $path, $both, $service), "$service: a manager, another store too");
            $this->assertFalse($this->allowsWith($plain, 'GET', $path, $own, $service), "$service: no role at all");

            $specialist = User::factory()->create();
            $specialist->assignRole($role);
            $this->assertTrue($this->allowsWith($specialist, 'GET', $path, $both, $service), "$service: $role, every store");

            // ... and no other layer: the role opens its own feed only.
            foreach ($feeds as $other => [$otherPath, $otherRole]) {
                if ($otherRole !== $role) {
                    $this->assertFalse($this->allowsWith($specialist, 'GET', $otherPath, $own, $other), "$role must not see $other");
                }
            }

            // Given for a store only, the role is that store's.
            $atA = $this->userWithStoreRole($role, $this->storeA);
            $this->assertFalse($this->allowsWith($atA, 'GET', $path, $both, $service), "$service: $role for store A only");
        }

        // Announcements are everyone's.
        $this->assertTrue($this->allowsWith($plain, 'GET', '/announcements/calendar/feed', $both, 'Notifications'));
    }

    public function test_a_store_manager_reads_money_owed_for_their_own_store_only(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $body = fn ($stores) => ['body' => ['stores' => $stores]];

        $this->assertTrue($this->allowsWith($manager, 'POST', '/reports/business/money-owed', $body(['03795-00001']), 'Data'), 'own store');
        $this->assertFalse($this->allowsWith($manager, 'POST', '/reports/business/money-owed', $body(['03795-00001', '03795-00002']), 'Data'), 'another store too');
        $this->assertFalse($this->allowsWith($manager, 'POST', '/reports/business/money-owed', $body(['03795-00002']), 'Data'), 'another store');
        $this->assertFalse($this->allowsWith($manager, 'POST', '/reports/business/money-owed', $body('all'), 'Data'), 'every store');
        // The store is read from the body only: naming it elsewhere opens nothing.
        $this->assertFalse($this->allowsWith($manager, 'POST', '/reports/business/money-owed', ['query' => ['stores' => '03795-00001'], 'body' => ['stores' => ['03795-00002']]], 'Data'));
        // The other business sections stay Business Reports only.
        $this->assertFalse($this->allowsWith($manager, 'POST', '/reports/business/sales', $body(['03795-00001']), 'Data'));
    }

    public function test_tasks_are_left_by_data_entry_and_ratings_read_by_whoever_views_the_employee(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $hiring = $this->userWithStoreRole('Hiring Manager', $this->storeA);
        $scheduler = $this->userWithStoreRole('Schedule Specialist', $this->storeA);
        $atA = ['store_id' => '03795-00001'];
        $atB = ['store_id' => '03795-00002'];

        // Leave a task: data entry at the store, every method.
        foreach ([['GET', ''], ['POST', ''], ['PATCH', '/9'], ['DELETE', '/9']] as [$method, $tail]) {
            $this->assertTrue($this->allows($manager, 'Data', $method, '/engine/stores/03795-00001/handovers'.$tail, $atA), "{$method} handovers");
            $this->assertFalse($this->allows($manager, 'Data', $method, '/engine/stores/03795-00002/handovers'.$tail, $atB), "{$method} handovers at another store");
            $this->assertFalse($this->allows($hiring, 'Data', $method, '/engine/stores/03795-00001/handovers'.$tail, $atA), "{$method} handovers by hiring");
        }

        // An employee's ratings: reports view or Hiring's employee view, at their store.
        $ratings = '/engine/stores/03795-00001/employees/7/ratings';
        $this->assertTrue($this->allows($manager, 'Data', 'GET', $ratings, $atA));
        $this->assertTrue($this->allows($hiring, 'Data', 'GET', $ratings, $atA));
        $this->assertFalse($this->allows($scheduler, 'Data', 'GET', $ratings, $atA), 'the schedule alone does not open the employee record');
        $this->assertFalse($this->allows($hiring, 'Data', 'GET', '/engine/stores/03795-00002/employees/7/ratings', $atB));

        // The limit metrics are task setup: the head's (keys handling held globally), not a store manager's.
        $head = User::factory()->create();
        $head->givePermissionTo('keys handling');
        $this->assertTrue($this->allows($head, 'Data', 'GET', '/engine/trigger-metrics'));
        $this->assertFalse($this->allows($manager, 'Data', 'GET', '/engine/trigger-metrics', $atA));
    }

    public function test_overseers_held_globally_reach_task_review_at_every_store(): void
    {
        $both = ['query' => ['stores' => '03795-00001,03795-00002']];

        foreach (['Specialist', 'Cleaning Specialist'] as $role) {
            $global = User::factory()->create();
            $global->assignRole($role);

            $this->assertTrue($this->allowsWith($global, 'GET', '/engine/oversight', $both, 'Data'), "$role (global): Task review counts");
            $this->assertTrue($this->allowsWith($global, 'GET', '/engine/oversight/tasks', $both, 'Data'), "$role (global): the tasks behind them");
            $this->assertTrue($this->allows($global, 'Data', 'GET', '/engine/stores/03795-00002/tasks/7', ['store_id' => '03795-00002']), "$role (global): open a task");
            // Every store at once stays the head's (`review all tasks`).
            $this->assertFalse($this->allowsWith($global, 'GET', '/engine/oversight/all', [], 'Data'), "$role (global): not the all-stores view");
        }

        // Held for store A only: A's review, not B's.
        $atA = $this->userWithStoreRole('Specialist', $this->storeA);
        $this->assertFalse($this->allowsWith($atA, 'GET', '/engine/oversight', $both, 'Data'));

        // No role at all: nothing.
        $this->assertFalse($this->allowsWith(User::factory()->create(), 'GET', '/engine/oversight', $both, 'Data'));
    }

    public function test_approvers_held_globally_reach_the_approvals_at_every_store(): void
    {
        $both = ['query' => ['stores' => '03795-00001,03795-00002']];
        $atB = ['path' => ['store_id' => '03795-00002']];

        foreach (['Upper MGMT', 'Schedule Specialist'] as $role) {
            $global = User::factory()->create();
            $global->assignRole($role);

            $this->assertTrue($this->allowsWith($global, 'GET', '/engine/approvals', $both, 'Data'), "$role (global): the approvals list");
            $this->assertTrue($this->allows($global, 'Data', 'POST', '/engine/stores/03795-00002/tasks/7/approve', ['store_id' => '03795-00002']), "$role (global): approve");
            $this->assertTrue($this->allows($global, 'Data', 'POST', '/engine/stores/03795-00002/tasks/7/reject', ['store_id' => '03795-00002']), "$role (global): reject");
            $this->assertTrue($this->allows($global, 'Data', 'GET', '/engine/stores/03795-00002/tasks/7', ['store_id' => '03795-00002']), "$role (global): open the report");

            // Held for store A only: store A, not B.
            $atA = $this->userWithStoreRole($role, $this->storeA);
            $this->assertTrue($this->allowsWith($atA, 'GET', '/engine/approvals', ['query' => ['stores' => '03795-00001']], 'Data'), "$role at A: A's approvals");
            $this->assertFalse($this->allowsWith($atA, 'GET', '/engine/approvals', $both, 'Data'), "$role at A: not B's");
            $this->assertFalse($this->allowsWith($atA, 'POST', '/engine/stores/03795-00002/tasks/7/approve', $atB, 'Data'), "$role at A: not approving at B");
        }

        // Nobody else.
        $plain = User::factory()->create();
        $this->assertFalse($this->allowsWith($plain, 'GET', '/engine/approvals', $both, 'Data'));
    }

    public function test_global_dough_and_sauce_specialist_passes_scoped_dough_routes(): void
    {
        $specialist = User::factory()->create();
        $specialist->assignRole('Dough and Sauce');
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);

        $this->assertTrue($this->allows($specialist, 'QA', 'GET', '/stores/03795-00002/dough-sauce/week', ['store_id' => '03795-00002']));
        $this->assertTrue($this->allows($specialist, 'Inventory', 'GET', '/inventory/counts'));
        $this->assertFalse($this->allows($manager, 'Inventory', 'GET', '/inventory/counts'));
    }

    public function test_dough_and_sauce_needs_the_dough_and_sauce_permission(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $worker = $this->userWithStoreRole('Dough and Sauce', $this->storeA);
        $atA = ['store_id' => '03795-00001'];

        // A Store Manager's `reports view` no longer opens any dough & sauce route.
        $this->assertFalse($this->allows($manager, 'QA', 'GET', '/stores/03795-00001/dough-sauce/plan', $atA));
        $this->assertFalse($this->allows($manager, 'Data', 'GET', '/stores/03795-00001/dough-sauce/daily-plan', $atA));
        $this->assertFalse($this->allows($manager, 'Inventory', 'GET', '/inventory/stores/03795-00001/counts', $atA));

        // A worker holding the role at the store passes there, and only there.
        $this->assertTrue($this->allows($worker, 'QA', 'GET', '/stores/03795-00001/dough-sauce/plan', $atA));
        $this->assertTrue($this->allows($worker, 'Inventory', 'GET', '/inventory/stores/03795-00001/counts', $atA));
        $this->assertFalse($this->allows($worker, 'QA', 'GET', '/stores/03795-00002/dough-sauce/plan', ['store_id' => '03795-00002']));
    }

    public function test_managers_dispute_their_own_stores_score_and_only_the_kpi_specialist_runs_the_kpi(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $specialist = User::factory()->create();
        $specialist->assignRole('KPI Specialist');
        $atA = ['store_id' => '03795-00001'];
        $atB = ['store_id' => '03795-00002'];

        $this->assertTrue($this->allows($manager, 'Data', 'GET', '/stores/03795-00001/kpi/2026/12', $atA + ['year' => '2026', 'period' => '12']));
        $this->assertTrue($this->allows($manager, 'Data', 'POST', '/stores/03795-00001/score-disputes', $atA));
        $this->assertFalse($this->allows($manager, 'Data', 'GET', '/stores/03795-00002/kpi/2026/12', $atB));
        $this->assertFalse($this->allows($manager, 'Data', 'POST', '/stores/03795-00002/score-disputes', $atB));

        foreach ([
            ['GET', '/score-disputes', []],
            ['PUT', '/score-disputes/5/decision', []],
            ['GET', '/kpi/people', []],
            ['GET', '/kpi/2026/12', []],
            ['PUT', '/kpi/2026/12/weeks', []],
            ['PUT', '/kpi/2026/12/store-of-month', []],
            ['PUT', '/kpi/2026/12/doublers', []],
            ['PUT', '/kpi/2026/12/lc-audit-amounts', []],
            ['PUT', '/kpi/weeks/2026-11-03/stores/03795-00001/managers', $atA],
            ['GET', '/kpi/2026/12/flex-suggestions', []],
            ['GET', '/kpi/2026/12/payments', []],
            ['POST', '/kpi/2026/12/payments', []],
            ['POST', '/kpi/flex-days', []],
            ['DELETE', '/kpi/flex-days/3', []],
        ] as [$method, $path, $params]) {
            $this->assertTrue($this->allows($specialist, 'Data', $method, $path, $params), "{$method} {$path} by the specialist");
            $this->assertFalse($this->allows($manager, 'Data', $method, $path, $params), "{$method} {$path} by a manager");
        }
    }

    public function test_all_stores_daily_plans_needs_every_listed_store(): void
    {
        $specialist = User::factory()->create();
        $specialist->assignRole('Dough and Sauce');
        $worker = $this->userWithStoreRole('Dough and Sauce', $this->storeA);
        $hiring = $this->userWithStoreRole('Hiring Specialist', $this->storeA);

        $onlyA = ['query' => ['store_ids' => '03795-00001']];
        $both = ['query' => ['store_ids' => '03795-00001,03795-00002']];

        $this->assertTrue($this->allowsWith($specialist, 'GET', '/dough-sauce/daily-plans', $both, 'Data'));
        $this->assertTrue($this->allowsWith($worker, 'GET', '/dough-sauce/daily-plans', $onlyA, 'Data'));
        $this->assertFalse($this->allowsWith($worker, 'GET', '/dough-sauce/daily-plans', $both, 'Data'));
        $this->assertFalse($this->allowsWith($hiring, 'GET', '/dough-sauce/daily-plans', $onlyA, 'Data'));
        $this->assertFalse(
            $this->allowsWith($worker, 'GET', '/dough-sauce/daily-plans', ['header' => ['X-Store-Id' => '03795-00001']], 'Data'),
            'the endpoint filters on store_ids only, so a store named elsewhere does not count',
        );
    }

    public function test_ticket_lists_read_the_store_only_from_stores_and_every_store_is_the_mos_heads(): void
    {
        // A store manager who also holds the role globally, as some do on testing.
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $manager->assignRole('Store Manager');
        // The MOS head: the role at the store AND globally.
        $head = $this->userWithStoreRole('MOS', $this->storeA);
        $head->assignRole('MOS');

        $own = ['query' => ['stores' => ['03795-00001']]];
        $other = ['query' => ['stores' => ['03795-00002']]];

        $this->assertTrue($this->allowsWith($manager, 'GET', '/tickets', $own));
        $this->assertFalse($this->allowsWith($manager, 'GET', '/tickets', $other));
        $this->assertFalse($this->allowsWith($manager, 'GET', '/tickets', []), 'a global role is not every store');
        $this->assertFalse(
            $this->allowsWith($manager, 'GET', '/tickets', ['header' => ['X-Store-Id' => '03795-00001']]),
            'a store named outside stores[] does not count: the list filters on stores[] only',
        );
        $this->assertFalse($this->allowsWith($manager, 'GET', '/tickets/analytics', []));
        $this->assertFalse($this->allowsWith($manager, 'GET', '/tickets/5/issues', ['header' => ['X-Store-Id' => '03795-00001']]));
        $this->assertTrue($this->allowsWith($manager, 'GET', '/tickets/5/issues', ['query' => ['store_id' => '03795-00001']]));

        $this->assertTrue($this->allowsWith($head, 'GET', '/tickets', []));
        $this->assertTrue($this->allowsWith($head, 'GET', '/tickets/analytics', []));
    }

    public function test_the_drive_thru_and_timed_visits_are_the_drive_thru_permission_only(): void
    {
        // The permission comes through a role held at a store.
        Role::create(['name' => 'Drive Thru Operator', 'guard_name' => 'web'])->givePermissionTo('drive thru');
        $holder = $this->userWithStoreRole('Drive Thru Operator', $this->storeA);
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $store = ['storeId' => '03795-00001'];

        foreach (['/tokens/drive-thru', '/tokens/visit', '/tokens/visit/12/extend'] as $path) {
            $this->assertTrue($this->allows($holder, 'Screens', 'POST', '/03795-00001' . $path, $store), "holder at A: $path");
            // Only at the stores where the role is held.
            $this->assertFalse($this->allows($holder, 'Screens', 'POST', '/03795-00002' . $path, ['storeId' => '03795-00002']), "holder at B: $path");
            // Store managers lose the Drive Thru: it is the permission's alone.
            $this->assertFalse($this->allows($manager, 'Screens', 'POST', '/03795-00001' . $path, $store), "manager: $path");
        }

        // Store managers keep their untimed screens.
        $this->assertTrue($this->allows($manager, 'Screens', 'POST', '/03795-00001/tokens/supervisor', $store));
    }

    public function test_the_media_library_across_stores_is_screens_media_at_every_store_named(): void
    {
        $holder = $this->userWithStoreRole('Screens Media', $this->storeA);
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $head = $this->userWithStoreRole('Screens Media', $this->storeA);
        $head->storeRoles()->attach(Role::findByName('Screens Media')->id, ['store_id' => $this->storeB->id, 'is_active' => true]);
        $head->assignRole('Screens Media');

        $a = ['03795-00001'];
        $ab = ['03795-00001', '03795-00002'];
        $calls = fn (array $stores) => [
            ['GET', '/media-library', ['query' => ['stores' => $stores]]],
            ['POST', '/media-library/uploads', ['body' => ['stores' => $stores]]],
            ['POST', '/media-library/uploads/9b2f6a52-3c1e-4c55-9a1d-2f0f1c7e8a10/complete', ['body' => ['stores' => $stores]]],
            ['POST', '/media-library/media/primary', ['body' => ['stores' => $stores]]],
            ['DELETE', '/media-library/media', ['body' => ['stores' => $stores]]],
        ];

        foreach ($calls($a) as [$method, $path, $ctx]) {
            $this->assertTrue($this->allowsWith($holder, $method, $path, $ctx, 'Screens'), "holder at A: $method $path");
            $this->assertFalse($this->allowsWith($manager, $method, $path, $ctx, 'Screens'), "store manager: $method $path");
            $this->assertFalse($this->allowsWith($holder, $method, $path, [], 'Screens'), "no store: $method $path");
        }
        foreach ($calls($ab) as [$method, $path, $ctx]) {
            // One store the holder lacks refuses the whole request.
            $this->assertFalse($this->allowsWith($holder, $method, $path, $ctx, 'Screens'), "holder at A+B: $method $path");
            $this->assertTrue($this->allowsWith($head, $method, $path, $ctx, 'Screens'), "head at A+B: $method $path");
        }

        // A store named anywhere but the endpoint's own field does not count.
        $this->assertFalse($this->allowsWith($holder, 'GET', '/media-library', ['header' => ['X-Store-Id' => '03795-00001']], 'Screens'));

        $chunk = '/media-library/uploads/9b2f6a52-3c1e-4c55-9a1d-2f0f1c7e8a10/chunks/3';
        $this->assertTrue($this->allowsWith($holder, 'POST', $chunk, ['query' => ['store' => '03795-00001']], 'Screens'));
        $this->assertFalse($this->allowsWith($holder, 'POST', $chunk, ['query' => ['store' => '03795-00002']], 'Screens'));
    }

    public function test_playback_flags_are_reported_by_screens_users_and_heard_by_hq_only(): void
    {
        $specialist = $this->userWithStoreRole('Store Performance', $this->storeA);
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $head = $this->userWithStoreRole('Store Performance', $this->storeA);
        $head->assignRole('Store Performance');
        $store = ['storeId' => '03795-00001'];
        $stores = ['query' => ['stores' => ['03795-00001']]];

        // The page of anyone using the screens at the store reports its own flag.
        $this->assertTrue($this->allows($specialist, 'Screens', 'POST', '/03795-00001/usage/playback', $store));
        $this->assertTrue($this->allows($manager, 'Screens', 'POST', '/03795-00001/usage/playback', $store));
        $this->assertFalse($this->allows($specialist, 'Screens', 'POST', '/03795-00002/usage/playback', ['storeId' => '03795-00002']));

        // The flags and the recordings are for HQ: holding the permission at a store is not enough.
        foreach (['/usage/playback', '/usage/playback/clip'] as $path) {
            $this->assertTrue($this->allowsWith($head, 'GET', $path, $stores, 'Screens'), "head: $path");
            $this->assertFalse($this->allowsWith($specialist, 'GET', $path, $stores, 'Screens'), "store specialist: $path");
            $this->assertFalse($this->allowsWith($manager, 'GET', $path, $stores, 'Screens'), "store manager: $path");
        }
    }

    public function test_employee_tokens_match_no_rule(): void
    {
        $employee = Employee::create(['id' => 501, 'first_name' => 'Sam', 'last_name' => 'Lee', 'active' => true, 'password' => 'secret']);

        $this->assertFalse($this->allows($employee, 'Toolbox', 'GET', '/v1/tickets'));
        $this->assertFalse($this->allows($employee, 'Operations', 'GET', '/v1/health'));
    }

    public function test_perfect_day_approvals_and_task_review_follow_their_own_permissions(): void
    {
        Role::create(['name' => 'Shift Leader', 'guard_name' => 'web'])->givePermissionTo('approve reports');
        Role::create(['name' => 'Area Coach', 'guard_name' => 'web'])->givePermissionTo('view perfect day oversight');
        Role::create(['name' => 'Task Auditor', 'guard_name' => 'web'])->givePermissionTo('review all tasks');
        $approver = $this->userWithStoreRole('Shift Leader', $this->storeA);
        $coach = $this->userWithStoreRole('Area Coach', $this->storeA);
        $auditor = $this->userWithStoreRole('Task Auditor', $this->storeA);
        $auditor->assignRole('Task Auditor');
        $worker = $this->userWithStoreRole('Store Manager', $this->storeA);
        $atA = ['path' => ['store_id' => '03795-00001']];
        $queryA = ['query' => ['stores' => ['03795-00001']]];
        $queryB = ['query' => ['stores' => ['03795-00002']]];
        $d = fn ($actor, string $method, string $path, array $ctx = []) => $this->allowsWith($actor, $method, $path, $ctx, 'Data');

        // Approvers decide at their store without `data entry`, and cannot do the manager's work.
        foreach (['approve', 'reject'] as $action) {
            $this->assertTrue($d($approver, 'POST', "/engine/stores/03795-00001/tasks/5/{$action}", $atA), $action);
            $this->assertFalse($d($approver, 'POST', "/engine/stores/03795-00002/tasks/5/{$action}", ['path' => ['store_id' => '03795-00002']]), "{$action} elsewhere");
            $this->assertFalse($d($coach, 'POST', "/engine/stores/03795-00001/tasks/5/{$action}", $atA), "{$action} by an overseer");
        }
        $this->assertTrue($d($approver, 'GET', '/engine/approvals', $queryA));
        $this->assertFalse($d($approver, 'GET', '/engine/approvals', $queryB));
        $this->assertFalse($d($approver, 'GET', '/engine/approvals', []), 'no store, no list');
        $this->assertFalse($d($approver, 'POST', '/engine/stores/03795-00001/tasks/5/complete', $atA));
        $this->assertTrue($d($worker, 'POST', '/engine/stores/03795-00001/tasks/5/complete', $atA));
        // `data entry` opens the route too; Data's service then decides by the approval role held at the store.
        $this->assertTrue($d($worker, 'POST', '/engine/stores/03795-00001/tasks/5/approve', $atA));

        // Overseers read the counts and the drill-down at their stores; nothing else, and not the head's twins.
        $this->assertTrue($d($coach, 'GET', '/engine/oversight', $queryA));
        $this->assertTrue($d($coach, 'GET', '/engine/oversight/tasks', $queryA));
        $this->assertFalse($d($coach, 'GET', '/engine/oversight', $queryB));
        $this->assertFalse($d($coach, 'GET', '/engine/oversight/all', []));
        $this->assertFalse($d($coach, 'GET', '/engine/oversight/all/tasks', $queryA));
        $this->assertTrue($d($coach, 'GET', '/engine/stores/03795-00001/tasks/5', $atA));
        $this->assertTrue($d($coach, 'GET', '/engine/stores/03795-00001/tasks/5/steps/2/history', $atA));
        $this->assertFalse($d($coach, 'GET', '/engine/stores/03795-00001/tasks/range', $atA), 'the day list stays with data entry');
        $this->assertFalse($d($coach, 'GET', '/engine/stores/03795-00001/tasks', $atA));
        $this->assertTrue($d($worker, 'GET', '/engine/stores/03795-00001/tasks/range', $atA));
        $this->assertFalse($d($worker, 'GET', '/engine/oversight', $queryA));

        // The head's review over every store is unscoped: global `review all tasks` only.
        $this->assertTrue($d($auditor, 'GET', '/engine/oversight/all'));
        $this->assertTrue($d($auditor, 'GET', '/engine/oversight/all/tasks'));
        $this->assertFalse($d($coach, 'GET', '/engine/oversight/all/tasks'));
        $this->assertFalse($d($worker, 'GET', '/engine/oversight/all'));
        $this->assertTrue($d($auditor, 'GET', '/engine/stores/03795-00001/tasks/5/steps/2/history', $atA));
    }

    public function test_store_profiles_are_edited_by_the_mos_read_by_store_managers_and_costs_are_mos_only(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $mos = $this->userWithStoreRole('MOS', $this->storeA);
        $a = '/stores/03795-00001';
        $b = '/stores/03795-00002';
        $at = fn (string $store) => ['store' => $store];

        foreach (["$a/profile", "$a/equipment/5", "$a/equipment/5/issues"] as $path) {
            $this->assertTrue($this->allows($manager, 'Maintenance', 'GET', $path, $at('03795-00001')), "manager: $path");
            $this->assertTrue($this->allows($mos, 'Maintenance', 'GET', $path, $at('03795-00001')), "mos: $path");
        }
        $this->assertFalse($this->allows($manager, 'Maintenance', 'GET', "$b/profile", $at('03795-00002')));
        $this->assertFalse($this->allows($manager, 'Maintenance', 'GET', "$a/equipment/5/costs", $at('03795-00001')));
        $this->assertTrue($this->allows($mos, 'Maintenance', 'GET', "$a/equipment/5/costs", $at('03795-00001')));

        $writes = [
            ['POST', '/profile'], ['PUT', '/providers/internet'], ['POST', '/equipment'], ['PATCH', '/equipment/5'], ['DELETE', '/equipment/5'],
            ['POST', '/equipment/5/move'], ['POST', '/equipment/5/replace'], ['POST', '/equipment/5/photos'], ['DELETE', '/equipment/5/photos/7'],
        ];
        foreach ($writes as [$method, $path]) {
            $this->assertTrue($this->allows($mos, 'Maintenance', $method, $a.$path, $at('03795-00001')), "mos: $method $path");
            $this->assertFalse($this->allows($mos, 'Maintenance', $method, $b.$path, $at('03795-00002')), "mos elsewhere: $method $path");
            $this->assertFalse($this->allows($manager, 'Maintenance', $method, $a.$path, $at('03795-00001')), "manager: $method $path");
        }

        // A move needs the store it goes to as well as the one it leaves.
        $move = fn (string $to) => ['path' => ['store' => '03795-00001'], 'body' => ['store' => $to]];
        $this->assertFalse($this->allowsWith($mos, 'POST', "$a/equipment/5/move", $move('03795-00002')));
        $both = $this->userWithStoreRole('MOS', $this->storeA);
        $both->storeRoles()->attach(Role::findByName('MOS')->id, ['store_id' => $this->storeB->id, 'is_active' => true]);
        $this->assertTrue($this->allowsWith($both, 'POST', "$a/equipment/5/move", $move('03795-00002')));

        // The lists behind it: a worker adds, only the head renames and deletes.
        $head = User::factory()->create();
        $head->assignRole('MOS');
        foreach (['/utilities', '/utility-providers', '/equipment-types'] as $path) {
            $this->assertFalse($this->allows($manager, 'Maintenance', 'GET', $path), "manager: $path");
            $this->assertTrue($this->allows($head, 'Maintenance', 'POST', $path), "head adds: $path");
            $this->assertTrue($this->allowsWith($mos, 'POST', $path, ['header' => ['X-Store-Id' => '03795-00001']]), "worker adds: $path");
        }
        foreach (['/utilities/gas', '/utility-providers/3', '/equipment-types/3', '/equipment-groups/3'] as $path) {
            foreach (['PATCH', 'DELETE'] as $method) {
                $this->assertTrue($this->allows($head, 'Maintenance', $method, $path), "head: $method $path");
                $this->assertFalse($this->allows($mos, 'Maintenance', $method, $path), "worker: $method $path");
                $this->assertFalse($this->allows($manager, 'Maintenance', $method, $path), "manager: $method $path");
            }
        }
    }

    private function userWithStoreRole(string $role, Store $store): User
    {
        $user = User::factory()->create();
        $user->storeRoles()->attach(Role::findByName($role)->id, ['store_id' => $store->id, 'is_active' => true]);

        return $user;
    }

    /**
     * A request (Maintenance unless said otherwise) with the store context as
     * the middleware sends it: any of path / query / body / header.
     */
    private function allowsWith(Model $actor, string $method, string $path, array $context, string $service = 'Maintenance'): bool
    {
        [$authorized] = app(AuthorizationResolver::class)->check(
            $service, $method, $path, null, [], [], [],
            $context + ['path' => [], 'query' => [], 'body' => [], 'header' => []],
            $actor
        );

        return $authorized;
    }

    private function allows(Model $actor, string $service, string $method, string $path, array $pathParams = []): bool
    {
        [$authorized] = app(AuthorizationResolver::class)->check(
            $service, $method, $path, null, [], [], [],
            ['path' => $pathParams, 'query' => [], 'body' => [], 'header' => []],
            $actor
        );

        return $authorized;
    }

    public function test_paystubs_are_for_the_stores_own_manager(): void
    {
        $manager = $this->userWithStoreRole('Store Manager', $this->storeA);
        $worker = $this->userWithStoreRole('Dough and Sauce', $this->storeA);

        foreach (['', '/zip', '/7/pdf'] as $path) {
            $this->assertTrue($this->allows($manager, 'Hiring', 'GET', '/v1/stores/03795-00001/paystubs'.$path, ['storeId' => '03795-00001']));
            $this->assertFalse($this->allows($manager, 'Hiring', 'GET', '/v1/stores/03795-00002/paystubs'.$path, ['storeId' => '03795-00002']));
            // `reports view` alone never opens pay.
            $this->assertFalse($this->allows($worker, 'Hiring', 'GET', '/v1/stores/03795-00001/paystubs'.$path, ['storeId' => '03795-00001']));
        }
    }
}
