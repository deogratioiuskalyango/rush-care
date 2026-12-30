<?php

namespace Botble\RushCare\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\ServiceProvider;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\Ecommerce\Events\OrderCancelledEvent;
use Botble\Ecommerce\Events\OrderPlacedEvent;
use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Commands\ApplyRetentionCommand;
use Botble\RushCare\Commands\BackupCommand;
use Botble\RushCare\Commands\SendDemandCommand;
use Botble\RushCare\Commands\SendEveningSummariesCommand;
use Botble\RushCare\Commands\SendRefillRemindersCommand;
use Botble\RushCare\Commands\StorefrontStockCommand;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Contracts\PaymentProvider;
use Botble\RushCare\Domain\Roles;
use Botble\RushCare\Http\Middleware\EnforceLoginSecurity;
use Botble\RushCare\Http\Middleware\HardenResponses;
use Botble\RushCare\Http\Middleware\SearchSynonyms;
use Botble\RushCare\Http\Middleware\TenantConsoleOnly;
use Botble\RushCare\Integrations\Messaging\LogMessagingProvider;
use Botble\RushCare\Integrations\Payments\ManualPaymentProvider;
use Botble\RushCare\Integrations\Payments\PesapalPaymentProvider;
use Botble\RushCare\Listeners\CheckColdChainAtCheckout;
use Botble\RushCare\Listeners\CreateDeliveryForOrder;
use Botble\RushCare\Listeners\LinkPrescriptionToOrder;
use Botble\RushCare\Listeners\RecordWebOrderStock;
use Botble\RushCare\Listeners\RequireLoginCode;
use Botble\RushCare\Listeners\RequirePrescriptionAtCheckout;
use Botble\RushCare\Models\DeviceAccessToken;
use Botble\RushCare\Services\StorefrontStock;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

class RushCareServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        $this->setNamespace('plugins/rush-care');

        // Currency fallbacks load after every plugin has registered, so
        // E-commerce's real helpers win whenever E-commerce is active.
        $this->app->booted(fn () => require_once __DIR__.'/../../helpers/currency.php');

        // Chosen in config/rush-care.php. Dev: log and manual, so nothing is sent or charged.
        // shortcut: one provider each so far; WhatsApp/SMS and Pesapal join these maps when built.
        $this->app->bind(MessagingProvider::class, fn () => match (config('plugins.rush-care.rush-care.messaging')) {
            default => new LogMessagingProvider,
        });
        $this->app->bind(PaymentProvider::class, fn () => match (config('plugins.rush-care.rush-care.payments')) {
            'pesapal' => new PesapalPaymentProvider(config('plugins.rush-care.rush-care.pesapal') + ['callback_url' => route('rush-care.counter.billing.return')]),
            default => new ManualPaymentProvider,
        });

        $this->app->singleton(ShopContext::class);
        $this->app->singleton(StorefrontStock::class);
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(DeviceAccessToken::class);

        // Named limiters: a bare throttle:N keys on IP alone and shares one counter across routes,
        // so phones behind one shop router would starve each other and syncs would eat pairing tries.
        RateLimiter::for('rc-pair', fn (Request $r) => Limit::perMinute(10)->by('pair|'.$r->ip()));
        RateLimiter::for('rc-sync', fn (Request $r) => Limit::perMinute(30)->by('sync|'.($r->user()?->getAuthIdentifier() ?? $r->ip())));

        // Shop roles as gates: `Gate::allows('rc.void-sale')`, `@can('rc.manage-stock')`. The role comes from ShopContext.
        foreach (array_keys(Roles::ABILITIES) as $ability) {
            Gate::define('rc.'.$ability, fn ($user = null): bool => Roles::allows($this->app->make(ShopContext::class)->role(), $ability));
        }

        $this
            ->setNamespace('plugins/rush-care')
            ->loadAndPublishConfigurations(['permissions', 'rush-care'])
            ->loadMigrations()
            ->loadAndPublishViews()
            ->loadAndPublishTranslations()
            ->loadRoutes(['web', 'counter', 'api']);

        // Every web response gets the security headers; shop members stay out of CMS pages.
        $router = $this->app['router'];
        $router->pushMiddlewareToGroup('web', HardenResponses::class);
        $router->pushMiddlewareToGroup('web', TenantConsoleOnly::class);
        $router->pushMiddlewareToGroup('web', EnforceLoginSecurity::class);
        $router->pushMiddlewareToGroup('web', SearchSynonyms::class);
        Event::listen(Login::class, RequireLoginCode::class);
        // TenantConsoleOnly must run before Botble's permission check (which would bounce members to the
        // CMS dashboard first), so it goes right after StartSession in the router's priority list.
        // Edited on the router directly: the kernel's own method re-syncs and drops pushed group middleware.
        $priority = $router->middlewarePriority;
        array_splice($priority, (int) array_search(StartSession::class, $priority, true) + 1, 0, [TenantConsoleOnly::class]);
        $router->middlewarePriority = $priority;

        // Rush Care logo and favicon in the admin panel, login page and emails.
        // An owner's upload in Admin appearance (setting admin_logo/admin_favicon) still wins.
        // The admin and its login page are dark, so they get the white wordmark; emails are white.
        config([
            'core.base.general.logo' => '/brand/logo-light.png',
            'core.base.general.favicon' => '/favicon-192.png',
        ]);
        add_filter('core_email_template_site_logo', fn ($logo) => $logo ?: url('/brand/logo.png'));

        if (is_plugin_active('ecommerce')) {
            Event::listen(OrderPlacedEvent::class, CreateDeliveryForOrder::class);
            Event::listen([OrderPlacedEvent::class, OrderCancelledEvent::class], RecordWebOrderStock::class);
            Event::listen(OrderPlacedEvent::class, LinkPrescriptionToOrder::class);

            // Before the order is created: keep-cold items only to zones marked cold-chain OK.
            add_action('ecommerce_post_checkout', fn (...$args) => $this->app->make(CheckColdChainAtCheckout::class)->handle(...$args), 10, 4);
            add_action('ecommerce_post_checkout', fn ($products) => $this->app->make(RequirePrescriptionAtCheckout::class)->handle($products), 11, 1);
            add_filter('ecommerce_checkout_address_form_after', fn ($html) => $html.view('plugins/rush-care::checkout.pin')->render(), 20, 1);

            // Order page: opt-in reorder reminder, only when the website sells a shop's stock.
            add_filter('ecommerce_thank_you_customer_info', function ($html, $order) {
                if (StorefrontStock::shopId() === null || ! $order instanceof Order) {
                    return $html;
                }

                return $html.view('plugins/rush-care::public.refill-form', [
                    'action' => URL::temporarySignedRoute('rush-care.refill.store', now()->addDays(2), ['order' => $order->getKey()]),
                    'phone' => (string) ($order->address->phone ?? ''),
                    'shop' => function_exists('rc_store') ? rc_store('name') : 'Rush Care',
                ])->render();
            }, 20, 2);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SendDemandCommand::class, SendEveningSummariesCommand::class, ApplyRetentionCommand::class, BackupCommand::class, StorefrontStockCommand::class, SendRefillRemindersCommand::class]);
        }

        // Monday 03:00 Kampala: last week's totals to PharmaOS, only once the owner has set the key.
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->command('rush-care:send-demand')
                ->weeklyOn(1, '03:00')->timezone('Africa/Kampala')->withoutOverlapping()
                ->when(fn () => filled(config('plugins.rush-care.rush-care.pharmaos.key')));

            // Every 10 min: website stock from the storefront shop's ledger (batches expire at midnight Kampala).
            $this->app->make(Schedule::class)->command('rush-care:storefront-stock')
                ->everyTenMinutes()->withoutOverlapping()->when(fn () => StorefrontStock::shopId() !== null);

            // Daily 09:00 Kampala: reorder reminders customers asked for (MessagingProvider; dev = log).
            $this->app->make(Schedule::class)->command('rush-care:refill-reminders')
                ->dailyAt('09:00')->timezone('Africa/Kampala')->withoutOverlapping();

            // Every 15 min: shops past closing time get their summary once (unique per shop/day).
            $this->app->make(Schedule::class)->command('rush-care:evening-summaries')
                ->everyFifteenMinutes()->withoutOverlapping();

            // Daily: erase inactive customers, only when a retention period is configured.
            $this->app->make(Schedule::class)->command('rush-care:retention')
                ->dailyAt('02:30')->timezone('Africa/Kampala')->withoutOverlapping()
                ->when(fn () => (int) config('plugins.rush-care.rush-care.retention.customer_years') > 0);

            // Nightly dump, and a weekly restore test into a scratch database. Off until enabled (production).
            $backups = fn () => (bool) config('plugins.rush-care.rush-care.backup.enabled');
            $this->app->make(Schedule::class)->command('rush-care:backup')
                ->dailyAt('01:30')->timezone('Africa/Kampala')->withoutOverlapping()->when($backups);
            $this->app->make(Schedule::class)->command('rush-care:backup --verify')
                ->weeklyOn(0, '04:00')->timezone('Africa/Kampala')->withoutOverlapping()->when($backups);
        });

        DashboardMenu::beforeRetrieving(function (): void {
            DashboardMenu::make()
                ->registerItem(['id' => 'cms-plugins-rush-care', 'priority' => 3, 'name' => __('Rush Care'), 'icon' => 'ti ti-building-store'])
                ->registerItem(['id' => 'cms-plugins-rush-care-shops', 'parent_id' => 'cms-plugins-rush-care', 'priority' => -11, 'name' => __('Shops'), 'url' => fn () => route('rush-care.shops.index'), 'permissions' => ['rush-care.shops']])
                ->registerItem(['id' => 'cms-plugins-rush-care-products', 'parent_id' => 'cms-plugins-rush-care', 'priority' => -10, 'name' => __('Master list'), 'url' => fn () => route('rush-care.products.index'), 'permissions' => ['rush-care.products']])
                ->registerItem(['id' => 'cms-plugins-rush-care-recalls', 'parent_id' => 'cms-plugins-rush-care', 'priority' => -9, 'name' => __('Recalls'), 'url' => fn () => route('rush-care.recalls.index'), 'permissions' => ['rush-care.recalls']])
                ->registerItem(['id' => 'cms-plugins-rush-care-synonyms', 'parent_id' => 'cms-plugins-rush-care', 'priority' => -7, 'name' => __('Search names'), 'url' => fn () => route('rush-care.synonyms.index'), 'permissions' => ['rush-care.products']])
                ->registerItem(['id' => 'cms-plugins-rush-care-storefront', 'parent_id' => 'cms-plugins-rush-care', 'priority' => -8, 'name' => __('Website stock'), 'url' => fn () => route('rush-care.storefront.index'), 'permissions' => ['rush-care.storefront']])
                ->registerItem(['id' => 'cms-plugins-rush-care-prescriptions', 'parent_id' => 'cms-plugins-rush-care', 'priority' => -6, 'name' => trans('plugins/rush-care::storefront.rx.admin.title'), 'url' => fn () => route('rush-care.prescriptions.index'), 'permissions' => ['rush-care.prescriptions']])
                ->registerItem(['id' => 'cms-plugins-rush-care-deliveries', 'parent_id' => 'cms-plugins-rush-care', 'priority' => 0, 'name' => __('All deliveries'), 'url' => fn () => route('rush-care.deliveries.index'), 'permissions' => ['rush-care.deliveries']])
                ->registerItem(['id' => 'cms-plugins-rush-care-riders', 'parent_id' => 'cms-plugins-rush-care', 'priority' => 10, 'name' => __('Riders'), 'url' => fn () => route('rush-care.riders.index'), 'permissions' => ['rush-care.riders']])
                ->registerItem(['id' => 'cms-plugins-rush-care-zones', 'parent_id' => 'cms-plugins-rush-care', 'priority' => 20, 'name' => __('Delivery zones'), 'url' => fn () => route('rush-care.zones.index'), 'permissions' => ['rush-care.delivery-zones']]);
        });

        // Behind a tunnel or load balancer, trust its X-Forwarded-* headers so links
        // use https and the public host. Off unless TRUSTED_PROXIES is set in .env.
        // shortcut: env() read at boot; move to config if config caching is used.
        if ($proxies = env('TRUSTED_PROXIES')) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }

        // Dev tunnels (localhost.run, cloudflared) serve https but may not send
        // X-Forwarded-Proto. When TUNNEL_HTTPS=true, any non-local host gets https links.
        if (env('TUNNEL_HTTPS') && ! $this->app->runningInConsole()) {
            $host = request()->getHost();
            if (! in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
                URL::forceScheme('https');
                request()->server->set('HTTPS', 'on');
            }
        }
    }
}
