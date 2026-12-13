<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('colis', function (Blueprint $table) {
            // Lus à chaque relance et à chaque calcul de garde : les rechercher dans l'historique serait lent.
            $table->timestamp('arrive_at')->nullable()->after('statut');
            $table->timestamp('retire_at')->nullable()->after('arrive_at');
            // Garde facturée à la remise, dans la caisse de l'agent qui remet (pas celle du dépôt).
            $table->unsignedInteger('frais_garde')->default(0)->after('montant');
            $table->foreignId('frais_garde_caisse_id')->nullable()->after('frais_garde')->constrained('caisses')->nullOnDelete();
            $table->foreignId('garde_exoneree_par')->nullable()->after('frais_garde_caisse_id')->constrained('users')->nullOnDelete();

            $table->index(['statut', 'arrive_at']);
        });

        foreach (['arrive' => 'arrive_at', 'retire' => 'retire_at'] as $statut => $colonne) {
            DB::statement("UPDATE colis SET {$colonne} = (SELECT MAX(e.created_at) FROM colis_evenements e WHERE e.colis_id = colis.id AND e.statut = ?)", [$statut]);
        }

        // Colis déclaré perdu : ce que la compagnie doit au client, puis ce qu'elle lui a versé.
        Schema::create('colis_pertes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colis_id')->unique()->constrained('colis')->cascadeOnDelete();
            $table->string('motif', 500);
            $table->unsignedInteger('montant');
            $table->foreignId('decide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('beneficiaire', 100)->nullable();
            $table->string('piece_type', 20)->nullable();
            $table->text('piece_numero')->nullable();
            $table->foreignId('caisse_id')->nullable()->constrained('caisses')->nullOnDelete();
            $table->foreignId('depense_id')->nullable()->constrained('depenses')->nullOnDelete();
            $table->foreignId('paye_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paye_at')->nullable();
            $table->timestamps();
        });

        // Scans faits sans réseau par l'application agent : un même geste renvoyé deux fois garde sa première réponse.
        Schema::create('scans_hors_ligne', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('reponse');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scans_hors_ligne');
        Schema::dropIfExists('colis_pertes');
        Schema::table('colis', function (Blueprint $table) {
            $table->dropIndex(['statut', 'arrive_at']);
            $table->dropConstrainedForeignId('frais_garde_caisse_id');
            $table->dropConstrainedForeignId('garde_exoneree_par');
            $table->dropColumn(['arrive_at', 'retire_at', 'frais_garde']);
        });
    }
};
