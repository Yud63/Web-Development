<?php

namespace Modules\Accounting\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Accounting\Console\SendPendingOutbox;
use Modules\Accounting\Contracts\OutboxTransport;
use Modules\Accounting\Events\EntryStatusChanged;
use Modules\Accounting\Listeners\TrackInvoiceEntry;
use Modules\Accounting\Services\OutboxDispatcher;

/**
 * Scanner lõi tự đăng ký provider này theo đường dẫn; không thêm vào bootstrap/providers.php.
 * Provider vẫn được đăng ký khi module tắt: không ghi dữ liệu hoặc chạy nghiệp vụ trong boot().
 * Xem CUSTOMIZATION_GUIDE.md mục 5.2.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OutboxTransport::class, OutboxDispatcher::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'accounting');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/accounting.php');
        $this->loadRoutesFrom(__DIR__.'/../Routes/ledger.php');
        $this->loadRoutesFrom(__DIR__.'/../Routes/payment-proof.php');
        $this->commands([SendPendingOutbox::class]);
        Event::listen(EntryStatusChanged::class, TrackInvoiceEntry::class);
    }
}
