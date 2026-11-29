<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateStudentGradeGlobalFoundation extends Migration
{
    private $tables = ['student_grade_global_operations','student_grade_global_events','student_grade_global_state'];

    public function up()
    {
        if (!in_array(DB::getDriverName(),['mysql','sqlite'],true) || !Schema::hasTable('users')) {
            throw new RuntimeException('Global grade visibility parent schema unavailable.');
        }
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) throw new RuntimeException('Global foundation already/partially exists; review before retry.');
        }
        if (DB::getDriverName() === 'mysql') {
            $key = DB::selectOne("SELECT c.DATA_TYPE AS data_type,c.COLUMN_TYPE AS column_type,t.ENGINE AS engine
                FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
                ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
                WHERE c.TABLE_SCHEMA=DATABASE() AND c.TABLE_NAME='users' AND c.COLUMN_NAME='id'");
            if (!$key || $key->data_type !== 'bigint' || stripos($key->column_type,'unsigned') === false
                || strcasecmp($key->engine,'InnoDB') !== 0) throw new RuntimeException('Global foundation actor key/engine requires review.');
        }
        $created = [];
        try {
            $created[] = $this->tables[0];
            Schema::create($this->tables[0],function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->uuid('operation_id')->primary(); $t->unsignedBigInteger('actor_id');
                $t->string('source',64); $t->char('payload_hash',64); $t->longText('result')->nullable(); $t->dateTime('created_at');
                $t->foreign('actor_id','sgg_operation_actor_fk')->references('id')->on('users')->onDelete('restrict');
            });
            $created[] = $this->tables[1];
            Schema::create($this->tables[1],function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id'); $t->string('kind',16); $t->boolean('previous_enabled')->nullable(); $t->boolean('new_enabled');
                $t->unsignedInteger('previous_revision'); $t->unsignedInteger('new_revision')->unique('sgg_event_revision_unique');
                $t->unsignedBigInteger('actor_id'); $t->uuid('operation_id')->unique('sgg_event_operation_unique');
                $t->string('source',64); $t->dateTime('created_at');
                $t->foreign('actor_id','sgg_event_actor_fk')->references('id')->on('users')->onDelete('restrict');
                $t->foreign('operation_id','sgg_event_operation_fk')->references('operation_id')->on('student_grade_global_operations')->onDelete('restrict');
            });
            $created[] = $this->tables[2];
            Schema::create($this->tables[2],function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedTinyInteger('id')->primary(); $t->boolean('enabled'); $t->unsignedInteger('revision');
                $t->unsignedBigInteger('updated_by'); $t->dateTime('updated_at'); $t->uuid('last_operation_id');
                $t->foreign('updated_by','sgg_state_actor_fk')->references('id')->on('users')->onDelete('restrict');
                $t->foreign('last_operation_id','sgg_state_operation_fk')->references('operation_id')->on('student_grade_global_operations')->onDelete('restrict');
            });
            foreach (['UPDATE','DELETE'] as $verb) {
                $name = 'sgg_events_no_'.strtolower($verb);
                DB::statement(DB::getDriverName() === 'mysql'
                    ? "CREATE TRIGGER $name BEFORE $verb ON student_grade_global_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Global grade audit is append-only'"
                    : "CREATE TRIGGER $name BEFORE $verb ON student_grade_global_events BEGIN SELECT RAISE(ABORT,'Global grade audit is append-only'); END");
            }
            foreach (['INSERT','UPDATE'] as $verb) {
                $name = 'sgg_state_singleton_'.strtolower($verb);
                DB::statement(DB::getDriverName() === 'mysql'
                    ? "CREATE TRIGGER $name BEFORE $verb ON student_grade_global_state FOR EACH ROW BEGIN IF NEW.id IS NULL OR NEW.id <> 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Global grade state must be singleton 1'; END IF; END"
                    : "CREATE TRIGGER $name BEFORE $verb ON student_grade_global_state WHEN NEW.id IS NULL OR NEW.id <> 1 BEGIN SELECT RAISE(ABORT,'Global grade state must be singleton 1'); END");
            }
            // No initial row: schema existence never activates or enables this policy.
        } catch (Throwable $e) {
            foreach ($created as $table) if (Schema::hasTable($table) && DB::table($table)->exists()) throw $e;
            foreach (array_reverse($created) as $table) if (Schema::hasTable($table)) Schema::drop($table);
            throw $e;
        }
    }

    public function down()
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) throw new RuntimeException('Retained global state/audit/receipts prevent destructive rollback.');
        }
        foreach (array_reverse($this->tables) as $table) Schema::dropIfExists($table);
    }
}
