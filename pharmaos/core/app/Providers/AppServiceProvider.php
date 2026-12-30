<?php

namespace App\Providers;

use App\Domain\Access\PermissionMatrix;
use App\Services\Assistant\AssistantProvider;
use App\Services\Assistant\StubAssistantProvider;
use App\Services\Audit\AuditLogger;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->bind(AssistantProvider::class, fn () => match (config('services.assistant.provider')) {
            'stub' => new StubAssistantProvider,
            default => throw new \RuntimeException('Unknown PHARMAOS_ASSISTANT_PROVIDER. Only "stub" exists until the owner picks a model provider.'),
        });
    }

    public function boot(): void
    {
        // Abilities named "<resource>.<read|create|approve|manage>" come from the permission matrix,
        // using the roles the member holds in the organisation of this request.
        Gate::before(function ($user, string $ability) {
            if (! preg_match('/^[a-z_]+\.(read|create|approve|manage)$/', $ability)) {
                return null;
            }

            return PermissionMatrix::allows(app(TenantContext::class)->roles(), $ability);
        });
    }
}
