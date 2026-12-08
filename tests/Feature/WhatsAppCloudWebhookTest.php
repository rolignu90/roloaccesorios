<?php

namespace Tests\Feature;

use Tests\TestCase;

class WhatsAppCloudWebhookTest extends TestCase
{
    public function test_meta_verify_handshake(): void
    {
        $this->get('/api/whatsapp/webhook?'.http_build_query([
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'test-verify-token',
            'hub.challenge' => '1158201444',
        ]))->assertOk()->assertSee('1158201444', false);

        $this->get('/api/whatsapp/webhook?'.http_build_query([
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'wrong',
            'hub.challenge' => '1158201444',
        ]))->assertForbidden();
    }

    public function test_rejects_unsigned_payload(): void
    {
        $this->postJson('/api/whatsapp/webhook', [
            'object' => 'whatsapp_business_account',
            'entry' => [],
        ])->assertForbidden();
    }

    public function test_accepts_signed_payload_without_persisting_statuses(): void
    {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'statuses' => [[
                            'id' => 'wamid.OUT1',
                            'status' => 'sent',
                            'timestamp' => '1732470000',
                            'recipient_id' => '50364412030',
                        ]],
                    ],
                ]],
            ]],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'test-app-secret');

        $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk();
    }
}
