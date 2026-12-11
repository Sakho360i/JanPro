<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index sur les clés étrangères utilisées pour lire les données.
 * PostgreSQL et SQLite n'indexent pas une clé étrangère d'eux-mêmes : sans ces index,
 * chaque recherche « paiements d'une mensualité » ou « élèves d'une classe » parcourt
 * toute la table. Mesuré sur 3 000 élèves : la liste des paiements passait de 16 s à
 * moins de 0,2 s.
 */
return new class extends Migration
{
    private const INDEXES = [
        'students' => [['classroom_id']],
        'guardian_student' => [['student_id']],
        'classroom_teacher' => [['user_id']],
        'payments' => [['fee_id'], ['receipt_id']],
        'receipts' => [['student_id']],
        'payment_intents' => [['student_id'], ['user_id']],
        'attendance_records' => [['attendance_session_id']],
        'outbound_messages' => [['student_id'], ['announcement_id'], ['conversation_id']],
        'classroom_subject' => [['teacher_id'], ['subject_id']],
        'evaluations' => [['term_id'], ['subject_id']],
        'conversations' => [['student_id']],
        'announcement_recipients' => [['guardian_id']],
        'enrolment_applications' => [['guardian_id'], ['student_id']],
        'enrolment_documents' => [['enrolment_application_id']],
        'timetable_slots' => [['teacher_id'], ['room_id'], ['subject_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                if (! Schema::hasIndex($table, $columns)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                if (Schema::hasIndex($table, $columns)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($columns));
                }
            }
        }
    }
};
