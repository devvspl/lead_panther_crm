<?php

namespace App\Traits;

use App\Models\PortalAccount;
use App\Models\WebhookLog;
use Illuminate\Http\Request;

trait LogsWebhookPayload
{
    protected function logWebhookPayload(PortalAccount $account, Request $request): WebhookLog
    {
        try {
            if ($request->isJson()) {
                $decoded = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($decoded)) throw new \JsonException('Expected a JSON object');
            }
            $payload = $request->all();
            // Reject invalid bytes rather than logging an empty payload or substituting characters.
            json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payload' => 'Webhook payload must contain valid UTF-8 JSON/text.']);
        }

        // Redact sensitive credentials and signatures before logging to database
        $sensitiveKeys = ['authorization', 'signature', 'app_secret', 'access_token', 'secret', 'password', 'api_key'];

        foreach ($sensitiveKeys as $key) {
            if (isset($payload[$key])) {
                $payload[$key] = '[REDACTED_SECRET]';
            }
        }

        return WebhookLog::create([
            'portal_account_id' => $account->id,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'received_at' => now(),
            'processed' => false,
            'error_message' => null,
        ]);
    }
}
