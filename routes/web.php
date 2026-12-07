<?php

use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\SiteMonitorController;
use App\Http\Controllers\SiteScanController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WafController;
use App\Http\Middleware\VerifyWafApiKey;
use Illuminate\Support\Facades\Route;

// ── Public landing page + contact form ───────────────────────────
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store')->middleware('throttle:5,1');

// ── Authentication ───────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit')->middleware('throttle:5,1');
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.submit')->middleware('throttle:5,1,register');
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ── Dashboard (session + CSRF). Permissions come from config/waf.php ──
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [WafController::class, 'index'])->name('dashboard');

    // Paket langganan simulasi
    Route::get('/plans', [PlanController::class, 'index'])->name('plans');
    Route::get('/plans/{plan}/checkout', [PlanController::class, 'checkout'])->name('plans.checkout');
    Route::post('/plans/{plan}', [PlanController::class, 'choose'])->name('plans.choose');

    Route::prefix('app')->name('app.')->group(function () {
        Route::get('/health', [WafController::class, 'health'])->name('health');
        Route::get('/stats', [WafController::class, 'stats'])->name('stats')->can('logs.view');

        Route::post('/scan', [WafController::class, 'scan'])->name('scan')->can('scan.run');
        Route::post('/inspect', [WafController::class, 'inspect'])->name('inspect')->can('scan.run');

        Route::get('/logs', [LogController::class, 'index'])->name('logs')->can('logs.view');
        Route::get('/logs/export', [LogController::class, 'export'])->name('logs.export')->can('logs.export');
        Route::delete('/logs', [LogController::class, 'clear'])->name('logs.clear')->can('logs.clear');

        Route::get('/datasets', [DatasetController::class, 'index'])->name('datasets')->can('datasets.view');
        Route::post('/datasets', [DatasetController::class, 'store'])->name('datasets.store')->can('datasets.manage');
        // POST (not PATCH) because the update may carry a replacement file (multipart).
        Route::post('/datasets/{dataset}', [DatasetController::class, 'update'])->name('datasets.update')->can('datasets.manage');
        Route::delete('/datasets/{dataset}', [DatasetController::class, 'destroy'])->name('datasets.destroy')->can('datasets.manage');
        Route::get('/datasets/{dataset}/preview', [DatasetController::class, 'preview'])->name('datasets.preview')->can('datasets.view');
        Route::get('/datasets/{dataset}/download', [DatasetController::class, 'download'])->name('datasets.download')->can('datasets.view');

        Route::get('/training', [DatasetController::class, 'trainingStatus'])->name('training')->can('datasets.view');
        Route::post('/training', [DatasetController::class, 'train'])->name('training.start')->can('model.train');

        Route::get('/api-clients', [ApiClientController::class, 'index'])->name('clients')->can('api.manage');
        Route::post('/api-clients', [ApiClientController::class, 'store'])->name('clients.store')->can('api.manage');
        Route::patch('/api-clients/{client}', [ApiClientController::class, 'update'])->name('clients.update')->can('api.manage');
        Route::delete('/api-clients/{client}', [ApiClientController::class, 'destroy'])->name('clients.destroy')->can('api.manage');

        // Pemantauan website milik sendiri: pengunjung, blokir, kesehatan, notifikasi.
        Route::get('/monitor', [SiteMonitorController::class, 'overview'])->name('monitor')->can('api.manage');
        Route::get('/api-clients/{client}/visitors', [SiteMonitorController::class, 'visitors'])->name('visitors')->can('api.manage');
        Route::post('/api-clients/{client}/blocks', [SiteMonitorController::class, 'block'])->name('blocks.store')->can('api.manage');
        Route::delete('/api-clients/{client}/blocks/{block}', [SiteMonitorController::class, 'unblock'])->name('blocks.destroy')->can('api.manage');
        Route::patch('/api-clients/{client}/rules', [SiteMonitorController::class, 'rules'])->name('rules')->can('api.manage');
        Route::post('/api-clients/{client}/owner-link', [SiteMonitorController::class, 'ownerLink'])->name('owner-link')->can('api.manage');

        Route::post('/users', [UserController::class, 'store'])->name('users.store')->can('users.manage');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update')->can('users.manage');

        // Uji Keamanan Website (admin): SEMUA rute memakai can('sitescan.run'), termasuk polling & unduh.
        Route::get('/sitescans', [SiteScanController::class, 'index'])->name('sitescans')->can('sitescan.run');
        Route::post('/sitescans', [SiteScanController::class, 'store'])->name('sitescans.store')->can('sitescan.run')->middleware('throttle:10,1');
        Route::get('/sitescans/{scan}', [SiteScanController::class, 'show'])->name('sitescans.show')->can('sitescan.run');
        Route::get('/sitescans/{scan}/report', [SiteScanController::class, 'report'])->name('sitescans.report')->can('sitescan.run');

        Route::get('/landing', [LandingController::class, 'show'])->name('landing')->can('landing.manage');
        Route::put('/landing/contact', [LandingController::class, 'updateContact'])->name('landing.contact')->can('landing.manage');
        Route::post('/landing/testimonials', [LandingController::class, 'storeTestimonial'])->name('landing.testimonials.store')->can('landing.manage');
        Route::delete('/landing/testimonials/{id}', [LandingController::class, 'destroyTestimonial'])->name('landing.testimonials.destroy')->can('landing.manage');
        Route::post('/landing/projects', [LandingController::class, 'storeProject'])->name('landing.projects.store')->can('landing.manage');
        Route::delete('/landing/projects/{id}', [LandingController::class, 'destroyProject'])->name('landing.projects.destroy')->can('landing.manage');
        Route::delete('/landing/messages/{message}', [LandingController::class, 'destroyMessage'])->name('landing.messages.destroy')->can('landing.manage');
    });
});

// ── Public API for external websites (header X-API-Key, CSRF-exempt via api/*) ──
Route::prefix('api/v1')->middleware([VerifyWafApiKey::class, 'throttle:waf-api'])->group(function () {
    Route::get('/ping', [WafController::class, 'apiPing'])->name('api.ping');
    Route::post('/scan', [WafController::class, 'apiScan'])->name('api.scan');
    Route::post('/inspect-traffic', [WafController::class, 'apiInspect'])->name('api.inspect');
});
