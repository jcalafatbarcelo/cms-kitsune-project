<?php

namespace Modules\Media\Services;

use Closure;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Media\Exceptions\MediaOperationException;
use Throwable;

final class MediaLock
{
    private function __construct(
        private readonly Lock $lock,
        private readonly int $ttl,
        private int $renewedAt,
    ) {}

    public static function run(int $mediaId, Closure $mutation): mixed
    {
        $ttl = max(2, (int) config('media.locks.ttl'));
        $lock = Cache::lock('media:mutate:'.$mediaId, $ttl);

        self::acquire($lock, (int) config('media.locks.wait'));

        try {
            return $mutation(new self($lock, $ttl, now()->timestamp));
        } finally {
            self::release($lock);
        }
    }

    public function renew(): void
    {
        if (! $this->tryRenew()) {
            throw new MediaOperationException('lease-lost');
        }
    }

    public function tryRenew(): bool
    {
        $second = now()->timestamp;
        if ($second === $this->renewedAt) {
            return true;
        }

        try {
            if (! $this->lock->refresh($this->ttl)) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        $this->renewedAt = $second;

        return true;
    }

    private static function acquire(Lock $lock, int $seconds): void
    {
        $deadline = now()->addSeconds($seconds);

        while (! $lock->get()) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                throw new LockTimeoutException;
            }

            usleep(250_000);
        }
    }

    private static function release(Lock $lock): void
    {
        try {
            $lock->release();
        } catch (Throwable) {
            Log::warning('Media lock release failed.');
        }
    }
}
