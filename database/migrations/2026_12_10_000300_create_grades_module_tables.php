<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Notes et bulletins » : trimestres, matières (avec coefficient par
 * classe et enseignant responsable), évaluations, notes, validation par la direction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number'); // 1, 2, 3
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('report_cards_on')->nullable(); // date annoncée aux parents
            $table->timestamps();
            $table->unique(['school_year_id', 'number']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('position')->default(0); // ordre sur le bulletin
            $table->timestamps();
        });

        // Matières enseignées dans une classe : coefficient et enseignant chargé de la saisie.
        Schema::create('classroom_subject', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('coefficient')->default(1);
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'subject_id']);
        });

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // devoir, composition
            $table->string('title', 80)->nullable(); // ex. dictée
            $table->date('held_on');
            $table->unsignedTinyInteger('scale'); // 10 ou 20, figé à la création
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['classroom_id', 'term_id']);
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 5, 2)->nullable(); // null + is_absent = absent
            $table->boolean('is_absent')->default(false);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['evaluation_id', 'student_id']);
            $table->index('student_id');
        });

        // Résultats d'une classe validés par la direction pour un trimestre :
        // les notes sont alors verrouillées et les bulletins visibles des parents.
        Schema::create('term_validations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('validated_at');
            $table->timestamps();
            $table->unique(['classroom_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_validations');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('classroom_subject');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('terms');
    }
};
