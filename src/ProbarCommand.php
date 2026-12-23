<?php

namespace Ossomaster\Centinela;

use Illuminate\Console\Command;

class ProbarCommand extends Command
{
    protected $signature = 'centinela:probar';

    protected $description = 'Envía un error de prueba a Centinela y muestra si llegó';

    public function handle()
    {
        $cliente = Cliente::desde(config('centinela.url'));
        if (! $cliente) {
            $this->error('Falta CENTINELA_URL en el .env o no es válida. Si ya está, ejecuta php artisan config:clear.');

            return 1;
        }
        $motivo = $cliente->enviar([
            'tipo' => 'Prueba',
            'mensaje' => 'Error de prueba de Centinela',
            'origen' => 'artisan centinela:probar',
            'plataforma' => 'Laravel '.app()->version().' · PHP '.PHP_VERSION,
        ]);
        if ($motivo !== null) {
            $this->error('No llegó: '.$motivo);

            return 1;
        }
        $this->info('Llegó. Ya aparece en la app.');

        return 0;
    }
}
