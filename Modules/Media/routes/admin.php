<?php

use App\Http\Middleware\RequireSuperAdmin;
use Illuminate\Support\Facades\Route;
use Modules\Media\Http\Controllers\Admin\MediaController;

Route::middleware(['web', RequireSuperAdmin::class])->prefix('admin/media')->name('admin.media.')->group(function () {
    Route::get('/', [MediaController::class, 'index'])->name('index');
    Route::get('new', [MediaController::class, 'create'])->name('create');
    Route::post('/', [MediaController::class, 'store'])->name('store');
    Route::get('{media}/edit', [MediaController::class, 'edit'])->whereNumber('media')->name('edit');
    Route::post('{media}', [MediaController::class, 'update'])->whereNumber('media')->name('update');
    Route::post('{media}/replace', [MediaController::class, 'replace'])->whereNumber('media')->name('replace');
    Route::post('{media}/delete', [MediaController::class, 'delete'])->whereNumber('media')->name('delete');
});
