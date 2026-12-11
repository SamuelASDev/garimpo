<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Modelo de currículo escolhido pela pessoa: "garimpo" (padrão) ou "classico". */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('resume_model', 20)->default('garimpo')->after('ai_consent_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('resume_model');
        });
    }
};
