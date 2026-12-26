<?php

namespace Tests\Feature;

use App\Jobs\SendLessonContentNotification;
use App\Lecture;
use App\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class MultiSectionLessonCreationTest extends TestCase
{
    const STORE = '/SMARMANger/teachers2/teacher_lessons/store';
    const PAGE = '/SMARMANger/dashboard/teacher/lessons/lectures/406/166/130';
    const MIGRATION = 'database/migrations/2026_12_05_000001_create_lesson_creation_batches.php';

    private $teacher;

    public function createApplication()
    {
        if (!getenv('ALADHAM_LESSON_BATCH_TEST_DB')) return parent::createApplication();
        return require __DIR__.'/../Integration/lesson-batch-bootstrap.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        } else {
            $this->assertSame(getenv('ALADHAM_LESSON_BATCH_TEST_DB'), DB::connection()->getDatabaseName());
            Schema::disableForeignKeyConstraints();
            foreach (DB::select('SHOW TABLES') as $table) Schema::drop(array_values((array) $table)[0]);
            Schema::enableForeignKeyConstraints();
        }
        config(['multi_section_lessons.enabled' => true, 'school_auth.enabled' => false, 'app.debug' => false]);
        app()->setLocale('ar');
        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', 'Asia/Damascus'));
        Bus::fake([SendLessonContentNotification::class]);
        $columns = [
            'years' => ['name:s','current_year'], 'term_years' => ['name:s','year_id','current_term','type'],
            'classes' => ['name:s'], 'rooms' => ['name:s','class_id','year_id'],
            'lessons' => ['name:s','class_id','base_subject_id'],
            'teachers' => ['first_name:s','last_name:s','active'],
            'users' => ['name:s','email:s','type:s','teacher_id','student_id','password:s','complaint_officer_active'],
            'students' => ['first_name:s','last_name:s','lifecycle_status:s'],
            'room_student' => ['room_id','student_id','year_id'],
            'student_academic_placements' => ['student_id','year_id','room_id','class_id','status:s','effective_from:d','effective_to:d'],
            'student_transfer_histories' => ['student_id','year_id'], 'student_details' => ['student_id'],
            'teacher_room_lesson' => ['teacher_id','room_id','lesson_id','class_id','year_id'],
            'days' => ['name:s'], 'lecture_times' => ['room_id','type','start_time:s','end_time:s'],
            'lesson_room_teacher_lecture_time' => ['teacher_id','room_id','lesson_id','day_id','lecture_time_id','year_id','term_id'],
            'messages' => ['teacher_id','student_id','type','view'], 'objections' => ['teacher_id','view'],
            'notifications' => ['user_id','student_id','room_id','lesson_id','lecture_id','term_id','type','title:s','body:s'],
            'school_data' => [], 'other' => [],
            'lesson_teacher_room_term_exam' => ['lecture_id','room_id','lesson_id','term_id','type'],
        ];
        foreach ($columns as $name => $fields) {
            Schema::create($name, function (Blueprint $t) use ($fields) {
                $t->increments('id');
                foreach ($fields as $field) {
                    [$col, $kind] = array_pad(explode(':', $field), 2, null);
                    if ($kind === 's') $t->string($col)->nullable();
                    elseif ($kind === 'd') $t->dateTime($col)->nullable();
                    else $t->integer($col)->nullable();
                }
                $t->timestamps();
            });
        }
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(file_get_contents(getenv('ALADHAM_TEST_STORAGE').'/lectures-ddl.sql'));
        } else {
            Schema::create('lectures', function (Blueprint $t) {
                $t->increments('id');
                foreach (['class_id','lesson_id','room_id','teacher_id','year_id','term_id'] as $field) $t->integer($field)->nullable();
                $t->integer('active')->default(0); $t->integer('key')->default(0);
                $t->string('name', 191)->nullable(); $t->string('lecture_time')->nullable(); $t->timestamps();
            });
        }
        $this->assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]));
        DB::table('years')->insert([['id'=>5,'current_year'=>0],['id'=>6,'current_year'=>1]]);
        DB::table('term_years')->insert([['id'=>17,'year_id'=>5,'current_term'=>1],['id'=>20,'year_id'=>6,'current_term'=>1]]);
        DB::table('teachers')->insert(['id'=>166,'active'=>0,'first_name'=>'Fixture']);
        DB::table('classes')->insert([['id'=>1,'name'=>'Grade 1'],['id'=>2,'name'=>'Grade 2']]);
        foreach ([130=>[1,6], 131=>[1,6], 132=>[1,6], 134=>[2,6], 135=>[1,5], 136=>[1,6]] as $id => $pair) {
            DB::table('rooms')->insert(['id'=>$id,'name'=>'Section '.$id,'class_id'=>$pair[0],'year_id'=>$pair[1]]);
            DB::table('lecture_times')->insert(['id'=>$id,'room_id'=>$id,'type'=>1,'start_time'=>'08:00:00','end_time'=>'09:00:00']);
        }
        DB::table('days')->insert(['id'=>1,'name'=>'Day']);
        foreach ([406=>1,407=>1,408=>2] as $id=>$class) DB::table('lessons')->insert(['id'=>$id,'name'=>'Subject '.$id,'class_id'=>$class,'base_subject_id'=>9]);
        foreach ([[130,406,6,20],[130,406,6,20],[131,406,6,20],[132,407,6,20],[134,408,6,20],[135,406,5,17]] as $x) {
            DB::table('lesson_room_teacher_lecture_time')->insert(['teacher_id'=>166,'room_id'=>$x[0],'lesson_id'=>$x[1],
                'year_id'=>$x[2],'term_id'=>$x[3],'lecture_time_id'=>$x[0],'day_id'=>1]);
        }
        DB::table('teacher_room_lesson')->insert(['teacher_id'=>166,'room_id'=>136,'lesson_id'=>406,'year_id'=>6,'class_id'=>1]);
        foreach ([51=>130,52=>131,53=>132] as $id=>$room) {
            DB::table('students')->insert(['id'=>$id,'lifecycle_status'=>'active']);
            DB::table('room_student')->insert(['student_id'=>$id,'room_id'=>$room,'year_id'=>6]);
            DB::table('student_academic_placements')->insert(['student_id'=>$id,'room_id'=>$room,'year_id'=>6,'class_id'=>1,
                'status'=>'active','effective_from'=>'2026-09-01 00:00:00']);
        }
        $id = DB::table('users')->insertGetId(['name'=>'Teacher','type'=>'1','teacher_id'=>166]);
        $this->teacher = User::findOrFail($id);
        $this->actingAs($this->teacher);
        View::composer('students.layouts.app4', fn ($view) => $view->setPath(__DIR__.'/../Fixtures/gradebook-layout.blade.php'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(array $changes = []): array
    {
        return $changes + ['name'=>'مقدمة  في الحاسوب','lecture_time'=>'2026-12-04','room_id'=>130,'lesson_id'=>406,
            'teacher_id'=>166,'class_id'=>1,'bulk_mode'=>'current','bulk_year'=>6,'bulk_term'=>20,
            'bulk_eligible'=>'130,131','bulk_operation_id'=>(string) Str::uuid()];
    }

    private function existing(int $room = 130, array $fields = []): int
    {
        return DB::table('lectures')->insertGetId($fields + ['room_id'=>$room,'year_id'=>6,'term_id'=>20,'class_id'=>1,
            'lesson_id'=>406,'teacher_id'=>166,'name'=>'مقدمة في الحاسوب','lecture_time'=>'2026-12-04']);
    }

    private function warning(array $payload, int $count): string
    {
        $response = $this->from(self::PAGE)->post(self::STORE, $payload)->assertRedirect(self::PAGE)
            ->assertSessionHas('lesson_batch_warning');
        $warning = session('lesson_batch_warning');
        $this->assertCount($count, $warning['matches']);
        return $warning['token'];
    }

    public function test_shared_timetable_does_not_share_lectures_or_content_links()
    {
        DB::table('teachers')->insert(['id'=>103,'active'=>0,'first_name'=>'Colleague']);
        $userId = DB::table('users')->insertGetId(['name'=>'Colleague','type'=>'1','teacher_id'=>103]);
        DB::table('lesson_room_teacher_lecture_time')->insert(['teacher_id'=>103,'room_id'=>130,
            'lesson_id'=>406,'year_id'=>6,'term_id'=>20,'lecture_time_id'=>130,'day_id'=>1]);
        $other = $this->existing(130,['teacher_id'=>103,'name'=>'Colleague lecture']);
        $this->get(self::PAGE)->assertOk()->assertSee('class="teacher-lessons-empty"',false)
            ->assertDontSee('Colleague lecture');
        $own = $this->existing(130,['name'=>'Own lecture']);
        $this->existing(130,['name'=>'Inactive lecture','active'=>1]);
        $this->get(str_replace('/166/', '/103/', self::PAGE))->assertOk()
            ->assertSee('Own lecture')->assertDontSee('Colleague lecture')->assertDontSee('Inactive lecture')
            ->assertSee("/book_details/406/166/130/$own",false)->assertSee("/teacher_rooms2/1/166/130/$own",false)
            ->assertDontSee("/book_details/406/166/130/$other",false)->assertDontSee("/teacher_rooms2/1/166/130/$other",false);
        $base = '/SMARMANger/teachers2/teacher_lessons/';
        $query = '?room_id=130&lesson_id=406&teacher_id=103';
        foreach (['search_lecture'.$query.'&search=lecture','search_lecturetime'.$query.'&date=2026-12-04'] as $path) {
            $this->getJson($base.$path)->assertOk()->assertJsonCount(1)->assertJsonFragment(['id'=>$own]);
        }
        $this->get("/SMARMANger/dashboard/teacher/lessons/book_details/406/166/130/$other")->assertStatus(403);
        $this->get("/SMARMANger/dashboard/teacher/lessons/book_details/406/103/130/$other")->assertStatus(403);
        $this->get("/SMARMANger/dashboard/teacher/teacher_rooms2/1/166/130/$other")->assertStatus(403);
        $this->assertSame($own,app(\App\Services\LessonContentAccess::class)->teacherLecture($own)->id);
        $this->actingAs(User::findOrFail($userId));
        $this->get(self::PAGE)->assertOk()->assertSee('Colleague lecture')->assertDontSee('Own lecture');
        $this->assertSame($other,app(\App\Services\LessonContentAccess::class)->teacherLecture($other)->id);
    }

    public function test_off_uses_existing_form_and_single_create_and_rejects_bulk_fields()
    {
        config(['multi_section_lessons.enabled'=>false]);
        $this->get(self::PAGE)->assertOk()->assertDontSee('data-lesson-batch', false);
        $this->post(self::STORE,$this->payload())->assertForbidden();
        $this->from(self::PAGE)->post(self::STORE,['name'=>'Legacy','lecture_time'=>'2027-01-10','room_id'=>130,
            'class_id'=>1,'lesson_id'=>406])->assertRedirect(self::PAGE);
        $this->assertSame(1, Lecture::count());
        $this->assertDatabaseCount('lesson_creation_batches',0);
    }

    public function test_eligible_rooms_and_one_room_current_create()
    {
        $this->get(self::PAGE)->assertOk()->assertSee('data-lesson-batch',false)->assertSee('Section 131')->assertDontSee('Section 132');
        DB::table('lesson_room_teacher_lecture_time')->where('room_id',131)->delete();
        $this->get(self::PAGE)->assertOk()->assertDontSee('value="selected"',false);
        $data = $this->payload(['lecture_time'=>'2027-01-10']);
        $this->post(self::STORE,$data)->assertRedirect(self::PAGE);
        $this->assertDatabaseHas('lectures',['room_id'=>130,'name'=>$data['name'],'lecture_time'=>'2027-01-10','active'=>0,'key'=>0]);
        $this->assertDatabaseCount('notifications',0);
        Bus::assertNotDispatched(SendLessonContentNotification::class);
    }

    public function test_selected_and_all_create_independent_lessons_and_scope_notifications()
    {
        $this->post(self::STORE,$this->payload(['bulk_mode'=>'selected','bulk_rooms'=>[131],'name'=>'Selected']))->assertRedirect(self::PAGE);
        $data = $this->payload(['bulk_mode'=>'all']);
        $this->post(self::STORE,$data)->assertRedirect(self::PAGE);
        $this->post(self::STORE,$data)->assertRedirect(self::PAGE);
        $this->assertDatabaseCount('lesson_creation_batches',2);
        $this->assertDatabaseCount('lesson_creation_members',3);
        $copies = Lecture::where('name',$data['name'])->orderBy('room_id')->get();
        $this->assertSame([130,131],$copies->pluck('room_id')->map(fn ($id)=>(int)$id)->all());
        $this->assertNotSame($copies[0]->id,$copies[1]->id);
        foreach ($copies as $copy) {
            $this->assertSame($data['lecture_time'],$copy->lecture_time);
            $this->assertSame([166,406,1,6,20],array_map('intval',[$copy->teacher_id,$copy->lesson_id,$copy->class_id,$copy->year_id,$copy->term_id]));
        }
        $this->assertDatabaseCount('notifications',3);
        $this->assertDatabaseHas('notifications',['room_id'=>130,'student_id'=>51,'lecture_id'=>$copies[0]->id,'term_id'=>20]);
        $this->assertDatabaseHas('notifications',['room_id'=>131,'student_id'=>52,'lecture_id'=>$copies[1]->id,'term_id'=>20]);
        $this->assertDatabaseMissing('notifications',['student_id'=>53]);
        Bus::assertDispatchedTimes(SendLessonContentNotification::class,2);
        $this->postJson(self::STORE,array_replace($data,['name'=>'Different']))->assertStatus(422)->assertJsonValidationErrors('bulk_operation_id');
        $this->assertDatabaseCount('lectures',3);
    }

    public function test_forgery_source_changes_and_stale_all_are_rejected_without_writes()
    {
        foreach ([132,134,135,136,999] as $room) {
            $this->postJson(self::STORE,$this->payload(['bulk_mode'=>'selected','bulk_rooms'=>[130,$room]]))->assertStatus(422);
        }
        $this->postJson(self::STORE,$this->payload(['teacher_id'=>999]))->assertForbidden();
        $this->postJson(self::STORE,$this->payload(['class_id'=>2]))->assertForbidden();
        DB::table('lesson_room_teacher_lecture_time')->where('room_id',131)->delete();
        $this->postJson(self::STORE,$this->payload(['bulk_mode'=>'all']))->assertStatus(422);
        DB::table('lesson_room_teacher_lecture_time')->where('room_id',130)->delete();
        $this->postJson(self::STORE,$this->payload())->assertStatus(422);
        $this->assertDatabaseCount('lectures',0);
        $this->assertDatabaseCount('lesson_creation_batches',0);
    }

    public function test_inactive_teacher_and_invalid_academic_context_fail_closed()
    {
        DB::table('teachers')->where('id',166)->update(['active'=>1]);
        $this->postJson(self::STORE,$this->payload())->assertForbidden();
        DB::table('teachers')->where('id',166)->update(['active'=>0]);
        $this->postJson(self::STORE,$this->payload(['bulk_term'=>17]))->assertStatus(422);
        $this->postJson(self::STORE,$this->payload(['bulk_year'=>5]))->assertStatus(422);
        DB::table('term_years')->insert(['id'=>21,'year_id'=>6,'current_term'=>1]);
        $this->postJson(self::STORE,$this->payload())->assertStatus(422);
        DB::table('years')->update(['current_year'=>0]);
        $this->postJson(self::STORE,$this->payload())->assertStatus(422);
        $this->assertDatabaseCount('lectures',0);
    }

    public function test_confirmation_detects_normalized_titles_and_new_matches_and_does_not_merge()
    {
        $original = $this->existing(130,['lecture_time'=>'2026-12-04 10:00:00']);
        $this->existing(131,['active'=>1]);
        $this->existing(131,['term_id'=>17]);
        $data = $this->payload(['bulk_mode'=>'selected','bulk_rooms'=>[130,131]]);
        $token = $this->warning($data,1);
        $this->get(self::PAGE)->assertOk()->assertSee('Section 130')->assertSee('data-batch-confirm',false);
        $this->assertDatabaseCount('lesson_creation_batches',0); // Cancel/review needs no mutation.
        $this->existing(131);
        $fresh = $this->warning($data + ['bulk_confirmation'=>$token],2);
        $this->assertNotSame($token,$fresh);
        $this->warning(array_replace($data,['bulk_rooms'=>[131],'bulk_confirmation'=>$fresh]),1);
        $this->warning(array_replace($data,['name'=>'مقدمة   في الحاسوب','bulk_confirmation'=>$fresh]),2);
        $this->warning($data + ['bulk_confirmation'=>'forged'],2);
        $this->post(self::STORE,$data + ['bulk_confirmation'=>$fresh])->assertRedirect(self::PAGE)->assertSessionHas('success');
        $this->post(self::STORE,$data + ['bulk_confirmation'=>$fresh])->assertRedirect(self::PAGE)->assertSessionHas('success');
        $this->assertDatabaseCount('lesson_creation_members',2);
        $this->assertDatabaseHas('lectures',['id'=>$original,'name'=>'مقدمة في الحاسوب','lecture_time'=>'2026-12-04 10:00:00']);
        $this->assertDatabaseCount('lectures',6);
        $again = array_replace($data,['bulk_operation_id'=>(string) Str::uuid()]);
        $againToken = $this->warning($again,4);
        $this->post(self::STORE,$again + ['bulk_confirmation'=>$againToken])->assertRedirect(self::PAGE)->assertSessionHas('success');
        $this->assertDatabaseCount('lectures',8);
    }

    public function test_single_section_confirmation_and_independent_edit_soft_delete()
    {
        $this->existing();
        $one = $this->payload();
        $token = $this->warning($one,1);
        $this->post(self::STORE,$one + ['bulk_confirmation'=>$token])->assertSessionHas('success');
        $batch = $this->payload(['name'=>'Independent','bulk_mode'=>'all','lecture_time'=>'2027-01-10']);
        $this->post(self::STORE,$batch)->assertSessionHas('success');
        $a = Lecture::where('name','Independent')->where('room_id',130)->firstOrFail();
        $b = Lecture::where('name','Independent')->where('room_id',131)->firstOrFail();
        $this->post('/SMARMANger/teachers2/teacher_lessons/update',['id'=>$a->id,'name'=>'Edited','lecture_time'=>'2027-01-11',
            'class_id'=>1,'room_id'=>130,'lesson_id'=>406])->assertRedirect();
        $this->post('/SMARMANger/dashboard/teacher/dalete_lecture',['question_id'=>$a->id])->assertRedirect();
        $this->assertDatabaseHas('lectures',['id'=>$a->id,'active'=>1,'name'=>'Edited']);
        $this->assertDatabaseHas('lectures',['id'=>$b->id,'active'=>0,'name'=>'Independent']);
        $this->assertDatabaseHas('lesson_creation_members',['lecture_id'=>$a->id,'room_id'=>130]);
    }

    public function test_expired_confirmation_and_changed_authorization_never_publish()
    {
        $this->existing();
        $data = $this->payload(['bulk_mode'=>'all']);
        $token = $this->warning($data,1);
        $expired = json_decode(Crypt::decryptString($token),true);
        $expired['expires'] = time()-1;
        $fresh = $this->warning($data + ['bulk_confirmation'=>Crypt::encryptString(json_encode($expired))],1);
        DB::table('lesson_room_teacher_lecture_time')->where('room_id',131)->delete();
        $this->postJson(self::STORE,$data + ['bulk_confirmation'=>$fresh])->assertStatus(422);
        $this->assertDatabaseCount('lesson_creation_batches',0);
        $this->assertDatabaseCount('lectures',1);
        Bus::assertNotDispatched(SendLessonContentNotification::class);
    }

    public function test_migration_registration_and_provenance_after_hard_delete()
    {
        $this->assertSame(0,Artisan::call('migrate',['--path'=>self::MIGRATION,'--force'=>true]));
        $this->assertDatabaseCount('migrations',1);
        $this->post(self::STORE,$this->payload(['lecture_time'=>'2027-01-10']))->assertSessionHas('success');
        $id = Lecture::firstOrFail()->id;
        DB::table('lectures')->where('id',$id)->delete();
        $this->assertDatabaseHas('lesson_creation_members',['room_id'=>130,'lecture_id'=>null]);
        $this->expectException(\RuntimeException::class);
        (new \CreateLessonCreationBatches())->down();
    }

    public function test_confirmation_and_modal_markup_are_rendered_for_disposable_browser_qa()
    {
        $plain = $this->get(self::PAGE)->assertOk()->assertSee('value="current" checked',false);
        $plain->assertSee('demo_1/showcontent_style.css',false)->assertSee('teacher-responsive.css',false);
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$plain->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);
        // A div inside this form would match the theme's login decorations.
        $this->assertSame(0,$xpath->query('//*[@id="confirm4"]//div')->length);
        $this->assertSame(0,$xpath->query('//*[@id="confirm4"]//footer')->length);
        $this->assertSame(3,$xpath->query('//*[@id="confirm4"]//label/input[@name="bulk_mode"]')->length);
        $this->existing(131);
        $this->warning($this->payload(['bulk_mode'=>'all']),1);
        $warning = $this->get(self::PAGE)->assertOk()->assertSee('data-batch-confirm',false);
        if (getenv('ALADHAM_LESSON_BATCH_CAPTURE') === '1') {
            $storage = getenv('ALADHAM_TEST_STORAGE');
            $this->assertNotFalse(realpath($storage));
            $this->assertSame(realpath($storage),realpath(storage_path()));
            file_put_contents($storage.'/lesson-batch-current.html',$plain->getContent());
            file_put_contents($storage.'/lesson-batch-warning.html',$warning->getContent());
            fwrite(STDOUT, "Lesson modal fixture: ".$storage.PHP_EOL);
        }
    }

    public function test_database_insert_failure_in_second_room_rolls_back_even_first_room_notices()
    {
        $trigger = DB::getDriverName()==='mysql'
            ? "CREATE TRIGGER reject_batch BEFORE INSERT ON lectures FOR EACH ROW BEGIN IF NEW.room_id = 131 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture failure'; END IF; END"
            : "CREATE TRIGGER reject_batch BEFORE INSERT ON lectures WHEN NEW.room_id = 131 BEGIN SELECT RAISE(ABORT, 'fixture failure'); END";
        DB::unprepared($trigger);
        $data = $this->payload(['bulk_mode'=>'all']);
        $this->from(self::PAGE)->post(self::STORE,$data)->assertRedirect(self::PAGE)->assertSessionHasErrors('bulk_mode');
        foreach (['lectures','lesson_creation_batches','lesson_creation_members','notifications'] as $table) $this->assertDatabaseCount($table,0);
        Bus::assertNotDispatched(SendLessonContentNotification::class);
        DB::unprepared('DROP TRIGGER reject_batch');
        $this->post(self::STORE,$data)->assertSessionHas('success');
        $this->assertDatabaseCount('lectures',2);
    }

    public function test_teacher_search_student_visibility_and_existing_content_parent()
    {
        $original = $this->existing(131,['name'=>'Existing']);
        DB::table('lesson_teacher_room_term_exam')->insert(['lecture_id'=>$original,'room_id'=>131,'lesson_id'=>406,'term_id'=>20,'type'=>4]);
        $this->post(self::STORE,$this->payload(['bulk_mode'=>'all','name'=>'Brand new']))->assertSessionHas('success');
        $this->getJson('/SMARMANger/teachers2/teacher_lessons/search_lecture?room_id=130&search=Brand')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.name','Brand new');
        $student = User::findOrFail(DB::table('users')->insertGetId(['name'=>'Student','type'=>'0','student_id'=>51]));
        $copy = Lecture::where('room_id',130)->where('name','Brand new')->firstOrFail();
        $other = Lecture::where('room_id',131)->where('name','Brand new')->firstOrFail();
        $this->actingAs($student)->get('/SMARMANger/dashboard/student/lesson/lectures/406/130/51')
            ->assertOk()->assertSee('Brand new')->assertDontSee('Existing');
        app(\App\Services\LessonContentAccess::class)->studentLecture($copy->id,406,51);
        try {
            app(\App\Services\LessonContentAccess::class)->studentLecture($other->id,406,51);
            $this->fail('Cross-section lecture was allowed.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->assertDatabaseCount('lesson_teacher_room_term_exam',1);
        $this->assertDatabaseHas('lesson_teacher_room_term_exam',['lecture_id'=>$original,'room_id'=>131]);
    }

    public function test_concurrent_mariadb_requests_create_one_batch()
    {
        if (DB::getDriverName() !== 'mysql') $this->markTestSkipped('Requires InnoDB concurrency.');
        $payload = $this->payload(['bulk_mode'=>'all','lecture_time'=>'2027-01-10']);
        $workers = [];
        DB::beginTransaction();
        DB::table('years')->where('id',6)->lockForUpdate()->first();
        try {
            for ($i=0; $i<2; $i++) {
                $proc = proc_open([PHP_BINARY,base_path('tests/Integration/lesson-batch-worker.php')],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,base_path());
                $this->assertIsResource($proc);
                fwrite($pipes[0],json_encode(['actor'=>$this->teacher->id,'payload'=>$payload])); fclose($pipes[0]);
                $workers[] = [$proc,$pipes];
            }
            foreach ($workers as [$proc,$pipes]) $this->assertSame("ready\n",str_replace("\r","",fgets($pipes[1])));
        } finally {
            DB::rollBack();
        }
        foreach ($workers as [$proc,$pipes]) {
            $this->assertSame(['count'=>2,'notices'=>[]],json_decode(stream_get_contents($pipes[1]),true));
            fclose($pipes[1]); fclose($pipes[2]); $this->assertSame(0,proc_close($proc));
        }
        $this->assertDatabaseCount('lectures',2);
        $this->assertDatabaseCount('lesson_creation_batches',1);
        $this->assertDatabaseCount('lesson_creation_members',2);
    }
}
