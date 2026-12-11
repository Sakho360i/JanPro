<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Emplois du temps » : salles et séances hebdomadaires par classe.
 * Les index uniques empêchent en base qu'une classe, un enseignant ou une salle
 * soit placé deux fois sur le même créneau d'une même année scolaire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->timestamps();
        });

        Schema::create('timetable_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 1 = lundi (ISO)
            $table->unsignedTinyInteger('period');  // numéro de créneau (config/emplois.php)
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'weekday', 'period']);
            $table->unique(['school_year_id', 'teacher_id', 'weekday', 'period'], 'timetable_teacher_unique');
            $table->unique(['school_year_id', 'room_id', 'weekday', 'period'], 'timetable_room_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_slots');
        Schema::dropIfExists('rooms');
    }
};
