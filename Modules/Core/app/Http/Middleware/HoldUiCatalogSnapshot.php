<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Language\Services\LanguagePackLock;

class HoldUiCatalogSnapshot
{
    public function __construct(private readonly LanguagePackLock $lock) {}

    public function handle(Request $request, Closure $next): mixed
    {
        return $this->lock->shared(fn () => $next($request));
    }
}
