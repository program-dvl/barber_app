<?php

use App\Models\DemoVerification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sales:prune-demo-codes', function () {
    $count = DemoVerification::whereNull('verified_at')->where('updated_at', '<', now()->subDay())->delete();
    $this->info("Removed {$count} abandoned demo verification records.");
})->purpose('Remove abandoned demo verification details after 24 hours');
