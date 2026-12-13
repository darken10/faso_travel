<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une pesée : les bagages qu'un passager dépose ensemble, et le supplément encaissé.
        Schema::create('bagages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('gare_id')->nullable()->constrained('gares')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('caisse_id')->nullable()->constrained('caisses')->nullOnDelete();
            $table->decimal('poids', 7, 1);
            // Copies des réglages du jour : le reçu remis au client ne doit pas changer avec eux.
            $table->decimal('poids_facture', 7, 1)->default(0);
            $table->unsignedInteger('prix_kg')->default(0);
            $table->unsignedInteger('montant')->default(0);
            $table->timestamp('annule_at')->nullable();
            $table->foreignId('annule_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('annule_motif')->nullable();
            $table->timestamps();

            $table->index(['compagnie_id', 'created_at']);
        });

        // Un objet, une étiquette, un scan au chargement et un scan quand il est rendu.
        Schema::create('bagage_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bagage_id')->constrained('bagages')->cascadeOnDelete();
            $table->string('code', 12)->unique();
            $table->unsignedTinyInteger('rang');
            $table->string('description', 120)->nullable();
            $table->foreignUuid('voyage_instance_id')->nullable()->constrained('voyage_instances')->nullOnDelete();
            $table->timestamp('charge_at')->nullable();
            $table->foreignId('charge_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('remis_at')->nullable();
            $table->foreignId('remis_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bagage_pieces');
        Schema::dropIfExists('bagages');
    }
};
