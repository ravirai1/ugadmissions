<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Addresses Amazon SES reported as a permanent bounce or a spam complaint. The portal stops emailing them.
        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason', 20);           // bounce | complaint | manual
            $table->string('detail', 500)->nullable();
            $table->string('ses_message_id', 100)->nullable();
            $table->unsignedInteger('blocked_count')->default(0); // emails not sent since
            $table->timestamp('last_blocked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');
    }
};
