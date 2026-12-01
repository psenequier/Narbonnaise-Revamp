<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Décision de Pascal du 1er déc. 2026 : le journal montre le login (adresse e-mail) de l'auteur
 * de chaque action, recopié au moment de l'action pour rester lisible si l'adresse change.
 * Les lignes existantes reçoivent l'adresse actuelle de leur auteur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal', function (Blueprint $table) {
            $table->string('auteur_login', 190)->nullable()->after('user_id');
        });

        DB::table('journal')->whereNotNull('user_id')->orderBy('id')->chunkById(500, function ($lignes) {
            $emails = DB::table('users')->whereIn('id', $lignes->pluck('user_id')->unique())->pluck('email', 'id');
            foreach ($lignes as $l) {
                $email = $emails[$l->user_id] ?? null;
                if ($email !== null) {
                    DB::table('journal')->where('id', $l->id)->update(['auteur_login' => $email]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('journal', function (Blueprint $table) {
            $table->dropColumn('auteur_login');
        });
    }
};
