<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuet_updates', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20)->default('news');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->date('event_date')->nullable(); // for "Important dates": the date of the event
            $table->string('event_date_label', 60)->nullable(); // e.g. "Second week of May"
            $table->string('link_url', 500)->nullable();
            $table->string('link_label', 60)->nullable();
            $table->string('source', 20)->default('college');
            $table->boolean('is_published')->default(true);
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_published', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuet_updates');
    }
};
