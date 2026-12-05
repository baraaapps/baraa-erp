<?php

use App\Http\Controllers\PricingController;
use App\Http\Controllers\SalesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| قوائم الأسعار والخصومات والعروض الترويجية (v1.7)
|--------------------------------------------------------------------------
| القراءة تحت sales.view، والكتابة تحت sales.manage — لا صلاحية جديدة.
| مجموعة الكتابة مسجلة أولًا حتى لا تلتقط {priceList} كلمة create.
*/

Route::middleware(['auth', 'permission:sales.view'])->group(function () {
    Route::middleware('permission:sales.manage')->group(function () {
        Route::get('/pricing/price-lists/create', [PricingController::class, 'priceListsCreate'])->name('pricing.price-lists.create');
        Route::post('/pricing/price-lists', [PricingController::class, 'priceListsStore'])->name('pricing.price-lists.store');
        Route::post('/pricing/price-lists/{priceList}/items', [PricingController::class, 'priceListItemsStore'])->name('pricing.price-lists.items.store');
        Route::post('/pricing/price-lists/{priceList}/items/{item}/delete', [PricingController::class, 'priceListItemsDestroy'])->name('pricing.price-lists.items.destroy');
        Route::post('/pricing/discount-rules', [PricingController::class, 'discountRulesStore'])->name('pricing.discount-rules.store');
        Route::post('/pricing/discount-rules/{rule}/delete', [PricingController::class, 'discountRulesDestroy'])->name('pricing.discount-rules.destroy');
        Route::post('/pricing/promotions', [PricingController::class, 'promotionsStore'])->name('pricing.promotions.store');
        Route::post('/pricing/promotions/{promotion}/toggle', [PricingController::class, 'promotionsToggle'])->name('pricing.promotions.toggle');
        Route::post('/pricing/promotions/{promotion}/delete', [PricingController::class, 'promotionsDestroy'])->name('pricing.promotions.destroy');
        Route::post('/sales/customers/{customer}/price-list', [SalesController::class, 'assignPriceList'])->name('sales.customers.assign-price-list');
    });

    Route::get('/pricing/price-lists', [PricingController::class, 'priceLists'])->name('pricing.price-lists');
    Route::get('/pricing/price-lists/{priceList}', [PricingController::class, 'priceListsShow'])->name('pricing.price-lists.show');
    Route::get('/pricing/discount-rules', [PricingController::class, 'discountRules'])->name('pricing.discount-rules');
    Route::get('/pricing/promotions', [PricingController::class, 'promotions'])->name('pricing.promotions');
    Route::get('/pricing/customers/{customer}/prices', [PricingController::class, 'customerPrices'])->name('pricing.customer-prices');
});
