<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alertes_voyage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            // Alerte « place » : le départ complet que le voyageur surveille.
            $table->foreignUuid('voyage_instance_id')->nullable()->constrained('voyage_instances')->cascadeOnDelete();
            // Alerte « trajet » : la recherche restée sans résultat.
            $table->foreignId('depart_id')->nullable()->constrained('villes')->cascadeOnDelete();
            $table->foreignId('arriver_id')->nullable()->constrained('villes')->cascadeOnDelete();
            $table->date('date')->nullable();
            $table->unsignedTinyInteger('places')->default(1);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['notified_at', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alertes_voyage');
    }
};
