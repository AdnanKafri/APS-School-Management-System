<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateLessonContentOperations extends Migration
{
    public function up()
    {
        Schema::create('lesson_content_operations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->integer('teacher_id');
            $table->integer('actor_id');
            $table->integer('source_id');
            $table->uuid('operation_id');
            $table->char('input_hash', 64);
            $table->char('review_hash', 64);
            $table->string('state', 16);
            $table->unsignedBigInteger('expires_unix');
            $table->unsignedBigInteger('retained_bytes');
            $table->longText('plan');
            $table->longText('payload');
            $table->longText('result')->nullable();
            $table->timestamps();
            $table->unique(['teacher_id','operation_id'], 'lc_operation_teacher_uuid');
            $table->index(['retained_bytes','expires_unix'], 'lc_operation_retention');
        });
    }

    public function down()
    {
        if (DB::table('lesson_content_operations')->exists()) {
            throw new RuntimeException('Preserve publication and storage receipts; disable bulk publishing instead.');
        }
        Schema::drop('lesson_content_operations');
    }
}
