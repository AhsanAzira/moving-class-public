<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ruangan')) {
            return;
        }

        // Records such as "Lab. Anfis", "Lab. Diet", etc. are location/method
        // labels from the course source, not physical rooms. They were previously
        // inserted as active rooms with capacity 0. Keep the rows for traceability,
        // but exclude them from room selection by deactivating them.
        DB::table('ruangan')
            ->where(function ($q) {
                $q->whereNull('kapasitas')->orWhere('kapasitas', '<=', 0);
            })
            ->update([
                'status'     => 'Nonaktif',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally non-destructive. The affected zero-capacity rows should
        // remain inactive after rollback rather than reappearing as selectable rooms.
    }
};
