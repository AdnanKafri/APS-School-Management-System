<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateStudentGradeVisibilityFoundation extends Migration
{
    private $tables = ['student_grade_visibility_operations', 'student_grade_visibility_restrictions', 'student_grade_visibility_events'];

    public function up()
    {
        if (!in_array(DB::getDriverName(), ['mysql','sqlite'], true) || !Schema::hasTable('students') || !Schema::hasTable('users')) {
            throw new RuntimeException('Grade visibility parent schema is unavailable.');
        }
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) throw new RuntimeException('Grade visibility foundation already or partially exists; review migration registration.');
        }
        if (DB::getDriverName() === 'mysql') {
            foreach (['students'=>'int', 'users'=>'bigint unsigned'] as $table=>$expected) {
                $column = DB::selectOne('SELECT c.DATA_TYPE AS data_type, c.COLUMN_TYPE AS column_type, t.ENGINE AS engine
                    FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
                    ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
                    WHERE c.TABLE_SCHEMA=DATABASE() AND c.TABLE_NAME=? AND c.COLUMN_NAME=\'id\'', [$table]);
                $actual = $column ? $column->data_type.(stripos($column->column_type, 'unsigned') !== false ? ' unsigned' : '') : null;
                if (!$column || $actual !== $expected || strcasecmp($column->engine, 'InnoDB') !== 0) {
                    throw new RuntimeException('Grade visibility parent key/engine requires review: '.$table);
                }
            }
        }
        $created = [];
        try {
            $created[] = $this->tables[0];
            Schema::create($this->tables[0], function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->uuid('operation_id')->primary();
                $t->unsignedBigInteger('actor_id');
                $t->string('source', 64);
                $t->char('payload_hash', 64);
                $t->longText('result')->nullable();
                $t->dateTime('created_at');
                $t->foreign('actor_id', 'sgv_operation_actor_fk')->references('id')->on('users')->onDelete('restrict');
            });
            $created[] = $this->tables[1];
            Schema::create($this->tables[1], function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->integer('student_id')->primary(); // Existing students.id is signed INT, not BIGINT.
                $t->boolean('restricted');
                $t->unsignedInteger('revision');
                $t->unsignedBigInteger('updated_by');
                $t->timestamps();
                $t->foreign('student_id', 'sgv_state_student_fk')->references('id')->on('students')->onDelete('restrict');
                $t->foreign('updated_by', 'sgv_state_actor_fk')->references('id')->on('users')->onDelete('restrict');
            });
            $created[] = $this->tables[2];
            Schema::create($this->tables[2], function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->integer('student_id');
                $t->unsignedBigInteger('actor_id');
                $t->boolean('previous_restricted');
                $t->boolean('new_restricted');
                $t->unsignedInteger('previous_revision');
                $t->unsignedInteger('new_revision');
                $t->uuid('operation_id');
                $t->string('source', 64);
                $t->dateTime('created_at');
                $t->index(['student_id', 'id'], 'sgv_event_student_index');
                $t->unique(['operation_id', 'student_id'], 'sgv_event_operation_student_unique');
                $t->foreign('student_id', 'sgv_event_student_fk')->references('id')->on('students')->onDelete('restrict');
                $t->foreign('actor_id', 'sgv_event_actor_fk')->references('id')->on('users')->onDelete('restrict');
                $t->foreign('operation_id', 'sgv_event_operation_fk')->references('operation_id')->on($this->tables[0])->onDelete('restrict');
            });
        } catch (Throwable $e) {
            // MySQL DDL is not transactional. Compensate only tables we created and which remain empty.
            foreach ($created as $table) {
                if (Schema::hasTable($table) && DB::table($table)->exists()) throw $e;
            }
            foreach (array_reverse($created) as $table) {
                if (Schema::hasTable($table) && !DB::table($table)->exists()) Schema::drop($table);
            }
            throw $e;
        }
    }

    public function down()
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Retained grade visibility state/audit/receipts prevent destructive rollback.');
            }
        }
        foreach (array_reverse($this->tables) as $table) Schema::dropIfExists($table);
    }
}
