<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Mencegah dua port memiliki nomor yang sama pada charger yang sama. */
    public function up(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->unique(['id_charger', 'nomor_port'], 'ports_id_charger_nomor_port_unique');
        });
    }

    public function down(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->dropUnique('ports_id_charger_nomor_port_unique');
        });
    }
};
