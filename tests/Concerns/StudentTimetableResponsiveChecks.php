<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait StudentTimetableResponsiveChecks
{
    public function test_student_timetable_one_dataset_preserves_days_periods_breaks_empty_cells_and_long_names()
    {
        $student = $this->studentUiFixture();
        if (!Schema::hasTable('about_us')) {
            Schema::create('about_us', function ($t) { $t->increments('id'); $t->integer('time_zone'); });
        }
        DB::table('about_us')->insert(['time_zone'=>1]);
        if (!Schema::hasTable('student_schedule_tracer')) {
            Schema::create('student_schedule_tracer', function ($t) {
                $t->increments('id'); $t->integer('user_id'); $t->integer('lecture_time_id'); $t->timestamps();
            });
        }
        for ($day=2; $day<=7; ++$day) DB::table('days')->insert(['id'=>$day,'name'=>'Day '.$day]);
        $longSubject = str_repeat('اللغة العربية وآدابها ',6);
        DB::table('lessons')->where('id',409)->update(['name'=>$longSubject]);
        DB::table('teachers')->where('id',166)->update(['first_name'=>str_repeat('عبداللطيف ',6)]);
        // Insert out of order to ensure chronological presentation is not insertion order.
        DB::table('lecture_times')->insert(['room_id'=>132,'type'=>1,'name'=>'Empty period',
            'start_time'=>'09:00:00','end_time'=>'09:40:00']);
        DB::table('lecture_times')->insert(['room_id'=>132,'type'=>2,'name'=>'استراحة',
            'start_time'=>'08:40:00','end_time'=>'09:00:00']);
        $snapshot = DB::table('lesson_room_teacher_lecture_time')->get()->toJson();
        $this->actingAs($student);
        $url = '/SMARMANger/dashboard/students/room/view_schedule/132/41/1';
        $response = $this->get($url)->assertOk()->assertViewIs('students.new_student_schedule')
            ->assertSee($longSubject)->assertSee('استراحة')->assertSee('student-timetable.css');
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        libxml_clear_errors(); libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//table[@id="dvContainer"]')->length);
        $this->assertSame(7,$xpath->query('//tbody/tr')->length);
        $this->assertSame(21,$xpath->query('//tbody/tr/td')->length);
        $this->assertSame(21,$xpath->query('//div[@class="sp-timetable-period"]')->length);
        $labels = $xpath->query('//tbody/tr[1]/td/div/span[1]');
        $this->assertSame(['Period','استراحة','Empty period'],array_map(function ($n) { return trim($n->textContent); },iterator_to_array($labels)));
        $this->assertSame($snapshot,DB::table('lesson_room_teacher_lecture_time')->get()->toJson());
        DB::table('lesson_room_teacher_lecture_time')->delete();
        $this->get($url)->assertOk()->assertDontSee($longSubject)->assertSee('استراحة');
    }
}
