<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('location', function (Blueprint $table): void {
            $table->boolean('auto_activate_when_ready')->default(false);
            $table->char('auto_activation_requested_by', 13)->nullable();
            $table->text('auto_activation_reason')->nullable();
            $table->foreign('auto_activation_requested_by')
                ->references('id_user')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('location', function (Blueprint $table): void {
            $table->dropForeign(['auto_activation_requested_by']);
            $table->dropColumn(['auto_activate_when_ready', 'auto_activation_requested_by', 'auto_activation_reason']);
        });
    }
};
