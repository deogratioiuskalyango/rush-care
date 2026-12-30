<?php

namespace Botble\RushCare\Support;

use LogicException;

/**
 * The shop the current request (or job) works in. Bound as a singleton.
 * With no shop set, shop-scoped queries return nothing (see BelongsToShop).
 */
class ShopContext
{
    private ?string $shopId = null;

    private ?string $role = null;

    private bool $system = false;

    public function set(string $shopId, string $role): void
    {
        $this->shopId = $shopId;
        $this->role = $role;
        $this->system = false;
    }

    /** Cross-shop reads for scheduled jobs and console commands only. */
    public function system(): void
    {
        if (! app()->runningInConsole()) {
            throw new LogicException('ShopContext::system() is only allowed in console jobs.');
        }

        $this->system = true;
        $this->shopId = null;
        $this->role = null;
    }

    /**
     * Run $fn inside one shop, then put the previous context back. For work that belongs to a known
     * shop but starts outside its session (a payment callback, a Rush Care admin action).
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function within(string $shopId, string $role, callable $fn): mixed
    {
        [$shop, $was, $sys] = [$this->shopId, $this->role, $this->system];
        $this->set($shopId, $role);
        try {
            return $fn();
        } finally {
            [$this->shopId, $this->role, $this->system] = [$shop, $was, $sys];
        }
    }

    public function clear(): void
    {
        $this->shopId = null;
        $this->role = null;
        $this->system = false;
    }

    public function shopId(): ?string
    {
        return $this->shopId;
    }

    public function role(): ?string
    {
        return $this->role;
    }

    public function isSystem(): bool
    {
        return $this->system;
    }

    public function requireShopId(): string
    {
        return $this->shopId ?? throw new LogicException('No shop selected.');
    }
}
