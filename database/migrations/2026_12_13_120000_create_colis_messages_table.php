<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SMS et WhatsApp d'arrivée. Une ligne par personne et par canal : le message ne part
        // pas deux fois, et un échec reste visible au guichet.
        Schema::create('colis_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colis_id')->constrained('colis')->cascadeOnDelete();
            $table->string('role', 15);
            $table->string('canal', 10);
            $table->string('telephone', 20);
            $table->string('statut', 12)->index();
            $table->uuid('nexora_id')->nullable();
            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->unsignedSmallInteger('relances')->default(0);
            $table->string('erreur')->nullable();
            $table->timestamp('envoye_at')->nullable();
            $table->timestamps();

            $table->unique(['colis_id', 'role', 'canal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('colis_messages');
    }
};
