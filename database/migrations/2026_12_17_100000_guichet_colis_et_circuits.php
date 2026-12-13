<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Le guichet colis tient sa caisse : ses gestes s'y rattachent et figurent sur le bordereau. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caisses', function (Blueprint $table) {
            $table->foreignId('gare_id')->nullable()->after('compagnie_id')->constrained('gares')->nullOnDelete();
            $table->json('billetage')->nullable()->after('montant_fermeture');
        });
        Schema::table('colis_evenements', function (Blueprint $table) {
            $table->foreignId('caisse_id')->nullable()->after('user_id')->constrained('caisses')->nullOnDelete();
        });
        // À qui va l'argent après celui qui l'a compté : la comptabilité, sauf circuit contraire.
        Schema::table('bordereaux_recap', function (Blueprint $table) {
            $table->string('circuit', 20)->default('finance')->after('statut');
        });

        // Dépôts, annulations et remises avec garde connaissent déjà leur caisse.
        foreach (['enregistre' => 'caisse_id', 'annule' => 'caisse_id', 'retire' => 'frais_garde_caisse_id'] as $statut => $colonne) {
            DB::statement("UPDATE colis_evenements SET caisse_id = (SELECT c.{$colonne} FROM colis c WHERE c.id = colis_evenements.colis_id) WHERE statut = ?", [$statut]);
        }
    }

    public function down(): void
    {
        Schema::table('bordereaux_recap', fn (Blueprint $table) => $table->dropColumn('circuit'));
        Schema::table('colis_evenements', fn (Blueprint $table) => $table->dropConstrainedForeignId('caisse_id'));
        Schema::table('caisses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gare_id');
            $table->dropColumn('billetage');
        });
    }
};
