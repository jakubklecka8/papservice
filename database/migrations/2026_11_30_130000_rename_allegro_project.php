<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('projects')->where('code', 'ALG')->update(['name' => 'Allegro PL', 'updated_at' => now()]);
        DB::table('end_customers')->where('code', 'ALG')->update(['name' => 'Allegro PL', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('projects')->where('code', 'ALG')->update(['name' => 'Allegro']);
        DB::table('end_customers')->where('code', 'ALG')->update(['name' => 'Allegro']);
    }
};
