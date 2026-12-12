<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT tickets_status_check');
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN ('open','in_progress','resolved','closed','cancelled'))");
    }

    public function down(): void {
        if (DB::table('tickets')->where('status','cancelled')->exists()) {
            throw new RuntimeException('Cannot restore the old status constraint while cancelled tickets exist.');
        }
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT tickets_status_check');
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN ('open','in_progress','resolved','closed'))");
    }
};
