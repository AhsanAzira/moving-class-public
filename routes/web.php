<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingApprovalNotificationController;
use App\Http\Controllers\ContactManagementController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ScheduleActivityController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

// Public routes.
Route::get('/', [PublicController::class, 'beranda'])->name('public.beranda');
Route::get('/panduan/preview', [PublicController::class, 'previewPublicManual'])->name('public.manual.preview');
Route::get('/panduan/download', [PublicController::class, 'downloadPublicManual'])->name('public.manual.download');
Route::get('/cek-ketersediaan', [PublicController::class, 'cekKetersediaan'])->name('public.ketersediaan');
Route::get('/pengajuan-peminjaman-ruangan', [PublicController::class, 'formPengajuan'])->name('public.pengajuan.form');
Route::get('/pengajuan-peminjaman-ruangan/ruangan-tersedia', [PublicController::class, 'ruanganTersediaUntukPindah'])->name('public.pengajuan.ruangan-tersedia');
Route::get('/pengajuan-peminjaman-ruangan/kunci', [PublicController::class, 'statusKunciPengajuan'])->name('public.pengajuan.lock-status');
Route::post('/pengajuan-peminjaman-ruangan/kunci', [PublicController::class, 'perbaruiKunciPengajuan'])->name('public.pengajuan.lock-heartbeat');
Route::delete('/pengajuan-peminjaman-ruangan/kunci', [PublicController::class, 'lepaskanKunciPengajuan'])->name('public.pengajuan.lock-release');
Route::post('/pengajuan-peminjaman-ruangan', [PublicController::class, 'kirimPengajuan'])->name('public.pengajuan.kirim');
Route::post('/pengajuan-peminjaman-ruangan/whatsapp', [PublicController::class, 'bukaWhatsappPengajuan'])
    ->name('public.pengajuan.whatsapp');
Route::get('/jadwal-ruang-all', [PublicController::class, 'jadwalSemuaRuangan'])->name('public.jadwal.semua');
Route::get('/jadwal-per-ruang', [PublicController::class, 'jadwalPerRuangan'])->name('public.jadwal.ruangan');
Route::get('/jadwal-per-prodi', [PublicController::class, 'jadwalPerProdi'])->name('public.jadwal.prodi');

// Authentication routes.
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {
    // All admin roles can open the scheduler; program admins are restricted to their own program.
    Route::get('/admin', [ScheduleController::class, 'index'])->name('schedule.index')->middleware('role:admin');
    Route::get('/admin/log-penggunaan', [ScheduleActivityController::class, 'index'])
        ->name('admin.schedule-activity')->middleware('role:admin');
    Route::post('/admin/semester', [ScheduleController::class, 'updateActiveSemester'])
        ->name('schedule.semester')->middleware('role:admin');
    Route::get('/jadwal/ketersediaan', [ScheduleController::class, 'availability'])
        ->name('schedule.availability')->middleware('role:admin');
    Route::post('/jadwal/update-drop', [ScheduleController::class, 'updateDrop'])
        ->name('schedule.drop')->middleware('role:admin');
    Route::post('/jadwal/tambah', [ScheduleController::class, 'store'])
        ->name('schedule.store')->middleware('role:admin');
    Route::post('/jadwal/hapus/{id}', [ScheduleController::class, 'destroy'])
        ->name('schedule.destroy')->middleware('role:admin');
    Route::post('/master/rombel', [ScheduleController::class, 'storeRombel'])
        ->name('master.rombel.store')->middleware('role:admin');
    Route::put('/master/rombel', [ScheduleController::class, 'updateRombel'])
        ->name('master.rombel.update')->middleware('role:admin');
    Route::post('/master/mata-kuliah', [ScheduleController::class, 'storeMataKuliah'])
        ->name('master.mk.store')->middleware('role:admin');
    Route::put('/master/mata-kuliah', [ScheduleController::class, 'updateMataKuliah'])
        ->name('master.mk.update')->middleware('role:admin');
    Route::get('/admin/panduan-prodi/preview', [ScheduleController::class, 'previewProgramAdminManual'])
        ->name('schedule.program-manual.preview')->middleware('role:admin');
    Route::get('/admin/panduan-prodi/download', [ScheduleController::class, 'downloadProgramAdminManual'])
        ->name('schedule.program-manual.download')->middleware('role:admin');
    Route::delete('/master/hapus/{type}/semua', [ScheduleController::class, 'deleteAllMaster'])
        ->name('master.delete-all')->middleware('role:admin');
    Route::delete('/master/hapus/{type}/{id}', [ScheduleController::class, 'deleteMaster'])
        ->name('master.delete')->middleware('role:admin');
    Route::get('/admin/users', [UserManagementController::class, 'index'])
        ->name('admin.users')->middleware('role:manager');
    Route::post('/admin/users', [UserManagementController::class, 'store'])
        ->name('admin.users.store')->middleware('role:manager');
    Route::put('/admin/users/{userId}', [UserManagementController::class, 'update'])
        ->name('admin.users.update')->middleware('role:manager');

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/pengajuan/notifikasi', [BookingApprovalNotificationController::class, 'poll'])
            ->name('admin.booking-approvals.poll');
        Route::post('/admin/pengajuan/{notificationId}/terima', [BookingApprovalNotificationController::class, 'approve'])
            ->name('admin.booking-approvals.approve');
        Route::post('/admin/pengajuan/{notificationId}/tolak', [BookingApprovalNotificationController::class, 'reject'])
            ->name('admin.booking-approvals.reject');
        Route::get('/admin/pengajuan/{notificationId}/keputusan', [BookingApprovalNotificationController::class, 'decisionPage'])
            ->name('admin.booking-approvals.decision');
        Route::get('/admin/pengajuan/{notificationId}/terima', [BookingApprovalNotificationController::class, 'decisionPage'])
            ->name('admin.booking-approvals.approve.get');
        Route::get('/admin/pengajuan/{notificationId}/tolak', [BookingApprovalNotificationController::class, 'decisionPage'])
            ->name('admin.booking-approvals.reject.get');
        Route::post('/admin/pengajuan/{notificationId}/whatsapp/{destination}', [BookingApprovalNotificationController::class, 'openDecisionWhatsapp'])
            ->name('admin.booking-approvals.whatsapp');
        Route::get('/admin/contacts', [ContactManagementController::class, 'index'])->name('admin.contacts');
        Route::post('/admin/contacts', [ContactManagementController::class, 'store'])->name('admin.contacts.store');
    });

    // Main and academic admins have equal access to administrative features.
    Route::middleware('role:manager')->group(function () {
        Route::delete('/admin/users/{userId}', [UserManagementController::class, 'destroy'])
            ->name('admin.users.destroy');

        Route::post('/admin/semester/kalender', [ScheduleController::class, 'setSemesterCalendarStart'])->name('schedule.calendar.start');
        Route::get('/admin/panduan/preview', [ScheduleController::class, 'previewAdminManual'])->name('schedule.manual.preview');
        Route::get('/admin/panduan/download', [ScheduleController::class, 'downloadAdminManual'])->name('schedule.manual.download');
        Route::get('/master/template-excel', [ScheduleController::class, 'downloadMasterTemplate'])->name('master.template');
        Route::post('/master/import-excel', [ScheduleController::class, 'importMasterExcel'])->name('master.import');

        Route::post('/jadwal/hapus-periode', [ScheduleController::class, 'destroyByPeriod'])->name('schedule.bulk-destroy');
        Route::post('/jadwal/auto-schedule', [ScheduleController::class, 'generateAutoSchedule'])->name('schedule.auto');

        Route::post('/master/prodi', [ScheduleController::class, 'storeProdi'])->name('master.prodi.store');
        Route::post('/master/dosen', [ScheduleController::class, 'storeDosen'])->name('master.dosen.store');
        Route::post('/master/ruangan', [ScheduleController::class, 'storeRuangan'])->name('master.ruangan.store');
        Route::put('/master/ruangan', [ScheduleController::class, 'updateRuangan'])->name('master.ruangan.update');
        Route::put('/master/prodi', [ScheduleController::class, 'updateProdi'])->name('master.prodi.update');
        Route::put('/master/dosen', [ScheduleController::class, 'updateDosen'])->name('master.dosen.update');
    });
});
