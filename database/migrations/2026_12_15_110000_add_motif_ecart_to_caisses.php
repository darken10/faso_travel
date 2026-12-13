<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Motif donné par le guichetier quand sa caisse ne tombe pas juste, en trop ou en moins. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caisses', fn (Blueprint $table) => $table->string('motif_ecart', 1000)->nullable()->after('montant_attendu'));
        Schema::table('bordereaux_versement', fn (Blueprint $table) => $table->string('motif_ecart', 1000)->nullable()->after('montant_declare'));
    }

    public function down(): void
    {
        Schema::table('bordereaux_versement', fn (Blueprint $table) => $table->dropColumn('motif_ecart'));
        Schema::table('caisses', fn (Blueprint $table) => $table->dropColumn('motif_ecart'));
    }
};
