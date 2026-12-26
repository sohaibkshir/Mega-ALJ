<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SubscriberLookup
{
    public function findName(?string $username): ?string
    {
        if (! $username) {
            return null;
        }

        $baseUrl = rtrim((string) config('radius.url'), '/');
        if ($baseUrl === '') {
            return null;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('radius.timeout', 5))
                ->withHeaders(['X-Api-Key' => (string) config('radius.api_key')])
                ->post("{$baseUrl}/get_user_by_username", [
                    'username' => $username,
                ]);
        } catch (ConnectionException $exception) {
            // Avoid 500 errors when the external RADIUS server is temporarily unreachable.
            Log::warning('RADIUS lookup connection failed', [
                'username' => $username,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        return $response->json('error') === false
            ? $response->json('data.name')
            : null;
    }
}
