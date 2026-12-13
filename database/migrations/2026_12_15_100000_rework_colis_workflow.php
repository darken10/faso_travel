<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colis_tarifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 80);
            $table->unsignedInteger('prix');
            // Un objet cher mais courant (une moto) peut garder son prix quelle que soit sa valeur.
            $table->boolean('pourcentage_applicable')->default(true);
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['compagnie_id', 'nom']);
        });

        // Un chargement : les colis partis ensemble d'une gare vers une autre.
        Schema::create('colis_envois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gare_depart_id')->constrained('gares')->restrictOnDelete();
            $table->foreignId('gare_arrivee_id')->constrained('gares')->restrictOnDelete();
            $table->foreignUuid('voyage_instance_id')->nullable()->constrained('voyage_instances')->nullOnDelete();
            $table->string('vehicule', 60)->nullable();
            $table->string('statut', 12);
            $table->foreignId('ouvert_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('parti_at')->nullable();
            $table->foreignId('pointe_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('pointe_at')->nullable();
            $table->timestamps();

            $table->index(['compagnie_id', 'statut']);
        });

        Schema::create('colis_envoi_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colis_envoi_id')->constrained('colis_envois')->cascadeOnDelete();
            $table->foreignId('colis_id')->constrained('colis')->cascadeOnDelete();
            $table->string('statut', 12);
            $table->timestamp('recu_at')->nullable();
            $table->timestamps();

            $table->unique(['colis_envoi_id', 'colis_id']);
        });

        Schema::table('colis', function (Blueprint $table) {
            $table->foreignId('colis_tarif_id')->nullable()->after('user_id')->constrained('colis_tarifs')->nullOnDelete();
            // Copie du nom : le tarif peut changer, pas le reçu déjà remis.
            $table->string('nature', 80)->nullable()->after('colis_tarif_id');
            $table->unsignedInteger('prix_calcule')->nullable()->after('montant');
            $table->foreignId('gare_actuelle_id')->nullable()->after('gare_arrivee_id')->constrained('gares')->restrictOnDelete();
            $table->foreignId('colis_envoi_id')->nullable()->after('voyage_instance_id')->constrained('colis_envois')->nullOnDelete();
            $table->string('expediteur_piece_type', 20)->nullable()->after('expediteur_telephone');
            $table->text('expediteur_piece_numero')->nullable()->after('expediteur_piece_type');
            $table->string('description', 1000)->change();
        });
        // Un colis arrivé ou remis est à sa gare d'arrivée, un autre encore à celle de départ.
        DB::table('colis')->update(['gare_actuelle_id' => DB::raw("CASE WHEN statut IN ('arrive', 'retire') THEN gare_arrivee_id ELSE gare_depart_id END")]);

        Schema::table('colis_evenements', function (Blueprint $table) {
            $table->foreignId('gare_id')->nullable()->after('user_id')->constrained('gares')->nullOnDelete();
        });

        Schema::table('colis_messages', function (Blueprint $table) {
            $table->string('evenement', 12)->default('arrivee')->after('colis_id');
            $table->unique(['colis_id', 'evenement', 'role', 'canal'], 'colis_messages_unique');
        });
        Schema::table('colis_messages', fn (Blueprint $table) => $table->dropUnique(['colis_id', 'role', 'canal']));
    }

    public function down(): void
    {
        DB::table('colis_messages')->where('evenement', '!=', 'arrivee')->delete();
        Schema::table('colis_messages', fn (Blueprint $table) => $table->unique(['colis_id', 'role', 'canal']));
        Schema::table('colis_messages', function (Blueprint $table) {
            $table->dropUnique('colis_messages_unique');
            $table->dropColumn('evenement');
        });
        Schema::table('colis_evenements', fn (Blueprint $table) => $table->dropConstrainedForeignId('gare_id'));
        Schema::table('colis', function (Blueprint $table) {
            $table->dropConstrainedForeignId('colis_tarif_id');
            $table->dropConstrainedForeignId('gare_actuelle_id');
            $table->dropConstrainedForeignId('colis_envoi_id');
            $table->dropColumn(['nature', 'prix_calcule', 'expediteur_piece_type', 'expediteur_piece_numero']);
        });
        Schema::dropIfExists('colis_envoi_lignes');
        Schema::dropIfExists('colis_envois');
        Schema::dropIfExists('colis_tarifs');
    }
};
