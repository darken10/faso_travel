<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pièce présentée au retrait d'un colis. Les champs sont ceux que porte la bande MRZ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colis_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colis_id')->unique()->constrained('colis')->cascadeOnDelete();
            $table->string('type', 20);
            // Chiffré : sa longueur dépasse largement celle du numéro.
            $table->text('numero')->nullable();
            $table->string('nom', 100)->nullable();
            $table->string('prenoms', 100)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('lieu_naissance', 100)->nullable();
            $table->date('date_delivrance')->nullable();
            $table->date('date_expiration')->nullable();
            $table->string('photo_recto')->nullable();
            $table->string('photo_verso')->nullable();
            $table->timestamps();
        });

        Schema::table('colis', fn (Blueprint $table) => $table->dropColumn('piece_identite'));
    }

    public function down(): void
    {
        Schema::table('colis', fn (Blueprint $table) => $table->string('piece_identite')->nullable());
        Schema::dropIfExists('colis_pieces');
    }
};
