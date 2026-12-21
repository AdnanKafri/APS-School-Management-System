<?php

namespace Tests\Concerns;

use App\{Classe, Lesson, Room};
use App\Services\Gradebook\ClassReport;
use App\Services\GradebookReadService;
use Illuminate\Support\Facades\DB;
use ZipArchive;

trait ClassGradebookReportChecks
{
    public function test_class_report_shares_validity_rules_but_ranks_available_points_by_both_methods()
    {
        config(['gradebook_reports.supplementary.2'=>[410]]);
        DB::table('lessons')->insert(['id'=>410,'class_id'=>2,'name'=>'Music','max_mark'=>100]);
        $math = $this->exam(2,['mark'=>300,'name'=>'Math quiz']);
        $repeat = $this->exam(2,['mark'=>100,'name'=>'Another quiz']);
        $art = $this->exam(1,['lesson_id'=>410,'mark'=>100,'name'=>'Exam']);
        $this->exam(1,['name'=>'Empty exam']);
        $this->result($math,270);
        $this->result($repeat,90);
        $this->result($art,70,['show_result'=>0]);
        $this->result($math,0,['user_id'=>42]);
        $this->result($repeat,null,['user_id'=>42,'status'=>0]);
        $this->result($art,101,['user_id'=>42]);
        $original = DB::table('exam_result2')->orderBy('id')->get()->toJson();

        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        $this->assertSame(4,$r['summary']['recorded']);
        $this->assertSame(1,$r['summary']['zeros']);
        $this->assertSame(1,$r['summary']['unpublished']);
        $this->assertSame(1,$r['summary']['rejected']);
        $this->assertSame(1,$r['summary']['empty']);
        $this->assertSame(1,$r['summary']['clarify']);
        $this->assertSame(2,$r['summary']['missing']);
        $this->assertSame(0,$r['summary']['ungraded']);
        $subjects = $r['breakdowns']['subject'];
        $this->assertSame(90.0,$subjects[409]['lists']['class'][0]['percent']);
        $this->assertSame(400.0,$subjects[409]['lists']['class'][0]['maximum']);
        $this->assertSame(0.0,$subjects[409]['lists'][132][1]['percent']);
        $this->assertSame(70.0,$subjects[410]['lists']['class'][0]['percent']);
        $this->assertCount(3,$r['sections'][132]['columns']);
        $this->assertSame([],$r['sections'][133]['columns']);
        $this->assertSame(86.0,$r['rankings']['all']['weighted']['class'][0]['percent']);
        $this->assertSame(80.0,$r['rankings']['all']['equal']['class'][0]['percent']);
        $this->assertSame(90.0,$r['rankings']['academic']['weighted']['class'][0]['percent']);
        $this->assertSame(90.0,$r['rankings']['academic']['equal'][132][0]['percent']);
        $this->assertSame(0.0,$r['rankings']['all']['weighted']['class'][1]['percent']);
        $this->assertSame(300.0,$r['rankings']['all']['weighted']['class'][1]['maximum']);
        $this->assertSame($original,DB::table('exam_result2')->orderBy('id')->get()->toJson());
    }

    public function test_class_report_uses_original_carried_zero_once_and_agrees_after_a_return()
    {
        $f = $this->historyFixture();
        $this->activateVisits();
        $this->actingAs($this->admin);
        $peer = $this->exam(2,['room_id'=>133,'name'=>'Peer quiz']);
        app(\App\Services\AssessmentEquivalenceService::class)->createdTogether([$f['exam']->id,$peer->id]);
        foreach ([133,132] as $to) {
            $this->visitMove($to);
            $r = app(ClassReport::class)->build(Classe::findOrFail(2));
            $read = app(GradebookReadService::class)->read(Room::findOrFail($to),Lesson::findOrFail(409),[41],[20]);
            $this->assertSame(1,$r['summary']['recorded']);
            $this->assertSame(1,$r['summary']['carried']);
            $this->assertSame(1,$r['breakdowns']['subject'][409]['lists'][$to][0]['scored']);
            $this->assertSame(0.0,array_values($r['breakdowns']['assessment'])[0]['lists'][$to][0]['percent']);
            $this->assertSame(0.0,$r['sections'][$to]['columns'][0]['cells'][41]['value']);
            $this->assertSame($f['result']->id,$r['sections'][$to]['columns'][0]['cells'][41]['original']);
            $this->assertSame('carried',$read['assessments']->first()['results'][41]['state']);
        }
        $this->result($peer,3);
        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        $this->assertSame(0,$r['summary']['recorded']);
        $this->assertGreaterThan(0,$r['summary']['rejected']);
    }

    public function test_class_report_routes_and_xlsx_are_private_typed_and_full_class()
    {
        $url = '/SMT/admin/gradebook/reports/classes/2';
        $targets = ['section&room=132'=>1,'comparison'=>1,'stats'=>3,'rankings'=>11,
            'ranking&type=subject&item=409&room=class&limit=5'=>1,
            'ranking&type=assessment&item=all&room=each&limit=10'=>1,
            'ranking&type=overall&room=each&scope=all&method=equal&limit=3'=>1,
            'ranking&room=132&scope=academic&method=equal'=>1,'ranking&room=class&scope=all&method=weighted'=>1];
        foreach (array_keys($targets) as $query) $this->get($url.'/excel?report='.$query)->assertRedirect();
        foreach ([$url,$url.'/excel'] as $path) $this->get($path)->assertRedirect();
        $this->actingAs($this->teacher)->get($url)->assertRedirect();
        $this->get($url.'/excel')->assertRedirect();
        foreach (array_keys($targets) as $query) $this->get($url.'/excel?report='.$query)->assertRedirect();
        $this->actingAs($this->admin);
        $this->get('/SMT/admin/gradebook/reports/classes/99999')->assertNotFound();
        $this->get($url.'?term_id=999')->assertStatus(422);
        $this->get($url.'/excel?room=132')->assertStatus(422);
        DB::table('students')->where('id',41)->update(['first_name'=>'=1+1','last_name'=>'اختبار']);
        DB::table('rooms')->whereIn('id',[132,133])->update(['name'=>'شعبة [x] / 123456789012345678901234567890123456789']);
        $quiz = $this->exam(2);
        $this->result($quiz,0);
        $this->enroll(43);
        $this->result($quiz,0,['user_id'=>43]);
        $this->get($url)->assertOk()->assertSee(__('gradebook_report.ranking'))->assertSee('=1+1')
            ->assertSee('data-rank-data',false)->assertSee('data-stat-row',false)->assertDontSee('Undefined variable');
        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        foreach (['section&room=999','ranking&type=subject&room=class&item=999','ranking&type=assessment&room=class&item=all',
            'ranking&room=each&scope=academic&method=equal&limit=4','ranking&room=class&scope=all&method=bad','ranking','stats&room=132','invalid'] as $bad) {
            $this->get($url.'/excel?report='.$bad)->assertStatus(422);
        }
        foreach ($targets as $query=>$count) {
            $download = $this->get($url.'/excel?report='.$query)->assertOk();
            $file = $download->baseResponse->getFile()->getPathname();
            $archive = new ZipArchive;
            try {
                $this->assertTrue($archive->open($file,ZipArchive::CHECKCONS));
                $this->assertCount($count,simplexml_load_string($archive->getFromName('xl/workbook.xml'))->sheets->sheet);
                $this->assertStringContainsString('no-store',$download->headers->get('Cache-Control'));
            } finally {
                $archive->close();
                unlink($file);
            }
        }
        $this->assertSame([1,1,null],array_column($r['rankings']['all']['weighted']['class'],'rank'));
        $response = $this->get($url.'/excel')->assertOk()
            ->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path,ZipArchive::CHECKCONS));
            for ($i=0;$i<$zip->numFiles;$i++) $this->assertInstanceOf(\SimpleXMLElement::class,simplexml_load_string($zip->getFromIndex($i)));
            $book = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
            $this->assertCount(11,$book->sheets->sheet);
            $this->assertNotSame((string)$book->sheets->sheet[1]['name'],(string)$book->sheets->sheet[2]['name']);
            $this->assertLessThanOrEqual(31,mb_strlen((string)$book->sheets->sheet[1]['name']));
            $sheet = $zip->getFromName('xl/worksheets/sheet2.xml');
            $this->assertStringContainsString('rightToLeft="1"',$sheet);
            $this->assertStringContainsString('state="frozen"',$sheet);
            $this->assertStringContainsString('orientation="portrait"',$sheet);
            $this->assertStringContainsString('_xlnm.Print_Titles',$zip->getFromName('xl/workbook.xml'));
            $this->assertStringContainsString('t="inlineStr"><is><t xml:space="preserve">=1+1',$sheet);
            $this->assertStringNotContainsString('<f>',$sheet);
            $this->assertRegExp('/<c r="C[0-9]+" s="(?:3|10)"><v>0<\/v><\/c>/',$sheet);
            $this->assertRegExp('/<c r="C[0-9]+" s="(?:3|10)"\/>/',$sheet);
            $this->assertStringContainsString('ref="B3:B4"',$sheet);
            $this->assertStringContainsString('topLeftCell="C5"',$sheet);
            $this->assertStringContainsString('_xlnm.Print_Area',$zip->getFromName('xl/workbook.xml'));
            for ($n=8;$n<=11;$n++) {
                $this->assertStringContainsString(__('gradebook_report.ranking'),$zip->getFromName('xl/worksheets/sheet'.$n.'.xml'));
            }
        } finally {
            if ($zip->numFiles) $zip->close();
            unlink($path);
        }
    }

    public function test_class_report_independent_scopes_and_tied_cutoff_workbook()
    {
        $this->actingAs($this->admin);
        config(['gradebook_reports.supplementary.2'=>[]]);
        $this->activateContinuity();
        $quiz = $this->exam(2,['mark'=>100]);
        $peer = $this->exam(2,['mark'=>100,'room_id'=>133]);
        $this->exam(1,['room_id'=>133,'name'=>'Additional assessment']);
        app(\App\Services\AssessmentEquivalenceService::class)->createdTogether([$quiz->id,$peer->id]);
        foreach ([43,44,45] as $id) $this->enroll($id);
        $this->enroll(46,133);
        foreach ([41=>100,42=>100,43=>80,44=>80,45=>20] as $id=>$mark) {
            $this->result($quiz,$mark,['user_id'=>$id]);
        }
        $this->result($peer,10,['user_id'=>46]);
        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        $assessment = array_values($r['breakdowns']['assessment'])[0];
        $this->assertSame([1,1,3,3,5,6],array_column($assessment['lists']['class'],'rank'));
        $this->assertSame(1,$assessment['lists'][133][0]['rank']);
        foreach ($r['rankings'] as $methods) foreach ($methods as $lists) {
            $this->assertSame(1,$lists[133][0]['rank']);
            $this->assertSame([1,1,3,3,5,6],array_column($lists['class'],'rank'));
        }
        $this->assertSame(1,$r['summary']['clarify']);
        $url = '/SMT/admin/gradebook/reports/classes/2/excel?report=ranking&type=assessment&room=each&limit=3&item=';
        $file = $this->get($url.array_key_first($r['breakdowns']['assessment']))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        try {
            $zip->open($file);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('orientation="portrait"',$xml);
            $this->assertStringContainsString('paperSize="9"',$xml);
            $this->assertStringContainsString('<brk id="8"',$xml);
            $this->assertSame(10,substr_count($xml,'<row '));
        } finally {
            $zip->close();
            unlink($file);
        }
    }

    public function test_class_report_no_sections_and_missing_current_term_are_safe()
    {
        $this->actingAs($this->admin);
        DB::table('classes')->insert(['id'=>99,'name'=>'Empty class']);
        $this->get('/SMT/admin/gradebook/reports/classes/99')->assertOk()->assertSee(__('gradebook_report.no_sections'));
        DB::table('term_years')->where('year_id',6)->update(['current_term'=>0]);
        $this->get('/SMT/admin/gradebook/reports/classes/2')->assertStatus(422);
    }

    public function test_class_report_keeps_legacy_raw_grades_and_excludes_ambiguous_activity_containers()
    {
        $legacy = DB::table('lesson_teacher_room_term_exam')->insertGetId([
            'class_id'=>2,'room_id'=>132,'lesson_id'=>409,'term_id'=>20,'namehomework'=>'Oral assessment',
        ]);
        DB::table('exam_result')->insert(['exam_id'=>$legacy,'user_id'=>41,'class_id'=>2,'room_id'=>132,
            'lesson_id'=>409,'term_id'=>20,'result'=>13,'status'=>1,'show_result'=>1]);
        $activity = $this->exam(1,['name'=>'Dynamic_Section_101']);
        $this->result($activity,50);
        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        $this->assertSame(2,$r['summary']['recorded']);
        $this->assertSame(['dynamic','lesson_assessment'],array_column($r['sections'][132]['columns'],'type'));
        $this->assertNull($r['sections'][132]['columns'][1]['maximum']);
        $this->assertSame(1,$r['rankings']['all']['weighted']['class'][0]['scored']);
        $this->assertSame(50.0,$r['rankings']['all']['weighted']['class'][0]['percent']);
        $this->exam(1,['name'=>'Dynamic_Section_101']);
        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        $this->assertSame(1,$r['summary']['recorded']);
        $this->assertNotEmpty($r['issues']);
        $this->assertNull($r['rankings']['all']['weighted']['class'][0]['rank']);
    }

    public function test_class_report_retains_the_approved_exclusions_with_an_older_config_cache()
    {
        config(['gradebook_reports'=>null]);
        $quiz = $this->exam(2);
        $this->result($quiz,50);
        $r = app(ClassReport::class)->build(Classe::findOrFail(2));
        $this->assertContains(409,$r['excluded']);
        $this->assertSame(50.0,$r['rankings']['all']['weighted']['class'][0]['percent']);
        $this->assertNull($r['rankings']['academic']['weighted']['class'][0]['percent']);
        $this->assertSame(1,$r['summary']['recorded']);
    }
}
