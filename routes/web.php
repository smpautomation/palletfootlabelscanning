<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\ScanController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ScanController::class, 'index'])->name('scan');
Route::post('/scan/login', [ScanController::class, 'login']);
Route::post('/scan/start', [ScanController::class, 'start']);
Route::post('/scan/label', [ScanController::class, 'scan']);
Route::post('/scan/pic', [ScanController::class, 'checkPic']);
Route::post('/scan/resolve', [ScanController::class, 'resolve']);
Route::post('/scan/cancel', [ScanController::class, 'cancel']);

Route::get('/history', [HistoryController::class, 'index']);
Route::get('/history/export/{format}', [HistoryController::class, 'export']);

Route::middleware('admin.ip')->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'index']);
    Route::post('/models', [AdminController::class, 'storeModel']);
    Route::put('/models/{fgModel}', [AdminController::class, 'updateModel']);
    Route::delete('/models/{fgModel}', [AdminController::class, 'destroyModel']);
    Route::post('/people', [AdminController::class, 'storePerson']);
    Route::delete('/people/{person}', [AdminController::class, 'destroyPerson']);
    Route::post('/batches/{batch}/release', [AdminController::class, 'releaseBatch']);
});
