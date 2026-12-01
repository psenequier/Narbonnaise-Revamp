<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abonnement d'agenda (US-206) : jeton personnel chiffré et son empreinte (recherche).
 * Rappel 3 jours avant le séjour (US-507) : préférence cochée par défaut, date d'envoi par réservation.
 * Décisions de Pascal du 1er déc. 2026.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('recoit_rappel_sejour')->default(true)->after('recoit_annonces_attribution');
            $table->text('agenda_jeton')->nullable();
            $table->char('agenda_empreinte', 64)->nullable()->unique();
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('rappel_envoye_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('rappel_envoye_le');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['agenda_empreinte']);
            $table->dropColumn(['recoit_rappel_sejour', 'agenda_jeton', 'agenda_empreinte']);
        });
    }
};
