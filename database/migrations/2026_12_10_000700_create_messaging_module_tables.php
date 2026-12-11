<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Module « Messages / Communication parents » : fils de discussion école ↔ tuteur
| au sujet d'un enfant, annonces ciblées, notifications dans l'application.
*/
return new class extends Migration
{
    public function up(): void
    {
        // Un fil = un tuteur, un enfant, et soit la direction (teacher_id null), soit un enseignant.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 120);
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->index(['guardian_id', 'last_message_at']);
            $table->index(['teacher_id', 'last_message_at']);
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_parent')->default(false);
            $table->text('body')->nullable();
            $table->string('audio_path')->nullable(); // message vocal facultatif (disque local privé)
            $table->string('channels', 40)->default('app'); // app, app+sms, app+whatsapp, sms…
            $table->timestamp('read_at')->nullable(); // lu par l'autre partie
            $table->timestamps();
            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('body');
            $table->string('sms_body', 320)->nullable(); // version courte pour SMS / WhatsApp
            $table->string('audio_path')->nullable();
            $table->string('audience', 10); // ecole, niveau, classe
            $table->string('audience_value', 40)->nullable(); // niveau (CM2) ou id de classe
            $table->string('audience_label', 60);
            $table->json('channels'); // ["app", "sms", "whatsapp"]
            $table->unsignedInteger('students_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index('sent_at');
        });

        // Une ligne par tuteur destinataire (une famille de 3 enfants ne reçoit qu'un envoi).
        Schema::create('announcement_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->boolean('in_app')->default(false); // le tuteur a un compte parent
            $table->timestamp('read_at')->nullable();
            $table->unique(['announcement_id', 'guardian_id']);
        });

        // Journal central : rattache les envois SMS/WhatsApp à leur annonce ou à leur fil.
        Schema::table('outbound_messages', function (Blueprint $table) {
            $table->foreignId('announcement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index('purpose');
        });

        // Table standard des notifications Laravel (cloche de l'application).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('outbound_messages', function (Blueprint $table) {
            $table->dropIndex(['purpose']);
            $table->dropConstrainedForeignId('sent_by');
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropConstrainedForeignId('announcement_id');
        });
        Schema::dropIfExists('announcement_recipients');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
