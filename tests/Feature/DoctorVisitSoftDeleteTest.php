<?php

namespace Tests\Feature;

use App\Models\DoctorVisit;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctorVisitSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_blocks_deletion_when_setting_is_disabled(): void
    {
        Setting::create(['enable_doctor_visit_delete' => false]);
        $visit = DoctorVisit::factory()->create();

        $response = $this->deleteJson("/api/doctor-visits/{$visit->id}");

        $response->assertStatus(403);
        $this->assertNotNull(DoctorVisit::find($visit->id));
    }

    public function test_it_soft_deletes_when_setting_is_enabled(): void
    {
        Setting::create(['enable_doctor_visit_delete' => true]);
        $visit = DoctorVisit::factory()->create();

        $response = $this->deleteJson("/api/doctor-visits/{$visit->id}");

        $response->assertStatus(204);
        $this->assertNull(DoctorVisit::find($visit->id));
        $this->assertNotNull(DoctorVisit::withTrashed()->find($visit->id)->deleted_at);
    }

    public function test_it_lists_only_trashed_doctor_visits(): void
    {
        Setting::create(['enable_doctor_visit_delete' => true]);
        $activeVisit = DoctorVisit::factory()->create();
        $deletedVisit = DoctorVisit::factory()->create();
        $deletedVisit->delete();

        $response = $this->getJson('/api/doctor-visits/trashed');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $deletedVisit->id)
            ->assertJsonMissing(['id' => $activeVisit->id]);
    }

    public function test_it_can_restore_a_soft_deleted_doctor_visit(): void
    {
        Setting::create(['enable_doctor_visit_delete' => true]);
        $visit = DoctorVisit::factory()->create();
        $visit->delete();

        $response = $this->postJson("/api/doctor-visits/{$visit->id}/restore");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $visit->id);

        $this->assertNotNull(DoctorVisit::find($visit->id));
        $this->assertNull(DoctorVisit::withTrashed()->find($visit->id)->deleted_at);
    }
}
