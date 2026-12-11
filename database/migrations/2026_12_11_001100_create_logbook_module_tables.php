<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Cahier de textes » : une ligne par séance (matière d'une classe),
 * avec le travail à faire éventuel, et le visa hebdomadaire de la direction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_entries', function (Blueprint $table) {
            $table->id();
            // Matière dans la classe : donne la classe, la matière et l'enseignant chargé.
            $table->foreignId('classroom_subject_id')->constrained('classroom_subject')->cascadeOnDelete();
            $table->date('held_on');
            $table->string('title', 120);          // ex. Les fractions décimales
            $table->text('content')->nullable();   // déroulé de la séance
            // Travail à faire (facultatif) : type, échéance, consigne.
            $table->string('homework_kind', 12)->nullable(); // exercices, lecon, controle
            $table->date('homework_due_on')->nullable();
            $table->text('homework')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['classroom_subject_id', 'held_on']);
            $table->index('homework_due_on');
        });

        // Visa de la direction : une semaine (lundi) d'une classe, ensuite verrouillée.
        Schema::create('logbook_visas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->string('comment', 255)->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('signed_at');
            $table->timestamps();
            $table->unique(['classroom_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logbook_visas');
        Schema::dropIfExists('lesson_entries');
    }
};
