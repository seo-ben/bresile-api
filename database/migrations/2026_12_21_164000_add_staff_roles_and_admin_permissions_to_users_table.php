<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Convert role from rigid enum to flexible VARCHAR(50) to support
        // admin, accountant, communication, project_manager, teacher, student.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'student'");
        }

        if (! Schema::hasColumn('users', 'admin_permissions')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('admin_permissions')->nullable()->after('role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'admin_permissions')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('admin_permissions');
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE users SET role = 'student' WHERE role NOT IN ('student', 'teacher', 'admin')");
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('student', 'teacher', 'admin') NOT NULL DEFAULT 'student'");
        }
    }
};
