<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un appel par classe et par jour (maquette page 3).
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('taken_at');          // heure de l'appel sur le téléphone (peut précéder l'envoi si hors-ligne)
            $table->uuid('client_uuid')->nullable()->unique(); // évite de traiter deux fois le même envoi
            $table->unsignedSmallInteger('notified_count')->default(0);
            $table->timestamps();
            $table->unique(['classroom_id', 'date']);
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->foreignId('attendance_session_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('parent_notified_at')->nullable();
        });

        // Justificatifs d'absence ou de retard déposés par les parents.
        Schema::create('absence_justifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('reason', 30);
            $table->string('comment', 500)->nullable();
            $table->string('status', 12)->default('en_attente'); // en_attente, acceptee, refusee
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absence_justifications');
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_session_id');
            $table->dropColumn('parent_notified_at');
        });
        Schema::dropIfExists('attendance_sessions');
    }
};
