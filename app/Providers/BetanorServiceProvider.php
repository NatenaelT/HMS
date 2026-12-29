<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Gateways\ChapaHttpGateway;
use App\Domain\Billing\Gateways\ChapaSimulatorGateway;
use App\Domain\Finance\Listeners\PostFolioRevenue;
use App\Domain\Finance\Listeners\PostPosRevenue;
use App\Domain\Inventory\Listeners\DepleteStockForOrder;
use App\Domain\Messaging\Contracts\MessageTransport;
use App\Domain\Messaging\Transport\SimulatedTransport;
use App\Domain\Pms\Events\ReservationCheckedOut;
use App\Domain\Restaurant\Events\OrderPaid;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class BetanorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One active-tenant context per request/worker.
        $this->app->singleton(TenantContext::class);

        // Payment gateway: labelled simulator by default; real adapter only when
        // explicitly configured with verified credentials (BIL-08).
        $this->app->singleton(PaymentGateway::class, function ($app) {
            $driver = (string) config('betanor.chapa.driver', 'simulator');

            return $driver === 'simulator'
                ? $app->make(ChapaSimulatorGateway::class)
                : $app->make(ChapaHttpGateway::class);
        });

        // Guest messaging transport: SIMULATOR by default. A real email/SMS
        // transport must be bound explicitly with verified credentials before
        // anything is actually sent.
        $this->app->singleton(MessageTransport::class, function ($app) {
            $driver = (string) config('betanor.messaging.driver', 'simulator');

            return $driver === 'simulator'
                ? $app->make(SimulatedTransport::class)
                : $app->make(SimulatedTransport::class); // no real transport wired yet
        });
    }

    public function boot(): void
    {
        // @t('key') resolves a UI string for the active tenant + current locale.
        Blade::directive('t', function (string $expression) {
            return "<?php echo e(\\App\\Support\\Localization\\t($expression)); ?>";
        });

        // Inventory reacts to POS sales (recipe depletion) without POS coupling.
        Event::listen(OrderPaid::class, DepleteStockForOrder::class);

        // Finance posts operational revenue to the subledger (feature-gated).
        Event::listen(OrderPaid::class, PostPosRevenue::class);
        Event::listen(ReservationCheckedOut::class, PostFolioRevenue::class);
    }
}
