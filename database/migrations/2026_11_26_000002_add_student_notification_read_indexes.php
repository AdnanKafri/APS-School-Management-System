<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddStudentNotificationReadIndexes extends Migration
{
    private $indexes = [
        'notifications_student_view_idx' => ['student_id', 'view'],
        'notifications_student_id_idx' => ['student_id', 'id'],
    ];

    public function up()
    {
        $this->change(true);
    }

    public function down()
    {
        $this->change(false);
    }

    private function change($adding)
    {
        if (DB::getDriverName() !== 'mysql') throw new RuntimeException('Notification indexes require MySQL/MariaDB InnoDB.');
        $table = DB::selectOne("SELECT ENGINE AS engine FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications'");
        if (!$table || strcasecmp($table->engine, 'InnoDB') !== 0) {
            throw new RuntimeException('Notification table/engine requires review.');
        }
        $actual = [];
        foreach (DB::select('SHOW INDEX FROM `notifications`') as $row) {
            $actual[$row->Key_name][(int) $row->Seq_in_index] = [
                $row->Column_name, (int) $row->Non_unique, $row->Sub_part, $row->Index_type,
            ];
        }
        $present = 0;
        foreach ($this->indexes as $name => $columns) {
            if (!isset($actual[$name])) continue;
            ++$present;
            ksort($actual[$name]);
            $expected = array_map(function ($column) { return [$column, 1, null, 'BTREE']; }, $columns);
            if (array_values($actual[$name]) !== $expected) {
                throw new RuntimeException('Notification index state conflicts; review before retrying.');
            }
        }
        if ($present !== 0 && $present !== count($this->indexes)) {
            throw new RuntimeException('Partial notification index state; review before retrying.');
        }
        if (($adding && $present === count($this->indexes)) || (!$adding && $present === 0)) return;

        // One additive/drop-only ALTER; refuse a locking/copy fallback. Online DDL still needs metadata locks.
        $clauses = [];
        foreach ($this->indexes as $name => $columns) {
            $clauses[] = $adding
                ? 'ADD INDEX `'.$name.'` (`'.implode('`, `', $columns).'`)'
                : 'DROP INDEX `'.$name.'`';
        }
        $timeout = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
        $mode = (string) DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $ddlMode = implode(',', array_filter(explode(',', $mode), function ($value) {
            return strtoupper(trim($value)) !== 'NO_ZERO_DATE';
        }));
        try {
            DB::statement('SET SESSION lock_wait_timeout=10');
            // Legacy zero-date defaults must survive index-only DDL; keep every other strict mode.
            if ($ddlMode !== $mode) DB::statement('SET SESSION sql_mode = ?', [$ddlMode]);
            DB::statement('ALTER TABLE `notifications` '.implode(', ', $clauses).', ALGORITHM=INPLACE, LOCK=NONE');
        } finally {
            try {
                if ($ddlMode !== $mode) DB::statement('SET SESSION sql_mode = ?', [$mode]);
            } finally {
                DB::statement('SET SESSION lock_wait_timeout='.$timeout);
            }
        }
    }
}
