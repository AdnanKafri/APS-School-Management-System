<?php

namespace App\Services;

/** Read-only effective global snapshot, not ownership or publication authorization. */
final class GlobalGradeVisibilityDecision
{
    private $allowed;
    private $reason;
    private $mode;
    private $emergencyDenied;
    private $state;

    public function __construct(bool $allowed, string $reason, string $mode, bool $emergencyDenied, array $state = null)
    {
        $this->allowed = $allowed; $this->reason = $reason; $this->mode = $mode;
        $this->emergencyDenied = $emergencyDenied; $this->state = $state;
    }

    public function allowsGrades(): bool { return $this->allowed; }
    public function toArray(): array
    {
        return ['enabled'=>$this->allowed,'reason'=>$this->reason,'mode'=>$this->mode,
            'emergency_denied'=>$this->emergencyDenied,'stored_state'=>$this->state];
    }
}
