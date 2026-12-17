<?php

namespace App\Providers;

use App\Auth\PainelGuard;
use App\Auth\PainelUsuarioProvider;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
    }


    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();
        Auth::provider('painel', function ($app, array $config) {
            return $app->make(PainelUsuarioProvider::class, ['model' => $config['model']]);
        });

        /*Gate::define('CODIGO1', function (Usuario $usuario) {
            return $usuario->hasPermissionTo('CODIGO1');
        });*/
        Gate::before(function ($user, $ability) {
            return $user->hasPermissionTo($ability);
        });

    }
}
