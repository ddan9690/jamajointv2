<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'password_reset_otp')) {
                $table->string('password_reset_otp', 255)->nullable()->after('password');
            }
            if (! Schema::hasColumn('users', 'password_reset_otp_expires_at')) {
                $table->timestamp('password_reset_otp_expires_at')->nullable()->after('password_reset_otp');
            }
            if (! Schema::hasColumn('users', 'password_reset_otp_attempts')) {
                $table->unsignedInteger('password_reset_otp_attempts')->default(0)->after('password_reset_otp_expires_at');
            }
            if (! Schema::hasColumn('users', 'password_reset_otp_verified_at')) {
                $table->timestamp('password_reset_otp_verified_at')->nullable()->after('password_reset_otp_attempts');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'password_reset_otp',
                'password_reset_otp_expires_at',
                'password_reset_otp_attempts',
                'password_reset_otp_verified_at',
            ], static fn (string $column): bool => Schema::hasColumn('users', $column)));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
