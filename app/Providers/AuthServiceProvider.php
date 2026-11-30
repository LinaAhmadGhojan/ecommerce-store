<?php

namespace App\Providers;

use App\Models\Address;
use App\Models\Order;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Policies\AddressPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PurchaseRequestPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Address::class => AddressPolicy::class,
        Order::class => OrderPolicy::class,
        PurchaseRequest::class => PurchaseRequestPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // كل صلاحية في config/panel.php تصبح Gate:
        // $user->can('baskets.manage') أو ->middleware('can:baskets.manage')
        foreach (array_keys(config('panel.permissions', [])) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPanelPermission($permission));
        }
    }
}
