<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sécurisation des assistants IA (décisions de Pascal du 9 déc. 2026) : résumé quotidien des
 * demandes, gardé 2 ans (le journal détaillé tourne sur 4 mois).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistants_stats_jour', function (Blueprint $table) {
            $table->id();
            $table->date('jour');
            $table->unsignedBigInteger('user_id')->default(0); // 0 : demande sans membre identifié
            $table->string('outil', 40);
            $table->unsignedInteger('demandes')->default(0);
            $table->unsignedInteger('actions')->default(0);
            $table->unsignedInteger('refus')->default(0);
            $table->unsignedInteger('blocages')->default(0);
            $table->unsignedBigInteger('duree_ms')->default(0);
            $table->unique(['jour', 'user_id', 'outil']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistants_stats_jour');
    }
};
