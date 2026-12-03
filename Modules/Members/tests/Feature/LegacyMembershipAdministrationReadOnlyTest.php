<?php

namespace Modules\Members\Tests\Feature;

use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Members\Http\Controllers\Admin\ApiMembershipController;
use Modules\Members\Repositories\MembershipRequestRepository;
use Modules\Members\Services\MemberRequestService;
use Tests\TestCase;

class LegacyMembershipAdministrationReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['integration.membership_admin_read_only' => true]);
    }

    public function test_member_request_service_rejects_status_changes(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Membership administration has moved to the new Saradhi portal.');

        app(MemberRequestService::class)->changeStatus([]);
    }

    public function test_member_request_service_rejects_confirmation(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Membership administration has moved to the new Saradhi portal.');

        app(MemberRequestService::class)->confirmRequest([]);
    }

    public function test_legacy_api_status_endpoint_returns_gone(): void
    {
        $controller = new ApiMembershipController(
            app(MemberRequestService::class),
            app(MembershipRequestRepository::class),
        );

        $response = $controller->changeStatus(Request::create('/api/member/request/change_status', 'POST'));

        $this->assertSame(410, $response->getStatusCode());
        $this->assertSame(
            'Membership administration has moved to the new Saradhi portal.',
            $response->getData(true)['message']
        );
    }

    public function test_legacy_api_confirmation_endpoint_returns_gone(): void
    {
        $controller = new ApiMembershipController(
            app(MemberRequestService::class),
            app(MembershipRequestRepository::class),
        );

        $response = $controller->confirmMembership(Request::create('/api/member/request/confirm', 'POST'));

        $this->assertSame(410, $response->getStatusCode());
    }
}
