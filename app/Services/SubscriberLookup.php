<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SubscriberLookup
{
    public function findName(?string $username): ?string
    {
        $result = $this->lookup($username);

        return $result['status'] === 'found' ? $result['name'] : null;
    }

    /**
     * @return array{status: 'found'|'not_found'|'unavailable', name: ?string}
     */
    public function lookup(?string $username): array
    {
        if (! $username) {
            return ['status' => 'not_found', 'name' => null];
        }

        $baseUrl = rtrim((string) config('radius.url'), '/');
        if ($baseUrl === '') {
            return ['status' => 'unavailable', 'name' => null];
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('radius.timeout', 5))
                ->withHeaders(['X-Api-Key' => (string) config('radius.api_key')])
                ->post("{$baseUrl}/get_user_by_username", [
                    'username' => $username,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('RADIUS lookup connection failed', [
                'username' => $username,
                'message' => $exception->getMessage(),
            ]);

            return ['status' => 'unavailable', 'name' => null];
        }

        if (! $response->successful()) {
            return ['status' => 'unavailable', 'name' => null];
        }

        return $response->json('error') === false
            ? ['status' => 'found', 'name' => $response->json('data.name')]
            : ['status' => 'not_found', 'name' => null];
    }
}
