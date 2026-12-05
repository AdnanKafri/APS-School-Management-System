<?php

namespace Tests\Concerns;

trait SchoolAuthenticationCompatibilityChecks
{
    private function activateSchoolAuthFixture()
    {
        require_once database_path('migrations/2026_12_03_000001_create_school_remember_device_registry.php');
        (new \CreateSchoolRememberDeviceRegistry())->up();
        config(['school_auth.enabled'=>true,'session.lifetime'=>10080]);
    }

    public function test_school_auth_keeps_individual_global_publication_and_direct_result_protections()
    {
        $this->activateSchoolAuthFixture();
        $this->test_b1_web_four_combinations_cards_direct_urls_and_request_cache();
    }

    public function test_school_auth_keeps_notification_ownership_and_unrelated_read_states()
    {
        $this->activateSchoolAuthFixture();
        $this->test_notification_ownership_other_missing_and_malformed_are_uniform_not_found_without_writes();
    }

    public function test_school_auth_keeps_teacher_zero_entry_retry_and_original_result_identity()
    {
        $this->activateSchoolAuthFixture();
        $this->test_occurrence_entry_synchronizes_both_interfaces_and_retry_does_not_duplicate_results_or_notifications();
    }

    public function test_school_auth_keeps_admin_creation_year_term_and_schedule()
    {
        $this->activateSchoolAuthFixture();
        $this->test_admin_creation_preserves_schedule_and_uses_current_year_term();
    }

    public function test_school_auth_keeps_return_visit_membership_lessons_and_timetable()
    {
        $this->activateSchoolAuthFixture();
        $this->test_visits_current_lessons_rosters_and_timetable_follow_each_destination_not_history();
    }
}
