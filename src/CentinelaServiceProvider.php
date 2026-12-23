<?php

namespace Ossomaster\Centinela;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\ServiceProvider;

class CentinelaServiceProvider extends ServiceProvider
{
    private const NIVELES = ['error', 'critical', 'alert', 'emergency'];

    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/centinela.php', 'centinela');
    }

    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ProbarCommand::class]);
        }
        $cliente = $this->app->runningUnitTests() ? null : Cliente::desde($this->app->make('config')->get('centinela.url'));
        if (! $cliente) {
            return;
        }
        $centinela = new Centinela($this->app, $cliente);
        $eventos = $this->app->make('events');

        $eventos->listen(MessageLogged::class, function ($evento) use ($centinela) {
            if (in_array($evento->level, self::NIVELES, true)) {
                $centinela->registro((string) $evento->message, $evento->context);
            }
        });
        $eventos->listen(RequestHandled::class, function ($evento) use ($centinela) {
            $centinela->respuesta($evento->response);
        });

        // El trabajador de colas registra el error después de avisar que el trabajo falló: se envía en la vuelta siguiente.
        $eventos->listen(JobProcessing::class, function ($evento) use ($centinela) {
            $centinela->empezarTrabajo($evento->job->resolveName());
        });
        $eventos->listen([JobProcessed::class, Looping::class, WorkerStopping::class, CommandFinished::class], function () use ($centinela) {
            $centinela->terminarTrabajo();
        });

        // En una petición, después de responder. Los errores fatales no llegan ahí y se envían al cerrar el proceso.
        $this->app->terminating([$centinela, 'enviar']);
        register_shutdown_function([$centinela, 'enviar']);
    }
}
