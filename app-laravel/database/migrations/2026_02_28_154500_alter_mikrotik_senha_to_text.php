<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('mikrotik_servers') || !Schema::hasColumn('mikrotik_servers', 'senha')) {
            return;
        }

        $dbName = DB::getDatabaseName();
        $col = DB::table('information_schema.COLUMNS')
            ->select('DATA_TYPE')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', 'mikrotik_servers')
            ->where('COLUMN_NAME', 'senha')
            ->first();

        $type = strtolower((string) ($col->DATA_TYPE ?? ''));
        if ($type !== 'text') {
            DB::statement('ALTER TABLE mikrotik_servers MODIFY senha TEXT NOT NULL');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('mikrotik_servers') || !Schema::hasColumn('mikrotik_servers', 'senha')) {
            return;
        }

        DB::statement('ALTER TABLE mikrotik_servers MODIFY senha VARCHAR(255) NOT NULL');
    }
};

