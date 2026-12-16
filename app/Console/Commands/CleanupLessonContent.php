<?php

namespace App\Console\Commands;

use App\Services\LessonContentFeature;
use App\Services\LessonContentPhysicalCleanup;
use App\Services\LessonContentRecovery;
use Illuminate\Console\Command;

class CleanupLessonContent extends Command
{
    protected $signature = 'lesson-content:cleanup {--journal= : Inspect one exact journal filename}
        {--attachment= : Inspect one explicitly soft-deleted attachment}
        {--execute : Remove only the attachment named by a current approval}
        {--approval= : Exact short-lived approval returned by attachment inspection}
        {--attest-pair : Confirm the database and disk were independently verified as a matched pair}';
    protected $description = 'Inspect private lesson journals or explicitly approve a single pending physical removal';

    public function handle()
    {
        if (!app(LessonContentFeature::class)->enabled()) { $this->error('Lesson content is not activated.'); return 1; }
        $id = $this->option('attachment');
        $journal = $this->option('journal');
        $approval = $this->option('approval');
        $execute = $this->option('execute');
        $attest = $this->option('attest-pair');
        try {
            if ($id === null && !$execute && $approval === null && !$attest) {
                $result = app(LessonContentRecovery::class)->run(false, $journal);
            } elseif ($journal === null && is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id)
                && (($execute && is_string($approval) && $attest) || (!$execute && $approval === null && !$attest))) {
                $cleanup = app(LessonContentPhysicalCleanup::class);
                $result = $execute ? $cleanup->execute((int) $id, $approval) : $cleanup->inspect((int) $id);
            } else {
                throw new \RuntimeException('Execution requires one attachment, its approval, and explicit pairing attestation.');
            }
        } catch (\Illuminate\Database\QueryException $error) {
            $this->error('Cleanup database verification failed. Review the paired evidence before retrying.');
            return 1;
        } catch (\RuntimeException $error) {
            $this->error($error->getMessage());
            return 1;
        }
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        return 0;
    }
}
