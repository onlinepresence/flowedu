<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metadata-only SMS log: never stores message bodies (they may carry
 * passwords). One row per API request (a broadcast is one row for many
 * recipients). Pruned by the sms:prune scheduled command.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('event', 80)->index();
            $table->unsignedInteger('recipient_count')->default(1);
            $table->string('recipient_masked', 40)->nullable();
            $table->string('status', 20)->index(); // sent | failed | skipped
            $table->string('reason', 40)->nullable();
            $table->string('provider_code', 40)->nullable();
            $table->string('provider_message_id', 100)->nullable();
            $table->unsignedTinyInteger('segments')->default(1);
            $table->unsignedInteger('credits')->default(0);
            $table->date('sent_date')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
