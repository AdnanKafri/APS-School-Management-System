<?php

namespace App\Console\Commands;

use App\Services\LessonContentStagingReclamation;
use Illuminate\Console\Command;

class ReclaimLessonContentStaging extends Command
{
    protected $signature = 'lesson-content:reclaim-staging {receipt : One exact bulk receipt ID}
        {--stage-journal= : Exact sealed staging journal filename}
        {--publish-journal= : Exact committed journal filename for a published receipt}
        {--execute : Reclaim verified staging only}
        {--approval= : Short-lived approval from inspection}
        {--attest-pair : Confirm the database and private storage are a verified pair}';

    protected $description = 'Inspect or explicitly reclaim staging for one bulk lesson-content receipt';

    public function handle(LessonContentStagingReclamation $reclamation): int
    {
        $id = $this->argument('receipt');
        $stage = $this->option('stage-journal');
        $publish = $this->option('publish-journal');
        $execute = $this->option('execute');
        $approval = $this->option('approval');
        $attested = $this->option('attest-pair');
        if (!preg_match('/^[1-9][0-9]{0,17}$/D',$id) || !$stage
            || ($execute ? (!$approval || !$attested) : ($approval !== null || $attested))) {
            $this->error('Provide an exact receipt and stage journal. Execution also requires approval and attestation.');
            return 1;
        }
        try {
            $result = $execute ? $reclamation->execute((int)$id,$stage,$publish,$approval,$attested)
                : $reclamation->inspect((int)$id,$stage,$publish);
            $this->line(json_encode($result,JSON_THROW_ON_ERROR));
            return 0;
        } catch (\Illuminate\Database\QueryException | \JsonException $error) {
            $this->error('Staging could not be verified. Keep the files and inspection evidence for review.');
        } catch (\RuntimeException $error) {
            $this->error($error->getMessage());
        }
        return 1;
    }
}
