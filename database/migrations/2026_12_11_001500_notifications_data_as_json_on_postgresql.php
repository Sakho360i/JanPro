<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL : la colonne notifications.data est créée en texte, et les recherches
 * « notifications de ce fil » (data->conversation_id) y échouent (erreur 500).
 * On la passe en jsonb. Rien à faire avec SQLite ou MySQL, qui lisent le JSON d'un texte.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql' && Schema::getColumnType('notifications', 'data') === 'text') {
            DB::statement('alter table notifications alter column data type jsonb using data::jsonb');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table notifications alter column data type text using data::text');
        }
    }
};
