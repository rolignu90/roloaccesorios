<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\WhatsAppCloudMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class WhatsAppCloudWebhookService
{
    public function isConfigured(): bool
    {
        return (string) config('whatsapp.cloud.verify_token', '') !== ''
            && (string) config('whatsapp.cloud.app_secret', '') !== '';
    }

    public function verifyToken(Request $request): ?string
    {
        $expected = (string) config('whatsapp.cloud.verify_token', '');
        $mode = (string) ($request->input('hub.mode') ?: $request->query('hub_mode', ''));
        $token = (string) ($request->input('hub.verify_token') ?: $request->query('hub_verify_token', ''));
        $challenge = (string) ($request->input('hub.challenge') ?: $request->query('hub_challenge', ''));

        if ($expected === '' || $mode !== 'subscribe' || $challenge === '') {
            return null;
        }

        return hash_equals($expected, $token) ? $challenge : null;
    }

    public function signatureIsValid(Request $request): bool
    {
        $secret = (string) config('whatsapp.cloud.app_secret', '');
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $header);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{stored: int, skipped: int}
     */
    public function ingest(array $payload): array
    {
        $stored = 0;
        $skipped = 0;

        foreach ($this->extractMessages($payload) as $row) {
            $message = WhatsAppCloudMessage::query()->firstOrCreate(
                ['wamid' => $row['wamid']],
                $row,
            );

            if ($message->wasRecentlyCreated) {
                $stored++;
            } else {
                $skipped++;
            }
        }

        return ['stored' => $stored, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function extractMessages(array $payload): array
    {
        $rows = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $wabaId = (string) ($entry['id'] ?? '');

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $field = (string) ($change['field'] ?? '');
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];

                if ($field === 'messages' && isset($value['statuses']) && empty($value['messages'])) {
                    continue;
                }

                $direction = $this->directionForField($field);
                if ($direction === null) {
                    continue;
                }

                $contacts = [];
                foreach ($value['contacts'] ?? [] as $contact) {
                    if (! is_array($contact)) {
                        continue;
                    }
                    $waId = (string) ($contact['wa_id'] ?? '');
                    if ($waId !== '') {
                        $contacts[$waId] = $contact;
                    }
                }

                $metadata = is_array($value['metadata'] ?? null) ? $value['metadata'] : [];
                $messages = $value['messages'] ?? $value['message_echoes'] ?? [];

                foreach ($messages as $message) {
                    if (! is_array($message)) {
                        continue;
                    }

                    $row = $this->mapMessage($message, $contacts, $metadata, $wabaId, $direction);
                    if ($row !== null) {
                        $rows[] = $row;
                    }
                }
            }
        }

        return $rows;
    }

    public function conversationText(string $conversationKey): string
    {
        $messages = WhatsAppCloudMessage::query()
            ->where('conversation_key', $conversationKey)
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $lines = [];
        foreach ($messages as $message) {
            if ($message->direction !== WhatsAppCloudMessage::DIRECTION_INBOUND) {
                continue;
            }

            $body = trim((string) $message->body);
            if ($body === '') {
                if (in_array($message->type, ['image', 'video', 'audio', 'document', 'sticker'], true)) {
                    $body = '['.$message->type.']';
                } else {
                    continue;
                }
            }

            $when = $message->received_at?->timezone(config('app.timezone'))->format('g:i a, j/n/Y') ?? '';
            $name = $message->contact_name ?: ($message->localPhone() ?: 'WhatsApp');
            $lines[] = '['.$when.'] '.$name.': '.$body;
        }

        return implode("\n", $lines);
    }

    private function directionForField(string $field): ?string
    {
        return match ($field) {
            'messages', 'smb_message_echoes' => $field === 'smb_message_echoes'
                ? WhatsAppCloudMessage::DIRECTION_OUTBOUND
                : WhatsAppCloudMessage::DIRECTION_INBOUND,
            'history' => WhatsAppCloudMessage::DIRECTION_INBOUND,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, array<string, mixed>>  $contacts
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>|null
     */
    private function mapMessage(array $message, array $contacts, array $metadata, string $wabaId, string $direction): ?array
    {
        $wamid = (string) ($message['id'] ?? '');
        if ($wamid === '') {
            return null;
        }

        $from = (string) ($message['from'] ?? $message['recipient_id'] ?? '');
        $userId = (string) ($message['from_user_id'] ?? $message['recipient_user_id'] ?? '');
        $contact = $contacts[$from] ?? [];
        $name = (string) (data_get($contact, 'profile.name') ?: '');
        $type = (string) ($message['type'] ?? 'text');
        $timestamp = (int) ($message['timestamp'] ?? time());

        $conversationKey = $this->conversationKey($from, $userId, (string) ($message['group_id'] ?? ''));

        return [
            'wamid' => $wamid,
            'waba_id' => $wabaId !== '' ? $wabaId : null,
            'phone_number_id' => (string) ($metadata['phone_number_id'] ?? '') ?: null,
            'direction' => $direction,
            'conversation_key' => $conversationKey,
            'wa_from' => $from !== '' ? $from : null,
            'wa_user_id' => $userId !== '' ? $userId : null,
            'contact_name' => $name !== '' ? $name : null,
            'type' => $type !== '' ? $type : 'text',
            'body' => $this->bodyFromMessage($message, $type),
            'group_id' => (string) ($message['group_id'] ?? '') ?: null,
            'payload' => $message,
            'received_at' => Carbon::createFromTimestamp($timestamp, 'UTC'),
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function bodyFromMessage(array $message, string $type): ?string
    {
        $body = match ($type) {
            'text' => (string) data_get($message, 'text.body', ''),
            'image' => (string) data_get($message, 'image.caption', ''),
            'video' => (string) data_get($message, 'video.caption', ''),
            'document' => (string) data_get($message, 'document.caption', data_get($message, 'document.filename', '')),
            'button' => (string) data_get($message, 'button.text', ''),
            'interactive' => (string) data_get($message, 'interactive.button_reply.title', data_get($message, 'interactive.list_reply.title', '')),
            default => '',
        };

        $body = trim($body);

        return $body !== '' ? $body : null;
    }

    private function conversationKey(string $from, string $userId, string $groupId): string
    {
        if ($groupId !== '') {
            return 'grp-'.substr($groupId, 0, 60);
        }

        $phone = Customer::normalizePhone($from);
        if ($phone) {
            return $phone;
        }

        if ($from !== '') {
            return substr($from, 0, 32);
        }

        return $userId !== '' ? 'uid-'.substr($userId, 0, 60) : 'unknown';
    }
}
