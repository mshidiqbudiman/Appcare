<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE IF NOT EXISTS incident_ticket_number_seq');
        // Existing formatted numbers, if any, reserve their global sequence values.
        DB::statement("SELECT setval('incident_ticket_number_seq', GREATEST(COALESCE((SELECT MAX((substring(ticket_number from '^INC-[0-9]{6}-([0-9]+)$'))::bigint) FROM tickets WHERE ticket_number ~ '^INC-[0-9]{6}-[0-9]+$'), 0), 1), (SELECT EXISTS (SELECT 1 FROM tickets WHERE ticket_number ~ '^INC-[0-9]{6}-[0-9]+$')))");
    }

    public function down(): void
    {
        DB::statement('DROP SEQUENCE IF EXISTS incident_ticket_number_seq');
    }
};
