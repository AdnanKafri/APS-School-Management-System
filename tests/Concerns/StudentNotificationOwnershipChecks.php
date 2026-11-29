<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait StudentNotificationOwnershipChecks
{
    private function notificationReadFixture()
    {
        $student = $this->studentUiFixture();
        Schema::table('notifications', function ($t) { $t->integer('view')->nullable(); });
        foreach ([41,42] as $owner) {
            DB::table('notifications')->insert(['id'=>$owner,'student_id'=>$owner,'view'=>0,
                'created_at'=>'2026-10-01 09:00:00','updated_at'=>'2026-10-01 09:00:00']);
        }
        return $student;
    }

    public function test_notification_ownership_own_read_preserves_response_and_other_rows()
    {
        $this->actingAs($this->notificationReadFixture());
        $other = DB::table('notifications')->where('id',42)->first();
        $this->assertSame('1',$this->get('/SMARMANger/dashboard/student/read_notification/41')->assertOk()->getContent());
        $this->assertEquals(1,DB::table('notifications')->where('id',41)->value('view'));
        $this->assertEquals('2026-10-01 09:00:00',DB::table('notifications')->where('id',41)->value('created_at'));
        $this->assertEquals($other,DB::table('notifications')->where('id',42)->first());
        $again = DB::table('notifications')->orderBy('id')->get()->toJson();
        $this->assertSame('1',$this->get('/SMARMANger/dashboard/student/read_notification/41')->assertOk()->getContent());
        $this->assertSame($again,DB::table('notifications')->orderBy('id')->get()->toJson());
    }

    public function test_notification_ownership_other_missing_and_malformed_are_uniform_not_found_without_writes()
    {
        $this->actingAs($this->notificationReadFixture());
        config(['app.debug'=>false]);
        $before = DB::table('notifications')->orderBy('id')->get()->toJson();
        foreach (['42','999999','abc','41junk','-41','0','1.5','999999999999999999999999'] as $id) {
            $this->getJson('/SMARMANger/dashboard/student/read_notification/'.$id)->assertNotFound();
            $this->assertSame($before,DB::table('notifications')->orderBy('id')->get()->toJson());
        }
    }

    public function test_notification_ownership_guests_and_other_roles_cannot_update()
    {
        $this->notificationReadFixture();
        Auth::logout();
        $before = DB::table('notifications')->orderBy('id')->get()->toJson();
        $this->get('/SMARMANger/dashboard/student/read_notification/41')->assertRedirect();
        foreach ([$this->teacher,$this->admin] as $actor) {
            $this->actingAs($actor);
            $this->get('/SMARMANger/dashboard/student/read_notification/41')->assertRedirect();
        }
        $this->assertSame($before,DB::table('notifications')->orderBy('id')->get()->toJson());
    }
}
