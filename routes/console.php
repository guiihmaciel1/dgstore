<?php

use App\Domain\News\Services\AppleNewsService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Tarefas Agendadas ────────────────────────────────
Schedule::command('reservations:process-expired')->dailyAt('00:05');
Schedule::command('finance:mark-overdue')->dailyAt('00:10');
Schedule::command('sessions:prune')->dailyAt('01:00');
Schedule::command('crm:check-overdue-deals')->hourly()->when(fn () => config('crm.pipeline_enabled'));
Schedule::command('imports:check-delayed')->dailyAt('08:05');
// Traduz com o Gemini (cota diária curta): 3x ao dia, ou na hora seguinte se o cache foi limpo (deploy)
Schedule::command('news:fetch-apple')->hourly()->when(
    fn () => in_array(now()->hour, [7, 12, 18], true) || app(AppleNewsService::class)->getCached() === []
);
Schedule::command('db:backup')->dailyAt('03:00');
Schedule::command('dollar:reset')->dailyAt('00:01');
Schedule::command('dollar:fetch-cp')->everyThirtyMinutes();
Schedule::command('radar:fetch-prices')->hourly();
Schedule::command('purchase-requests:expire')->hourly();
Schedule::command('whatsapp:process-media --limit=20')->everyFiveMinutes()->when(fn () => config('crm.pipeline_enabled'));
Schedule::command('whatsapp:enrich-customers --limit=10')->everyThirtyMinutes();
Schedule::command('timeclock:check-late')->weekdays()->at('09:15');
Schedule::command('timeclock:weekly-report')->mondays()->at('08:00');
