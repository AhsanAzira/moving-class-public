# Sistem Penjadwalan Moving Class

Aplikasi web untuk melihat dan mengelola jadwal perkuliahan, ruang, program studi, rombongan belajar (rombel), mata kuliah, dan dosen. Pengunjung dapat melihat jadwal dan mengajukan penggunaan ruang. Pengelolaan data hanya dapat dilakukan oleh admin yang sudah masuk dan memiliki hak akses yang sesuai.

## Fitur

- Menampilkan jadwal berdasarkan ruang dan program studi, serta jadwal seluruh ruang.
- Memeriksa ketersediaan ruang dan mengajukan peminjaman atau perpindahan ruang.
- Mengelola data program studi, rombel, ruang, mata kuliah, dan dosen.
- Menambah, mengubah, memindahkan, dan menghapus jadwal.
- Mengimpor data master dari spreadsheet menggunakan template yang disediakan aplikasi.
- Membuat jadwal otomatis untuk minggu yang dipilih. Sistem memeriksa bentrok ruang/rombel, kecocokan jenis ruang, dan kapasitas ruang; dosen dapat mengajar pada jadwal yang waktunya bersamaan dan mata kuliah daring tidak ditempatkan di ruang.
- Mengatur semester aktif dan tanggal mulai semester ganjil/genap.

## Teknologi

- PHP 8.2 atau lebih baru
- Laravel 12
- Composer
- SQLite secara default; konfigurasi basis data dapat disesuaikan melalui `.env`

## Instalasi lokal di Windows

Bagian ini untuk menjalankan aplikasi di komputer sendiri, misalnya untuk mencoba atau mengembangkan aplikasi. Siapkan Git, PHP 8.2 atau lebih baru, dan Composer. Jika menggunakan XAMPP, pastikan ekstensi PHP yang dibutuhkan Laravel aktif. Jalankan perintah PowerShell dari folder proyek. Jika perintah `php` tidak dikenali, gunakan PHP dari folder XAMPP, misalnya `C:\xampp\php\php.exe`.

1. Salin repositori ke komputer, lalu masuk ke folder proyek. Ganti `<URL-REPOSITORY>` dengan alamat repositori yang diberikan:

   ```powershell
   git clone <URL-REPOSITORY>
   cd moving-class-app
   ```

2. Pasang pustaka PHP yang diperlukan aplikasi:

   ```powershell
   composer install
   ```

3. Buat file konfigurasi lokal dan database SQLite jika belum ada:

   ```powershell
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   if (-not (Test-Path database\database.sqlite)) { New-Item database\database.sqlite -ItemType File }
   ```

   Perintah ini tidak menimpa file `.env` atau database yang sudah ada.

4. Pastikan `.env` menggunakan SQLite:

   ```dotenv
   DB_CONNECTION=sqlite
   ```

   Secara default, aplikasi menggunakan file `database/database.sqlite`. Jika ingin menggunakan MySQL atau database lain, atur nilai `DB_*` di `.env` terlebih dahulu.

5. Untuk instalasi baru, periksa baris `APP_KEY` di file `.env`. Jika nilainya masih kosong (`APP_KEY=`), buat kunci aplikasi:

   ```powershell
   php artisan key:generate
   ```

   Jika `APP_KEY` sudah berisi nilai, jangan jalankan perintah tersebut. Mengganti kunci pada instalasi yang sudah digunakan dapat membuat sesi login dan data terenkripsi tidak dapat dibaca.

   Selanjutnya, siapkan tabel dan data awal:

   ```powershell
   php artisan migrate --seed
   ```

   Perintah `migrate --seed` ditujukan untuk instalasi baru. Jangan jalankan seeder pada database operasional tanpa memahami dampaknya. Data awal master berasal dari `database/data/moving_class.json`, sedangkan migrasi menyiapkan jadwal awal yang disertakan proyek.

6. Jalankan server pengembangan:

   ```powershell
   php artisan serve
   ```

   Buka alamat yang ditampilkan Artisan, biasanya `http://127.0.0.1:8000`.

### Akun awal untuk instalasi lokal

Pada instalasi baru, seeder membuat akun admin utama untuk keperluan pengembangan lokal:

- Email: `admin@poltekkes.ac.id`
- Kata sandi: `admin123`

Kredensial ini tercantum di kode sumber dan dapat diketahui orang lain. Gunakan hanya untuk pengembangan lokal. Jangan gunakan akun dan kata sandi tersebut pada server yang dapat diakses pengguna. Sebelum aplikasi digunakan di server, siapkan akun dan kata sandi unik dengan cara yang aman. Admin Akademik dapat mengubah email dan kata sandi akun Akademik maupun akun Admin Prodi melalui **Kelola Akun**. Halaman login tidak menyediakan fitur lupa kata sandi.

## Panduan penggunaan aplikasi

Panduan ini dibagi menjadi tiga bagian. Pilih bagian yang sesuai: **Pengunjung Publik**, **Admin Akademik**, atau **Admin Prodi**. Tombol **Panduan** di aplikasi juga membuka PDF sesuai jenis pengguna. Jika PDF belum disediakan, tombol tersebut akan memberi tahu bahwa file belum tersedia. File panduan dapat disiapkan dengan nama dan lokasi berikut:

| Audiens | Berkas PDF yang digunakan | Lokasi |
|---|---|---|
| Pengunjung publik | `Panduan-Publik.pdf` (disimpan sebagai `public-manual.pdf`) | `storage/app/private/public-manual.pdf` |
| Admin prodi | `Panduan-Admin-Prodi.pdf` (disimpan sebagai `admin-prodi-manual.pdf`) | `storage/app/private/admin-prodi-manual.pdf` |
| Admin utama (Akun Akademik) | `Panduan-Admin-Akademik.pdf` (disimpan sebagai `admin-manual.pdf`) | `storage/app/private/admin-manual.pdf` |

PDF berada di direktori privat dan ditampilkan melalui aplikasi. Panduan admin hanya dapat dibuka oleh admin yang memiliki hak akses sesuai. Untuk memperbarui panduan, ganti file PDF dengan versi terbaru dan pertahankan nama file tujuan seperti pada tabel.

### 1. Panduan Pengunjung Publik

Halaman publik dapat dibuka tanpa login. Menu utamanya adalah **Ketersediaan**, **Semua Ruangan**, **Per Ruangan**, dan **Prodi**.

#### Melihat jadwal

1. Buka **Semua Ruangan** untuk melihat jadwal dari berbagai ruang, **Per Ruangan** untuk melihat jadwal satu ruang, atau **Prodi** untuk mencari jadwal berdasarkan program studi dan rombel.
2. Pada halaman **Semua Ruangan** dan **Per Ruangan**, pilih tanggal atau minggu yang ingin dilihat menggunakan kontrol yang tersedia. Pada halaman **Prodi**, pilih program studi, rombel (atau **Semua Rombel**), dan tanggal dalam minggu yang ingin dilihat.
3. Baca informasi mata kuliah, rombel, prodi, dosen, tanggal, jam, ruangan, dan jumlah mahasiswa. Pada halaman **Semua Ruangan** dan **Per Ruangan**, pilih tampilan **Per Minggu** atau **Per Hari**; pada tampilan mingguan, kolom hari membantu membedakan jadwal. Pada ponsel, geser tabel secara horizontal jika ada kolom yang belum terlihat.
4. Data pada halaman publik adalah informasi jadwal, bukan konfirmasi peminjaman ruang. Untuk menggunakan ruang di luar jadwal, ajukan permintaan melalui narahubung akun admin dan tunggu konfirmasi.

#### Memeriksa ruang kosong

1. Buka **Ketersediaan** atau `/cek-ketersediaan`.
2. Pilih fungsi ruangan yang sesuai, yaitu **Kuliah** atau **Praktikum**, lalu pilih tanggal dan ruang yang ingin diperiksa.
3. Pilih **Cari ketersediaan**. Hasil menunjukkan waktu yang tersedia menurut jadwal dan kalender yang tercatat.
4. Pilih ikon WhatsApp pada slot yang diinginkan untuk membuka formulir pengajuan. Selama formulir diisi, slot dikunci sementara agar tidak diajukan orang lain pada saat yang sama. Jika formulir ditinggalkan, kunci dapat dilepas; kunci yang tidak diperpanjang juga akan berakhir setelah batas waktunya.

Tanggal ketersediaan mengikuti kalender semester yang tersedia dan hari kerja Senin–Jumat. Ruang tertentu dapat tidak muncul bila tidak aktif, tidak memiliki kapasitas publik yang valid, atau memang dikhususkan untuk penggunaan tertentu.

#### Mengajukan peminjaman ruang

1. Dari halaman **Ketersediaan**, pilih slot yang tersedia lalu tekan ikon WhatsApp. Formulir akan terbuka dengan ruang, tanggal, dan waktu dari slot tersebut jika informasinya tersedia.
2. Isi identitas pemohon/perwakilan, NIM/NIP, prodi, rombel, mata kuliah dari jadwal rombel, jenis penggunaan, dan kebutuhan fasilitas.
3. Pilih narahubung **Akademik** atau admin prodi yang dituju. Periksa kembali isian, kemudian tekan **Kirim pengajuan**.
4. Pada halaman berikutnya, pilih **Buka aplikasi** atau **Gunakan WhatsApp Web**. WhatsApp akan terbuka dengan pesan yang sudah disiapkan. Periksa pesan tersebut dan tekan **Kirim** di WhatsApp.

Setelah Anda memilih cara membuka WhatsApp, permintaan persetujuan akan masuk ke akun admin yang dipilih. Namun, pesan WhatsApp belum terkirim sampai Anda menekan **Kirim** di aplikasi atau WhatsApp Web. Pengajuan belum menjadi jadwal. Admin perlu memeriksa dan memutuskan permintaan tersebut. Jika disetujui, jadwal baru dibuat setelah aplikasi memeriksa kembali ketersediaan ruang, rombel, dan waktu. Jika ditolak, jadwal tidak dibuat.

#### Meminta perpindahan ruang

1. Buka **Semua Ruangan** atau **Per Ruangan**, lalu cari jadwal mendatang yang ingin dipindahkan.
2. Tekan ikon WhatsApp pada baris jadwal. Isi nama, NIM/NIP, dan nomor WhatsApp pemohon.
3. Pilih tanggal, waktu mulai, dan ruang tujuan. Periksa kembali jadwal asal dan usulan perpindahan.
4. Pilih narahubung admin yang dituju, lalu tekan **Kirim permintaan pindah ruangan**. Pada halaman berikutnya, pilih cara membuka WhatsApp, periksa pesan, lalu tekan **Kirim** di WhatsApp.

Permintaan perpindahan akan masuk sebagai permintaan persetujuan ke akun admin yang dipilih. Pesan WhatsApp belum terkirim sampai pemohon menekan **Kirim** di WhatsApp. Jadwal asal tidak berubah ketika permintaan dikirim. Admin harus meninjau permintaan, mengirim keputusan kepada pemohon melalui WhatsApp, lalu mengonfirmasi keputusan di aplikasi. Jika disetujui, aplikasi memeriksa ulang ketersediaan dan memperbarui jadwal asal ke ruang/waktu baru. Jika ditolak, jadwal asal tetap seperti semula. Tunggu konfirmasi admin sebelum menganggap perpindahan telah dilakukan.

### 2. Panduan Admin Akademik

Admin Akademik adalah admin utama yang dapat mengelola seluruh prodi, data, jadwal, dan akun admin. Gunakan bagian ini jika Anda masuk dengan akun Akademik.

#### Masuk dan memilih tampilan jadwal

1. Buka `/login`, masukkan email dan kata sandi, lalu tekan **Masuk**. Ikon mata dapat digunakan untuk melihat kata sandi yang dimasukkan.
2. Setelah login, halaman pengelolaan jadwal berada di `/admin`. Identitas nama dan email akun ditampilkan di bagian atas.
3. Pilih semester melalui **Semester Aktif**. Pengaturan ini dipakai bersama oleh aplikasi, jadi berkoordinasilah dengan admin lain sebelum mengubahnya.
4. Pilih **Semua Prodi** atau satu prodi, lalu pilih rombel, minggu, dan hari yang ingin ditinjau. Filter ini hanya mengubah tampilan, bukan cakupan penjadwalan otomatis.
5. Gunakan **Fitur Jadwal** untuk membuka pengelolaan jadwal, data master, pencarian, penjadwalan otomatis, dan akun.
6. Pilih **Keluar** setelah selesai, terutama pada komputer bersama.

Jika kalender semester belum tersedia, beberapa kontrol jadwal tidak dapat digunakan. Tetapkan tanggal kalender terlebih dahulu.

#### Menangani permintaan peminjaman dan perpindahan

Permintaan yang memilih akun Akademik sebagai narahubung muncul pada ikon lonceng di dekat identitas akun. Jumlah permintaan yang belum diputuskan ditampilkan pada lencana lonceng, dan daftar notifikasi diperbarui otomatis sekitar setiap 15 detik selama halaman admin terbuka.

1. Buka notifikasi dan periksa nama pemohon, ruang, tanggal, jam, prodi, dan rombel. Untuk perpindahan, periksa juga jadwal asal dan ruang/waktu tujuan.
2. Pilih **Setujui** untuk peminjaman atau **Setujui perpindahan** untuk perpindahan ruang. Pilih **Tolak** jika permintaan tidak dapat diterima.
3. Pilih **Buka aplikasi** atau **Gunakan WhatsApp Web**. Aplikasi langsung menyimpan keputusan dan memperbarui jadwal, lalu menyiapkan pesan WhatsApp untuk pemohon.
4. Kirim pesan keputusan melalui WhatsApp. Saat kembali ke aplikasi, dialog hasil akan muncul; pilih **Kembali ke halaman utama admin**. Aplikasi tidak dapat memverifikasi apakah pesan benar-benar terkirim.

Jika peminjaman disetujui, aplikasi memeriksa slot dan membuat jadwal baru bila masih tersedia. Jika perpindahan disetujui, aplikasi memeriksa ruang dan waktu tujuan lalu memperbarui jadwal yang sudah ada. Penolakan tidak membuat atau mengubah jadwal. Setiap permintaan hanya dapat diputuskan satu kali. Jika data atau slot tujuan tidak lagi valid, aplikasi menolak perubahan dan menampilkan pesan.

#### Mengatur kalender semester

1. Pilih semester melalui **Semester Aktif**.
2. Masukkan tanggal hari Senin pada **Tanggal awal Minggu 1**, lalu pilih **Ubah tanggal mulai**.
3. Lakukan hal yang sama untuk semester lain jika kalendernya belum tersedia.

**Penting:** mengganti tanggal awal kalender akan menggeser tanggal seluruh jadwal pada semester tersebut. Jangan mengubahnya hanya untuk melihat minggu lain. Gunakan pemilih minggu, dan buat backup sebelum mengubah kalender yang sudah digunakan.

#### Mengelola data master

Buka **Fitur Jadwal → Master Data**. Pilih tab data, lalu mode **Tambah**, **Edit**, atau **Hapus**. Admin Akademik dapat mengelola data untuk seluruh prodi.

- **Mata kuliah:** isi nama, prodi, semester, SKS, metode (teori/praktik), jenis tempat (kelas/lab/daring), dan bila tersedia dosen pengampu. Untuk mengedit, pilih prodi, rombel, dan mata kuliah terlebih dahulu. Mata kuliah yang masih digunakan jadwal tidak dapat dihapus.
- **Rombel:** isi prodi, nama rombel, semester, dan jumlah mahasiswa. Perubahan jumlah mahasiswa ditolak jika melebihi kapasitas ruang pada jadwal rombel. Rombel yang masih dipakai jadwal tidak dapat dihapus.
- **Ruangan:** isi nama, kapasitas, jenis (teori/praktik), serta keterangan bila perlu. Kapasitas dan jenis ruang harus tetap sesuai dengan jadwal yang sudah ada.
- **Dosen:** tambah atau perbarui nama dosen sebelum menghubungkannya ke mata kuliah.
- **Prodi:** tambah atau perbarui nama dan jenjang prodi. Periksa relasi data sebelum menghapus.
- **Impor Excel:** pilih **Impor Excel → Unduh Template**, lengkapi sheet dan header sesuai template, lalu unggah file `.xlsx`. Impor menambah atau memperbarui data yang cocok; data yang tidak ada di file tidak otomatis dihapus. Periksa ringkasan hasil impor.

Untuk beberapa data master tersedia pilihan **Hapus Semua ...**. Tindakan ini bisa menghapus banyak data sekaligus. Periksa pilihan dengan cermat dan buat backup sebelum melanjutkan. Data yang masih memiliki jadwal atau relasi lain dapat ditolak saat dihapus.

#### Membuat, mengubah, dan menghapus jadwal

**Menambah jadwal**

1. Pastikan mata kuliah, rombel, ruangan, kapasitas, semester, dan kalender sudah benar.
2. Buka **Fitur Jadwal → Tambah dan Hapus Jadwal**, lalu pilih mode **Tambah**.
3. Pilih prodi, rombel, mata kuliah, tanggal, jam mulai, dan ruang.
4. Periksa rincian, lalu pilih **Simpan Jadwal**.

Satu sesi berdurasi 100 menit. Aplikasi memeriksa kecocokan prodi/semester, tanggal kalender dan hari kerja, jam, kapasitas dan jenis ruang, serta bentrok ruang/rombel. Mata kuliah tanpa dosen tetap dapat dijadwalkan. Dosen dapat mengajar pada waktu yang sama. Mata kuliah yang membutuhkan beberapa sesi harus memiliki slot yang cukup.

**Mengubah atau memindahkan jadwal**

1. Pilih prodi dan minggu yang memuat jadwal, lalu pilih kartu jadwal.
2. Pilih **Pindah Jadwal**, ubah tanggal, jam mulai, ruang, atau dosen pengampu.
3. Simpan perubahan. Aplikasi akan menolak perubahan yang menimbulkan bentrok atau tidak sesuai kapasitas/jenis ruang.

**Menghapus jadwal**

Untuk satu jadwal, pilih kartu jadwal, pilih **Hapus Jadwal**, lalu tinjau dan konfirmasi.

Untuk menghapus banyak jadwal, pilih prodi (atau **Semua Prodi**), rombel (atau **Semua Rombel**), dan cakupan **Per Hari**, **Per Minggu**, atau **Semua Jadwal**. Pastikan periode dan pilihan sudah benar sebelum mengonfirmasi. Penghapusan bersifat permanen.

#### Menjalankan penjadwalan otomatis

1. Pastikan semester aktif, kalender Minggu 1, data mata kuliah, SKS, rombel, dosen, kapasitas, dan jenis ruang sudah benar.
2. Pilih minggu jadwal yang ingin diproses, lalu tekan **Jadwal Otomatis**.
3. Baca ringkasan hasil dan tangani mata kuliah/rombel yang belum mendapat jadwal.

Fitur ini mencoba membuat sebanyak mungkin jadwal yang valid, tetapi tidak menjamin semua pasangan terjadwal. Jadwal yang sudah ada dipertahankan dan diperhitungkan untuk bentrok. Filter prodi/rombel di layar tidak membatasi cakupan proses otomatis. Jadwal dibuat hanya sampai Minggu 16; hari dan jam yang sudah lewat pada minggu berjalan tidak digunakan. Mata kuliah/ruangan berlabel Lab dijadwalkan secara manual. Paket multi-sesi yang sudah terisi sebagian tidak otomatis dilengkapi.

#### Pencarian, laporan, dan akun admin

- **Cari Mata Kuliah:** gunakan untuk menemukan jadwal mata kuliah pada tabel.
- **Cari Ruangan Kosong:** tersedia saat tampilan **Semua Prodi** aktif. Pilih tanggal, jam, dan ruang. Fitur ini hanya memeriksa ketersediaan; tidak membuat atau memesan jadwal.
- **Cetak PDF:** mencetak minggu jadwal yang sedang ditampilkan. Periksa semester, minggu, dan prodi terlebih dahulu.
- **Log Penggunaan Moving Class:** pilih tanggal awal/akhir, prodi, dan ruangan. Tinjau ringkasan, grafik, rincian jadwal, serta riwayat perubahan. Pilih **Cetak PDF** untuk menyimpan laporan sesuai filter. Tanggal laporan harus berada dalam kalender semester aktif.
- **Kelola Akun:** buka **Fitur Jadwal → Kelola Akun** untuk membuat, mengubah, atau menghapus akun Admin Prodi serta mengubah profil Akun Akademik. Setiap prodi hanya boleh memiliki satu akun. Kata sandi sementara minimal 8 karakter. Saat mengedit akun, isi kata sandi baru dan konfirmasinya hanya jika ingin menggantinya; email Akun Akademik juga dapat diubah. Setelah email diubah, gunakan email baru untuk login berikutnya. Akun Akademik dan akun yang sedang digunakan tidak dapat dihapus. Bagian **Riwayat akun** mencatat pembuatan, perubahan, dan penghapusan akun.
- **Nomor narahubung:** nomor Akun Akademik dikelola bersama akun di halaman **Kelola Akun**.
- Pilih **Panduan** untuk membuka PDF panduan admin jika file panduan sudah disediakan. Gunakan tombol tampilan terang/gelap sesuai kenyamanan.

#### Jika mengalami kendala

- Jika tombol jadwal atau data tidak terlihat, pastikan Anda masuk dengan akun yang benar dan kalender semester tersedia.
- Jika prodi, rombel, atau mata kuliah tidak muncul, periksa semester dan hubungan datanya.
- Jika jadwal ditolak, baca pesan aplikasi; periksa kalender, jam, bentrok, kapasitas, jenis ruang, dan kesesuaian semester.
- Jika data tidak dapat dihapus, mungkin data tersebut masih digunakan oleh jadwal atau relasi lain.

### 3. Panduan Admin Prodi

Admin Prodi hanya dapat mengelola jadwal dan data milik program studi yang terhubung ke akunnya. Cakupan prodi ditampilkan pada halaman admin dan tidak dapat diganti sendiri.

#### Masuk dan memilih jadwal

1. Buka `/login`, masukkan email dan kata sandi Admin Prodi, lalu tekan **Masuk**. Setelah berhasil, halaman jadwal terbuka di `/admin`.
2. Periksa nama prodi pada bagian atas halaman. Akun hanya dapat melihat dan mengelola prodi yang ditautkan kepadanya.
3. Pilih **Semester Aktif**, minggu, hari, dan rombel yang ingin ditinjau. Semester aktif adalah pengaturan bersama aplikasi; berkoordinasilah dengan admin lain sebelum mengubahnya.
4. Jika kalender belum ditetapkan, hubungi admin Akademik. Admin Prodi tidak dapat mengubah tanggal kalender.

#### Menangani permintaan peminjaman dan perpindahan

Permintaan yang memilih nomor narahubung prodi Anda muncul pada ikon lonceng. Jumlah permintaan yang belum diputuskan ditampilkan pada lencana lonceng, dan daftar notifikasi diperbarui otomatis sekitar setiap 15 detik selama halaman admin terbuka.

1. Periksa nama pemohon, ruang, tanggal, jam, prodi, dan rombel. Untuk perpindahan, periksa jadwal asal dan ruang/waktu tujuan.
2. Pilih **Setujui** atau **Setujui perpindahan**, atau pilih **Tolak**.
3. Pilih aplikasi WhatsApp atau WhatsApp Web. Aplikasi langsung menyimpan keputusan dan memperbarui jadwal, lalu menyiapkan pesan WhatsApp untuk pemohon.
4. Kirim pesan keputusan melalui WhatsApp. Saat kembali ke aplikasi, dialog hasil akan muncul; pilih **Kembali ke halaman utama admin**. Aplikasi tidak dapat memverifikasi apakah pesan benar-benar terkirim.

Persetujuan peminjaman membuat jadwal baru jika slot masih tersedia. Persetujuan perpindahan mengubah jadwal yang sudah ada jika jadwal asal dan slot tujuan masih valid. Penolakan tidak mengubah jadwal. Setiap permintaan hanya dapat diputuskan satu kali.

#### Mengelola mata kuliah dan rombel

Buka **Fitur Jadwal → Kelola Data Prodi**. Prodi pada formulir sudah ditetapkan sesuai akun. Tab yang tersedia hanya **Mata Kuliah** dan **Rombel**; pilih mode **Tambah**, **Edit**, atau **Hapus**.

- **Mata Kuliah:** saat menambah, isi nama, semester, SKS, metode, jenis tempat, dan dosen pengampu jika sudah diketahui. Dosen tidak wajib diisi saat pembuatan. Saat mengedit, pilih prodi, rombel, dan mata kuliah, lalu simpan perubahan. Mata kuliah yang masih digunakan jadwal tidak dapat dihapus.
- **Rombel:** isi nama rombel, semester, dan jumlah mahasiswa. Saat mengedit, jumlah mahasiswa tidak boleh melebihi kapasitas ruang pada jadwal rombel. Rombel yang masih digunakan jadwal tidak dapat dihapus.

Pastikan semester rombel dan mata kuliah cocok. Admin Prodi tidak dapat mengelola prodi, ruang, daftar dosen, akun admin, impor Excel, kalender, jadwal otomatis, atau penghapusan jadwal massal.

#### Membuat dan mengelola jadwal

**Menambah jadwal**

1. Pastikan mata kuliah, rombel, semester, kapasitas, dan kalender sudah benar.
2. Buka **Fitur Jadwal → Tambah Jadwal**.
3. Pilih rombel, mata kuliah, tanggal, jam mulai, dan ruang. Prodi sudah terisi dan tidak dapat diganti.
4. Periksa kembali rincian, lalu pilih **Simpan Jadwal**.

Aplikasi memeriksa kecocokan prodi/semester, kalender dan hari kerja, kapasitas/jenis ruang, serta bentrok ruang dan rombel. Satu sesi berdurasi 100 menit. Mata kuliah yang memerlukan beberapa sesi harus memiliki slot yang cukup.

**Mengubah jadwal**

1. Pilih kartu jadwal pada prodi dan minggu yang sesuai.
2. Pilih **Edit Jadwal**, lalu ubah tanggal, jam mulai, dan ruang yang tersedia.
3. Admin Prodi tidak dapat mengganti prodi, rombel, mata kuliah, atau dosen. Pilih **Simpan Perubahan** setelah memeriksa jadwal.

**Menghapus jadwal**

Pilih kartu jadwal, tekan **Hapus Jadwal**, lalu periksa dan konfirmasi. Admin Prodi hanya dapat menghapus jadwal satuan pada prodinya sendiri; penghapusan massal tidak tersedia.

#### Nomor narahubung dan log penggunaan

- Buka **Fitur Jadwal → Nomor Narahubung Prodi**, ubah nomor WhatsApp, lalu tekan **Simpan nomor**. Anda hanya dapat mengubah nomor prodi sendiri, bukan nama narahubung atau nomor prodi lain.
- Buka ikon log/clipboard di bagian atas untuk melihat **Log Penggunaan Moving Class**. Pilih tanggal awal/akhir dan ruangan; data prodi otomatis dibatasi ke prodi akun Anda.
- Tinjau ringkasan, grafik, rincian jadwal, dan riwayat perubahan. Gunakan **Cetak PDF** untuk mencetak atau menyimpan laporan dengan filter yang dipilih.
- Tombol **Cetak PDF** pada halaman jadwal mencetak minggu yang sedang ditampilkan. Periksa minggu terlebih dahulu.
- Pilih **Panduan** untuk membuka PDF panduan admin prodi jika tersedia. Gunakan tombol terang/gelap sesuai kenyamanan dan pilih **Keluar** setelah selesai.

#### Jika mengalami kendala

- Jika tidak bisa masuk, pastikan email dan kata sandi benar. Hubungi admin Akademik jika perlu bantuan akses.
- Jika jadwal atau data tidak muncul, periksa semester aktif dan filter minggu/rombel.
- Jika perubahan ditolak, baca pesan aplikasi dan periksa kapasitas ruang, bentrok, tanggal, serta jam.
- Jika tidak dapat mengubah prodi atau mengakses fitur admin utama, hal tersebut merupakan batas hak akses akun Admin Prodi. Hubungi admin Akademik bila cakupan akun perlu diperbaiki.

## Data awal dan jadwal

Data master untuk instalasi baru dibaca dari `database/data/moving_class.json`. Data tersebut mencakup ruang, rombel, program studi, dosen, dan mata kuliah. Sumber jadwal untuk migrasi awal tersedia dalam `database/data/corrected_moving_class_schedule_2026_2027.json`; migrasi tidak memerlukan file workbook Excel sumber.

Penjadwalan otomatis berusaha mengisi sebanyak mungkin sesi yang valid, bukan menjamin semua ruang akan terisi. Sistem tidak membuat sesi ketika terjadi bentrok rombel atau ruang; ruang tidak sesuai metode/lokasi perkuliahan; kapasitas tidak mencukupi; atau mata kuliah maupun rombel tidak cocok. Mata kuliah tanpa dosen tetap dapat dijadwalkan dan dosennya dapat ditentukan kemudian. Bentrok waktu dosen tidak menghalangi penjadwalan. Mata kuliah maupun ruangan berlabel Lab hanya dijadwalkan manual. Ruang non-Lab yang lebih kecil tetapi masih mencukupi diprioritaskan agar ruang berkapasitas besar tetap tersedia untuk rombel yang membutuhkannya.

## Pemeliharaan

- Setelah mengambil pembaruan kode, jalankan `composer install` bila dependency berubah, lalu `php artisan migrate` untuk menerapkan migrasi baru.
- Untuk menjalankan pengujian otomatis:

  ```powershell
  php artisan test
  ```

- `php artisan migrate:fresh --seed` menghapus seluruh tabel dan data pada database yang sedang dikonfigurasi, lalu membuat ulang database dari awal. Gunakan hanya pada database lokal yang memang boleh dihapus; jangan jalankan pada database berisi data penting.
- Buat backup database secara berkala. Untuk SQLite, pastikan aplikasi tidak sedang menulis ke database saat menyalin `database/database.sqlite`.

## Deployment dan keamanan

- Jangan unggah `.env`, kredensial, database lokal, log, atau data operasional yang tidak diizinkan untuk dibagikan. Periksa isi berkas dan riwayat Git sebelum membuat repositori publik.
- Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` yang benar, serta `APP_KEY` unik di lingkungan deployment. Jangan memakai konfigurasi debug untuk aplikasi yang dapat diakses publik.
- Ganti mekanisme akun awal sebelum deployment; jangan mengandalkan kata sandi bawaan seeder.
- Gunakan HTTPS, batasi akses admin, dan pastikan hanya folder `public` yang menjadi document root web server.
- Data jadwal, nama dosen, dan rombel yang ada di repositori dapat merupakan informasi institusi. Pastikan ada izin untuk memublikasikannya; menghapus file dari versi terbaru tidak menghapusnya dari riwayat Git.
