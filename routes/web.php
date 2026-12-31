<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AtletController;
use App\Http\Controllers\Admin\AttendanceSessionController;
use App\Http\Controllers\Admin\CabangOlahragaController;
use App\Http\Controllers\Admin\CustomFieldController;
use App\Http\Controllers\Admin\DashboardAppearanceController;
use App\Http\Controllers\Admin\PelatihController;
use App\Http\Controllers\Admin\PenggunaController;
use App\Http\Controllers\Admin\PrestasiMonitoringController;
use App\Http\Controllers\Admin\ProfileChangeRequestController;
use App\Http\Controllers\Admin\ProfilKoniController;
use App\Http\Controllers\Admin\StrukturOrganisasiController;
use App\Http\Controllers\Admin\WebsiteAppearanceController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\Atlet\AtletPanelController;
use App\Http\Controllers\Attendance\AttendanceCheckInController;
use App\Http\Controllers\Attendance\AttendanceScheduleController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Cabor\CaborPanelController;
use App\Http\Controllers\Cabor\IzinLatihanController as CaborIzinLatihanController;
use App\Http\Controllers\Cabor\PengurusController;
use App\Http\Controllers\Cabor\PrestasiController as CaborPrestasiController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DocumentArchiveController;
use App\Http\Controllers\InformasiBerandaController;
use App\Http\Controllers\Inventory\InventoryCategoryController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\InventoryLoanController;
use App\Http\Controllers\Inventory\InventoryMovementController;
use App\Http\Controllers\Inventory\InventoryReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Pelatih\PelatihPanelController;
use App\Http\Controllers\PimpinanDashboardController;
use App\Http\Controllers\Portal\IzinLatihanController;
use App\Http\Controllers\Portal\PrestasiController as PortalPrestasiController;
use App\Http\Controllers\PublicAgendaController;
use App\Http\Controllers\PublicPortalController;
use App\Http\Controllers\PublicPublikasiController;
use App\Http\Controllers\PublicStatistikController;
use App\Http\Controllers\PublikasiController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Staff\StaffPanelController;
use App\Http\Controllers\SuratController;
use App\Http\Controllers\SuratMessageController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\TemplateSuratController;
use Illuminate\Support\Facades\Route;

// Rute inventaris dipakai bersama oleh beberapa role. Mode akses menentukan
// apakah pengguna dapat mengelola master, menjalankan transaksi, atau hanya membaca.
$registerInventoryRoutes = static function (string $mode): void {
    $categoryController = InventoryCategoryController::class;
    $itemController = InventoryController::class;
    $movementController = InventoryMovementController::class;
    $loanController = InventoryLoanController::class;
    $reportController = InventoryReportController::class;

    Route::get('inventaris/kategori', [$categoryController, 'index'])->name('inventaris.kategori.index');
    Route::get('inventaris/laporan', [$reportController, 'index'])->name('inventaris.laporan');
    Route::get('inventaris/laporan/export', [$reportController, 'export'])->name('inventaris.laporan.export');
    Route::get('inventaris/{inventoryItem}/foto', [$itemController, 'photo'])
        ->whereNumber('inventoryItem')
        ->name('inventaris.foto');

    if ($mode === 'manage') {
        Route::post('inventaris/kategori', [$categoryController, 'store'])->name('inventaris.kategori.store');
        Route::put('inventaris/kategori/{category}', [$categoryController, 'update'])->whereNumber('category')->name('inventaris.kategori.update');
        Route::delete('inventaris/kategori/{category}', [$categoryController, 'destroy'])->whereNumber('category')->name('inventaris.kategori.destroy');

        Route::post('inventaris/{inventoryItem}/mutasi', [$movementController, 'store'])->whereNumber('inventoryItem')->name('inventaris.mutasi');
        Route::post('inventaris/{inventoryItem}/peminjaman', [$loanController, 'store'])->whereNumber('inventoryItem')->name('inventaris.peminjaman.store');
        Route::post('inventaris/peminjaman/{inventoryLoan}/kembali', [$loanController, 'return'])->whereNumber('inventoryLoan')->name('inventaris.peminjaman.return');

        Route::resource('inventaris', $itemController)->parameters(['inventaris' => 'inventoryItem']);

        return;
    }

    if ($mode === 'operate') {
        Route::get('inventaris', [$itemController, 'index'])->name('inventaris.index');
        Route::get('inventaris/{inventoryItem}', [$itemController, 'show'])->whereNumber('inventoryItem')->name('inventaris.show');
        Route::post('inventaris/{inventoryItem}/mutasi', [$movementController, 'store'])->whereNumber('inventoryItem')->name('inventaris.mutasi');
        Route::post('inventaris/{inventoryItem}/peminjaman', [$loanController, 'store'])->whereNumber('inventoryItem')->name('inventaris.peminjaman.store');
        Route::post('inventaris/peminjaman/{inventoryLoan}/kembali', [$loanController, 'return'])->whereNumber('inventoryLoan')->name('inventaris.peminjaman.return');

        return;
    }

    Route::get('inventaris', [$itemController, 'index'])->name('inventaris.index');
    Route::get('inventaris/{inventoryItem}', [$itemController, 'show'])->whereNumber('inventoryItem')->name('inventaris.show');
};

Route::middleware(['auth', 'role:admin_koni|staff_koni'])->group(function () {
    foreach (['admin', 'staff'] as $prefix) {
        Route::prefix($prefix)->name($prefix.'.')->group(function () {
            Route::resource('informasi-beranda', InformasiBerandaController::class)
                ->except(['show'])
                ->parameters(['informasi-beranda' => 'informasiBeranda']);
        });
    }
});

Route::get('/', [PublicPortalController::class, 'home'])->name('public.home');
Route::get('/sitemap.xml', SitemapController::class)->name('public.sitemap');
Route::get('/cabang-olahraga', [PublicPortalController::class, 'caborIndex'])->name('public.cabor.index');
Route::get('/cabang-olahraga/{cabangOlahraga}', [PublicPortalController::class, 'caborShow'])
    ->whereNumber('cabangOlahraga')
    ->name('public.cabor.show');
Route::get('/atlet', [PublicPortalController::class, 'atletIndex'])->name('public.atlet.index');
Route::get('/struktur-pengurus', [PublicPortalController::class, 'strukturIndex'])->name('public.struktur.index');
Route::get('/statistik-prestasi', [PublicStatistikController::class, 'index'])->name('public.statistik.index');
Route::get('/agenda', [PublicAgendaController::class, 'index'])->name('public.agenda.index');
Route::get('/agenda/{agenda:slug}', [PublicAgendaController::class, 'show'])->name('public.agenda.show');
Route::get('/berita', [PublicPublikasiController::class, 'beritaIndex'])->name('public.berita.index');
Route::get('/berita/{publikasi:slug}', [PublicPublikasiController::class, 'beritaShow'])->name('public.berita.show');
Route::get('/dokumentasi', [PublicPublikasiController::class, 'dokumentasiIndex'])->name('public.dokumentasi.index');
Route::get('/dokumentasi/{publikasi:slug}', [PublicPublikasiController::class, 'dokumentasiShow'])->name('public.dokumentasi.show');
Route::get('/publikasi/{publikasi:slug}/media/{variant?}', [PublicPublikasiController::class, 'media'])->whereIn('variant', ['media', 'thumbnail'])->name('public.publikasi.media');

Route::middleware('auth')->group(function () {

    Route::get('/absensi/scan/{token}', [AttendanceCheckInController::class, 'show'])
        ->where('token', '[A-Za-z0-9_.-]+')
        ->name('attendance.check-in.show');
    Route::post('/absensi/scan/{token}', [AttendanceCheckInController::class, 'store'])
        ->where('token', '[A-Za-z0-9_.-]+')
        ->name('attendance.check-in.store');

    Route::get('/akun/keamanan/password', [AccountSecurityController::class, 'edit'])
        ->name('account.password.edit');
    Route::put('/akun/keamanan/password', [AccountSecurityController::class, 'update'])
        ->name('account.password.update');

    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/pesan', [SuratMessageController::class, 'index'])->name('messages.index');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])->name('notifications.open');

    // Pengalihan dashboard berdasarkan role.
    Route::get('/dashboard', function () {

        $user = auth()->user();

        if ($user->hasRole('admin_koni')) {
            return redirect()->route('dashboard.admin-koni');
        }

        if ($user->hasRole('ketua_koni')) {
            return redirect()->route('dashboard.ketua-koni');
        }

        if ($user->hasRole('sekretaris_koni')) {
            return redirect()->route('dashboard.sekretaris-koni');
        }

        if ($user->hasRole('staff_koni')) {
            return redirect()->route('dashboard.staff-koni');
        }

        if ($user->isCaborManager()) {
            return redirect()->route('dashboard.admin-cabor');
        }

        if ($user->hasRole('atlet')) {
            return redirect()->route('dashboard.atlet');
        }

        if ($user->hasRole('pelatih')) {
            return redirect()->route('dashboard.pelatih');
        }

        if ($user->hasRole('atlet_pelatih')) {
            return redirect()->route('dashboard.atlet-pelatih');
        }

        abort(403, 'Akun belum memiliki role yang sesuai.');

    })->name('dashboard');

    // Dashboard Admin KONI dengan ringkasan data langsung dari database.
    Route::get('/dashboard/admin-koni', AdminDashboardController::class)
        ->middleware('role:admin_koni')
        ->name('dashboard.admin-koni');

    // Dashboard Ketua dan Sekretaris KONI.
    Route::get('/dashboard/ketua-koni', [PimpinanDashboardController::class, 'ketua'])
        ->middleware('role:ketua_koni')
        ->name('dashboard.ketua-koni');

    Route::get('/dashboard/sekretaris-koni', [PimpinanDashboardController::class, 'sekretaris'])
        ->middleware('role:sekretaris_koni')
        ->name('dashboard.sekretaris-koni');

    // Dashboard Staff KONI
    Route::get(
        '/dashboard/staff-koni',
        [StaffPanelController::class, 'dashboard']
    )
        ->middleware('role:staff_koni')
        ->name('dashboard.staff-koni');

    // Dashboard Admin Cabor
    Route::get(
        '/dashboard/admin-cabor',
        [CaborPanelController::class, 'dashboard']
    )
        ->middleware([
            'role:admin_cabor|pengurus',
            'milik_cabor',
        ])
        ->name('dashboard.admin-cabor');

    // Dashboard Atlet dan Pelatih
    Route::view('/dashboard/atlet-pelatih', 'dashboard.index')
        ->middleware('role:atlet_pelatih')
        ->name('dashboard.atlet-pelatih');

    // Dashboard Atlet
    Route::get(
        '/dashboard/atlet',
        [AtletPanelController::class, 'dashboard']
    )
        ->middleware('role:atlet')
        ->name('dashboard.atlet');

    // Dashboard Pelatih
    Route::get(
        '/dashboard/pelatih',
        [PelatihPanelController::class, 'dashboard']
    )
        ->middleware('role:pelatih')
        ->name('dashboard.pelatih');

});

Route::middleware(['auth', 'role:admin_koni|staff_koni|ketua_koni|sekretaris_koni|admin_cabor|pengurus'])
    ->prefix('surat-pesan')
    ->name('surat.pesan.')
    ->group(function () {
        Route::put('/{message}', [SuratController::class, 'updateMessage'])->whereNumber('message')->name('update');
        Route::delete('/{message}', [SuratController::class, 'destroyMessage'])->whereNumber('message')->name('destroy');
    });

Route::middleware(['auth', 'role:admin_koni|staff_koni|ketua_koni|sekretaris_koni|admin_cabor|pengurus|atlet|pelatih'])
    ->prefix('chat')
    ->name('chat.')
    ->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::post('/', [ChatController::class, 'store'])->name('store');
        Route::post('/mode-atlet-pelatih', [ChatController::class, 'updateAthleteCoachMode'])->name('mode-athlete-coach');
        Route::put('/{message}', [ChatController::class, 'update'])->whereNumber('message')->name('update');
        Route::delete('/{message}', [ChatController::class, 'destroy'])->whereNumber('message')->name('destroy');
        Route::get('/{message}/lampiran', [ChatController::class, 'download'])->whereNumber('message')->name('download');
    });

Route::middleware(['auth', 'role:admin_koni|staff_koni|ketua_koni|sekretaris_koni'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('prestasi', [PrestasiMonitoringController::class, 'index'])->name('prestasi.index');
        Route::post('prestasi/{prestasi}/review', [CaborPrestasiController::class, 'reviewByKoni'])->name('prestasi.review');
        Route::get('prestasi/{prestasi}/bukti', [PrestasiMonitoringController::class, 'download'])->name('prestasi.bukti');
    });

// Modul pengelolaan organisasi dapat diakses Admin dan Ketua KONI.
// Manajemen akun dan pengaturan sistem tetap khusus Admin KONI.
Route::middleware(['auth', 'role:admin_koni|ketua_koni'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () use ($registerInventoryRoutes) {

        Route::resource('cabor', CabangOlahragaController::class)->except(['show']);
        Route::get('atlet/{atlet}/dokumen/{field}', [AtletController::class, 'downloadDocument'])
            ->whereNumber('atlet')
            ->where('field', '[A-Za-z0-9_-]+')
            ->name('atlet.document');
        Route::resource('atlet', AtletController::class);
        Route::resource('pelatih', PelatihController::class)->except(['show']);
        Route::resource('struktur-organisasi', StrukturOrganisasiController::class)->except(['show']);

        Route::get('riwayat-aktivitas', [AuditLogController::class, 'index'])->name('audit.index');
        Route::post('agenda/{agenda}/publish', [AgendaController::class, 'publish'])->name('agenda.publish');
        Route::post('agenda/{agenda}/revisi', [AgendaController::class, 'requestRevision'])->name('agenda.revisi');
        Route::resource('agenda', AgendaController::class)->except(['show']);

        Route::get('persuratan', [SuratController::class, 'index'])->name('persuratan.index');
        Route::get('persuratan/create', [SuratController::class, 'create'])->name('persuratan.create');
        Route::post('persuratan', [SuratController::class, 'store'])->name('persuratan.store');
        Route::get('persuratan/{surat}/edit', [SuratController::class, 'edit'])->name('persuratan.edit');
        Route::put('persuratan/{surat}', [SuratController::class, 'update'])->name('persuratan.update');
        Route::delete('persuratan/{surat}', [SuratController::class, 'destroy'])->name('persuratan.destroy');
        Route::post('persuratan/{surat}/ajukan', [SuratController::class, 'submit'])->name('persuratan.submit');
        Route::get('persuratan/{surat}/cetak', [SuratController::class, 'print'])->name('persuratan.print');
        Route::get('persuratan/{surat}/balasan/create', [SuratController::class, 'createReply'])->name('persuratan.reply.create');
        Route::post('persuratan/{surat}/balasan', [SuratController::class, 'storeReply'])->name('persuratan.reply.store');
        Route::get('persuratan/{surat}', [SuratController::class, 'show'])->name('persuratan.show');
        Route::post('persuratan/{surat}/keputusan', [SuratController::class, 'decide'])->name('persuratan.keputusan');
        Route::get('persuratan/{surat}/file/{jenis}', [SuratController::class, 'download'])->name('persuratan.file');
        Route::get('persuratan/{surat}/pesan/{message}/file', [SuratController::class, 'downloadMessageAttachment'])
            ->whereNumber('message')->name('persuratan.pesan.file');
        Route::post('persuratan/{surat}/pesan', [SuratController::class, 'reply'])
            ->middleware('role:admin_koni|ketua_koni')->name('persuratan.pesan.store');

        // Alias URL lama dipertahankan agar tautan yang sudah pernah digunakan tetap berfungsi.
        Route::get('surat', [SuratController::class, 'index'])->name('surat.index');
        Route::get('surat/{surat}', [SuratController::class, 'show'])->name('surat.show');
        Route::post('surat/{surat}/keputusan', [SuratController::class, 'decide'])->name('surat.keputusan');
        Route::get('surat/{surat}/file/{jenis}', [SuratController::class, 'download'])->name('surat.file');
        Route::get('surat/{surat}/pesan/{message}/file', [SuratController::class, 'downloadMessageAttachment'])
            ->whereNumber('message')->name('surat.pesan.file');
        Route::post('surat/{surat}/pesan', [SuratController::class, 'reply'])->name('surat.pesan.store');

        Route::get('templates-surat', [TemplateSuratController::class, 'index'])->name('templates.index');
        Route::post('templates-surat', [TemplateSuratController::class, 'store'])->name('templates.store');
        Route::put('templates-surat/{template}', [TemplateSuratController::class, 'update'])->name('templates.update');
        Route::delete('templates-surat/{template}', [TemplateSuratController::class, 'destroy'])->name('templates.destroy');
        Route::get('templates-surat/{template}/download', [TemplateSuratController::class, 'download'])->name('templates.download');

        Route::get('publikasi/{publikasi}/media/{variant?}', [PublikasiController::class, 'media'])
            ->whereIn('variant', ['media', 'thumbnail'])->name('publikasi.media');
        Route::post('publikasi/{publikasi}/publish', [PublikasiController::class, 'publish'])->name('publikasi.publish');
        Route::resource('publikasi', PublikasiController::class);

        Route::get('laporan', [ReportController::class, 'index'])->name('laporan.index');
        Route::get('laporan/export/{jenis}', [ReportController::class, 'export'])
            ->whereIn('jenis', ['cabor', 'prestasi'])
            ->name('laporan.export');

        // Ketua dapat membaca rekap, sedangkan aksi pengelolaan dibatasi pada Admin KONI.
        Route::get('absensi', [AttendanceSessionController::class, 'index'])->name('absensi.index');
        Route::get('absensi/{attendanceSession}/export', [AttendanceSessionController::class, 'export'])->whereNumber('attendanceSession')->name('absensi.export');
        Route::get('absensi/{attendanceSession}/qr/download', [AttendanceSessionController::class, 'downloadQr'])->whereNumber('attendanceSession')->name('absensi.qr.download');
        Route::get('absensi/record/{attendanceRecord}/selfie', [AttendanceSessionController::class, 'selfie'])->whereNumber('attendanceRecord')->name('absensi.selfie');
        Route::get('absensi/{attendanceSession}', [AttendanceSessionController::class, 'show'])->whereNumber('attendanceSession')->name('absensi.show');

        Route::get('absensi/jadwal-kerja',
            [AttendanceScheduleController::class, 'work']
        )->name('absensi.jadwal-kerja');

        Route::put('absensi/jadwal-kerja',
            [AttendanceScheduleController::class, 'updateWork']
        )->name('absensi.jadwal-kerja.update');

        $registerInventoryRoutes('manage');
    });

Route::middleware(['auth', 'role:admin_koni'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Persetujuan perubahan biodata atlet dan pelatih.
        Route::get('/pengajuan-biodata', [
            ProfileChangeRequestController::class,
            'index',
        ])->name('profile-changes.index');

        Route::get('/pengajuan-biodata/{profileChangeRequest}', [
            ProfileChangeRequestController::class,
            'show',
        ])->whereNumber('profileChangeRequest')
            ->name('profile-changes.show');

        Route::post('/pengajuan-biodata/{profileChangeRequest}/keputusan', [
            ProfileChangeRequestController::class,
            'decide',
        ])->whereNumber('profileChangeRequest')
            ->name('profile-changes.decide');
        Route::get(
            '/pengajuan-biodata/{profileChangeRequest}/dokumen/{field}',
            [
                ProfileChangeRequestController::class,
                'downloadDocument',
            ]
        )->whereNumber('profileChangeRequest')
            ->where('field', '[a-zA-Z0-9_-]+')
            ->name('profile-changes.document');
        Route::resource('pengguna', PenggunaController::class)->except(['show']);
        Route::get('/pengaturan', [ProfilKoniController::class, 'edit'])->name('settings');
        Route::get('/kesehatan-sistem', [SystemHealthController::class, 'index'])->name('system-health');
        Route::put('/pengaturan', [ProfilKoniController::class, 'update'])->name('settings.update');

        Route::get('/master-data', [CustomFieldController::class, 'index'])->name('master-data.index');
        Route::post('/master-data', [CustomFieldController::class, 'store'])->name('master-data.store');
        Route::put('/master-data/{customField}', [CustomFieldController::class, 'update'])->whereNumber('customField')->name('master-data.update');
        Route::delete('/master-data/{customField}', [CustomFieldController::class, 'destroy'])->whereNumber('customField')->name('master-data.destroy');

        Route::get('/tampilan-dashboard', [DashboardAppearanceController::class, 'edit'])->name('dashboard-appearance.edit');
        Route::put('/tampilan-dashboard', [DashboardAppearanceController::class, 'update'])->name('dashboard-appearance.update');

        Route::get('/tampilan-website', [WebsiteAppearanceController::class, 'edit'])->name('website-appearance.edit');
        Route::put('/tampilan-website', [WebsiteAppearanceController::class, 'update'])->name('website-appearance.update');
        Route::post('/tampilan-website/publish', [WebsiteAppearanceController::class, 'publish'])->name('website-appearance.publish');
        Route::get('/tampilan-website/preview/{page}', [WebsiteAppearanceController::class, 'preview'])
            ->whereIn('page', ['home', 'cabor', 'cabor_detail', 'struktur', 'agenda', 'agenda_detail', 'statistik', 'berita', 'berita_detail', 'dokumentasi', 'dokumentasi_detail'])
            ->name('website-appearance.preview');

        Route::get('/absensi/create', [AttendanceSessionController::class, 'create'])->name('absensi.create');
        Route::post('/absensi', [AttendanceSessionController::class, 'store'])->name('absensi.store');
        Route::post('/absensi/{attendanceSession}/tutup', [AttendanceSessionController::class, 'close'])->whereNumber('attendanceSession')->name('absensi.close');
    });

Route::middleware(['auth', 'role:admin_koni|ketua_koni|sekretaris_koni|staff_koni|admin_cabor|pengurus'])
    ->prefix('arsip-dokumen')
    ->name('arsip-dokumen.')
    ->group(function () {
        Route::get('/', [DocumentArchiveController::class, 'index'])->name('index');
        Route::get('/surat/{surat}/berkas/{jenis}/preview', [DocumentArchiveController::class, 'previewLetterFile'])->name('surat.preview');
        Route::post('/surat/{surat}/berkas/{jenis}', [DocumentArchiveController::class, 'saveLetterFile'])->name('surat.store');
        Route::post('/folders', [DocumentArchiveController::class, 'storeFolder'])->name('folders.store');
        Route::put('/folders/{documentFolder}', [DocumentArchiveController::class, 'updateFolder'])->name('folders.update');
        Route::delete('/folders/{documentFolder}', [DocumentArchiveController::class, 'destroyFolder'])->name('folders.destroy');
        Route::post('/documents', [DocumentArchiveController::class, 'storeDocument'])->name('documents.store');
        Route::get('/documents/{storedDocument}/preview', [DocumentArchiveController::class, 'preview'])->name('documents.preview');
        Route::get('/documents/{storedDocument}/download', [DocumentArchiveController::class, 'download'])->name('documents.download');
        Route::delete('/documents/{storedDocument}', [DocumentArchiveController::class, 'destroyDocument'])->name('documents.destroy');
    });

// Sekretaris memiliki akses baca data organisasi, persuratan, template, dan laporan.
Route::middleware(['auth', 'role:sekretaris_koni'])
    ->prefix('sekretaris')
    ->name('sekretaris.')
    ->group(function () use ($registerInventoryRoutes) {
        Route::get('riwayat-aktivitas', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('cabor', [StaffPanelController::class, 'cabor'])->name('cabor.index');
        Route::get('atlet', [StaffPanelController::class, 'atlet'])->name('atlet.index');
        Route::get('pelatih', [StaffPanelController::class, 'pelatih'])->name('pelatih.index');
        Route::get('pengurus', [StaffPanelController::class, 'pengurus'])->name('pengurus.index');

        Route::get('surat', [SuratController::class, 'index'])->name('surat.index');
        Route::get('surat/create', [SuratController::class, 'create'])->name('surat.create');
        Route::post('surat', [SuratController::class, 'store'])->name('surat.store');
        Route::get('surat/{surat}/edit', [SuratController::class, 'edit'])->name('surat.edit');
        Route::put('surat/{surat}', [SuratController::class, 'update'])->name('surat.update');
        Route::delete('surat/{surat}', [SuratController::class, 'destroy'])->name('surat.destroy');
        Route::post('surat/{surat}/ajukan', [SuratController::class, 'submit'])->name('surat.submit');
        Route::get('surat/{surat}/cetak', [SuratController::class, 'print'])->name('surat.print');
        Route::get('surat/{surat}/balasan/create', [SuratController::class, 'createReply'])->name('surat.reply.create');
        Route::post('surat/{surat}/balasan', [SuratController::class, 'storeReply'])->name('surat.reply.store');
        Route::get('surat/{surat}', [SuratController::class, 'show'])->name('surat.show');
        Route::post('surat/{surat}/pesan', [SuratController::class, 'reply'])->name('surat.pesan.store');
        Route::post('surat/{surat}/keputusan', [SuratController::class, 'decide'])->name('surat.keputusan');
        Route::get('surat/{surat}/file/{jenis}', [SuratController::class, 'download'])->name('surat.file');
        Route::get('surat/{surat}/pesan/{message}/file', [SuratController::class, 'downloadMessageAttachment'])
            ->whereNumber('message')->name('surat.pesan.file');

        Route::get('templates-surat', [TemplateSuratController::class, 'index'])->name('templates.index');
        Route::post('templates-surat', [TemplateSuratController::class, 'store'])->name('templates.store');
        Route::put('templates-surat/{template}', [TemplateSuratController::class, 'update'])->name('templates.update');
        Route::delete('templates-surat/{template}', [TemplateSuratController::class, 'destroy'])->name('templates.destroy');
        Route::get('templates-surat/{template}/download', [TemplateSuratController::class, 'download'])->name('templates.download');

        Route::get('laporan', [ReportController::class, 'index'])->name('laporan.index');
        Route::get('laporan/export/{jenis}', [ReportController::class, 'export'])
            ->whereIn('jenis', ['cabor', 'prestasi'])
            ->name('laporan.export');

        Route::get('absensi', [AttendanceSessionController::class, 'index'])->name('absensi.index');
        Route::get('absensi/{attendanceSession}/export', [AttendanceSessionController::class, 'export'])->whereNumber('attendanceSession')->name('absensi.export');
        Route::get('absensi/{attendanceSession}/qr/download', [AttendanceSessionController::class, 'downloadQr'])->whereNumber('attendanceSession')->name('absensi.qr.download');
        Route::get('absensi/record/{attendanceRecord}/selfie', [AttendanceSessionController::class, 'selfie'])->whereNumber('attendanceRecord')->name('absensi.selfie');
        Route::get('absensi/{attendanceSession}', [AttendanceSessionController::class, 'show'])->whereNumber('attendanceSession')->name('absensi.show');

        $registerInventoryRoutes('read');
    });

Route::middleware([
    'auth',
    'role:admin_cabor|pengurus',
    'milik_cabor',
])
    ->prefix('cabor')
    ->name('cabor.')
    ->group(function () use ($registerInventoryRoutes) {

        Route::get('/riwayat-aktivitas', [AuditLogController::class, 'index'])->name('audit.index');

        Route::get(
            '/atlet',
            [CaborPanelController::class, 'atlet']
        )->name('atlet.index');

        Route::get('atlet/{atlet}/dokumen/{field}', [AtletController::class, 'downloadDocument'])
            ->whereNumber('atlet')
            ->where('field', '[A-Za-z0-9_-]+')
            ->name('atlet.document');
        Route::get('atlet/{atlet}', [AtletController::class, 'show'])
            ->whereNumber('atlet')
            ->name('atlet.show');

        Route::get(
            '/pelatih',
            [CaborPanelController::class, 'pelatih']
        )->name('pelatih.index');

        Route::get(
            '/pengurus',
            [PengurusController::class, 'index']
        )->name('pengurus.index');

        Route::resource(
            'atlet',
            App\Http\Controllers\Cabor\AtletController::class
        )->except(['index', 'show']);

        Route::resource(
            'pelatih',
            App\Http\Controllers\Cabor\PelatihController::class
        )->except(['index', 'show']);

        Route::resource(
            'pengurus',
            PengurusController::class
        )
            ->except(['index', 'show'])
            ->parameters([
                'pengurus' => 'pengurus',
            ]);

        Route::post('agenda/{agenda}/ajukan', [AgendaController::class, 'submit'])->name('agenda.submit');
        Route::resource('agenda', AgendaController::class)->except(['show']);

        Route::resource('surat', SuratController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
        Route::post('surat/{surat}/ajukan', [SuratController::class, 'submit'])->name('surat.submit');
        Route::get('surat/{surat}/cetak', [SuratController::class, 'print'])->name('surat.print');
        Route::get('surat/{surat}/balasan/create', [SuratController::class, 'createReply'])->name('surat.reply.create');
        Route::post('surat/{surat}/balasan', [SuratController::class, 'storeReply'])->name('surat.reply.store');
        Route::get('surat/{surat}/file/{jenis}', [SuratController::class, 'download'])->name('surat.file');
        Route::post('surat/{surat}/pesan', [SuratController::class, 'reply'])->name('surat.pesan.store');
        Route::get('surat/{surat}/pesan/{message}/file', [SuratController::class, 'downloadMessageAttachment'])
            ->whereNumber('message')->name('surat.pesan.file');

        Route::get('templates-surat', [TemplateSuratController::class, 'index'])->name('templates.index');
        Route::get('templates-surat/{template}/download', [TemplateSuratController::class, 'download'])->name('templates.download');

        Route::get('prestasi', [CaborPrestasiController::class, 'index'])->name('prestasi.index');
        Route::post('prestasi/{prestasi}/review', [CaborPrestasiController::class, 'review'])->name('prestasi.review');
        Route::get('prestasi/{prestasi}/bukti', [CaborPrestasiController::class, 'download'])->name('prestasi.bukti');

        Route::get('laporan', [ReportController::class, 'index'])->name('laporan.index');
        Route::get('laporan/export/{jenis}', [ReportController::class, 'export'])
            ->whereIn('jenis', ['cabor', 'prestasi'])
            ->name('laporan.export');

        Route::get('izin-latihan', [CaborIzinLatihanController::class, 'index'])->name('izin-latihan.index');
        Route::post('izin-latihan/{izinLatihan}/keputusan', [CaborIzinLatihanController::class, 'decide'])->name('izin-latihan.keputusan');
        Route::get('izin-latihan/{izinLatihan}/download', [CaborIzinLatihanController::class, 'download'])->name('izin-latihan.download');

        Route::get('absensi', [AttendanceSessionController::class, 'index'])->name('absensi.index');
        Route::get('absensi/create', [AttendanceSessionController::class, 'create'])->name('absensi.create');
        Route::post('absensi', [AttendanceSessionController::class, 'store'])->name('absensi.store');
        Route::get('absensi/{attendanceSession}/export', [AttendanceSessionController::class, 'export'])->whereNumber('attendanceSession')->name('absensi.export');
        Route::get('absensi/{attendanceSession}/qr/download', [AttendanceSessionController::class, 'downloadQr'])->whereNumber('attendanceSession')->name('absensi.qr.download');
        Route::post('absensi/{attendanceSession}/tutup', [AttendanceSessionController::class, 'close'])->whereNumber('attendanceSession')->name('absensi.close');
        Route::get('absensi/record/{attendanceRecord}/selfie', [AttendanceSessionController::class, 'selfie'])->whereNumber('attendanceRecord')->name('absensi.selfie');
        Route::get('absensi/{attendanceSession}', [AttendanceSessionController::class, 'show'])->whereNumber('attendanceSession')->name('absensi.show');

        Route::get('absensi/jadwal-latihan',
            [AttendanceScheduleController::class, 'training']
        )->name('absensi.jadwal-latihan');

        Route::put('absensi/jadwal-latihan',
            [AttendanceScheduleController::class, 'updateTraining']
        )->name('absensi.jadwal-latihan.update');

        $registerInventoryRoutes('manage');
    });

Route::middleware([
    'auth',
    'role:staff_koni',
])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () use ($registerInventoryRoutes) {

        Route::get('/riwayat-aktivitas', [AuditLogController::class, 'index'])->name('audit.index');

        Route::get(
            '/cabor',
            [StaffPanelController::class, 'cabor']
        )->name('cabor.index');

        Route::get(
            '/atlet',
            [StaffPanelController::class, 'atlet']
        )->name('atlet.index');
        Route::get('atlet/{atlet}/dokumen/{field}', [AtletController::class, 'downloadDocument'])
            ->whereNumber('atlet')
            ->where('field', '[A-Za-z0-9_-]+')
            ->name('atlet.document');
        Route::get('atlet/{atlet}', [AtletController::class, 'show'])
            ->whereNumber('atlet')
            ->name('atlet.show');

        Route::get(
            '/pelatih',
            [StaffPanelController::class, 'pelatih']
        )->name('pelatih.index');

        Route::get(
            '/pengurus',
            [StaffPanelController::class, 'pengurus']
        )->name('pengurus.index');

        Route::post('agenda/{agenda}/publish', [AgendaController::class, 'publish'])->name('agenda.publish');
        Route::post('agenda/{agenda}/revisi', [AgendaController::class, 'requestRevision'])->name('agenda.revisi');
        Route::resource('agenda', AgendaController::class)->except(['show']);

        Route::get('surat', [SuratController::class, 'index'])->name('surat.index');
        Route::get('surat/create', [SuratController::class, 'create'])->name('surat.create');
        Route::post('surat', [SuratController::class, 'store'])->name('surat.store');
        Route::get('surat/{surat}/edit', [SuratController::class, 'edit'])->name('surat.edit');
        Route::put('surat/{surat}', [SuratController::class, 'update'])->name('surat.update');
        Route::delete('surat/{surat}', [SuratController::class, 'destroy'])->name('surat.destroy');
        Route::post('surat/{surat}/ajukan', [SuratController::class, 'submit'])->name('surat.submit');
        Route::get('surat/{surat}/cetak', [SuratController::class, 'print'])->name('surat.print');
        Route::get('surat/{surat}/balasan/create', [SuratController::class, 'createReply'])->name('surat.reply.create');
        Route::post('surat/{surat}/balasan', [SuratController::class, 'storeReply'])->name('surat.reply.store');
        Route::get('surat/{surat}', [SuratController::class, 'show'])->name('surat.show');
        Route::post('surat/{surat}/revisi', [SuratController::class, 'requestRevision'])->name('surat.revisi');
        Route::post('surat/{surat}/teruskan', [SuratController::class, 'forward'])->name('surat.teruskan');
        Route::post('surat/{surat}/sampaikan', [SuratController::class, 'deliver'])->name('surat.sampaikan');
        Route::post('surat/{surat}/pesan', [SuratController::class, 'sendDisposition'])->name('surat.pesan.store');
        Route::get('surat/{surat}/file/{jenis}', [SuratController::class, 'download'])->name('surat.file');
        Route::get('surat/{surat}/pesan/{message}/file', [SuratController::class, 'downloadMessageAttachment'])
            ->whereNumber('message')->name('surat.pesan.file');

        Route::get('templates-surat', [TemplateSuratController::class, 'index'])->name('templates.index');
        Route::post('templates-surat', [TemplateSuratController::class, 'store'])->name('templates.store');
        Route::put('templates-surat/{template}', [TemplateSuratController::class, 'update'])->name('templates.update');
        Route::delete('templates-surat/{template}', [TemplateSuratController::class, 'destroy'])->name('templates.destroy');
        Route::get('templates-surat/{template}/download', [TemplateSuratController::class, 'download'])->name('templates.download');

        Route::get('laporan', [ReportController::class, 'index'])->name('laporan.index');
        Route::get('laporan/export/{jenis}', [ReportController::class, 'export'])
            ->whereIn('jenis', ['cabor', 'prestasi'])
            ->name('laporan.export');

        Route::get('publikasi/{publikasi}/media/{variant?}', [PublikasiController::class, 'media'])
            ->whereIn('variant', ['media', 'thumbnail'])->name('publikasi.media');
        Route::post('publikasi/{publikasi}/publish', [PublikasiController::class, 'publish'])->name('publikasi.publish');
        Route::resource('publikasi', PublikasiController::class);

        Route::get('absensi', [AttendanceSessionController::class, 'index'])->name('absensi.index');
        Route::get('absensi/create', [AttendanceSessionController::class, 'create'])->name('absensi.create');
        Route::post('absensi', [AttendanceSessionController::class, 'store'])->name('absensi.store');
        Route::get('absensi/{attendanceSession}/export', [AttendanceSessionController::class, 'export'])->whereNumber('attendanceSession')->name('absensi.export');
        Route::get('absensi/{attendanceSession}/qr/download', [AttendanceSessionController::class, 'downloadQr'])->whereNumber('attendanceSession')->name('absensi.qr.download');
        Route::post('absensi/{attendanceSession}/tutup', [AttendanceSessionController::class, 'close'])->whereNumber('attendanceSession')->name('absensi.close');
        Route::get('absensi/record/{attendanceRecord}/selfie', [AttendanceSessionController::class, 'selfie'])->whereNumber('attendanceRecord')->name('absensi.selfie');
        Route::get('absensi/{attendanceSession}', [AttendanceSessionController::class, 'show'])->whereNumber('attendanceSession')->name('absensi.show');

        $registerInventoryRoutes('operate');
    });

Route::middleware([
    'auth',
    'role:atlet',
])
    ->prefix('atlet')
    ->name('atlet.')
    ->group(function () {

        Route::get('/profil', [AtletPanelController::class, 'profil'])->name('profil');
        Route::get('/profil/edit', [AtletPanelController::class, 'editProfil'])->name('profil.edit');
        Route::put('/profil', [AtletPanelController::class, 'updateProfil'])->name('profil.update');
        Route::get(
            '/profil/dokumen/{field}',
            [AtletPanelController::class, 'downloadCustomDocument']
        )->name('profil.document');

        Route::resource('prestasi', PortalPrestasiController::class)->except(['show']);
        Route::get('prestasi/{prestasi}/bukti', [PortalPrestasiController::class, 'download'])->name('prestasi.bukti');

        Route::get('izin-latihan', [IzinLatihanController::class, 'index'])->name('izin-latihan.index');
        Route::post('izin-latihan', [IzinLatihanController::class, 'store'])->name('izin-latihan.store');
        Route::get('izin-latihan/{izinLatihan}/download', [IzinLatihanController::class, 'download'])->name('izin-latihan.download');
        Route::delete('izin-latihan/{izinLatihan}', [IzinLatihanController::class, 'destroy'])->name('izin-latihan.destroy');

        Route::get('templates-surat', [TemplateSuratController::class, 'index'])->name('templates.index');
        Route::get('templates-surat/{template}/download', [TemplateSuratController::class, 'download'])->name('templates.download');

        Route::get('absensi', [AttendanceSessionController::class, 'index'])->name('absensi.index');

    });

Route::middleware([
    'auth',
    'role:pelatih',
])
    ->prefix('pelatih')
    ->name('pelatih.')
    ->group(function () {

        Route::get('/profil', [PelatihPanelController::class, 'profil'])->name('profil');
        Route::get('/profil/edit', [PelatihPanelController::class, 'editProfil'])->name('profil.edit');
        Route::put('/profil', [PelatihPanelController::class, 'updateProfil'])->name('profil.update');
        Route::get(
            '/profil/dokumen/{field}',
            [PelatihPanelController::class, 'downloadCustomDocument']
        )->name('profil.document');

        Route::resource('prestasi', PortalPrestasiController::class)->except(['show']);
        Route::get('prestasi/{prestasi}/bukti', [PortalPrestasiController::class, 'download'])->name('prestasi.bukti');

        Route::get('izin-latihan', [IzinLatihanController::class, 'index'])->name('izin-latihan.index');
        Route::post('izin-latihan', [IzinLatihanController::class, 'store'])->name('izin-latihan.store');
        Route::get('izin-latihan/{izinLatihan}/download', [IzinLatihanController::class, 'download'])->name('izin-latihan.download');
        Route::delete('izin-latihan/{izinLatihan}', [IzinLatihanController::class, 'destroy'])->name('izin-latihan.destroy');

        Route::get('templates-surat', [TemplateSuratController::class, 'index'])->name('templates.index');
        Route::get('templates-surat/{template}/download', [TemplateSuratController::class, 'download'])->name('templates.download');

        Route::get('absensi', [AttendanceSessionController::class, 'index'])->name('absensi.index');

    });
