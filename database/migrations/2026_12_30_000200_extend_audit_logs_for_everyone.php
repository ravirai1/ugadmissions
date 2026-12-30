<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** audit_logs now holds every action by staff, applicants and the system, with old and new values. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // plain columns, no foreign keys: history must survive when an account or application is deleted
            $table->unsignedBigInteger('user_id')->nullable()->after('admin_id')->index();
            $table->string('actor_type', 10)->default('staff')->after('user_id')->index();
            $table->unsignedBigInteger('application_id')->nullable()->after('actor_type')->index();
            $table->index(['subject_type', 'subject_id', 'id']);
            $table->json('old_values')->nullable()->after('meta');
            $table->json('new_values')->nullable()->after('old_values');
            $table->string('url', 255)->nullable()->after('ip');
            $table->string('user_agent', 255)->nullable()->after('url');
        });
        // older rows were all written by staff actions or the system
        DB::table('audit_logs')->whereNull('admin_id')->update(['actor_type' => 'system']);
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id', 'id']);
            $table->dropIndex(['user_id']);
            $table->dropIndex(['application_id']);
            $table->dropIndex(['actor_type']);
            $table->dropColumn(['user_id', 'application_id', 'actor_type', 'old_values', 'new_values', 'url', 'user_agent']);
        });
    }
};
