<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trois lettres propres à chaque ville, placées devant le code des colis qui y vont :
        // BOB 482 913 part à Bobo-Dioulasso. Attribuées au premier colis de la destination.
        Schema::table('villes', function (Blueprint $table) {
            $table->char('code_colis', 3)->nullable()->unique();
        });

        Schema::create('colis', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gare_depart_id')->constrained('gares')->restrictOnDelete();
            $table->foreignId('gare_arrivee_id')->constrained('gares')->restrictOnDelete();
            $table->foreignUuid('voyage_instance_id')->nullable()->constrained('voyage_instances')->nullOnDelete();
            // Le prix du colis entre dans cette session : elle doit pouvoir être justifiée.
            $table->foreignId('caisse_id')->constrained('caisses')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('statut', 20);
            $table->string('expediteur_nom');
            $table->string('expediteur_telephone', 20);
            $table->string('destinataire_nom');
            $table->string('destinataire_telephone', 20);
            $table->string('description');
            $table->decimal('poids', 6, 2)->nullable();
            $table->unsignedInteger('valeur_declaree')->nullable();
            $table->unsignedInteger('montant');
            $table->text('code_retrait');
            $table->string('retire_par')->nullable();
            $table->string('piece_identite')->nullable();
            $table->timestamps();

            $table->index(['compagnie_id', 'statut']);
            $table->index('expediteur_telephone');
            $table->index('destinataire_telephone');
        });

        Schema::create('colis_evenements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colis_id')->constrained('colis')->cascadeOnDelete();
            $table->string('statut', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('voyage_instance_id')->nullable()->constrained('voyage_instances')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('colis_evenements');
        Schema::dropIfExists('colis');
        Schema::table('villes', fn (Blueprint $table) => $table->dropColumn('code_colis'));
    }
};
