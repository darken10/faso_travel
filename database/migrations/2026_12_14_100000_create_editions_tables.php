<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('editions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained('compagnies')->cascadeOnDelete();
            $table->string('type', 40);
            // Identité du contenu : un bordereau corrigé devient un autre document.
            $table->string('cle', 120);
            $table->string('reference', 60);
            $table->string('titre', 150);
            $table->json('parametres');
            $table->string('jeton', 40)->unique();
            $table->timestamps();

            $table->unique(['compagnie_id', 'cle']);
        });

        Schema::create('edition_exemplaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained('editions')->cascadeOnDelete();
            $table->string('canal', 20);
            // 0 pour l'original, 1 à 3 pour les duplicatas, vide pour un envoi.
            $table->unsignedTinyInteger('rang')->nullable();
            $table->string('jeton', 40)->unique();
            // Chiffres portés par cet exemplaire : c'est à eux que se compare le papier.
            $table->json('resume');
            $table->string('motif', 500)->nullable();
            $table->string('destinataire', 190)->nullable();
            $table->foreignId('destinataire_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['edition_id', 'rang']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('edition_exemplaires');
        Schema::dropIfExists('editions');
    }
};
