<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;

trait StudentNotificationIndexChecks
{
    public function test_p1_real_shell_index_equivalence_all_visibility_states_and_student_isolation()
    {
        $student = $this->studentUiFixture();
        Schema::table('messages', function ($t) {
            $t->integer('student_id')->nullable(); $t->integer('year_id')->nullable(); $t->integer('admin_id')->nullable();
        });
        Schema::table('notifications', function ($t) { $t->integer('view')->nullable(); });
        if (DB::getDriverName() === 'mysql') {
            if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D', DB::connection()->getDatabaseName())) {
                throw new \RuntimeException('Notification fixture requires a disposable database.');
            }
            // The generic legacy test scaffold uses TEXT; match the inspected school INT types here only.
            DB::statement('ALTER TABLE notifications MODIFY student_id INT NULL, MODIFY type INT NULL');
        }
        Schema::create('report_card_details', function ($t) {
            $t->increments('id'); $t->integer('year_id'); $t->integer('class_id');
        });
        if (!Schema::hasTable('teacher_events')) {
            Schema::create('teacher_events', function ($t) {
                $t->increments('id'); $t->integer('room_id'); $t->integer('teacher_id')->nullable();
            });
        }
        View::composer('students.layouts.app4', function ($view) {
            $view->setPath(resource_path('views/students/layouts/app4.blade.php'));
        });
        for ($n=1; $n<=160; ++$n) {
            DB::table('notifications')->insert([
                'student_id'=>$n%11===0 ? 42 : 41, 'type'=>[null,2,3,7,9][$n%5],
                'title'=>'P1 notification '.$n, 'body'=>'P1 synthetic body', 'view'=>[0,1,null,2][$n%4],
            ]);
        }
        $snapshot = DB::table('notifications')->orderBy('id')->get()->toJson();
        $before = [];
        foreach ([false,true] as $indexed) {
            if ($indexed) {
                if (DB::getDriverName() === 'mysql') {
                    require_once database_path('migrations/2026_11_26_000002_add_student_notification_read_indexes.php');
                    (new \AddStudentNotificationReadIndexes())->up();
                } else {
                    Schema::table('notifications', function ($t) {
                        $t->index(['student_id','view'], 'notifications_student_view_idx');
                        $t->index(['student_id','id'], 'notifications_student_id_idx');
                    });
                }
            }
            foreach ([false,true] as $restricted) {
                $this->webRestriction($restricted);
                foreach ([false,true] as $global) {
                    config(['student_results.student_pages_enabled'=>$global]);
                    $this->actingAs($student);
                    DB::enableQueryLog(); DB::flushQueryLog();
                    $r = $this->get('/SMARMANger/dashboard/student/room/main_quizes/132/41')->assertOk();
                    $reads = collect(DB::getQueryLog())->filter(function ($q) {
                        return preg_match('/from ["`]notifications["`]/', $q['query']);
                    })->values();
                    $this->assertCount(2, $reads);
                    $feed = DB::select($reads[0]['query'], $reads[0]['bindings']);
                    $count = DB::select($reads[1]['query'], $reads[1]['bindings']);
                    $actual = [json_encode($feed),json_encode($count)];
                    $key = (int)$restricted.'/'.(int)$global;
                    if (!$indexed) $before[$key]=$actual;
                    $this->assertSame($before[$key], $actual);
                    $expected = DB::table('notifications')->where('student_id',41)
                        ->when(!$global || $restricted, function ($q) {
                            $q->where(function ($q) { $q->whereNull('type')->orWhereNotIn('type',[3,7,9]); });
                        })->orderByDesc('id')->limit(100)->pluck('id')->all();
                    $this->assertEquals($expected, array_column($feed,'id'));
                    $unread = DB::table('notifications')->where('student_id',41)->where('view',0)->count();
                    $this->assertSame($unread,(int)array_values((array)$count[0])[0]);
                    // The legacy dropdown is Blade-commented, but both shell queries still execute.
                    $this->assertSame(!$global || $restricted, strpos($reads[0]['query'],'not in') !== false);
                    foreach ($feed as $row) $this->assertEquals(41,$row->student_id);
                    $this->assertSame($snapshot, DB::table('notifications')->orderBy('id')->get()->toJson());
                    $this->get('/SMARMANger/dashboard/student')->assertOk();
                }
            }
        }
    }
}
