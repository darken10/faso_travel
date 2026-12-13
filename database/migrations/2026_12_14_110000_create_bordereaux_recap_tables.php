<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bordereaux_recap', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained('compagnies')->cascadeOnDelete();
            $table->string('numero', 32)->nullable()->unique();
            $table->string('statut', 32)->default('transmis')->index();
            $table->unsignedBigInteger('montant_declare');
            $table->unsignedBigInteger('montant_recu');
            $table->unsignedBigInteger('montant_comptabilise')->nullable();
            $table->string('reference_comptable', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('emitted_by_id')->constrained('users');
            $table->timestamp('emitted_at');
            $table->foreignId('accounted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accounted_at')->nullable();
            $table->text('note_comptabilite')->nullable();
            $table->foreignId('rejected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('motif_rejet')->nullable();
            $table->foreignId('remplace_id')->nullable()->constrained('bordereaux_recap')->nullOnDelete();
            $table->foreignId('recette_id')->nullable()->unique()->constrained('recettes')->nullOnDelete();
            $table->timestamps();

            $table->index(['compagnie_id', 'statut']);
        });

        // Les montants sont figés à la transmission : un récapitulatif rejeté reste lisible
        // tel qu'il a été présenté, même après correction des bordereaux.
        Schema::create('bordereau_recap_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recap_id')->constrained('bordereaux_recap')->cascadeOnDelete();
            $table->foreignId('bordereau_id')->constrained('bordereaux_versement')->cascadeOnDelete();
            $table->unsignedBigInteger('montant_attendu');
            $table->unsignedBigInteger('montant_declare');
            $table->unsignedBigInteger('montant_recu');
            $table->text('note')->nullable();

            $table->unique(['recap_id', 'bordereau_id']);
        });

        Schema::table('bordereaux_versement', function (Blueprint $table) {
            // Circuit en vigueur à l'émission : changer le réglage ne déroute pas un bordereau en route.
            $table->string('circuit', 20)->default('finance')->after('statut');
            $table->unsignedSmallInteger('version')->default(1)->after('circuit');
            $table->foreignId('recap_id')->nullable()->after('recette_id')->constrained('bordereaux_recap')->nullOnDelete();
            $table->foreignId('rejected_by_id')->nullable()->after('recap_id')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by_id');
            $table->text('motif_rejet')->nullable()->after('rejected_at');
            $table->timestamp('corrected_at')->nullable()->after('motif_rejet');
        });
    }

    public function down(): void
    {
        Schema::table('bordereaux_versement', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recap_id');
            $table->dropConstrainedForeignId('rejected_by_id');
            $table->dropColumn(['circuit', 'version', 'rejected_at', 'motif_rejet', 'corrected_at']);
        });
        Schema::dropIfExists('bordereau_recap_lignes');
        Schema::dropIfExists('bordereaux_recap');
    }
};
