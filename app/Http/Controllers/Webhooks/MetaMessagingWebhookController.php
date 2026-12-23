<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Messaging\MetaMessagingService;
use App\Services\Messaging\WhatsAppMessagingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class MetaMessagingWebhookController extends Controller
{
    public function __construct(private MetaMessagingService $meta, private WhatsAppMessagingService $whatsapp) {}

    public function __invoke(Request $request): SymfonyResponse
    {
        if ($request->isMethod('get')) {
            return $this->verify($request);
        }

        $signature = $request->header('X-Hub-Signature-256');
        $payload = $request->getContent();
        $valid = $this->meta->isValidSignature($payload, $signature);

        /** @var array<string, mixed> $data */
        $data = json_decode($payload, true) ?: [];
        Log::info('meta.webhook.received', [
            'valid_signature' => $valid,
            'object' => $data['object'] ?? null,
            'has_signature' => is_string($signature) && $signature !== '',
        ]);

        if (! $valid) {
            abort(403, 'Invalid signature.');
        }

        if (($data['object'] ?? null) === 'whatsapp_business_account') {
            $this->whatsapp->handleWebhook($data);
        } else {
            $this->meta->handleWebhook($data);
        }

        return response('EVENT_RECEIVED', 200);
    }

    private function verify(Request $request): SymfonyResponse
    {
        $verifyToken = $this->meta->verifyToken();
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && is_string($verifyToken) && hash_equals($verifyToken, (string) $token)) {
            return response((string) $challenge, 200);
        }

        abort(403, 'Invalid verification token.');
    }
}
