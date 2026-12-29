<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The CUET part of merit (out of 85) is fixed when the call letter is issued, so later edits cannot move it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_letters', function (Blueprint $table) {
            $table->decimal('cuet_raw', 7, 2)->nullable()->after('meeting_link');  // verified CUET total used
            $table->unsignedSmallInteger('cuet_max')->nullable()->after('cuet_raw'); // maximum for the papers counted
            $table->decimal('cuet_part', 6, 2)->nullable()->after('cuet_max');     // out of the CUET weight (85)
        });
    }

    public function down(): void
    {
        Schema::table('call_letters', function (Blueprint $table) {
            $table->dropColumn(['cuet_raw', 'cuet_max', 'cuet_part']);
        });
    }
};
