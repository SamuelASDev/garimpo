<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada variação e cada currículo por vaga guarda o modelo com que foi criado:
 * trocar o modelo na conta muda só o principal e os próximos, não os que já existem.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['resume_tailorings', 'resume_variants'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('resume_model', 20)->default('garimpo')->after('user_id');
            });
            // Os que já existem ficam com o modelo que a pessoa usa hoje (é o que ela está vendo).
            DB::table($table)->whereIn('user_id', DB::table('users')->where('resume_model', 'classico')->select('id'))->update(['resume_model' => 'classico']);
        }
    }

    public function down(): void
    {
        foreach (['resume_tailorings', 'resume_variants'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('resume_model');
            });
        }
    }
};
