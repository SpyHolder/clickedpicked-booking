<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminBranchController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminFrameController;
use App\Http\Controllers\AdminSettingController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PhotoEditController;
use App\Http\Controllers\WahaWebhookController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

// ==================== PUBLIC ROUTES (Customer) ====================

// Home page
Route::get('/', function () {
    return view('welcome');
})->name('home');

// Studio (PRD 8.1: /studio, /studio/{room})
Route::get('/studio', [RoomController::class, 'index'])->name('studio.index');
Route::get('/studio/{room}', [RoomController::class, 'show'])->name('studio.show');

// Booking Wizard (PRD 8.1)
Route::get('/booking', [BookingController::class, 'showWizard'])->name('booking.wizard');
Route::post('/booking/step-1', [BookingController::class, 'processStep1'])->middleware('throttle:booking')->name('booking.step1');
Route::get('/booking/slots', [BookingController::class, 'getAvailableSlots'])->name('booking.slots');
Route::get('/booking/step-2', [BookingController::class, 'showStep2'])->name('booking.step2');
Route::post('/booking/step-2', [BookingController::class, 'processStep2'])->middleware('throttle:booking')->name('booking.step2.process');
Route::get('/booking/{kode}/payment', [BookingController::class, 'showPayment'])->name('booking.payment');
Route::post('/booking/{kode}/payment', [PaymentController::class, 'uploadProof'])->name('booking.payment.upload');
Route::get('/booking/{kode}/done', [BookingController::class, 'showConfirmation'])->name('booking.done');
Route::get('/booking/{kode}', [BookingController::class, 'showStatus'])->name('booking.status');

// Cek status (PRD 8.1: /cek-status -> satu kolom kode, mengarah ke status booking atau edit)
Route::get('/check-status', [BookingController::class, 'showCheckStatus'])->name('check-status');
Route::post('/check-status', [BookingController::class, 'processCheckStatus'])->middleware('throttle:check-status')->name('check-status.process');

// Payment re-upload bukti (Keputusan #2: payment lama -> failed, buat baru)
Route::post('/booking/{kode}/payment/reupload', [PaymentController::class, 'reuploadProof'])->name('booking.payment.reupload');

// Edit foto dari QR (PRD 8.1)
Route::get('/edit-foto/raw-thumb/{booking}/{fileId}', [PhotoEditController::class, 'streamRawThumbnail'])
    ->whereNumber('booking')
    ->where('fileId', '[A-Za-z0-9_-]+')
    ->middleware('signed')
    ->name('edit-foto.raw-thumb');
Route::get('/edit-foto/sukses/{kode}', [PhotoEditController::class, 'showSuccess'])->name('edit-foto.success');
Route::get('/edit-foto/status/{kode}', [PhotoEditController::class, 'showPublicStatus'])->name('edit-foto.status');
Route::get('/edit-foto/{room}/raw-photos', [PhotoEditController::class, 'refreshRawPhotos'])->whereNumber('room')->name('edit-foto.raw-photos');
Route::get('/edit-foto/{room}', [PhotoEditController::class, 'showPublicForm'])->whereNumber('room')->name('edit-foto.form');
Route::post('/edit-foto/{room}', [PhotoEditController::class, 'storePublicRequest'])->whereNumber('room')->middleware('throttle:edit-foto')->name('edit-foto.store');

// Webhook status WAHA (message.ack)
Route::post('/webhooks/waha', [WahaWebhookController::class, 'handle'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.waha');

// ==================== ADMIN AUTH ====================

Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('admin.login.process');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

// ==================== ADMIN ROUTES (Protected) ====================

Route::middleware(['auth:admin', 'admin.active'])->prefix('admin')->name('admin.')->group(function () {

    // Dashboard
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Studio management — tanpa hapus (PRD 8.2)
    Route::get('/studio', [RoomController::class, 'adminIndex'])->name('studio.index');
    Route::get('/studio/create', [RoomController::class, 'create'])->name('studio.create');
    Route::post('/studio', [RoomController::class, 'store'])->name('studio.store');
    Route::get('/studio/{room}', [RoomController::class, 'edit'])->name('studio.edit');
    Route::put('/studio/{room}', [RoomController::class, 'update'])->name('studio.update');
    Route::patch('/studio/{room}/status', [RoomController::class, 'toggleStatus'])->name('studio.status');

    // Gambar studio (PRD 8.2)
    Route::post('/studio/{room}/images', [RoomController::class, 'uploadImage'])->name('studio.images.store');
    Route::delete('/studio/{room}/images/{image}', [RoomController::class, 'deleteImage'])->name('studio.images.destroy');

    // QR studio (PRD 8.2)
    Route::get('/studio/{room}/qr', [RoomController::class, 'showQr'])->name('studio.qr');
    Route::get('/studio/{room}/qr/download', [RoomController::class, 'downloadQr'])->name('studio.qr.download');

    // Pengaturan studio (QRIS, template WhatsApp, hero beranda & koneksi Google Drive)
    Route::get('/pengaturan', [AdminSettingController::class, 'edit'])->name('settings.edit');
    Route::put('/pengaturan', [AdminSettingController::class, 'update'])->name('settings.update');
    Route::put('/pengaturan/hero', [AdminSettingController::class, 'updateHero'])->name('settings.hero.update');
    Route::post('/pengaturan/dev-tools', [AdminSettingController::class, 'runDevTool'])->name('settings.dev-tools.run');
    Route::get('/pengaturan/google-drive/connect', [AdminSettingController::class, 'connectGoogleDrive'])->name('settings.google-drive.connect');
    Route::get('/pengaturan/google-drive/callback', [AdminSettingController::class, 'googleDriveCallback'])->name('settings.google-drive.callback');
    Route::patch('/pengaturan/google-drive/edited-folder', [AdminSettingController::class, 'updateEditedFolder'])->name('settings.google-drive.edited-folder');
    Route::patch('/pengaturan/google-drive/raw-folder', [AdminSettingController::class, 'updateRawFolder'])->name('settings.google-drive.raw-folder');
    Route::delete('/pengaturan/google-drive', [AdminSettingController::class, 'disconnectGoogleDrive'])->name('settings.google-drive.disconnect');

    // Manajemen Cabang & Lokasi (Edit lokasi, jam operasional, peta & tambah cabang)
    Route::get('/cabang', [AdminBranchController::class, 'index'])->name('branches.index');
    Route::post('/cabang', [AdminBranchController::class, 'store'])->name('branches.store');
    Route::put('/cabang/{branch}', [AdminBranchController::class, 'update'])->whereNumber('branch')->name('branches.update');
    Route::post('/cabang/{branch}/toggle', [AdminBranchController::class, 'toggle'])->whereNumber('branch')->name('branches.toggle');

    // Katalog Frame (untuk Photo Studio Room 2 & Room 3 Batu Lima)
    Route::get('/frames', [AdminFrameController::class, 'index'])->name('frames.index');
    Route::post('/frames', [AdminFrameController::class, 'store'])->name('frames.store');
    Route::put('/frames/{frame}', [AdminFrameController::class, 'update'])->whereNumber('frame')->name('frames.update');
    Route::post('/frames/{frame}/toggle', [AdminFrameController::class, 'toggle'])->whereNumber('frame')->name('frames.toggle');
    Route::delete('/frames/{frame}', [AdminFrameController::class, 'destroy'])->whereNumber('frame')->name('frames.destroy');

    // Booking management (PRD 8.2)
    Route::get('/booking', [BookingController::class, 'adminIndex'])->name('booking.index');
    Route::get('/booking/{booking}', [BookingController::class, 'adminShow'])->name('booking.show');
    Route::patch('/booking/{booking}/status', [BookingController::class, 'updateStatus'])->name('booking.status');
    Route::post('/booking/{booking}/raw-folder', [BookingController::class, 'createRawFolder'])->whereNumber('booking')->name('booking.raw-folder');

    // Payment verification (PRD 8.2)
    Route::get('/payment/{payment}/proof', [PaymentController::class, 'showProof'])->name('payment.proof');
    Route::patch('/payment/{payment}/verify', [PaymentController::class, 'verify'])->name('payment.verify');

    // Edit foto admin routes (PRD 8.2 — BE-3 & BE-4)
    Route::get('/edit-foto', [PhotoEditController::class, 'adminIndex'])->name('edit-foto.index');
    Route::get('/edit-foto/create', [PhotoEditController::class, 'adminCreate'])->name('edit-foto.create');
    Route::get('/edit-foto/lookup-booking', [PhotoEditController::class, 'lookupBooking'])->name('edit-foto.lookup-booking');
    Route::post('/edit-foto', [PhotoEditController::class, 'adminStore'])->name('edit-foto.store');
    Route::get('/edit-foto/{editRequest}', [PhotoEditController::class, 'adminShow'])->whereNumber('editRequest')->name('edit-foto.show');
    Route::patch('/edit-foto/{editRequest}', [PhotoEditController::class, 'adminUpdateData'])->whereNumber('editRequest')->name('edit-foto.update');
    Route::post('/edit-foto/{editRequest}/accept', [PhotoEditController::class, 'accept'])->whereNumber('editRequest')->name('edit-foto.accept');
    Route::post('/edit-foto/{editRequest}/reject', [PhotoEditController::class, 'reject'])->whereNumber('editRequest')->name('edit-foto.reject');
    Route::post('/edit-foto/{editRequest}/claim', [PhotoEditController::class, 'claim'])->whereNumber('editRequest')->name('edit-foto.claim');
    Route::post('/edit-foto/{editRequest}/upload', [PhotoEditController::class, 'uploadPhotos'])->whereNumber('editRequest')->name('edit-foto.upload');
    Route::get('/edit-foto/{editRequest}/items/{item}/raw-thumb', [PhotoEditController::class, 'streamAdminRawItemThumb'])->whereNumber(['editRequest', 'item'])->name('edit-foto.item.raw-thumb');
    Route::get('/edit-foto/{editRequest}/items/{item}/download', [PhotoEditController::class, 'downloadAdminRawItem'])->whereNumber(['editRequest', 'item'])->name('edit-foto.item.download');
    Route::post('/edit-foto/{editRequest}/sync-drive', [PhotoEditController::class, 'syncToDrive'])->whereNumber('editRequest')->name('edit-foto.sync-drive');
    Route::post('/edit-foto/{editRequest}/photos/{photo}/retry', [PhotoEditController::class, 'retryUpload'])->whereNumber(['editRequest', 'photo'])->name('edit-foto.photo.retry');
    Route::delete('/edit-foto/{editRequest}/photos/{photo}', [PhotoEditController::class, 'deletePhoto'])->whereNumber(['editRequest', 'photo'])->name('edit-foto.photo.destroy');
    Route::get('/edit-foto/{editRequest}/status', [PhotoEditController::class, 'adminStatus'])->whereNumber('editRequest')->name('edit-foto.status');
    Route::post('/edit-foto/{editRequest}/drive-link', [PhotoEditController::class, 'updateDriveLink'])->whereNumber('editRequest')->name('edit-foto.drive-link');
    Route::post('/edit-foto/{editRequest}/complete', [PhotoEditController::class, 'complete'])->whereNumber('editRequest')->name('edit-foto.complete');
    Route::post('/edit-foto/{editRequest}/send-wa', [PhotoEditController::class, 'sendWhatsApp'])->whereNumber('editRequest')->name('edit-foto.send-wa');
    Route::post('/edit-foto/{editRequest}/reopen', [PhotoEditController::class, 'reopen'])->whereNumber('editRequest')->name('edit-foto.reopen');
});
