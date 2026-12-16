<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateLessonCreationBatches extends Migration
{
    public function up()
    {
        Schema::table('lectures', function (Blueprint $table) {
            $table->index(['year_id', 'term_id', 'teacher_id', 'lesson_id', 'room_id', 'lecture_time'], 'lectures_creation_context');
        });
        Schema::create('lesson_creation_batches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->integer('teacher_id');
            $table->uuid('operation_id');
            $table->char('payload_hash', 64);
            foreach (['year_id', 'term_id', 'class_id', 'lesson_id', 'source_room_id'] as $field) {
                $table->integer($field);
            }
            $table->timestamp('created_at');
            $table->unique(['teacher_id', 'operation_id'], 'lesson_creation_request_unique');
        });
        Schema::create('lesson_creation_members', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('batch_id');
            $table->integer('room_id');
            $table->integer('lecture_id')->nullable()->unique();
            $table->primary(['batch_id', 'room_id']);
            $table->foreign('batch_id')->references('id')->on('lesson_creation_batches')->onDelete('restrict');
            $table->foreign('lecture_id')->references('id')->on('lectures')->onDelete('set null');
        });
    }

    public function down()
    {
        if (DB::table('lesson_creation_batches')->exists() || DB::table('lesson_creation_members')->exists()) {
            throw new RuntimeException('Keep lesson creation provenance; disable the feature instead.');
        }
        Schema::drop('lesson_creation_members');
        Schema::drop('lesson_creation_batches');
        Schema::table('lectures', function (Blueprint $table) {
            $table->dropIndex('lectures_creation_context');
        });
    }
}
