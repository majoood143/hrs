<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;

/**
 * The plugin's client, keeping the reason of a refused request. Evolution 2.3 answers 400 "Bad Request"
 * whatever went wrong while sending: response.message holds the error as a text ("Error: Connection
 * Closed"), or an object ({exists: false}) for a number that is not on WhatsApp.
 */
final class ReasonedEvolutionClient extends EvolutionClient
{
    protected function handleResponse(Response $response): array
    {
        $reason = $response->status() === 400 ? $response->json('response.message.0') : null;

        if (is_string($reason)) {
            Log::error('Evolution API Error', ['status' => 400, 'body' => $response->json()]);

            throw new EvolutionFault("Evolution API error: {$reason}", 400);
        }

        return parent::handleResponse($response);
    }
}
