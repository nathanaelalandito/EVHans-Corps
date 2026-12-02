<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Izinkan penghapusan charger membersihkan error_log terkait saat charger dihapus operator.
     */
    public function up(): void
    {
        Schema::table('error_log', function (Blueprint $table) {
            $table->dropForeign(['id_charger']);
            $table->dropForeign(['id_session']);
        });

        Schema::table('error_log', function (Blueprint $table) {
            $table->foreign('id_charger')
                ->references('id_charger')
                ->on('charger')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();

            $table->foreign('id_session')
                ->references('id_session')
                ->on('charging_session')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    /**
     * Kembalikan pembatasan penghapusan error_log seperti semula.
     */
    public function down(): void
    {
        Schema::table('error_log', function (Blueprint $table) {
            $table->dropForeign(['id_charger']);
            $table->dropForeign(['id_session']);
        });

        Schema::table('error_log', function (Blueprint $table) {
            $table->foreign('id_charger')
                ->references('id_charger')
                ->on('charger')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('id_session')
                ->references('id_session')
                ->on('charging_session')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }
};
