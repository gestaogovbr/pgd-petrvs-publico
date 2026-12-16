<?php

namespace App\Console;

use App\Console\Commands\ExecutaSiape;
use App\Console\Commands\InativaUnidadesSiape;
use App\Console\Commands\InativaUnidadesTemporarios;
use App\Console\Commands\InativaUsuarioSiape;
use App\Console\Commands\InsertLog;
use App\Console\Commands\NotifySlowQuery;
use App\Console\Commands\PruneCargaIndividualSiapeRelatorios;
use App\Console\Commands\RunBuscaDadosAssincronosJob;
use App\Console\Commands\SlowLogCheck;
use App\Console\Commands\SlowLogPrune;
use App\Console\Commands\SlowLogWatch;
use App\Jobs\ConsolidarSerieAdesao;
use App\Jobs\Envio\ReenviarEnviosAntigosJob;
use App\Jobs\ExcluirRelatorioGeracaoJob;
use App\Jobs\ExpirarRelatorioGeracaoJob;
use App\Jobs\InativacaoUnidadesSiape;
use App\Jobs\InativacaoUnidadesTemporarios;
use App\Jobs\InativacaoUsuariosSiape;
use App\Jobs\InativacaoUsuariosTemporarios;
use App\Jobs\JobBase;
use App\Jobs\JobWithoutTenant;
use App\Models\JobSchedule;
use App\Models\Tenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        ExecutaSiape::class,
        InsertLog::class,
        RunBuscaDadosAssincronosJob::class,
        InativaUsuarioSiape::class,
        InativaUnidadesSiape::class,
        InativaUnidadesTemporarios::class,
        SlowLogCheck::class,
        NotifySlowQuery::class,
        SlowLogWatch::class,
        SlowLogPrune::class,
        PruneCargaIndividualSiapeRelatorios::class,
    ];

    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }

    protected function schedule(Schedule $schedule)
    {
        $schedule->command('telescope:prune --hours=72')->daily();
        
        // Job para inativar usuários temporários às 03:00 diariamente
        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                InativacaoUsuariosTemporarios::dispatch($tenant->id);
            }
        })->dailyAt('03:00')->name('Inativação Usuários Temporários')->withoutOverlapping();

        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                InativacaoUsuariosSiape::dispatch($tenant->id);
            }
        })->dailyAt('00:05')->name('Inativação Usuários SIAPE')->withoutOverlapping();
        
        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                InativacaoUnidadesSiape::dispatch($tenant->id);
            }
        })->dailyAt('00:15')->name('Inativação Unidades SIAPE')->withoutOverlapping();
        
        // Job para inativar unidades temporárias às 00:30 diariamente
        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                InativacaoUnidadesTemporarios::dispatch($tenant->id);
            }
        })->dailyAt('00:30')->name('Inativação Unidades Temporários')->withoutOverlapping();

        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                ExpirarRelatorioGeracaoJob::dispatch($tenant->id);
            }
        })->hourly()->name('Expirar Exportação de Relatórios')->withoutOverlapping();

        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                ExcluirRelatorioGeracaoJob::dispatch($tenant->id);
            }
        })->dailyAt('01:00')->name('Excluir Exportação de Relatórios')->withoutOverlapping();

        // Job para consolidar série histórica de adesão ao PGD no último de cada mês
        $schedule->call(function () {
            $periodo = now()->format('Y-m');
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                ConsolidarSerieAdesao::dispatch($tenant->id, $periodo);
            }
        })->lastDayOfMonth('23:00')->name('Consolidar Série Adesão PGD')->withoutOverlapping();

        // Reenvia PT/PE/participantes sem sucesso há mais de 24h (todos os tenants)
        $schedule->call(function () {
            $tenants = Tenant::all();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                ReenviarEnviosAntigosJob::dispatch($tenant->id);
            }
        })->weeklyOn(6, '02:00')->name('Reenviar Envios Antigos PGD')->withoutOverlapping();
        
        $agendamentosPrincipal = JobSchedule::where('ativo', true)->get();
        foreach ($agendamentosPrincipal as $jobEntity) {
            /** @var JobSchedule $jobEntity */
            $job = JobWithoutTenant::getJob($jobEntity->classe);

            if (!$job instanceof JobWithoutTenant) {
                $job = new JobBase($jobEntity);
            }
            
            $schedule->job($job)
                ->name($jobEntity->nome)
                ->cron($jobEntity->expressao_cron)
                ->withoutOverlapping();
        }

        $schedule->command('horizon:snapshot')->everyFiveMinutes();

        $schedule->command('planos:arquivar-avaliados --days=90')->dailyAt('04:00')->name('Arquivar Planos Avaliados (PTs e PEs)')->withoutOverlapping();

        $schedule->command('entregas:iniciar-automaticamente')->dailyAt('00:10')->name('Iniciar Entregas Automaticamente')->withoutOverlapping();

        $schedule->command('db:slow-log:prune-old')->dailyAt('04:00');
        $schedule->command('db:slow-log:ensure-daily --perm=777')->dailyAt('00:01');
        
        $schedule->command('logs:cleanup')->dailyAt('00:01');
        $schedule->command('tenants:run siape:prune-relatorios-carga-individual')->dailyAt('00:45');
    }
}
