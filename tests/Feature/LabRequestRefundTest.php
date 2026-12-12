<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\DoctorVisit;
use App\Models\LabRequest;
use App\Models\LabRequestRefund;
use App\Models\MainTest;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LabRequestRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'طلب استرجاع فحص', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'تطبيق استرجاع فحص', 'guard_name' => 'web']);
    }

    private function mainTest(): MainTest
    {
        $container = Container::firstOrCreate(['container_name' => 'Default']);

        return MainTest::create([
            'main_test_name' => 'CBC',
            'container_id' => $container->id,
        ]);
    }

    private function requester(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('طلب استرجاع فحص');

        return $user;
    }

    private function approver(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('تطبيق استرجاع فحص');

        return $user;
    }

    private function paidLabRequest(DoctorVisit $visit, float $amountPaid = 100.0): LabRequest
    {
        return LabRequest::create([
            'main_test_id' => $this->mainTest()->id,
            'pid' => $visit->patient_id,
            'doctor_visit_id' => $visit->id,
            'price' => $amountPaid,
            'count' => 1,
            'discount_per' => 0,
            'endurance' => 0,
            'amount_paid' => $amountPaid,
            'is_paid' => true,
            'is_bankak' => false,
        ]);
    }

    public function test_store_creates_pending_refund_request_for_a_paid_lab_request(): void
    {
        $requester = $this->requester();
        Sanctum::actingAs($requester);

        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);

        $response = $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests", [
            'reason' => 'طلب العميل',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.amount', 100.0);
        $response->assertJsonPath('data.requested_by', $requester->id);
        $response->assertJsonPath('data.applied_at', null);

        $this->assertDatabaseHas('lab_request_refunds', [
            'lab_request_id' => $labrequest->id,
            'requested_by' => $requester->id,
            'reason' => 'طلب العميل',
        ]);
        $this->assertNull($labrequest->fresh()->refunded_at);
    }

    public function test_store_rejects_when_amount_paid_is_zero(): void
    {
        Sanctum::actingAs($this->requester());

        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 0.0);
        $labrequest->update(['is_paid' => false]);

        $response = $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests");

        $response->assertStatus(422);
    }

    public function test_store_rejects_when_already_refunded(): void
    {
        Sanctum::actingAs($this->requester());

        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);
        $labrequest->update(['refunded_at' => now()]);

        $response = $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests");

        $response->assertStatus(422);
    }

    public function test_store_rejects_when_a_pending_request_already_exists(): void
    {
        Sanctum::actingAs($this->requester());

        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);

        $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests")->assertStatus(201);
        $response = $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests");

        $response->assertStatus(422);
    }

    public function test_store_rejects_without_the_request_permission(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);

        $response = $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests");

        $response->assertStatus(403);
    }

    public function test_apply_reverses_payment_and_marks_the_lab_request_refunded(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);
        $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests")->assertStatus(201);
        $refund = LabRequestRefund::where('lab_request_id', $labrequest->id)->first();

        $approver = $this->approver();
        Sanctum::actingAs($approver);
        $cashId = PaymentMethod::where('code', 'cash')->value('id');

        $response = $this->postJson("/api/lab-request-refunds/{$refund->id}/apply", [
            'payment_method_id' => $cashId,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.applied_by', $approver->id);
        $response->assertJsonPath('data.payment_method_id', $cashId);

        $labrequest->refresh();
        $this->assertSame(0.0, (float) $labrequest->amount_paid);
        $this->assertFalse((bool) $labrequest->is_paid);
        $this->assertNotNull($labrequest->refunded_at);
    }

    public function test_apply_rejects_double_apply(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);
        $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests")->assertStatus(201);
        $refund = LabRequestRefund::where('lab_request_id', $labrequest->id)->first();

        Sanctum::actingAs($this->approver());
        $cashId = PaymentMethod::where('code', 'cash')->value('id');

        $this->postJson("/api/lab-request-refunds/{$refund->id}/apply", ['payment_method_id' => $cashId])
            ->assertStatus(200);

        $response = $this->postJson("/api/lab-request-refunds/{$refund->id}/apply", ['payment_method_id' => $cashId]);

        $response->assertStatus(422);
    }

    public function test_apply_requires_a_payment_method(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);
        $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests")->assertStatus(201);
        $refund = LabRequestRefund::where('lab_request_id', $labrequest->id)->first();

        Sanctum::actingAs($this->approver());

        $response = $this->postJson("/api/lab-request-refunds/{$refund->id}/apply", []);

        $response->assertStatus(422);
    }

    public function test_apply_rejects_without_the_apply_permission(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);
        $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests")->assertStatus(201);
        $refund = LabRequestRefund::where('lab_request_id', $labrequest->id)->first();

        Sanctum::actingAs(User::factory()->create());
        $cashId = PaymentMethod::where('code', 'cash')->value('id');

        $response = $this->postJson("/api/lab-request-refunds/{$refund->id}/apply", ['payment_method_id' => $cashId]);

        $response->assertStatus(403);
    }

    public function test_index_defaults_to_pending_requests_only(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $pendingRequest = $this->paidLabRequest($visit, 50.0);
        $appliedRequest = $this->paidLabRequest($visit, 75.0);

        $this->postJson("/api/labrequests/{$pendingRequest->id}/refund-requests")->assertStatus(201);
        $this->postJson("/api/labrequests/{$appliedRequest->id}/refund-requests")->assertStatus(201);
        $appliedRefund = LabRequestRefund::where('lab_request_id', $appliedRequest->id)->first();

        $approver = $this->approver();
        Sanctum::actingAs($approver);
        $cashId = PaymentMethod::where('code', 'cash')->value('id');
        $this->postJson("/api/lab-request-refunds/{$appliedRefund->id}/apply", ['payment_method_id' => $cashId])
            ->assertStatus(200);

        $response = $this->getJson('/api/lab-request-refunds');

        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('lab_request_id')->all();
        $this->assertContains($pendingRequest->id, $ids);
        $this->assertNotContains($appliedRequest->id, $ids);
    }

    public function test_unpay_and_cancel_payment_are_rejected_while_a_refund_is_pending(): void
    {
        $user = $this->requester();
        Sanctum::actingAs($user);
        $visit = DoctorVisit::factory()->create();
        $labrequest = $this->paidLabRequest($visit, 100.0);
        $labrequest->update(['user_deposited' => $user->id]);

        $this->postJson("/api/labrequests/{$labrequest->id}/refund-requests")->assertStatus(201);

        $this->postJson("/api/labrequests/{$labrequest->id}/unpay")->assertStatus(400);
        $this->postJson("/api/lab-requests/{$labrequest->id}/cancel-payment")->assertStatus(400);
    }
}
