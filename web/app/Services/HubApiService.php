<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class HubApiService
{
    private function client()
    {
        return Http::baseUrl(rtrim(config('services.roadsafe_hub.url'), '/'))
            ->withHeaders([
                'X-API-Key' => config('services.roadsafe_hub.key'),
                'Accept' => 'application/json',
            ])
            ->timeout(15);
    }

    public function procedureContract(): bool
    {
        return config('enforcement.procedure_contract', false) === true;
    }

    public function enforcementAction(Request $request, string $name, array $params): array
    {
        $user = $request->user();
        abort_unless($user && $user->roleKey() === 'police' && $user->account_status === 'Active', 403);
        $actor = (string) $user->user_id;
        abort_unless(trim($actor) !== '' && strlen($actor) <= 20, 403);

        // The case action requires the signed-in officer even during a partial Hub rollout.
        unset($params['actor_id']);
        if ($name === 'record_case_violation' || $this->procedureContract()) {
            $params['actor_id'] = $actor;
            if ($name === 'record_violation_evidence') {
                unset($params['violation_evidence_id']);
            }
        }

        return $this->postAction('pg', $name, $params);
    }

    public function health()
    {
        return $this->client()
            ->get('/health')
            ->throw()
            ->json();
    }

    public function backup(string $source)
{
    return $this->client()
        ->timeout(120)
        ->get('/api/' . $source . '/backup')
        ->throw()
        ->json();
}

    public function federated(string $name, ?string $sources = null)
    {
        $params = [];

        if ($sources !== null) {
            $params['sources'] = $sources;
        }

        return $this->client()
            ->get('/api/federated/' . $name, $params)
            ->throw()
            ->json();
    }


public function query(string $source, string $name, array $params = [])
{
    return $this->client()
        ->get('/api/' . $source . '/query/' . $name, $params)
        ->throw()
        ->json();
}

public function postAction(string $source, string $name, array $params = []): array
{
    return $this->client()
        ->post('/api/' . $source . '/action/' . $name, $params)
        ->throw()
        ->json();
}

}
