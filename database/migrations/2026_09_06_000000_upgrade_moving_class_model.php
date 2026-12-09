<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jadikan tabel kelas sebagai rombel tanpa membuang data lama.
        if (Schema::hasTable('kelas') && ! Schema::hasTable('rombel')) {
            Schema::rename('kelas', 'rombel');
        }

        if (Schema::hasTable('rombel') && Schema::hasColumn('rombel', 'id_kelas') && ! Schema::hasColumn('rombel', 'id_rombel')) {
            Schema::table('rombel', function (Blueprint $table) {
                $table->renameColumn('id_kelas', 'id_rombel');
            });
        }

        if (! Schema::hasTable('prodi')) {
            Schema::create('prodi', function (Blueprint $table) {
                $table->id('id_prodi');
                $table->string('kode_prodi')->nullable()->unique();
                $table->string('nama_prodi')->unique();
                $table->string('jenjang')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('rombel', 'id_prodi')) {
            Schema::table('rombel', function (Blueprint $table) {
                $table->foreignId('id_prodi')->nullable()->after('id_rombel')->constrained('prodi', 'id_prodi')->nullOnDelete();
                $table->unsignedSmallInteger('semester')->nullable()->after('id_prodi');
                $table->boolean('aktif')->default(true)->after('jumlah_mahasiswa');
            });
        }

        if (! Schema::hasColumn('mata_kuliah', 'id_prodi')) {
            Schema::table('mata_kuliah', function (Blueprint $table) {
                $table->foreignId('id_prodi')->nullable()->after('id_mk')->constrained('prodi', 'id_prodi')->nullOnDelete();
                $table->unsignedSmallInteger('semester')->nullable()->after('sks');
                $table->string('metode')->default('Teori')->after('semester');
                $table->string('jenis_tempat')->default('Kelas')->after('metode');
            });
        }

        if (! Schema::hasTable('mata_kuliah_dosen')) {
            Schema::create('mata_kuliah_dosen', function (Blueprint $table) {
                $table->foreignId('id_mk')->constrained('mata_kuliah', 'id_mk')->cascadeOnDelete();
                $table->foreignId('id_dosen')->constrained('dosen', 'id_dosen')->cascadeOnDelete();
                $table->primary(['id_mk', 'id_dosen']);
            });
        }

        if (! Schema::hasColumn('ruangan', 'kode_ruangan')) {
            Schema::table('ruangan', function (Blueprint $table) {
                $table->string('kode_ruangan')->nullable()->after('id_ruangan');
                $table->string('lokasi')->nullable()->after('nama_ruangan');
                $table->unsignedSmallInteger('lantai')->nullable()->after('lokasi');
                $table->string('jenis')->default('Teori')->after('lantai');
                $table->string('status')->default('Aktif')->after('jenis');
                $table->text('catatan')->nullable()->after('status');
                $table->index(['status', 'kapasitas']);
            });
        }

        // Migrasi FK jadwal dari kelas -> rombel dengan tetap mempertahankan ID lama.
        if (Schema::hasColumn('jadwal', 'id_kelas') && ! Schema::hasColumn('jadwal', 'id_rombel')) {
            Schema::table('jadwal', function (Blueprint $table) {
                $table->foreignId('id_rombel')->nullable()->after('id_dosen')->constrained('rombel', 'id_rombel')->nullOnDelete();
            });
            DB::statement('UPDATE jadwal SET id_rombel = id_kelas WHERE id_rombel IS NULL');
        }

        if (! Schema::hasColumn('jadwal', 'status')) {
            Schema::table('jadwal', function (Blueprint $table) {
                $table->string('status')->default('Aktif')->after('jam_selesai');
                $table->index(['tanggal', 'jam_mulai', 'jam_selesai']);
            });
        }

        // Sinkronkan data rombel ke prodi setelah tabel siap.
        $prodiRows = DB::table('rombel')->whereNotNull('nama_kelas')->select('nama_kelas', 'jumlah_mahasiswa')->get();
        foreach ($prodiRows as $legacy) {
            // Tidak melakukan parsing otomatis di migration; seed data resmi akan mengisi relasi.
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mata_kuliah_dosen')) {
            Schema::drop('mata_kuliah_dosen');
        }

        if (Schema::hasColumn('jadwal', 'id_rombel')) {
            Schema::table('jadwal', function (Blueprint $table) {
                $table->dropForeign(['id_rombel']);
                $table->dropColumn('id_rombel');
            });
        }
        if (Schema::hasColumn('jadwal', 'status')) {
            Schema::table('jadwal', fn(Blueprint $t) => $t->dropColumn('status'));
        }

        if (Schema::hasColumn('ruangan', 'kode_ruangan')) {
            Schema::table('ruangan', function (Blueprint $table) {
                foreach (['kode_ruangan', 'lokasi', 'lantai', 'jenis', 'status', 'catatan'] as $column) {
                    $table->dropColumn($column);
                }

            });
        }
        if (Schema::hasColumn('mata_kuliah', 'id_prodi')) {
            Schema::table('mata_kuliah', function (Blueprint $table) {
                $table->dropForeign(['id_prodi']);
                foreach (['id_prodi', 'semester', 'metode', 'jenis_tempat'] as $column) {
                    $table->dropColumn($column);
                }

            });
        }
        if (Schema::hasColumn('rombel', 'id_prodi')) {
            Schema::table('rombel', function (Blueprint $table) {
                $table->dropForeign(['id_prodi']);
                foreach (['id_prodi', 'semester', 'aktif'] as $column) {
                    $table->dropColumn($column);
                }

            });
        }
        if (Schema::hasTable('prodi')) {
            Schema::drop('prodi');
        }

        if (Schema::hasTable('rombel') && ! Schema::hasTable('kelas')) {
            if (Schema::hasColumn('rombel', 'id_rombel') && ! Schema::hasColumn('rombel', 'id_kelas')) {
                Schema::table('rombel', function (Blueprint $table) {
                    $table->renameColumn('id_rombel', 'id_kelas');
                });
            }
            Schema::rename('rombel', 'kelas');
        }
    }
};
