<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Transport scolaire » : véhicules, chauffeurs, lignes et arrêts, inscriptions
 * des élèves (forfait mensuel payé avec les mensualités), trajets pointés dans le bus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate', 20)->unique();             // immatriculation, ex. TH-2481-B
            $table->string('name', 80);                        // ex. Car 35 places
            $table->unsignedSmallInteger('capacity');
            $table->date('insurance_expires_on')->nullable();
            $table->date('inspection_expires_on')->nullable(); // visite technique
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('transport_drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('phone', 20)->nullable();
            $table->date('license_expires_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Une ligne = un circuit fait par un véhicule, matin (aller) et soir (retour).
        Schema::create('transport_lines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('vehicle_id')->nullable()->constrained('transport_vehicles')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('transport_drivers')->nullOnDelete();
            $table->foreignId('attendant_id')->nullable()->constrained('users')->nullOnDelete(); // accompagnateur qui pointe
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('transport_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_line_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('landmark', 120)->nullable(); // repère : « devant la pharmacie »
            $table->unsignedSmallInteger('position');
            $table->time('morning_time');  // passage du bus le matin
            $table->time('evening_time');  // dépôt le soir
            $table->unsignedTinyInteger('zone')->default(1); // détermine le tarif
            $table->timestamps();
            $table->index(['transport_line_id', 'position']);
        });

        // Inscription d'un élève, active du starts_on au ends_on inclus (ends_on nul = sans fin).
        Schema::create('transport_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_stop_id')->constrained()->restrictOnDelete();
            $table->string('direction', 12)->default('aller_retour'); // aller_retour | aller | retour
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['student_id', 'starts_on']);
            $table->index(['transport_stop_id', 'starts_on']);
        });

        // Un trajet = une ligne, un jour, matin ou soir. Pointé une fois (corrigeable).
        Schema::create('transport_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_line_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('period', 5); // matin | soir
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at')->nullable();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->unsignedSmallInteger('delay_minutes')->nullable();
            $table->dateTime('delay_notified_at')->nullable();
            $table->timestamps();
            $table->unique(['transport_line_id', 'date', 'period']);
            $table->index('date');
        });

        Schema::create('transport_boardings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 8); // monte | absent
            $table->dateTime('parent_notified_at')->nullable();
            $table->timestamps();
            $table->unique(['transport_trip_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_boardings');
        Schema::dropIfExists('transport_trips');
        Schema::dropIfExists('transport_subscriptions');
        Schema::dropIfExists('transport_stops');
        Schema::dropIfExists('transport_lines');
        Schema::dropIfExists('transport_drivers');
        Schema::dropIfExists('transport_vehicles');
    }
};
