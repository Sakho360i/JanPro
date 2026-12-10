<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module « Scolarité et paiements » : reçus, paiements en ligne, journal des messages. */
return new class extends Migration
{
    public function up(): void
    {
        // Un reçu par encaissement. Il peut solder plusieurs mensualités.
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique(); // ex. R2026-000042
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount'); // FCFA
            $table->string('method', 20);
            $table->string('reference', 60)->nullable();
            $table->dateTime('paid_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('receipt_id')->nullable()->constrained()->nullOnDelete();
        });

        // Paiement lancé par un parent (Wave, Orange Money). Simulé pour l'instant.
        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('method', 20);
            $table->string('provider', 20);
            $table->string('provider_reference', 80)->nullable();
            $table->string('status', 12)->default('en_attente'); // en_attente, reussi, echoue, annule
            $table->foreignId('receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        // Journal de tous les messages sortants (SMS, WhatsApp, appels à passer).
        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 12); // sms, whatsapp, appel
            $table->string('recipient', 20);
            $table->text('body');
            $table->string('purpose', 20); // relance, recu, lien_paiement
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('simule');
            $table->string('provider_reference', 80)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::table('payment_reminders', function (Blueprint $table) {
            $table->string('rule', 20)->nullable(); // null = relance manuelle
            $table->boolean('automatic')->default(false);
            $table->index(['fee_id', 'rule']);
        });
    }

    public function down(): void
    {
        Schema::table('payment_reminders', function (Blueprint $table) {
            $table->dropIndex(['fee_id', 'rule']);
            $table->dropColumn(['rule', 'automatic']);
        });
        Schema::dropIfExists('outbound_messages');
        Schema::dropIfExists('payment_intents');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_id');
        });
        Schema::dropIfExists('receipts');
    }
};
