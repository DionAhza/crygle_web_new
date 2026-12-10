<?php

namespace App\Providers;

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Driver sesi "file": pastikan direktori penyimpanan ada. Bila tidak, sesi (termasuk "state" OAuth)
        // gagal tersimpan dan login Google berujung InvalidStateException / error file_put_contents.
        if (config('session.driver') === 'file') {
            File::ensureDirectoryExists((string) config('session.files'));
        }
    }
}
