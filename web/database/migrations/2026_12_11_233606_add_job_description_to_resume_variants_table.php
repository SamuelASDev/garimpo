<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Texto inteiro de uma vaga (colado pela pessoa) para a IA usar como alvo da variação. */
    public function up(): void
    {
        Schema::table('resume_variants', function (Blueprint $table) {
            $table->text('job_description')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('resume_variants', function (Blueprint $table) {
            $table->dropColumn('job_description');
        });
    }
};
