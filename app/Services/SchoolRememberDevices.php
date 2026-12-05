<?php

namespace App\Services;

use App\Student;
use App\Teacher;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SchoolRememberDevices
{
    const DEVICES = 'school_remember_devices';
    const SPENT = 'school_remember_spent_tokens';
    const REMEMBER_SECONDS = 30*86400;
    const ROTATION_RACE_SECONDS = 10;

    public function enabled(): bool { return config('school_auth.enabled', false) === true; }
    public function now(): int { return Carbon::now('UTC')->timestamp; }
    public function date(int $time): string { return gmdate('Y-m-d H:i:s', $time); }
    public function time(string $date): int { return Carbon::parse($date,'UTC')->timestamp; }

    public function eligible(User $user): bool
    {
        if ((string)$user->type === '0') return Student::operational()->whereKey($user->student_id)->exists();
        if ((string)$user->type === '1') {
            $teacher = Teacher::find($user->teacher_id);
            return $teacher && (int)$teacher->active === 0;
        }
        if ((string)$user->type === '8') return (bool)$user->complaint_officer_active;
        return in_array((string)$user->type, ['2','3','4','5','6','7'], true);
    }

    public function canRemember(User $user): bool
    {
        return in_array((string)$user->type, ['0','1'], true) && $this->eligible($user);
    }

    public function securityHash(User $user): string
    {
        return hash_hmac('sha256', json_encode([(string)$user->id,(string)$user->type,(string)$user->password,(string)$user->email,
            (string)$user->student_id,(string)$user->teacher_id,(string)$user->role_id]), (string)config('app.key'));
    }

    public function issue(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $actor = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (!$this->canRemember($actor) || !hash_equals($this->securityHash($actor),$this->securityHash($user))) {
                throw new \Illuminate\Auth\Access\AuthorizationException();
            }
            $selector = bin2hex(random_bytes(16)); $validator = bin2hex(random_bytes(32)); $now=$this->now();
            $expires = $now + self::REMEMBER_SECONDS;
            $id = DB::table(self::DEVICES)->insertGetId(['user_id'=>$actor->id,'selector'=>$selector,
                'token_hash'=>hash('sha256',$validator),'security_hash'=>$this->securityHash($actor),
                'role'=>(string)$actor->type,'issued_at'=>$this->date($now),'expires_at'=>$this->date($expires)]);
            return ['id'=>$id,'cookie'=>$selector.':'.$validator,'expires'=>$expires];
        }, 3);
    }

    public function consume($cookie): array
    {
        if (!is_string($cookie) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D',$cookie,$m)) return ['status'=>'invalid'];
        // Resolve ownership before taking locks. All writers lock User, then Device.
        $candidate = DB::table(self::DEVICES)->where('selector',$m[1])->first();
        if (!$candidate) return ['status'=>'invalid'];
        return DB::transaction(function () use ($candidate,$m) {
            $user=User::whereKey($candidate->user_id)->lockForUpdate()->first();
            $row=DB::table(self::DEVICES)->where('id',$candidate->id)->lockForUpdate()->first();
            if (!$user || !$row || !$this->valid($row,$user)) return ['status'=>'invalid'];
            $hash=hash('sha256',$m[2]); $now=$this->now();
            if (!hash_equals($row->token_hash,$hash)) {
                $spent=DB::table(self::SPENT)->where('device_id',$row->id)->where('token_hash',$hash)->first();
                if ($spent) {
                    // Never authenticate a duplicate. Allow the winning response to deliver its cookies.
                    $age=$now-$this->time($spent->used_at);
                    if ($age >= 0 && $age <= self::ROTATION_RACE_SECONDS) return ['status'=>'retry'];
                    $this->revoke($row->id,$user->id);
                }
                return ['status'=>'invalid'];
            }
            $next=bin2hex(random_bytes(32));
            DB::table(self::SPENT)->insert(['device_id'=>$row->id,'token_hash'=>$hash,'used_at'=>$this->date($now)]);
            DB::table(self::DEVICES)->where('id',$row->id)->update(['token_hash'=>hash('sha256',$next),'last_used_at'=>$this->date($now)]);
            return ['status'=>'ok','user'=>$user,'id'=>$row->id,'cookie'=>$row->selector.':'.$next,'expires'=>$this->time($row->expires_at)];
        }, 3);
    }

    private function valid($row, User $user): bool
    {
        $now=$this->now();
        return !$row->revoked_at && $row->user_id == $user->id && $row->role === (string)$user->type
            && $this->time($row->issued_at) <= $now && $now < $this->time($row->expires_at)
            && $this->time($row->expires_at)-$this->time($row->issued_at) === self::REMEMBER_SECONDS
            && hash_equals($row->security_hash,$this->securityHash($user)) && $this->canRemember($user);
    }

    public function validSession($id, User $user): bool
    {
        return $this->sessionDevice($id,$user) !== null;
    }

    public function sessionDevice($id, User $user)
    {
        $row=DB::table(self::DEVICES)->where('id',$id)->where('user_id',$user->id)->first();
        return $row && $this->valid($row,$user) ? $row : null;
    }

    public function revoke($id, $userId): void
    {
        DB::table(self::DEVICES)->where('id',$id)->where('user_id',$userId)->whereNull('revoked_at')
            ->update(['revoked_at'=>$this->date($this->now())]);
    }

    public function revokeAll($userId): void
    {
        DB::transaction(function () use ($userId) {
            User::whereKey($userId)->lockForUpdate()->first(['id']);
            DB::table(self::DEVICES)->where('user_id',$userId)->whereNull('revoked_at')
                ->update(['revoked_at'=>$this->date($this->now())]);
        },3);
    }
}
