<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\VoyageTicketController;
use App\Http\Controllers\Api\Admin\TicketController;
use App\Http\Controllers\Api\Admin\SyncController;
use App\Http\Controllers\Api\Admin\AgentAuthController;
use App\Http\Controllers\Api\Admin\BagageController;
use App\Http\Controllers\Api\Admin\ColisController;
use App\Http\Controllers\Api\Admin\ScanQuaiController;
use App\Http\Middleware\BilletsInterditsAuxAgentsColis;


// ─── Agent login (pas de sanctum) ─────────────────────────────────────────────
Route::prefix('/admin/auth')->name('admin.auth.')->middleware('throttle:10,1')->group(function () {
    Route::post('/login', [AgentAuthController::class, 'login'])->name('login');
    Route::post('/refresh', [AgentAuthController::class, 'refresh'])->name('refresh');
});

Route::prefix('/admin')->name('admin.')->middleware('auth:sanctum')->group(function () {
    // ─── Voyages ──────────────────────────────────────────────────────────────
    Route::prefix('/voyages')->name('voyages.')->group(function () {
        Route::get('/', [VoyageTicketController::class, 'getVoyageInstancesByDate'])->name('instances-by-date');
        Route::get('/{voyageInstance}', [VoyageTicketController::class, 'getVoyageInstanceDetail'])->name('detail');
        Route::get('/{voyageInstance}/stats', [VoyageTicketController::class, 'getVoyageStats'])->name('stats');
        Route::get('/{voyageInstance}/tickets', [VoyageTicketController::class, 'getTicketsByVoyageInstance'])
            ->middleware(BilletsInterditsAuxAgentsColis::class)->name('tickets');
        Route::get('/{voyageInstance}/passengers', [TicketController::class, 'getPassengers'])
            ->middleware(BilletsInterditsAuxAgentsColis::class)->name('passengers');
    });

    // ─── Tickets ──────────────────────────────────────────────────────────────
    Route::prefix('/tickets')->name('tickets.')->middleware(BilletsInterditsAuxAgentsColis::class)->group(function () {
        Route::get('/verify/{ticketCode}', [TicketController::class, 'verifyByQrCode'])->name('verify-qr');
        // Le code SMS ne fait que 6 chiffres : sans limite de debit, il est
        // devinable par force brute. Aucun throttle global ne s'applique a
        // /api/* (throttleApi() n'est pas appele dans bootstrap/app.php).
        Route::post('/verify-phone', [TicketController::class, 'verifyByPhoneAndCode'])
            ->middleware('throttle:20,1')
            ->name('verify-phone');
        Route::post('/validate', [TicketController::class, 'validate'])->name('validate');
        Route::post('/batch-sync', [TicketController::class, 'batchSync'])->name('batch-sync');
        Route::get('/{ticketId}', [TicketController::class, 'getTicketById'])->name('get-by-id');
        Route::post('/{ticket}/change-status', [TicketController::class, 'changeStatus'])->name('change-status');
    });

    // ─── Passagers ────────────────────────────────────────────────────────────
    Route::prefix('/passengers')->name('passengers.')->middleware(BilletsInterditsAuxAgentsColis::class)->group(function () {
        Route::get('/{ticketId}', [TicketController::class, 'getPassengerByTicket'])->name('detail');
    });

    // ─── Colis ────────────────────────────────────────────────────────────────
    // Le scan s'enchaîne vite au déchargement d'un camion : la limite laisse de la marge.
    Route::prefix('/parcels')->name('parcels.')->middleware('throttle:180,1')->controller(ColisController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/summary', 'summary')->name('summary');
        Route::get('/destinations', 'destinations')->name('destinations');
        Route::get('/vehicles', 'vehicles')->name('vehicles');
        Route::post('/receive', 'receive')->name('receive');
        Route::prefix('/shipments')->name('shipments.')->whereNumber('envoi')->group(function () {
            Route::get('/', 'shipments')->name('index');
            Route::post('/', 'openShipment')->name('open');
            Route::get('/{envoi}', 'showShipment')->name('show');
            Route::post('/{envoi}/load', 'loadParcel')->name('load');
            Route::post('/{envoi}/unload', 'unloadParcel')->name('unload');
            Route::post('/{envoi}/depart', 'depart')->name('depart');
            Route::post('/{envoi}/finish', 'finish')->name('finish');
        });
        Route::get('/{code}', 'show')->name('show');
    });

    // ─── Bagages des passagers ────────────────────────────────────────────────
    Route::prefix('/luggage')->name('luggage.')->controller(BagageController::class)->group(function () {
        Route::get('/trips', 'trips')->name('trips');
        Route::get('/trips/{instance}', 'trip')->name('trip');
    });

    // Colis et bagages scannés, un par un ou par lot au retour du réseau.
    Route::post('/dock/scans', [ScanQuaiController::class, 'store'])->middleware('throttle:180,1')->name('dock.scans');

    // ─── Sync ─────────────────────────────────────────────────────────────────
    Route::prefix('/sync')->name('sync.')->middleware(BilletsInterditsAuxAgentsColis::class)->group(function () {
        Route::get('/pull', [SyncController::class, 'pull'])->name('pull');
    });
});
