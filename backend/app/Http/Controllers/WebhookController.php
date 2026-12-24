<?php

namespace App\Http\Controllers;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignEventType;
use App\Models\CampaignContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function handle(Request $request)
    {
        if (! $this->isFromMailgun($request)) {
            Log::warning('Mailgun webhook refused: the signature is missing or wrong');

            return response()->json(['message' => 'invalid signature'], 400);
        }

        /* ── Resolve the CampaignContact ────────────────────────────── */
        $event = (array) $request->input('event-data', []);
        $messageId = trim($event['message']['headers']['message-id'] ?? '', '<> ');

        if (! $messageId) {
            return response()->json(['message' => 'missing message-id'], 422);
        }

        $contact = CampaignContact::query()
            ->where('provider_message_id', $messageId)
            ->orWhere('provider_message_id', "<$messageId>")            // match either style
            ->first();

        if (! $contact) {
            Log::warning('Mailgun webhook: message-id not found', ['id' => $messageId]);

            return response()->json(['message' => 'contact not found'], 404);
        }

        /* ── Persist the event & update aggregates ─────────────────── */
        $eventEnum = match (true) {
            ($event['event'] ?? null) === 'opened' => CampaignEventType::Open,
            ($event['event'] ?? null) === 'clicked' => CampaignEventType::Click,
            ($event['event'] ?? null) === 'complained' => CampaignEventType::Complaint,
            // Mailgun keeps trying after a temporary failure, so only a permanent one is a bounce.
            ($event['event'] ?? null) === 'failed' && ($event['severity'] ?? null) === 'permanent' => CampaignEventType::Bounce,
            default => CampaignEventType::Other,
        };

        $eventModel = $contact->events()->create([
            'type' => $eventEnum,
            'data' => $event,
            'created_at' => now(),
        ]);

        match ($eventEnum) {
            CampaignEventType::Open => $contact->update([
                // A click says more than an open, so a later open does not replace it.
                'status' => $contact->status === CampaignContactStatus::Clicked ? $contact->status : CampaignContactStatus::Opened,
                'opened_at' => $eventModel->created_at,
            ]),
            CampaignEventType::Click => $contact->update([
                'status' => CampaignContactStatus::Clicked,
                'clicked_at' => $eventModel->created_at,
            ]),
            CampaignEventType::Bounce,
            CampaignEventType::Complaint => $contact->update([
                'status' => CampaignContactStatus::Bounced,
                'bounced_at' => $eventModel->created_at,
                'error_message' => $event['delivery-status']['description'] ?? null,
            ]),
            default => null,
        };

        return response()->json(['message' => 'ok']);
    }

    /** With no key set up, nothing can be checked, so everything is refused. */
    private function isFromMailgun(Request $request): bool
    {
        $key = (string) (config('services.mailgun.signing_secret') ?: config('services.mailgun.secret'));
        $sent = $request->input('signature');
        if ($key === '' || ! is_array($sent)) {
            return false;
        }
        foreach (['timestamp', 'token', 'signature'] as $part) {
            if (! is_string($sent[$part] ?? null)) {
                return false;
            }
        }

        return hash_equals(hash_hmac('sha256', $sent['timestamp'].$sent['token'], $key), $sent['signature']);
    }
}
