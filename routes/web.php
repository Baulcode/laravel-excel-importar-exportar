<?php

use App\Http\Controllers\ProductoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/productos');

Route::controller(ProductoController::class)->group(function () {
    Route::get('/productos', 'index')->name('productos.index');
    Route::get('/productos/exportar', 'exportar')->name('productos.exportar');
    Route::post('/productos/exportar-cola', 'exportarEnCola')->name('productos.exportar-cola');
    Route::get('/productos/plantilla', 'plantilla')->name('productos.plantilla');
    Route::post('/productos/importar', 'importar')->name('productos.importar');
    Route::get('/exportaciones/{archivo}', 'descargarExportacion')
        ->where('archivo', '[A-Za-z0-9._-]+')
        ->name('exportaciones.descargar');
});
