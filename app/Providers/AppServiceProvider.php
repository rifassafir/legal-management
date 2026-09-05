<?php

namespace App\Providers;

use App\Models\FileCase;
use App\Policies\FileCasePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(FileCase::class, FileCasePolicy::class);
    }
}
