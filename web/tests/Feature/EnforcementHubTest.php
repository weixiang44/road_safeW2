<?php

namespace Tests\Feature;

use App\Services\HubApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EnforcementHubTest extends TestCase
{
    // RoadSafe v2 — Verify both formats using fake HTTP and different actor and crew IDs.
    public function test_crew_action_separates_actor_and_target_in_both_modes(): void
    {
        config(['services.roadsafe_hub.url' => 'https://hub.test', 'services.roadsafe_hub.key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake(['hub.test/*' => Http::response(['ok' => true, 'returned' => 'removed'])]);
        $request = Request::create('/', 'DELETE', ['actor_id' => 'forged']);
        $request->setUserResolver(fn () => new class {
            public string $user_id = 'TEST_A';
            public string $account_status = 'Active';
            public function roleKey(): string { return 'police'; }
        });
        $payload = ['activity_id' => 'ENF0010', 'officer_id' => 'TEST_B'];
        foreach ([false, true] as $enabled) {
            config(['enforcement.procedure_contract' => $enabled]);
            app(HubApiService::class)->enforcementAction($request, 'remove_enforcement_crew', $payload);
        }
        Http::assertSentInOrder([
            fn ($r) => $r->url() === 'https://hub.test/api/pg/action/remove_enforcement_crew'
                && $r->method() === 'POST' && $r->data() === $payload,
            fn ($r) => $r->data() === ($payload + ['actor_id' => 'TEST_A']),
        ]);
    }
}
