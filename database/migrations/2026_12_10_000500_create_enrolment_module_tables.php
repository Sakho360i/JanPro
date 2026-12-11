<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les frais d'inscription passent par le module paiements : une « somme due »
        // de nature « inscription » à côté des mensualités.
        // Le module cantine ajoute aussi cette colonne : chaque migration ne la crée que si elle manque.
        if (! Schema::hasColumn('fees', 'kind')) {
            Schema::table('fees', function (Blueprint $table) {
                $table->string('kind', 15)->default('mensualite')->after('student_id');
            });
        }
        if (Schema::hasIndex('fees', ['student_id', 'period'], 'unique')) {
            Schema::table('fees', function (Blueprint $table) {
                $table->dropUnique(['student_id', 'period']);
            });
        }
        if (! Schema::hasIndex('fees', ['student_id', 'kind', 'period'], 'unique')) {
            Schema::table('fees', function (Blueprint $table) {
                $table->unique(['student_id', 'kind', 'period']);
            });
        }

        // Grille des frais d'inscription, fixée par la direction pour chaque année et chaque niveau.
        Schema::create('registration_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('level', 10);
            $table->unsignedInteger('new_amount');         // nouvel élève, FCFA
            $table->unsignedInteger('reenrolment_amount'); // réinscription, FCFA
            $table->timestamps();
            $table->unique(['school_year_id', 'level']);
        });

        Schema::create('enrolment_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('type', 15);    // nouvelle, reinscription
            $table->string('source', 15);  // en_ligne, secretariat, parent
            $table->string('status', 15)->default('en_attente');
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('desired_level', 10);

            // Élève (recopié pour une réinscription).
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->date('birth_date')->nullable();
            $table->char('gender', 1)->nullable();
            $table->string('previous_school', 120)->nullable();

            // Tuteur.
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guardian_first_name', 80);
            $table->string('guardian_last_name', 80);
            $table->string('guardian_phone', 20);
            $table->string('guardian_email', 255)->nullable();
            $table->string('relationship', 20);
            $table->text('message')->nullable();

            // Décision.
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('fee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->dateTime('applied_at')->nullable(); // classe appliquée à l'élève (rentrée)
            $table->string('ip_hash', 64)->nullable();  // traçage anti-abus, sans stocker l'IP en clair
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('guardian_phone');
            $table->index(['school_year_id', 'student_id']);
        });

        Schema::create('enrolment_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolment_application_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('original_name', 120);
            $table->string('path', 200);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrolment_documents');
        Schema::dropIfExists('enrolment_applications');
        Schema::dropIfExists('registration_fees');
        Schema::table('fees', function (Blueprint $table) {
            $table->dropUnique(['student_id', 'kind', 'period']);
            $table->unique(['student_id', 'period']);
        });
        Schema::table('fees', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
