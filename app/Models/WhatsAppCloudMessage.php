<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppCloudMessage extends Model
{
    public const DIRECTION_INBOUND = 'inbound';

    public const DIRECTION_OUTBOUND = 'outbound';

    /** The migration names the table without the underscore Laravel would infer ("whats_app_"). */
    protected $table = 'whatsapp_cloud_messages';

    protected $fillable = [
        'wamid',
        'waba_id',
        'phone_number_id',
        'direction',
        'conversation_key',
        'wa_from',
        'wa_user_id',
        'contact_name',
        'type',
        'body',
        'group_id',
        'payload',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'datetime',
        ];
    }

    public function localPhone(): ?string
    {
        return Customer::normalizePhone($this->wa_from);
    }
}
