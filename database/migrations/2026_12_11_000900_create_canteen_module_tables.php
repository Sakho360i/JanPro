<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module « Cantine » : menus, inscriptions, pointage des repas, forfait facturé avec les mensualités. */
return new class extends Migration
{
    public function up(): void
    {
        // Le forfait cantine est une « somme due » comme la mensualité : il passe par
        // le module paiements (guichet, Wave, Orange Money, reçus, relances).
        // La colonne « kind » est aussi créée par le module inscriptions : on ne
        // l'ajoute que si elle manque, pour que les deux modules s'installent dans
        // n'importe quel ordre.
        if (! Schema::hasColumn('fees', 'kind')) {
            Schema::table('fees', function (Blueprint $table) {
                $table->string('kind', 15)->default('mensualite')->after('student_id');
            });
            Schema::table('fees', function (Blueprint $table) {
                $table->dropUnique(['student_id', 'period']);
                $table->unique(['student_id', 'kind', 'period']);
            });
        }

        // Menu du jour (un par jour de service).
        Schema::create('canteen_menus', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('starter', 120)->nullable();
            $table->string('main', 120);
            $table->string('dessert', 120)->nullable();
            $table->string('allergens', 120)->nullable(); // ex. arachide, poisson
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Inscriptions à la cantine. Active du starts_on au ends_on inclus (ends_on nul = sans fin).
        Schema::create('canteen_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('allergies', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['student_id', 'starts_on']);
        });

        // Pointage : un repas servi par élève et par jour.
        Schema::create('canteen_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('served_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canteen_meals');
        Schema::dropIfExists('canteen_subscriptions');
        Schema::dropIfExists('canteen_menus');
        // La colonne fees.kind est laissée en place : le module inscriptions peut en dépendre.
    }
};
