<?php

use App\Http\Controllers\PosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| نقاط البيع (v1.5)
|--------------------------------------------------------------------------
| شاشة كاشير سريعة: بحث بالاسم/SKU/الباركود، سلة، دفع نقدي أو بطاقة،
| إيصال ZATCA قابل للطباعة، وملخص نهاية اليوم.
| القراءة تحت sales.view والإتمام تحت sales.manage — بلا صلاحية جديدة.
*/

Route::middleware(['auth', 'permission:sales.view'])->group(function () {
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/pos/search', [PosController::class, 'search'])->name('pos.search');
    Route::get('/pos/receipt/{invoice}', [PosController::class, 'receipt'])->name('pos.receipt');

    Route::middleware('permission:sales.manage')->group(function () {
        Route::post('/pos/complete', [PosController::class, 'complete'])->name('pos.complete');
    });
});
