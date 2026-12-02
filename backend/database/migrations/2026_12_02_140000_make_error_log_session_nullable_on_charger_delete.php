<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('error_log'));

        foreach (['id_charger', 'id_session'] as $column) {
            if ($foreignKeys->contains(fn (array $foreignKey): bool => in_array($column, $foreignKey['columns'] ?? [], true))) {
                Schema::table('error_log', fn (Blueprint $table) => $table->dropForeign([$column]));
            }
        }

        Schema::table('error_log', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_session')->nullable()->change();
        });

        Schema::table('error_log', function (Blueprint $table): void {
            $table->foreign('id_charger')
                ->references('id_charger')
                ->on('charger')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();

            $table->foreign('id_session')
                ->references('id_session')
                ->on('charging_session')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $foreignKeys = collect(Schema::getForeignKeys('error_log'));

        foreach (['id_charger', 'id_session'] as $column) {
            if ($foreignKeys->contains(fn (array $foreignKey): bool => in_array($column, $foreignKey['columns'] ?? [], true))) {
                Schema::table('error_log', fn (Blueprint $table) => $table->dropForeign([$column]));
            }
        }

        DB::table('error_log')->whereNull('id_session')->delete();

        Schema::table('error_log', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_session')->nullable(false)->change();
        });

        Schema::table('error_log', function (Blueprint $table): void {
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
