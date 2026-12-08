<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_cloud_messages', function (Blueprint $table) {
            $table->id();
            $table->string('wamid', 191)->unique();
            $table->string('waba_id', 64)->nullable();
            $table->string('phone_number_id', 64)->nullable();
            $table->string('direction', 16);
            $table->string('conversation_key', 80)->index();
            $table->string('wa_from', 32)->nullable()->index();
            $table->string('wa_user_id', 80)->nullable();
            $table->string('contact_name')->nullable();
            $table->string('type', 32)->nullable();
            $table->text('body')->nullable();
            $table->string('group_id', 191)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('received_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_cloud_messages');
    }
};
