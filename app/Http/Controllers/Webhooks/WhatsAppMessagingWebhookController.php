<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Messaging\WhatsAppMessagingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class WhatsAppMessagingWebhookController extends Controller
{
    public function __construct(private WhatsAppMessagingService $whatsapp) {}

    public function __invoke(Request $request): SymfonyResponse
    {
        if ($request->isMethod('get')) {
            $verifyToken = $this->whatsapp->verifyToken();
            $mode = $request->query('hub_mode');
            $token = $request->query('hub_verify_token');
            $challenge = $request->query('hub_challenge');

            if ($mode === 'subscribe' && is_string($verifyToken) && hash_equals($verifyToken, (string) $token)) {
                return response((string) $challenge, 200);
            }

            abort(403, 'Invalid verification token.');
        }

        $signature = $request->header('X-Hub-Signature-256');
        $payload = $request->getContent();
        $valid = $this->whatsapp->isValidSignature($payload, $signature);

        /** @var array<string, mixed> $data */
        $data = json_decode($payload, true) ?: [];
        Log::info('whatsapp.webhook.received', [
            'valid_signature' => $valid,
            'object' => $data['object'] ?? null,
            'has_signature' => is_string($signature) && $signature !== '',
        ]);

        if (! $valid) {
            abort(403, 'Invalid signature.');
        }

        $this->whatsapp->handleWebhook($data);

        return response('EVENT_RECEIVED', 200);
    }
}
