<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('mata_kuliah', function (Blueprint $table) {
            $table->id('id_mk');
            $table->string('nama_mk');
            $table->integer('sks');
            $table->timestamps();
        });

        Schema::create('dosen', function (Blueprint $table) {
            $table->id('id_dosen');
            $table->string('nama_dosen');
            $table->timestamps();
        });

        Schema::create('kelas', function (Blueprint $table) {
            $table->id('id_kelas');
            $table->string('nama_kelas');
            $table->integer('jumlah_mahasiswa');
            $table->timestamps();
        });

        Schema::create('ruangan', function (Blueprint $table) {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->integer('kapasitas');
            $table->timestamps();
        });

        Schema::create('jadwal', function (Blueprint $table) {
            $table->id('id_jadwal');
            $table->foreignId('id_mk')->constrained('mata_kuliah', 'id_mk');
            $table->foreignId('id_dosen')->constrained('dosen', 'id_dosen');
            $table->foreignId('id_kelas')->constrained('kelas', 'id_kelas');
            $table->foreignId('id_ruangan')->constrained('ruangan', 'id_ruangan');
            $table->enum('hari', ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']);
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('ruangan');
        Schema::dropIfExists('kelas');
        Schema::dropIfExists('dosen');
        Schema::dropIfExists('mata_kuliah');
    }
};
