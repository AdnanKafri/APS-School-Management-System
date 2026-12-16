<?php

namespace App\Console\Commands;

use App\Services\LessonContentBulkPublishing;
use App\Services\LessonContentStagingReclamation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Optional private-host cron. Never adopt legacy, quarantined or interrupted evidence. */
class DrainLessonStaging extends Command
{
    protected $signature = 'lesson-content:drain-staging {--database=} {--attest-pair} {--execute}';
    protected $description = 'Verify and release deferred managed staging with a bounded CLI proof budget';

    public function handle(LessonContentStagingReclamation $proof)
    {
        if (PHP_SAPI !== 'cli' || !$this->option('execute') || !$this->option('attest-pair')
            || !$this->option('database') || !config('lesson_content_bulk.enabled')
            || DB::connection()->selectOne('SELECT DATABASE() AS db', [], false)->db !== $this->option('database')) {
            $this->error('Requires explicit execution and verified primary database/storage pairing.');
            return 1;
        }
        $deadline = hrtime(true)/1e9 + 90;
        $limit = (int)config('lesson_content_bulk.max_copy_bytes') + (int)config('lesson_content.max_total_bytes');
        $failed = 0;
        $rows = DB::table(LessonContentBulkPublishing::TABLE)->useWritePdo()->where('retained_bytes','>',0)
            ->where(fn ($q) => $q->where('state','published')->orWhere(fn ($q) =>
                $q->where('state','ready')->where('expires_unix','<',time())))
            ->orderBy('id')->limit((int)config('lesson_content_bulk.max_held_operations'))->get();
        foreach ($rows as $row) {
            if (hrtime(true)/1e9 >= $deadline) return 1;
            try {
                $p = json_decode($row->payload,true,32,JSON_THROW_ON_ERROR);
                if (empty($p['stage_journal']) || isset($p['staging_reclamation']) || isset($p['staging_automatic_blocked'])) {
                    $this->warn("Manual review required: ".$row->id);
                    $failed++;
                    continue;
                }
                $proof->automatic((int)$row->id,$p['stage_journal'],$p['publish_journal'] ?? null,$deadline,$limit);
                $this->info("Released: ".$row->id);
            } catch (\Throwable $e) {
                $this->warn("Retained: ".$row->id.' ('.get_class($e).')');
                $failed++;
            }
        }
        return $failed ? 1 : 0;
    }
}
