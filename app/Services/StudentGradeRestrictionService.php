<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Internal only. Events are insert-only; a receipt also deduplicates no-op batches. */
class StudentGradeRestrictionService
{
    public const STATES = 'student_grade_visibility_restrictions';
    public const EVENTS = 'student_grade_visibility_events';
    public const OPERATIONS = 'student_grade_visibility_operations';
    public const MAX_BATCH = 200;

    public static function validStudentId($id): bool
    {
        return (is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]*$/D', (string) $id)
            && filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]) !== false;
    }

    /** One indexed lookup, including existence. Missing row is distinct from a failed query. */
    public function state($studentId): array
    {
        if (!self::validStudentId($studentId)) $this->reject('student_ids', 'invalid_student');
        $row = DB::table('students as student')->leftJoin(self::STATES.' as restriction', 'restriction.student_id', '=', 'student.id')
            ->where('student.id', (int) $studentId)->select('student.id', 'restriction.student_id as restriction_student_id', 'restriction.restricted', 'restriction.revision')->first();
        if (!$row) $this->reject('student_ids', 'invalid_student');
        return $this->stateRow((int) $studentId, $row->restriction_student_id === null ? null : $row);
    }

    /** Internal batch reader for authorized management UI; never a Student-facing payload. */
    public function managementStates(array $studentIds): array
    {
        if (!$studentIds) return [];
        if (count($studentIds) > self::MAX_BATCH) $this->reject('student_ids', 'invalid_batch');
        $ids = [];
        foreach ($studentIds as $id) {
            if (!self::validStudentId($id) || in_array((int) $id, $ids, true)) $this->reject('student_ids', 'invalid_student');
            $ids[] = (int) $id;
        }
        $rows = DB::table('students as student')->leftJoin(self::STATES.' as restriction', 'restriction.student_id', '=', 'student.id')
            ->whereIn('student.id', $ids)->select('student.id', 'restriction.student_id as restriction_student_id',
                'restriction.restricted', 'restriction.revision', 'restriction.updated_by', 'restriction.updated_at')->get();
        if ($rows->count() !== count($ids)) $this->reject('student_ids', 'invalid_student');
        $states = [];
        foreach ($rows as $row) {
            $states[(int) $row->id] = $this->stateRow((int) $row->id, $row->restriction_student_id === null ? null : $row)
                + ['updated_by'=>$row->updated_by, 'updated_at'=>$row->updated_at];
        }
        return $states;
    }

    public function restrict($studentId, $expectedRevision, string $operationId, string $source = 'internal'): array
    {
        if (!self::validStudentId($studentId)) $this->reject('student_ids', 'invalid_student');
        return $this->setForStudents([$studentId], true, [$studentId=>$expectedRevision], $operationId, $source);
    }

    public function unrestrict($studentId, $expectedRevision, string $operationId, string $source = 'internal'): array
    {
        if (!self::validStudentId($studentId)) $this->reject('student_ids', 'invalid_student');
        return $this->setForStudents([$studentId], false, [$studentId=>$expectedRevision], $operationId, $source);
    }

    public function setForStudents(array $studentIds, $restricted, array $expectedRevisions, string $operationId, string $source = 'internal'): array
    {
        $user = Auth::guard('web')->user();
        if (!$user || !$user->exists || (string) $user->type !== '2') throw new AuthorizationException('Grade restriction management requires an authenticated Admin.');
        if (!is_bool($restricted)) $this->reject('restricted', 'invalid_state');
        if (!$studentIds || count($studentIds) > self::MAX_BATCH) $this->reject('student_ids', 'invalid_batch');
        $ids = [];
        foreach ($studentIds as $id) {
            if (!self::validStudentId($id) || in_array((int) $id, $ids, true)) $this->reject('student_ids', 'invalid_student');
            $ids[] = (int) $id;
        }
        sort($ids, SORT_NUMERIC);
        if (count($expectedRevisions) !== count($ids)) $this->reject('revision', 'invalid_revision');
        $revisions = [];
        foreach ($ids as $id) {
            $value = $expectedRevisions[$id] ?? null;
            if ((!is_int($value) && !is_string($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string) $value)
                || filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>4294967295]]) === false) $this->reject('revision', 'invalid_revision');
            $revisions[$id] = (int) $value;
        }
        if (!Str::isUuid($operationId) || !preg_match('/^[a-z][a-z0-9_.:-]{0,63}$/D', $source)) $this->reject('operation', 'invalid_operation');
        $operationId = strtolower($operationId);
        $actorId = (int) $user->getKey();
        $hash = hash('sha256', json_encode([$ids, $restricted, $revisions, $source]));
        try {
            $result = DB::transaction(function () use ($ids, $restricted, $revisions, $source, $operationId, $actorId, $hash) {
                // Revalidate persisted role under lock, including on replay. Never trust caller-supplied actor IDs.
                $actor = DB::table('users')->where('id', $actorId)->lockForUpdate()->first(['id','type']);
                if (!$actor || (string) $actor->type !== '2') throw new AuthorizationException('Grade restriction management requires an eligible Admin.');
                $receipt = DB::table(self::OPERATIONS)->where('operation_id', $operationId)->lockForUpdate()->first();
                if ($receipt) return $this->replay($receipt, $actorId, $hash);
                $now = now()->format('Y-m-d H:i:s');
                DB::table(self::OPERATIONS)->insert(['operation_id'=>$operationId,'actor_id'=>$actorId,'source'=>$source,
                    'payload_hash'=>$hash,'result'=>null,'created_at'=>$now]);
                $students = DB::table('students')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
                if ($students->count() !== count($ids)) $this->reject('student_ids', 'invalid_student');
                $rows = DB::table(self::STATES)->whereIn('student_id', $ids)->orderBy('student_id')->lockForUpdate()->get()->keyBy('student_id');
                $states = [];
                foreach ($ids as $id) {
                    $state = $this->stateRow($id, $rows->get($id));
                    if ($state['revision'] !== $revisions[$id]) $this->reject('revision', 'stale_revision');
                    $changed = $state['restricted'] !== $restricted;
                    if ($changed) {
                        if ($state['revision'] === 4294967295) $this->reject('revision', 'revision_exhausted');
                        $next = $state['revision'] + 1;
                        $values = ['restricted'=>$restricted,'revision'=>$next,'updated_by'=>$actorId,'updated_at'=>$now];
                        if ($rows->has($id)) DB::table(self::STATES)->where('student_id', $id)->update($values);
                        else DB::table(self::STATES)->insert($values + ['student_id'=>$id,'created_at'=>$now]);
                        DB::table(self::EVENTS)->insert(['student_id'=>$id,'actor_id'=>$actorId,'previous_restricted'=>$state['restricted'],
                            'new_restricted'=>$restricted,'previous_revision'=>$state['revision'],'new_revision'=>$next,
                            'operation_id'=>$operationId,'source'=>$source,'created_at'=>$now]);
                        $state = ['student_id'=>$id,'restricted'=>$restricted,'revision'=>$next];
                    }
                    $states[] = $state + ['changed'=>$changed];
                }
                $result = ['operation_id'=>$operationId,'states'=>$states,'replayed'=>false];
                DB::table(self::OPERATIONS)->where('operation_id', $operationId)->update(['result'=>json_encode($result, JSON_THROW_ON_ERROR)]);
                return $result;
            }, 3);
        } catch (\Illuminate\Database\QueryException $e) {
            // A concurrent identical receipt INSERT may win after our initial lookup.
            if ((string) $e->getCode() !== '23000' || DB::transactionLevel() !== 0) throw $e;
            $receipt = DB::table(self::OPERATIONS)->where('operation_id', $operationId)->first();
            if (!$receipt) throw $e;
            $actor = DB::table('users')->where('id', $actorId)->first(['type']);
            if (!$actor || (string) $actor->type !== '2') throw new AuthorizationException('Admin no longer eligible.');
            $result = $this->replay($receipt, $actorId, $hash);
        }
        if (app()->bound('request')) app('request')->attributes->remove(StudentGradeVisibility::CACHE_KEY);
        return $result;
    }

    private function stateRow(int $studentId, $row): array
    {
        if (!$row) return ['student_id'=>$studentId,'restricted'=>false,'revision'=>0];
        if (!in_array((string) $row->restricted, ['0','1'], true)
            || filter_var($row->revision, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>4294967295]]) === false) {
            throw new \RuntimeException('Invalid stored grade restriction state.');
        }
        return ['student_id'=>$studentId,'restricted'=>(bool) $row->restricted,'revision'=>(int) $row->revision];
    }

    private function replay($receipt, int $actorId, string $hash): array
    {
        if ((int) $receipt->actor_id !== $actorId || !hash_equals($receipt->payload_hash, $hash)) $this->reject('operation', 'operation_conflict');
        $result = json_decode((string) $receipt->result, true);
        if (!is_array($result) || !isset($result['states'], $result['operation_id']) || $result['operation_id'] !== $receipt->operation_id) {
            throw new \RuntimeException('Grade restriction operation receipt unavailable.');
        }
        $result['replayed'] = true;
        return $result; // Original operation result, not a claim that later state is unchanged.
    }

    private function reject(string $field, string $code)
    {
        throw ValidationException::withMessages([$field=>'student_grade_visibility.'.$code]);
    }
}
