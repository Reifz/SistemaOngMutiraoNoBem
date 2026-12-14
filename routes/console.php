<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:virada-ano-letivo')->daily();

Artisan::command('app:limpar-revisoes-importacao', function () {
    $count = app(\App\Services\Importacao\RevisaoImportacao::class)->limparExpiradas();
    $this->info("Revisões expiradas removidas: {$count}");
})->purpose('Remove arquivos privados de revisões expiradas');

Schedule::command('app:limpar-revisoes-importacao')->daily();

