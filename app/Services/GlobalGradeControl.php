<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Internal foundation only. No route/UI; initialization and active control are separate operations. */
class GlobalGradeControl
{
    public const STATES = 'student_grade_global_state';
    public const EVENTS = 'student_grade_global_events';
    public const OPERATIONS = 'student_grade_global_operations';

    public function state(): array
    {
        // One singleton lookup also verifies its committed audit/receipt anchors. Missing tables fail closed.
        $rows = DB::table(self::STATES.' as s')->leftJoin(self::EVENTS.' as e','e.operation_id','=','s.last_operation_id')
            ->leftJoin(self::OPERATIONS.' as o','o.operation_id','=','s.last_operation_id')->limit(2)
            ->select('s.*','e.kind','e.previous_enabled','e.new_enabled','e.previous_revision','e.new_revision',
                'e.actor_id as event_actor','e.created_at as event_time','e.source as event_source',
                'o.actor_id as receipt_actor','o.source','o.payload_hash','o.result')
            ->selectSub(DB::table(self::EVENTS)->selectRaw('MAX(new_revision)'),'latest_revision')->get();
        if ($rows->count() !== 1) throw new \RuntimeException('Global grade visibility state unavailable.');
        $row = $rows->first();
        if ((string)$row->id !== '1' || !in_array((string)$row->enabled,['0','1'],true)
            || !$this->validRevision($row->revision,1) || !$this->validPositiveId($row->updated_by)
            || !Str::isUuid((string)$row->last_operation_id) || !$this->validTime($row->updated_at)
            || (string)$row->new_enabled !== (string)$row->enabled || (string)$row->new_revision !== (string)$row->revision
            || (string)$row->latest_revision !== (string)$row->revision
            || (string)$row->event_actor !== (string)$row->updated_by || (string)$row->receipt_actor !== (string)$row->updated_by
            || $row->event_time !== $row->updated_at || !$this->validSource($row->source) || $row->event_source !== $row->source
            || !preg_match('/^[a-f0-9]{64}$/D',(string)$row->payload_hash)) throw new \RuntimeException('Malformed global grade visibility state.');
        $initial = $row->kind === 'initialize' && (int)$row->revision === 1
            && (string)$row->previous_revision === '0' && $row->previous_enabled === null;
        $transition = $row->kind === 'change' && (int)$row->revision > 1
            && $this->validRevision($row->previous_revision,1) && (int)$row->previous_revision === (int)$row->revision-1
            && in_array((string)$row->previous_enabled,['0','1'],true) && (string)$row->previous_enabled !== (string)$row->enabled;
        if (!$initial && !$transition) throw new \RuntimeException('Invalid global grade visibility audit anchor.');
        $state = ['enabled'=>(bool)$row->enabled,'revision'=>(int)$row->revision,
            'updated_by'=>(int)$row->updated_by,'updated_at'=>$row->updated_at];
        $receipt = json_decode((string)$row->result,true);
        if (!is_array($receipt) || ($receipt['operation_id'] ?? null) !== $row->last_operation_id
            || ($receipt['state'] ?? null) !== $state || ($receipt['changed'] ?? null) !== true
            || ($receipt['initialized'] ?? null) !== $initial || ($receipt['replayed'] ?? null) !== false) {
            throw new \RuntimeException('Invalid global grade visibility receipt anchor.');
        }
        return $state;
    }

    public function stateForAdmin(): array { $this->actor(false); return $this->state(); }

    public function auditForAdmin($beforeId = null, int $limit = 50)
    {
        $this->actor(false);
        if ($limit < 1 || $limit > 100 || ($beforeId !== null && !$this->validPositiveId($beforeId))) $this->reject('history','invalid_history');
        return DB::table(self::EVENTS)->when($beforeId !== null,function ($q) use ($beforeId) { $q->where('id','<',$beforeId); })
            ->orderByDesc('id')->limit($limit)->get();
    }

    public function initializeFromCurrentConfig($expectedEnabled, string $operationId, string $source = 'activation'): array
    {
        return $this->write('initialize',$expectedEnabled,0,$operationId,$source);
    }

    public function setEnabled($enabled, $expectedRevision, string $operationId, string $source = 'internal'): array
    {
        return $this->write('change',$enabled,$expectedRevision,$operationId,$source);
    }

    private function write($kind, $enabled, $expectedRevision, $operationId, $source): array
    {
        $actorId = $this->actor(false);
        if (!is_bool($enabled)) $this->reject('enabled','invalid_state');
        if (!$this->validRevision($expectedRevision,0)) $this->reject('revision','invalid_revision');
        if (!Str::isUuid($operationId) || !$this->validSource($source)) $this->reject('operation','invalid_operation');
        $expectedRevision = (int)$expectedRevision; $operationId = strtolower($operationId);
        $hash = hash('sha256',json_encode([$kind,$enabled,$expectedRevision,$source]));
        try {
            $result = DB::transaction(function () use ($kind,$enabled,$expectedRevision,$operationId,$source,$actorId,$hash) {
                $this->actor(true);
                $receipt = DB::table(self::OPERATIONS)->where('operation_id',$operationId)->lockForUpdate()->first();
                if ($receipt) return $this->replay($receipt,$actorId,$hash);
                $mode = config('student_results.global_control_mode','legacy');
                if ($kind === 'initialize') {
                    if ($mode !== 'legacy' || app(GlobalGradeVisibility::class)->decide()->allowsGrades() !== $enabled) $this->reject('initialization','initial_setting_changed');
                } elseif ($mode !== 'database') $this->reject('mode','inactive_backend');
                $locked = DB::table(self::STATES)->limit(2)->lockForUpdate()->get();
                if ($kind === 'initialize' && $locked->isNotEmpty()) $this->reject('initialization','already_initialized');
                $state = $kind === 'initialize' ? null : $this->state();
                if ($state && $state['revision'] !== $expectedRevision) $this->reject('revision','stale_revision');
                $changed = !$state || $state['enabled'] !== $enabled;
                if ($changed && $state && $state['revision'] === 4294967295) $this->reject('revision','revision_exhausted');
                $now = now()->format('Y-m-d H:i:s');
                DB::table(self::OPERATIONS)->insert(['operation_id'=>$operationId,'actor_id'=>$actorId,'source'=>$source,
                    'payload_hash'=>$hash,'result'=>null,'created_at'=>$now]);
                if ($changed) {
                    $revision = $state ? $state['revision']+1 : 1;
                    DB::table(self::EVENTS)->insert(['kind'=>$kind,'previous_enabled'=>$state ? $state['enabled'] : null,
                        'new_enabled'=>$enabled,'previous_revision'=>$state ? $state['revision'] : 0,'new_revision'=>$revision,
                        'actor_id'=>$actorId,'operation_id'=>$operationId,'source'=>$source,'created_at'=>$now]);
                    $state = ['enabled'=>$enabled,'revision'=>$revision,'updated_by'=>$actorId,'updated_at'=>$now];
                    $values = $state+['last_operation_id'=>$operationId];
                    if ($kind === 'initialize') DB::table(self::STATES)->insert(['id'=>1]+$values);
                    else DB::table(self::STATES)->where('id',1)->update($values);
                }
                $result = ['operation_id'=>$operationId,'state'=>$state,'changed'=>$changed,'initialized'=>$kind==='initialize','replayed'=>false];
                DB::table(self::OPERATIONS)->where('operation_id',$operationId)->update(['result'=>json_encode($result,JSON_THROW_ON_ERROR)]);
                return $result;
            },3);
        } catch (\Illuminate\Database\QueryException $e) {
            if ((string)$e->getCode() !== '23000' || DB::transactionLevel() !== 0) throw $e;
            $this->actor(false);
            $receipt = DB::table(self::OPERATIONS)->where('operation_id',$operationId)->first();
            if (!$receipt) throw $e;
            $result = $this->replay($receipt,$actorId,$hash);
        }
        if (app()->bound('request')) {
            app('request')->attributes->remove(GlobalGradeVisibility::CACHE_KEY);
            app('request')->attributes->remove(StudentGradeVisibility::CACHE_KEY);
        }
        return $result;
    }

    private function actor(bool $lock): int
    {
        $user = Auth::guard('web')->user();
        if (!$user || !$user->exists || (string)$user->type !== '2') throw new AuthorizationException('Persisted Admin required.');
        $query = DB::table('users')->where('id',$user->getKey());
        if ($lock) $query->lockForUpdate();
        $actor = $query->first(['id','type']);
        if (!$actor || (string)$actor->type !== '2') throw new AuthorizationException('Persisted Admin required.');
        return (int)$actor->id;
    }

    private function replay($receipt, $actorId, $hash): array
    {
        if ((int)$receipt->actor_id !== $actorId || !hash_equals((string)$receipt->payload_hash,$hash)) $this->reject('operation','operation_conflict');
        $result = json_decode((string)$receipt->result,true);
        if (!is_array($result) || ($result['operation_id'] ?? null) !== $receipt->operation_id
            || !isset($result['state']) || !is_array($result['state']) || !is_bool($result['changed'] ?? null) || !is_bool($result['initialized'] ?? null)
            || ($result['replayed'] ?? null) !== false || !is_bool($result['state']['enabled'] ?? null)
            || !$this->validRevision($result['state']['revision'] ?? null,1)
            || !$this->validPositiveId($result['state']['updated_by'] ?? null) || !$this->validTime($result['state']['updated_at'] ?? null)) {
            throw new \RuntimeException('Global grade operation receipt unavailable.');
        }
        $result['replayed'] = true;
        return $result; // Historical receipt, never a claim that a later state is unchanged.
    }

    private function validRevision($value, $min): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/^(0|[1-9][0-9]*)$/D',(string)$value)
            && filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>4294967295]]) !== false;
    }
    private function validSource($value): bool { return is_string($value) && preg_match('/^[a-z][a-z0-9_.:-]{0,63}$/D',$value); }
    private function validPositiveId($value): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]*$/D',(string)$value)
            && filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX]]) !== false;
    }
    private function validTime($value): bool
    {
        return is_string($value) && \DateTime::createFromFormat('!Y-m-d H:i:s',$value)
            && \DateTime::createFromFormat('!Y-m-d H:i:s',$value)->format('Y-m-d H:i:s') === $value;
    }
    private function reject($field, $code) { throw ValidationException::withMessages([$field=>'global_grade_visibility.'.$code]); }
}
