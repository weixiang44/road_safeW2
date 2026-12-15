<?php
namespace App\Services;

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
