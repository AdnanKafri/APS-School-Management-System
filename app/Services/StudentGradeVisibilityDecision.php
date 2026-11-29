<?php

namespace App\Services;

/** Visibility only: allowed never substitutes for ownership or publication checks. */
final class StudentGradeVisibilityDecision
{
    private $allowed;
    private $reason;

    public function __construct(bool $allowed, string $reason)
    {
        $this->allowed = $allowed;
        $this->reason = $reason;
    }

    public function allowsGrades(): bool { return $this->allowed; }
    public function reason(): string { return $this->reason; }
    public function toArray(): array { return ['allowed'=>$this->allowed, 'reason'=>$this->reason]; }
}
