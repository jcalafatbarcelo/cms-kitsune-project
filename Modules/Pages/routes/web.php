<?php

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Modules\Pages\Services\PublicPageResolver;

Route::get('/{path?}', fn (PublicPageResolver $resolver, string $path = '') => $resolver->handle(request(), $path))
    ->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class])
    ->where('path', '^(?!up$)(?!admin(?:/|$)).*');
