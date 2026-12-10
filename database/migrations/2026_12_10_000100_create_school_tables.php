<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->string('label', 9)->unique(); // ex. 2026-2027
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });

        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);   // ex. CM2 A
            $table->string('level', 10);  // ex. CM2
            $table->string('cycle', 15);  // elementaire, college, lycee
            $table->unsignedInteger('monthly_fee'); // FCFA, montant entier
            $table->timestamps();
            $table->unique(['school_year_id', 'name']);
        });

        // Affectation des enseignants à leurs classes.
        Schema::create('classroom_teacher', function (Blueprint $table) {
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 60)->nullable();
            $table->primary(['classroom_id', 'user_id']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 20)->unique();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->date('birth_date')->nullable();
            $table->char('gender', 1)->nullable(); // F / M
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->date('enrolled_on')->nullable();
            $table->timestamps();
            $table->index(['last_name', 'first_name']);
        });

        // Tuteurs légaux. Un tuteur peut avoir un compte parent (user_id).
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 20);
            $table->timestamps();
        });

        Schema::create('guardian_student', function (Blueprint $table) {
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('relationship', 20)->default('parent'); // mère, père, tuteur…
            $table->boolean('is_primary')->default(false);
            $table->primary(['guardian_id', 'student_id']);
        });

        // Mensualités dues (une ligne par élève et par mois).
        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7); // AAAA-MM
            $table->unsignedInteger('amount'); // FCFA
            $table->date('due_on');
            $table->timestamps();
            $table->unique(['student_id', 'period']);
            $table->index(['period', 'due_on']);
        });

        // Encaissements. Aucun paiement réel : enregistrement simulé.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount'); // FCFA
            $table->string('method', 20); // wave, orange_money, especes
            $table->string('reference', 40)->nullable();
            $table->dateTime('paid_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('paid_at');
        });

        // Relances envoyées aux familles (simulées, aucun SMS réel).
        Schema::create('payment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20)->default('sms');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10); // present, absent, retard
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'date']);
            $table->index(['date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('payment_reminders');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('fees');
        Schema::dropIfExists('guardian_student');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('students');
        Schema::dropIfExists('classroom_teacher');
        Schema::dropIfExists('classrooms');
        Schema::dropIfExists('school_years');
    }
};
