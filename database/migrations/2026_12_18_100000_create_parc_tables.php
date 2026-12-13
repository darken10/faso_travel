<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cares', function (Blueprint $table) {
            $table->unsignedInteger('km_actuel')->nullable();
            $table->timestamp('km_releve_at')->nullable();
        });

        // Le compte avec lequel le chauffeur consulte ses départs. Une fiche sans compte reste possible.
        Schema::table('chauffers', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        Schema::table('voyage_instances', function (Blueprint $table) {
            $table->unsignedSmallInteger('retard_minutes')->nullable();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedTinyInteger('alerte_niveau')->default(0);
            // Les chauffeurs ont un identifiant texte : avec une colonne numérique, aucun permis ne pouvait être enregistré.
            $table->string('documentable_id', 36)->change();
        });

        Schema::table('depenses', function (Blueprint $table) {
            $table->foreignId('care_id')->nullable()->constrained('cares')->nullOnDelete();
            $table->foreignUuid('voyage_instance_id')->nullable()->constrained('voyage_instances')->nullOnDelete();
            $table->string('nature', 20)->nullable();
            $table->decimal('litres', 7, 2)->nullable();
            $table->unsignedInteger('km')->nullable();
            $table->index(['compagnie_id', 'date_depense']);
        });

        Schema::create('entretien_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->foreignId('care_id')->constrained('cares')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('libelle', 120)->nullable();
            $table->unsignedInteger('tous_les_km')->nullable();
            $table->unsignedSmallInteger('tous_les_mois')->nullable();
            $table->unsignedInteger('dernier_km')->nullable();
            $table->date('dernier_at');
            $table->unsignedInteger('alerte_km')->default(1000);
            $table->unsignedSmallInteger('alerte_jours')->default(15);
            $table->unsignedTinyInteger('alerte_niveau')->default(0);
            $table->timestamps();
        });

        Schema::create('entretien_interventions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->foreignId('care_id')->constrained('cares')->cascadeOnDelete();
            $table->foreignId('entretien_plan_id')->nullable()->constrained('entretien_plans')->nullOnDelete();
            $table->string('type', 20);
            $table->string('libelle', 160);
            $table->date('date');
            $table->unsignedInteger('km')->nullable();
            $table->unsignedInteger('montant')->default(0);
            $table->string('garage', 120)->nullable();
            $table->string('pieces', 500)->nullable();
            $table->foreignId('depense_id')->nullable()->constrained('depenses')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Dernière échéance connue avant ce passage, pour pouvoir annuler une saisie fausse.
            $table->json('plan_avant')->nullable();
            $table->timestamps();
            $table->index(['care_id', 'date']);
        });

        Schema::create('incidents_voyage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compagnie_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voyage_instance_id')->constrained('voyage_instances')->cascadeOnDelete();
            $table->foreignId('care_id')->nullable()->constrained('cares')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->unsignedSmallInteger('retard_minutes')->nullable();
            $table->string('lieu', 160)->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamp('voyageurs_prevenus_at')->nullable();
            $table->timestamp('resolu_at')->nullable();
            $table->foreignId('resolu_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 500)->nullable();
            $table->timestamps();
            $table->index(['compagnie_id', 'resolu_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents_voyage');
        Schema::dropIfExists('entretien_interventions');
        Schema::dropIfExists('entretien_plans');
        Schema::table('depenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('care_id');
            $table->dropConstrainedForeignId('voyage_instance_id');
            $table->dropColumn(['nature', 'litres', 'km']);
            // La clé étrangère de la compagnie s'appuie sur cet index : il lui en faut un autre avant de le retirer.
            $table->index('compagnie_id');
            $table->dropIndex(['compagnie_id', 'date_depense']);
        });
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('alerte_niveau'));
        Schema::table('voyage_instances', fn (Blueprint $table) => $table->dropColumn('retard_minutes'));
        Schema::table('chauffers', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        Schema::table('cares', fn (Blueprint $table) => $table->dropColumn(['km_actuel', 'km_releve_at']));
    }
};
