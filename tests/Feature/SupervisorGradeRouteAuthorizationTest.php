<?php

namespace Tests\Feature;

use App\Services\StudentGradeRestrictionService;
use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class SupervisorGradeRouteAuthorizationTest extends TestCase
{
    public function createApplication()
    {
        if (!getenv('ALADHAM_GRADE_VISIBILITY_DB')) return parent::createApplication();
        $name = getenv('ALADHAM_GRADE_VISIBILITY_DB');
        $root = getenv('ALADHAM_TEST_STORAGE');
        $identity = json_decode(file_get_contents($root.'/visibility-identity.json'), true);
        if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D', $name)
            || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D', basename($root))
            || ($identity['database'] ?? '') !== $name || realpath($identity['project'] ?? '') !== realpath(getcwd())) {
            throw new \RuntimeException('Invalid disposable Supervisor fixture.');
        }
        $app = require getcwd().'/bootstrap/app.php';
        $app->useStoragePath($root);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (DB::getDriverName() !== 'mysql' || DB::selectOne('SELECT DATABASE() AS db')->db !== $name
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)) {
            throw new \RuntimeException('Disposable database mismatch.');
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        } else {
            $this->assertSame(getenv('ALADHAM_GRADE_VISIBILITY_DB'), DB::connection()->getDatabaseName());
            Schema::disableForeignKeyConstraints();
            foreach (DB::select('SHOW TABLES') as $table) Schema::drop(array_values((array) $table)[0]);
            Schema::enableForeignKeyConstraints();
        }
        config(['app.debug'=>false, 'student_results.student_pages_enabled'=>true]);
        foreach (json_decode(file_get_contents(__DIR__.'/../Fixtures/gradebook-schema.json'), true) as $table => $columns) {
            Schema::create($table, function ($t) use ($columns, $table) {
                foreach ($columns as $column) {
                    if ($column['name'] === 'id') {
                        if ($table === 'users') $t->bigIncrements('id'); else $t->integer('id', true);
                    } elseif (preg_match('/^(tiny|small|medium|big)?int/', $column['type'])) $t->integer($column['name'])->nullable();
                    else $t->text($column['name'])->nullable();
                }
            });
        }
        Schema::create('supervisors', function ($t) {
            $t->increments('id'); foreach (['first_name','last_name','image','email'] as $field) $t->text($field)->nullable();
        });
        Schema::create('supervisor_class_lesson', function ($t) {
            $t->increments('id'); foreach (['supervisor_id','class_id','room_id','lesson_id'] as $field) $t->integer($field);
        });
        Schema::create('lectures', function ($t) {
            $t->increments('id'); foreach (['room_id','lesson_id','class_id','term_id','key','active'] as $field) $t->integer($field);
            $t->text('name')->nullable(); $t->dateTime('start_date')->nullable();
        });
        Schema::create('other', function ($t) { $t->increments('id'); $t->text('logo'); });
        Schema::create('messages', function ($t) { $t->increments('id'); $t->integer('student_id')->nullable(); $t->integer('view')->nullable(); });
        DB::table('other')->insert(['logo'=>'fixture.png']);
        DB::table('years')->insert(['id'=>6,'name'=>'2026/2027','current_year'=>1]);
        DB::table('term_years')->insert(['id'=>20,'year_id'=>6,'term'=>'Fixture term','current_term'=>1,'type'=>1]);
        DB::table('classes')->insert(['id'=>2,'name'=>'Fixture class']);
        DB::table('teachers')->insert(['id'=>166,'first_name'=>'Fixture','last_name'=>'Teacher']);
        foreach ([132,133] as $room) DB::table('rooms')->insert(['id'=>$room,'class_id'=>2,'year_id'=>6,'name'=>'Section '.$room]);
        foreach ([409,410] as $lesson) DB::table('lessons')->insert(['id'=>$lesson,'class_id'=>2,'name'=>'Subject '.$lesson]);
        foreach ([11,12] as $id) DB::table('supervisors')->insert(['id'=>$id,'first_name'=>'Supervisor','last_name'=>(string) $id]);
        DB::table('supervisor_class_lesson')->insert(['supervisor_id'=>11,'class_id'=>2,'room_id'=>132,'lesson_id'=>409]);
        foreach ([41=>132,42=>133] as $student=>$room) {
            DB::table('students')->insert(['id'=>$student,'first_name'=>'Student '.$student,'last_name'=>'Fixture','lifecycle_status'=>'active']);
            DB::table('room_student')->insert(['student_id'=>$student,'room_id'=>$room,'year_id'=>6]);
            DB::table('students_marks')->insert(['id'=>$student,'student_id'=>$student,'room_id'=>$room,'year_id'=>6,
                'mark'=>json_encode([409=>['oral'=>$student === 41 ? 817.25 : 941.125,'homework'=>0,'activities'=>0,'quize'=>0,'exam'=>0]]),
                'mark2'=>json_encode([409=>['oral'=>0,'homework'=>0,'activities'=>0,'quize'=>0,'exam'=>0]]),
                'result1'=>'{"409":{"term1_quizes":0,"term1_exam":0,"term1_result":0}}',
                'result2'=>'{"409":{"term2_quizes":0,"term2_exam":0,"term2_result":0}}', 'result'=>'{"409":{"year_result":0}}',
                'term_result'=>'{"term1":0,"term2":0}', 'year_result'=>0]);
        }
        foreach ([501=>132,502=>133] as $lecture=>$room) {
            DB::table('lectures')->insert(['id'=>$lecture,'room_id'=>$room,'lesson_id'=>409,'class_id'=>2,'term_id'=>20,'key'=>0,'active'=>0,'name'=>'Lecture '.$lecture]);
            DB::table('lesson_teacher_room_term_exam')->insert(['id'=>$lecture,'room_id'=>$room,'lesson_id'=>409,'class_id'=>2,'term_id'=>20,'lecture_id'=>$lecture,
                'type'=>5,'namehomework'=>'Homework '.$lecture,'name_exam'=>'Exam '.$lecture,'name_quize'=>'Quiz '.$lecture]);
            DB::table('exam_result')->insert(['id'=>$lecture,'exam_id'=>$lecture,'room_id'=>$room,'lesson_id'=>409,'user_id'=>$room === 132 ? 41 : 42,'result'=>$room === 132 ? 817.25 : 941.125,'type'=>5]);
        }
        require_once database_path('migrations/2026_11_26_000001_create_student_grade_visibility_foundation.php');
        (new \CreateStudentGradeVisibilityFoundation())->up();
    }

    private function actor($type, $supervisor = null)
    {
        $id = DB::table('users')->insertGetId(['type'=>(string) $type,'name'=>'Fixture actor','supervisor_id'=>$supervisor,'student_id'=>$type === 0 ? 41 : null]);
        return User::findOrFail($id);
    }

    private function orphanPaths($room = 132, $lesson = 409)
    {
        $prefix = '/dashboard/edu_supervisor/';
        return array_map(function ($path) use ($prefix) { return $prefix.$path; }, [
            'classes/11', 'subjects/'.$room, "subjects/lectures/$lesson/$room", "lecture_details/$lesson/$room/501",
            "lesson/homeworke/$room/$lesson", "homeworke,/marks/$room/$lesson/501", "lesson/quize/$room/$lesson",
            "quize/marks/$room/$lesson", "lesson/quize1/$room/$lesson", "exam/marks/$room/$lesson/501",
            "lesson/exams/$room/$lesson", "lesson/total/marks/$room/$lesson",
        ]);
    }

    private function assertDeniedBeforeAcademicReads($path, $status, $json = false)
    {
        $composed = false;
        View::composer('supervisors.*', function () use (&$composed) { $composed = true; });
        DB::enableQueryLog(); DB::flushQueryLog();
        $response = ($json ? $this->getJson($path) : $this->get($path))->assertStatus($status);
        if ($status === 302) $response->assertRedirect('/SMARMANger');
        $this->assertFalse($composed, $path);
        $response->assertDontSee('817.25')->assertDontSee('941.125');
        foreach (DB::getQueryLog() as $query) {
            $this->assertSame(0, preg_match('/(?:from|join)\s+[`"]?(?:students(?:_marks)?|exam_result2?|student_lesson_teacher_room_term_exam|report_cards)[`"]?\b/i', $query['query']), $path);
        }
        DB::disableQueryLog();
    }

    public function test_supervisor_orphans_reject_guests_and_every_other_school_role_before_data_access()
    {
        foreach ([null,0,1,2,4,5,6,7,8] as $type) {
            Auth::logout();
            if ($type !== null) $this->actingAs($this->actor($type, 11));
            foreach ($this->orphanPaths() as $path) $this->assertDeniedBeforeAcademicReads($path, 302);
        }
    }

    public function test_supervisor_orphans_reject_restricted_students_under_both_global_states()
    {
        $student = $this->actor(0);
        $this->actingAs($this->actor(2));
        app(StudentGradeRestrictionService::class)->restrict(41, 0, (string) \Illuminate\Support\Str::uuid());
        $this->actingAs($student);
        foreach ([false,true] as $global) {
            config(['student_results.student_pages_enabled'=>$global]);
            foreach ($this->orphanPaths() as $path) $this->assertDeniedBeforeAcademicReads($path, 302);
        }
    }

    public function test_supervisor_responsibility_requires_exact_room_subject_and_linked_profile()
    {
        foreach ([null,999,12] as $profile) {
            $this->actingAs($this->actor(3, $profile));
            foreach (array_slice($this->orphanPaths(), 1) as $path) $this->assertDeniedBeforeAcademicReads($path, 403);
        }
        $this->actingAs($this->actor(3, 11));
        $this->assertDeniedBeforeAcademicReads('/dashboard/edu_supervisor/classes/12', 403);
        foreach ([[133,409],[132,410],[999,409]] as $context) {
            // The room-only subject index is legitimately accessible for assigned room 132.
            foreach (array_slice($this->orphanPaths(...$context), $context[1] === 410 ? 2 : 1) as $path) $this->assertDeniedBeforeAcademicReads($path, 403);
        }
        foreach (['lesson_rooms/book_details/409/133','StudentsRoomLesson/133/166/409','file_answers/501/409/133',
            'students_rooms/133','student_results/42'] as $path) {
            $this->assertDeniedBeforeAcademicReads('/SMARMANger/dashboard/supervisor/'.$path, 403);
        }
    }

    public function test_supervisor_nested_ids_and_broken_legacy_targets_deny_cleanly_before_grades()
    {
        $this->actingAs($this->actor(3, 11));
        foreach (['lecture_details/409/132/502','homeworke,/marks/132/409/502','exam/marks/132/409/502',
            'quize/marks/132/409','lesson/quize1/132/409'] as $path) {
            $this->assertDeniedBeforeAcademicReads('/dashboard/edu_supervisor/'.$path, 404);
        }
        // A corrupt class tuple must not grant subject responsibility.
        DB::table('supervisor_class_lesson')->update(['class_id'=>999]);
        $this->assertDeniedBeforeAcademicReads('/dashboard/edu_supervisor/lesson/total/marks/132/409', 403);
        DB::table('supervisor_class_lesson')->update(['class_id'=>2,'lesson_id'=>999]);
        $this->assertDeniedBeforeAcademicReads('/dashboard/edu_supervisor/subjects/132', 403);
    }

    public function test_supervisor_authorized_total_marks_render_real_layout_under_both_global_states()
    {
        $history = (array) DB::table('students_marks')->where('student_id',42)->first();
        unset($history['id']); $history['student_id'] = 41;
        DB::table('students_marks')->insert($history);
        $before = DB::table('students_marks')->orderBy('id')->get()->toJson();
        $this->actingAs($this->actor(2));
        app(StudentGradeRestrictionService::class)->restrict(41, 0, (string) \Illuminate\Support\Str::uuid());
        $this->actingAs($this->actor(3, 11));
        foreach ([false,true] as $global) {
            config(['student_results.student_pages_enabled'=>$global]);
            $this->get('/dashboard/edu_supervisor/lesson/total/marks/132/409')->assertOk()->assertSee('817.25')->assertDontSee('941.125');
        }
        $this->get('/SMARMANger/dashboard/supervisor/StudentsRoomLesson/132/166/409')
            ->assertOk()->assertSee('817.25')->assertDontSee('941.125');
        $this->get('/SMARMANger/dashboard/supervisor')->assertOk()->assertSee('Section 132')->assertDontSee('Section 133');
        // The legacy class reader's unqualified ORDER BY id is MariaDB-specific.
        // Its real positive render is covered by the disposable MariaDB runner.
        if (DB::getDriverName() === 'mysql') $this->get('/dashboard/edu_supervisor/classes/11')->assertOk();
        $this->get('/dashboard/edu_supervisor/subjects/132')->assertOk()->assertSee('Subject 409')->assertDontSee('Subject 410');
        $this->assertSame($before, DB::table('students_marks')->orderBy('id')->get()->toJson());
    }

    public function test_supervisor_authorized_assessment_readers_do_not_load_other_rooms_or_results()
    {
        $this->actingAs($this->actor(3, 11));
        foreach (['homeworke,/marks/132/409/501','exam/marks/132/409/501'] as $path) {
            $response = $this->get('/dashboard/edu_supervisor/'.$path)->assertOk()->assertSee('817.25')->assertDontSee('941.125');
            $this->assertSame([132], $response->viewData('students')->pluck('id')->all());
            foreach ($response->viewData('quize_result')->first()->student as $student) {
                $this->assertEquals([501], $student->exam_result->pluck('exam_id')->all());
            }
        }
        $response = $this->get('/dashboard/edu_supervisor/lesson/exams/132/409')->assertOk();
        $this->assertSame([501], $response->viewData('exam')->pluck('id')->all());
        $this->get('/dashboard/edu_supervisor/lesson/quize/132/409')->assertOk();
        $this->get('/dashboard/edu_supervisor/lesson/homeworke/132/409')->assertOk();
        $this->get('/dashboard/edu_supervisor/subjects/lectures/409/132')->assertOk();
        $response = $this->get('/dashboard/edu_supervisor/lecture_details/409/132/501')->assertOk();
        foreach (['book_details','quizes','exams','quizes1'] as $collection) {
            $this->assertNotContains(502, $response->viewData($collection)->pluck('id')->all());
        }
    }

    public function test_supervisor_json_and_route_inventory_keep_the_same_authorization_boundary()
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(function ($route) {
            return strpos($route->uri(), 'dashboard/edu_supervisor/') === 0;
        });
        $this->assertCount(12, $routes);
        foreach ($routes as $route) {
            $this->assertContains('rolesupervisor', $route->gatherMiddleware());
            $this->assertContains(\App\Http\Middleware\AuthorizeSupervisorAcademicContext::class, $route->gatherMiddleware());
        }
        foreach ([null,0,1,2,5] as $type) {
            Auth::logout();
            if ($type !== null) $this->actingAs($this->actor($type, 11));
            foreach ($this->orphanPaths() as $path) $this->assertDeniedBeforeAcademicReads($path, 302, true);
        }
        $this->actingAs($this->actor(3, 11));
        $this->assertDeniedBeforeAcademicReads('/dashboard/edu_supervisor/lesson/total/marks/133/409', 403, true);
        $this->getJson('/dashboard/edu_supervisor/lesson/total/marks/132/409')->assertOk()->assertSee('817.25');
    }

    public function test_g1_supervisor_grades_remain_authorized_under_both_database_global_states()
    {
        require_once database_path('migrations/2026_11_27_000001_create_student_grade_global_foundation.php');
        (new \CreateStudentGradeGlobalFoundation())->up();
        config(['student_results.global_control_mode'=>'legacy','student_results.student_pages_enabled'=>true]);
        $admin = $this->actor(2); $supervisor = $this->actor(3,11); $this->actingAs($admin);
        $service = app(\App\Services\GlobalGradeControl::class);
        $service->initializeFromCurrentConfig(true,(string)\Illuminate\Support\Str::uuid());
        config(['student_results.global_control_mode'=>'database']);
        foreach ([false,true] as $enabled) {
            $this->actingAs($admin);
            $service->setEnabled($enabled,$service->state()['revision'],(string)\Illuminate\Support\Str::uuid());
            $this->actingAs($supervisor);
            $this->get('/dashboard/edu_supervisor/lesson/total/marks/132/409')->assertOk()->assertSee('817.25')->assertDontSee('941.125');
            $this->get('/dashboard/edu_supervisor/lesson/total/marks/133/409')->assertForbidden()->assertDontSee('941.125');
        }
    }

    public function test_supervisor_legacy_full_student_report_keeps_assigned_room_access_only()
    {
        $this->actingAs($this->actor(2));
        app(StudentGradeRestrictionService::class)->restrict(41, 0, (string) \Illuminate\Support\Str::uuid());
        config(['student_results.student_pages_enabled'=>false]);
        $this->actingAs($this->actor(3, 11));
        $prefix = '/SMARMANger/dashboard/supervisor/';
        $this->get($prefix.'students_rooms/132')->assertOk()->assertSee('Student 41')->assertDontSee('Student 42');
        $report = $this->get($prefix.'student_results/41')->assertOk()->assertSee('Subject 409')->assertDontSee('941.125');
        $this->assertEquals(41, $report->viewData('student')->id);
        $this->assertStringContainsString('817.25', $report->viewData('student_mark')->mark);
        $this->assertDeniedBeforeAcademicReads($prefix.'student_results/42', 403);
        $this->assertDeniedBeforeAcademicReads($prefix.'student_results/999', 403);
        DB::table('room_student')->insert(['student_id'=>41,'room_id'=>133,'year_id'=>6]);
        $this->assertDeniedBeforeAcademicReads($prefix.'student_results/41', 403);
        DB::table('room_student')->where('student_id',41)->where('room_id',133)->delete();
        DB::table('years')->update(['current_year'=>0]);
        $this->assertDeniedBeforeAcademicReads($prefix.'student_results/41', 403);
    }
}
