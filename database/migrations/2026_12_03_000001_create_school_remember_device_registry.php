<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateSchoolRememberDeviceRegistry extends Migration
{
    public function up()
    {
        foreach (['school_remember_devices','school_remember_spent_tokens'] as $name) {
            if (Schema::hasTable($name)) throw new RuntimeException('Remember registry already exists; inspect partial migration state.');
        }
        Schema::create('school_remember_devices', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('user_id');
            $t->char('selector',32)->unique();
            $t->char('token_hash',64);
            $t->char('security_hash',64);
            $t->string('role',8);
            $t->dateTime('issued_at');
            $t->dateTime('expires_at')->index();
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->index(['user_id','revoked_at']);
            $t->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
        try {
            Schema::create('school_remember_spent_tokens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('device_id');
                $t->char('token_hash',64);
                $t->dateTime('used_at')->index();
                $t->unique(['device_id','token_hash'], 'school_remember_spent_unique');
                $t->foreign('device_id')->references('id')->on('school_remember_devices')->onDelete('cascade');
            });
        } catch (\Throwable $e) {
            // Only compensate the empty table created by this invocation.
            if (!Schema::hasTable('school_remember_spent_tokens') && !DB::table('school_remember_devices')->exists()) {
                Schema::drop('school_remember_devices');
            }
            throw $e;
        }
    }

    public function down()
    {
        foreach (['school_remember_devices','school_remember_spent_tokens'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Populated authentication registry must be retained; disable the feature instead.');
            }
        }
        Schema::dropIfExists('school_remember_spent_tokens');
        Schema::dropIfExists('school_remember_devices');
    }
}
