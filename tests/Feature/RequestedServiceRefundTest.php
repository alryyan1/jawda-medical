<?php

namespace Tests\Feature;

use App\Models\DoctorVisit;
use App\Models\PaymentMethod;
use App\Models\RequestedService;
use App\Models\RequestedServiceDeposit;
use App\Models\RequestedServiceRefund;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RequestedServiceRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'طلب استرجاع خدمه', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'تطبيق استرجاع خدمه', 'guard_name' => 'web']);
    }

    private function requester(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('طلب استرجاع خدمه');

        return $user;
    }

    private function approver(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('تطبيق استرجاع خدمه');

        return $user;
    }

    private function paidRequestedService(DoctorVisit $visit, float $amountPaid = 100.0): RequestedService
    {
        $requestedService = RequestedService::factory()->create([
            'doctorvisits_id' => $visit->id,
            'price' => $amountPaid,
            'count' => 1,
            'discount' => 0,
            'discount_per' => 0,
            'endurance' => 0,
            'amount_paid' => 0,
            'is_paid' => false,
        ]);

        if ($amountPaid > 0) {
            RequestedServiceDeposit::create([
                'requested_service_id' => $requestedService->id,
                'amount' => $amountPaid,
                'user_id' => $requestedService->user_id,
                'is_bank' => false,
            ]);
            $requestedService->update(['is_paid' => true]);
        }

        return $requestedService;
    }

    public function test_store_creates_pending_refund_request_for_a_paid_requested_service(): void
    {
        $requester = $this->requester();
        Sanctum::actingAs($requester);

        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);

        $response = $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests", [
            'reason' => 'طلب العميل',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.amount', 100.0);
        $response->assertJsonPath('data.requested_by', $requester->id);
        $response->assertJsonPath('data.applied_at', null);

        $this->assertDatabaseHas('requested_service_refunds', [
            'requested_service_id' => $requestedService->id,
            'requested_by' => $requester->id,
            'reason' => 'طلب العميل',
        ]);
        $this->assertNull($requestedService->fresh()->refunded_at);
    }

    public function test_store_rejects_when_amount_paid_is_zero(): void
    {
        Sanctum::actingAs($this->requester());

        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 0.0);

        $response = $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests");

        $response->assertStatus(422);
    }

    public function test_store_rejects_when_already_refunded(): void
    {
        Sanctum::actingAs($this->requester());

        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);
        $requestedService->update(['refunded_at' => now()]);

        $response = $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests");

        $response->assertStatus(422);
    }

    public function test_store_rejects_when_a_pending_request_already_exists(): void
    {
        Sanctum::actingAs($this->requester());

        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);

        $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests")->assertStatus(201);
        $response = $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests");

        $response->assertStatus(422);
    }

    public function test_store_rejects_without_the_request_permission(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);

        $response = $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests");

        $response->assertStatus(403);
    }

    public function test_apply_reverses_payment_and_marks_the_requested_service_refunded(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);
        $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests")->assertStatus(201);
        $refund = RequestedServiceRefund::where('requested_service_id', $requestedService->id)->first();

        $approver = $this->approver();
        Sanctum::actingAs($approver);
        $cashId = PaymentMethod::where('code', 'cash')->value('id');

        $response = $this->postJson("/api/requested-service-refunds/{$refund->id}/apply", [
            'payment_method_id' => $cashId,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.applied_by', $approver->id);
        $response->assertJsonPath('data.payment_method_id', $cashId);

        $requestedService->refresh();
        $this->assertSame(0.0, (float) $requestedService->amount_paid);
        $this->assertFalse((bool) $requestedService->is_paid);
        $this->assertNotNull($requestedService->refunded_at);
        $this->assertSame(0, $requestedService->deposits()->count());
    }

    public function test_apply_rejects_double_apply(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);
        $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests")->assertStatus(201);
        $refund = RequestedServiceRefund::where('requested_service_id', $requestedService->id)->first();

        Sanctum::actingAs($this->approver());
        $cashId = PaymentMethod::where('code', 'cash')->value('id');

        $this->postJson("/api/requested-service-refunds/{$refund->id}/apply", ['payment_method_id' => $cashId])
            ->assertStatus(200);

        $response = $this->postJson("/api/requested-service-refunds/{$refund->id}/apply", ['payment_method_id' => $cashId]);

        $response->assertStatus(422);
    }

    public function test_apply_requires_a_payment_method(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);
        $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests")->assertStatus(201);
        $refund = RequestedServiceRefund::where('requested_service_id', $requestedService->id)->first();

        Sanctum::actingAs($this->approver());

        $response = $this->postJson("/api/requested-service-refunds/{$refund->id}/apply", []);

        $response->assertStatus(422);
    }

    public function test_apply_rejects_without_the_apply_permission(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $requestedService = $this->paidRequestedService($visit, 100.0);
        $this->postJson("/api/requested-services/{$requestedService->id}/refund-requests")->assertStatus(201);
        $refund = RequestedServiceRefund::where('requested_service_id', $requestedService->id)->first();

        Sanctum::actingAs(User::factory()->create());
        $cashId = PaymentMethod::where('code', 'cash')->value('id');

        $response = $this->postJson("/api/requested-service-refunds/{$refund->id}/apply", ['payment_method_id' => $cashId]);

        $response->assertStatus(403);
    }

    public function test_index_defaults_to_pending_requests_only(): void
    {
        Sanctum::actingAs($this->requester());
        $visit = DoctorVisit::factory()->create();
        $pendingRequest = $this->paidRequestedService($visit, 50.0);
        $appliedRequest = $this->paidRequestedService($visit, 75.0);

        $this->postJson("/api/requested-services/{$pendingRequest->id}/refund-requests")->assertStatus(201);
        $this->postJson("/api/requested-services/{$appliedRequest->id}/refund-requests")->assertStatus(201);
        $appliedRefund = RequestedServiceRefund::where('requested_service_id', $appliedRequest->id)->first();

        $approver = $this->approver();
        Sanctum::actingAs($approver);
        $cashId = PaymentMethod::where('code', 'cash')->value('id');
        $this->postJson("/api/requested-service-refunds/{$appliedRefund->id}/apply", ['payment_method_id' => $cashId])
            ->assertStatus(200);

        $response = $this->getJson('/api/requested-service-refunds');

        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('requested_service_id')->all();
        $this->assertContains($pendingRequest->id, $ids);
        $this->assertNotContains($appliedRequest->id, $ids);
    }
}
