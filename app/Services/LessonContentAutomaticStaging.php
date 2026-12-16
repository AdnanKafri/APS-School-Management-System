<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LessonContentAutomaticStaging
{
    // The total cap applies per verification pass; the reclaimer verifies again after recording intent.
    private const MAX_PROOF_BYTES = 64 * 1024 * 1024;
    private const SECONDS = 1.0;

    public function stageBinding(int $id, string $operation, string $inputHash, array $payload): ?string
    {
        return hash_hmac('sha256',json_encode(['stage-owner-v1',DB::connection()->getDatabaseName(),
            $id,$operation,$inputHash,$payload['stage_journal'],$payload['stage_paths']],JSON_THROW_ON_ERROR),config('app.key'));
    }

    public function afterPublish($row): void
    {
        $this->attempt($row,hrtime(true) / 1000000000 + self::SECONDS,self::MAX_PROOF_BYTES);
    }

    public function beforeReview(int $teacher): void
    {
        $deadline = hrtime(true) / 1000000000 + self::SECONDS;
        try {
            $eligible = DB::table(LessonContentBulkPublishing::TABLE)->useWritePdo()->where('retained_bytes','>',0)
                ->where(fn ($q) => $q->where('state','published')->orWhere(fn ($q) =>
                    $q->where('state','ready')->where('expires_unix','<',time())))
                ->whereRaw("CASE WHEN JSON_VALID(payload) THEN JSON_EXTRACT(payload, '$.stage_journal') END IS NOT NULL")
                ->whereRaw("CASE WHEN JSON_VALID(payload) THEN JSON_EXTRACT(payload, '$.staging_reclamation') END IS NULL")
                ->whereRaw("CASE WHEN JSON_VALID(payload) THEN JSON_EXTRACT(payload, '$.staging_automatic_blocked') END IS NULL")
                ->orderByRaw('CASE WHEN teacher_id = ? THEN 0 ELSE 1 END',[$teacher])->orderBy('id')
                ->limit((int)config('lesson_content_bulk.max_held_operations'))->get();
            $budget = self::MAX_PROOF_BYTES;
            $attempts = 0;
            foreach ($eligible as $row) {
                if (hrtime(true) / 1000000000 >= $deadline || $budget < 1 || $attempts >= 4) break;
                $bytes = $this->attempt($row,$deadline,$budget);
                if ($bytes > 0) $attempts++;
                $budget -= $bytes;
            }
        } catch (\Throwable $error) {
            $this->warn(null,$error);
        }
    }

    private function attempt($row, float $deadline, int $budget): int
    {
        if (!$row || (int)$row->retained_bytes === 0) return 0;
        try {
            $payload = json_decode($row->payload,true,32,JSON_THROW_ON_ERROR);
            if (empty($payload['stage_journal']) || isset($payload['staging_reclamation']) || isset($payload['staging_automatic_blocked'])) return 0;
            if ($row->state === 'published' && empty($payload['publish_journal'])) {
                throw new \RuntimeException('A sealed publication journal is required.');
            }
            $plan = json_decode($row->plan,true,32,JSON_THROW_ON_ERROR);
            $proofBytes = array_sum(array_column($payload['metadata'],'size_bytes'))
                * ($row->state === 'published' ? count($plan['targets']) + 1 : 1);
            // A large proof is not an integrity failure. Leave it eligible for the bounded CLI worker.
            if ($proofBytes > self::MAX_PROOF_BYTES) return 0;
            if ($proofBytes > $budget) return 0;
            app(LessonContentStagingReclamation::class)->automatic((int)$row->id,$payload['stage_journal'],
                $payload['publish_journal'] ?? null,$deadline,$budget);
            return max(1,$proofBytes);
        } catch (\Throwable $error) {
            $this->warn((int)$row->id,$error);
            if (isset($payload['stage_journal']) && get_class($error) === \RuntimeException::class
                && !in_array($error->getMessage(),['The journal is in use.','Online staging verification ran out of time.'],true)) {
                $this->setAside($row,$payload);
            }
            return isset($proofBytes) && $proofBytes <= $budget ? max(1,$proofBytes) : 0;
        }
    }

    private function setAside($observed, array $payload): void
    {
        try {
            DB::transaction(function () use ($observed,$payload) {
                $query = DB::table(LessonContentBulkPublishing::TABLE)->where('id',$observed->id);
                $row = (clone $query)->lock('for update nowait')->first();
                if (!$row || $row->state !== $observed->state || $row->payload !== $observed->payload
                    || (int)$row->retained_bytes === 0) return;
                // Remember only the failed automatic check, not an intent to remove files or release quota.
                $payload['staging_automatic_blocked'] = time();
                $query->update(['payload'=>json_encode($payload,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            });
        } catch (\Throwable $ignored) { /* Busy or unavailable: leave the original receipt intact. */ }
    }

    private function warn(?int $id, \Throwable $error): void
    {
        try {
            Log::warning('Bulk lesson staging kept for verification. Inspect the receipt before any manual reclamation.',[
                'receipt_id'=>$id,'reason'=>get_class($error) === \RuntimeException::class ? $error->getMessage() : get_class($error),
            ]);
        } catch (\Throwable $ignored) { /* Staging maintenance cannot change the user-facing result. */ }
    }
}
