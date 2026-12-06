<?php

namespace App\Services\Cache;

class CacheWarmService
{
    public function __construct(
        protected FlexibleCacheService $flexibleCacheService,
    ) {}

    public function warmResultServiceCache(array $data, $user): void
    {
        $this->flexibleCacheService->firstHalf($user, $data);
        $this->flexibleCacheService->secondHalf($user, $data);
    }
}
