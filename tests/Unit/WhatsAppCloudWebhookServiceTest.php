<?php

namespace Tests\Unit;

use App\Services\WhatsAppCloudWebhookService;
use Illuminate\Http\Request;
use Tests\TestCase;

class WhatsAppCloudWebhookServiceTest extends TestCase
{
    public function test_extracts_inbound_text_and_skips_status_webhooks(): void
    {
        $service = new WhatsAppCloudWebhookService;

        $rows = $service->extractMessages($this->inboundPayload());

        $this->assertCount(1, $rows);
        $this->assertSame('wamid.ORDER1', $rows[0]['wamid']);
        $this->assertSame('inbound', $rows[0]['direction']);
        $this->assertSame('64412030', $rows[0]['conversation_key']);
        $this->assertSame('Cesar Garay', $rows[0]['contact_name']);
        $this->assertSame('Foco LED ventilador 11.99 + 3 envío', $rows[0]['body']);

        $this->assertSame([], $service->extractMessages($this->statusPayload()));
    }

    public function test_verify_token_and_signature(): void
    {
        $service = new WhatsAppCloudWebhookService;

        $ok = Request::create('/api/whatsapp/webhook', 'GET', [
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'test-verify-token',
            'hub_challenge' => '12345',
        ]);
        $this->assertSame('12345', $service->verifyToken($ok));

        $bad = Request::create('/api/whatsapp/webhook', 'GET', [
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'nope',
            'hub_challenge' => '12345',
        ]);
        $this->assertNull($service->verifyToken($bad));

        $body = json_encode($this->inboundPayload(), JSON_THROW_ON_ERROR);
        $signed = Request::create('/api/whatsapp/webhook', 'POST', [], [], [], [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'test-app-secret'),
            'CONTENT_TYPE' => 'application/json',
        ], $body);
        $this->assertTrue($service->signatureIsValid($signed));

        $unsigned = Request::create('/api/whatsapp/webhook', 'POST', [], [], [], [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
            'CONTENT_TYPE' => 'application/json',
        ], $body);
        $this->assertFalse($service->signatureIsValid($unsigned));
    }

    /**
     * @return array<string, mixed>
     */
    private function inboundPayload(): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => [
                            'display_phone_number' => '50373361098',
                            'phone_number_id' => 'PHONE1',
                        ],
                        'contacts' => [[
                            'profile' => ['name' => 'Cesar Garay'],
                            'wa_id' => '50364412030',
                        ]],
                        'messages' => [[
                            'from' => '50364412030',
                            'id' => 'wamid.ORDER1',
                            'timestamp' => '1732470000',
                            'type' => 'text',
                            'text' => ['body' => 'Foco LED ventilador 11.99 + 3 envío'],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => 'PHONE1'],
                        'statuses' => [[
                            'id' => 'wamid.OUT1',
                            'status' => 'delivered',
                            'timestamp' => '1732470000',
                            'recipient_id' => '50364412030',
                        ]],
                    ],
                ]],
            ]],
        ];
    }
}
