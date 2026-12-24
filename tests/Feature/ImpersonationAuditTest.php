<?php

namespace Tests\Feature;

use App\Models\Administration;
use App\Models\Entity;
use App\Models\PaymentOperationAuditLog;
use App\Models\User;
use App\Models\UserActivityAuditLog;
use App\Services\AuditLogService;
use App\Services\PaymentOperationAuditService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ImpersonationAuditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_non_super_admin_cannot_impersonate(): void
    {
        $adminUser = User::where('panel_account_type', 'administration')->firstOrFail();
        $administration = Administration::findOrFail($adminUser->panel_account_id);

        $response = $this->actingAs($adminUser)
            ->post(route('impersonate.administration', $administration->id));

        $response->assertStatus(403);
    }

    public function test_super_admin_can_impersonate_administration_and_logs_real_actor(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $adminUser = User::where('panel_account_type', 'administration')->firstOrFail();
        $administration = Administration::findOrFail($adminUser->panel_account_id);

        $response = $this->actingAs($superAdmin)
            ->post(route('impersonate.administration', $administration->id));

        $response->assertRedirect(route('dashboard'));
        $this->assertSame($adminUser->id, Auth::id());
        $this->assertSame($superAdmin->id, session('impersonator_user_id'));

        $startLog = UserActivityAuditLog::where('event', UserActivityAuditLog::EVENT_IMPERSONATION_START)
            ->where('user_id', $adminUser->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($startLog);
        $this->assertSame($superAdmin->id, $startLog->impersonated_by_user_id);

        // Simulated audited operation during impersonation
        $req = Request::create('/test', 'POST');
        $req->setLaravelSession(session()->driver());
        app(PaymentOperationAuditService::class)->log(
            operationType: 'test_impersonated_op',
            userId: $adminUser->id,
            amount: 10.00,
            administrationId: $administration->id,
            request: $req
        );

        $payLog = PaymentOperationAuditLog::where('operation_type', 'test_impersonated_op')->latest('id')->first();
        $this->assertNotNull($payLog);
        $this->assertSame($adminUser->id, $payLog->user_id);
        $this->assertSame($superAdmin->id, $payLog->impersonated_by_user_id);

        // Stop impersonation
        $stopResp = $this->post(route('impersonate.stop'));
        $stopResp->assertRedirect(route('administrations.show', $administration->id));
        $this->assertSame($superAdmin->id, Auth::id());
        $this->assertNull(session('impersonator_user_id'));

        $stopLog = UserActivityAuditLog::where('event', UserActivityAuditLog::EVENT_IMPERSONATION_STOP)
            ->where('user_id', $adminUser->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($stopLog);
        $this->assertSame($superAdmin->id, $stopLog->impersonated_by_user_id);
    }

    public function test_super_admin_can_impersonate_entity_and_logs_entity_change(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $entityUser = User::where('panel_account_type', 'entity')->firstOrFail();
        $entity = Entity::findOrFail($entityUser->panel_account_id);

        $response = $this->actingAs($superAdmin)
            ->post(route('impersonate.entity', $entity->id));

        $response->assertRedirect(route('dashboard'));
        $this->assertSame($entityUser->id, Auth::id());
        $this->assertSame($superAdmin->id, session('impersonator_user_id'));

        $req = Request::create('/entities/update', 'POST');
        $req->setLaravelSession(session()->driver());
        app(AuditLogService::class)->logEntityFieldChange($entity, Auth::user(), 'phone', '111', '222', $req);

        $changeLog = UserActivityAuditLog::where('event', UserActivityAuditLog::EVENT_ENTITY_UPDATED)
            ->where('entity_id', $entity->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($changeLog);
        $this->assertSame($entityUser->id, $changeLog->user_id);
        $this->assertSame($superAdmin->id, $changeLog->impersonated_by_user_id);
    }
}
