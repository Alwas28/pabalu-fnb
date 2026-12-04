<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ID outlet di pabalu.id (sumber data outlet) yang tertaut ke outlet lokal F&B. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->string('pabalu_outlet_id', 64)->nullable()->unique()->after('business_id');
        });
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropUnique(['pabalu_outlet_id']);
            $table->dropColumn('pabalu_outlet_id');
        });
    }
};
