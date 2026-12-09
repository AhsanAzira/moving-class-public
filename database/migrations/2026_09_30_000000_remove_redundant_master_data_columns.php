<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ruangan') && Schema::hasColumn('ruangan', 'nama_ruangan')) {
            $hasDuplicateNames = DB::table('ruangan')
                ->select('nama_ruangan')
                ->groupBy('nama_ruangan')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if ($hasDuplicateNames) {
                throw new RuntimeException('Migrasi dibatalkan: nama_ruangan harus unik sebelum kolom lama dihapus.');
            }

            Schema::table('ruangan', function (Blueprint $table): void {
                $table->unique('nama_ruangan');
            });
        }

        if (Schema::hasTable('prodi') && Schema::hasColumn('prodi', 'kode_prodi')) {
            Schema::table('prodi', function (Blueprint $table): void {
                $table->dropUnique(['kode_prodi']);
                $table->dropColumn('kode_prodi');
            });
        }

        if (Schema::hasTable('ruangan')) {
            $columns = array_values(array_filter(
                ['kode_ruangan', 'lokasi', 'lantai'],
                fn(string $column): bool => Schema::hasColumn('ruangan', $column)
            ));

            if ($columns) {
                Schema::table('ruangan', function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prodi') && ! Schema::hasColumn('prodi', 'kode_prodi')) {
            Schema::table('prodi', function (Blueprint $table): void {
                $table->string('kode_prodi')->nullable()->unique()->after('id_prodi');
            });
        }

        if (Schema::hasTable('ruangan')) {
            $columns = [];
            if (! Schema::hasColumn('ruangan', 'kode_ruangan')) {
                $columns[] = 'kode_ruangan';
            }
            if (! Schema::hasColumn('ruangan', 'lokasi')) {
                $columns[] = 'lokasi';
            }
            if (! Schema::hasColumn('ruangan', 'lantai')) {
                $columns[] = 'lantai';
            }

            if ($columns) {
                Schema::table('ruangan', function (Blueprint $table) use ($columns): void {
                    if (in_array('kode_ruangan', $columns, true)) {
                        $table->string('kode_ruangan')->nullable()->after('id_ruangan');
                    }
                    if (in_array('lokasi', $columns, true)) {
                        $table->string('lokasi')->nullable()->after('nama_ruangan');
                    }
                    if (in_array('lantai', $columns, true)) {
                        $table->unsignedSmallInteger('lantai')->nullable()->after('lokasi');
                    }
                });
            }

            if (Schema::hasIndex('ruangan', 'ruangan_nama_ruangan_unique')) {
                Schema::table('ruangan', function (Blueprint $table): void {
                    $table->dropUnique('ruangan_nama_ruangan_unique');
                });
            }
        }
    }
};
