<?php

namespace Ossomaster\Centinela;

use Illuminate\Contracts\Foundation\Application;
use PDOException;
use Throwable;

/**
 * Reúne los errores de una petición, comando o trabajo y los envía al terminar.
 * Nada de lo que ocurra aquí debe afectar a la aplicación: todo fallo se descarta.
 */
class Centinela
{
    private const MAXIMO_DISTINTOS = 20;

    /** En un comando largo no se espera a que termine para enviar. */
    private const ESPERA_CONSOLA = 10;

    /** @var Application */
    private $app;

    /** @var Cliente */
    private $cliente;

    /** @var array */
    private $pendientes = [];

    /** @var bool */
    private $registrado = false;

    /** @var string|null */
    private $trabajo;

    /** @var int */
    private $ultimoEnvio = 0;

    public function __construct(Application $app, Cliente $cliente)
    {
        $this->app = $app;
        $this->cliente = $cliente;
    }

    /** Todo lo que la aplicación escribe en su registro con nivel de error o superior. */
    public function registro(string $mensaje, array $contexto)
    {
        $this->proteger(function () use ($mensaje, $contexto) {
            $error = $contexto['exception'] ?? null;
            $this->agregar($error instanceof Throwable ? $this->deExcepcion($error) : $this->deTexto($mensaje));
        });
    }

    /** Red de seguridad: una respuesta 5xx de la que no quedó ningún registro. El 503 es el modo mantenimiento. */
    public function respuesta($respuesta)
    {
        $this->proteger(function () use ($respuesta) {
            $codigo = $respuesta->getStatusCode();
            if ($codigo >= 500 && $codigo !== 503 && ! $this->registrado) {
                $error = $respuesta->exception ?? null;
                $this->agregar($error instanceof Throwable ? $this->deExcepcion($error) : [
                    'tipo' => 'HTTP '.$codigo, 'mensaje' => 'Respuesta '.$codigo.' sin error registrado',
                ]);
            }
            $this->registrado = false;
        });
    }

    public function empezarTrabajo(string $nombre)
    {
        $this->trabajo = $nombre;
    }

    public function terminarTrabajo()
    {
        // Un trabajo o comando lanzado dentro de una petición espera a que se responda.
        if ($this->app->runningInConsole()) {
            $this->enviar();
        }
        $this->trabajo = null;
    }

    public function enviar()
    {
        $this->proteger(function () {
            $reportes = $this->pendientes;
            $this->pendientes = [];
            if (! $reportes || $this->cliente->enPausa()) {
                return;
            }
            $this->ultimoEnvio = time();
            foreach ($reportes as $reporte) {
                $this->cliente->enviar($reporte);
                if ($this->cliente->enPausa()) {
                    return;
                }
            }
        });
    }

    private function agregar(array $reporte)
    {
        $this->registrado = true;
        $clave = md5(json_encode([$reporte['tipo'], $reporte['mensaje'], $reporte['archivo'] ?? null, $reporte['linea'] ?? null], JSON_PARTIAL_OUTPUT_ON_ERROR));
        if (isset($this->pendientes[$clave])) {
            $this->pendientes[$clave]['veces']++;
        } elseif (count($this->pendientes) < self::MAXIMO_DISTINTOS) {
            $this->pendientes[$clave] = $reporte + [
                'veces' => 1,
                'origen' => $this->origen(),
                'plataforma' => 'Laravel '.$this->app->version().' · PHP '.PHP_VERSION,
            ];
        }
        if ($this->app->runningInConsole() && time() - $this->ultimoEnvio >= self::ESPERA_CONSOLA) {
            $this->enviar();
        }
    }

    private function deExcepcion(Throwable $error): array
    {
        $traza = new Traza($this->app->basePath());
        $lineas = $traza->deExcepcion($error);
        $deBaseDeDatos = $error instanceof PDOException;
        $mensaje = $error->getMessage();
        if ($deBaseDeDatos) {
            // El original del controlador no trae la consulta con los valores.
            $previo = $error->getPrevious();
            $mensaje = Limpiador::baseDeDatos($previo ? $previo->getMessage() : $mensaje);
            if (method_exists($error, 'getSql')) {
                $mensaje .= "\n".$this->cortar(Limpiador::consulta($error->getSql()), 600);
            }
        }

        if (! $deBaseDeDatos) {
            $mensaje = $this->cortar(Limpiador::mensaje($mensaje), 2000) ?: 'Sin mensaje';
        }

        return ($lineas[0] ?? $traza->linea($error->getFile(), $error->getLine())) + [
            'tipo' => explode("\0", get_class($error))[0],
            'mensaje' => $mensaje,
            'traza' => $lineas,
            'base_datos' => $deBaseDeDatos,
        ];
    }

    private function deTexto(string $mensaje): array
    {
        $lineas = (new Traza($this->app->basePath()))->actual();

        return ($lineas[0] ?? []) + [
            'tipo' => 'Error',
            // Registrar una excepción como texto pega su traza, que trae argumentos: basta la primera línea.
            'mensaje' => $this->cortar(strtok(Limpiador::mensaje($mensaje), "\n") ?: 'Sin mensaje', 2000),
            'traza' => $lineas,
            'base_datos' => strpos($mensaje, 'SQLSTATE[') !== false,
        ];
    }

    /** La ruta tal como está definida, sin los valores; en consola, el comando o el trabajo. */
    private function origen()
    {
        if ($this->trabajo !== null) {
            return 'Trabajo '.$this->trabajo;
        }
        if ($this->app->runningInConsole()) {
            return 'artisan '.($_SERVER['argv'][1] ?? '');
        }
        $peticion = $this->app->make('request');
        $ruta = $peticion->route();

        return $peticion->method().' '.(is_object($ruta) ? $ruta->uri() : Limpiador::ruta($peticion->path()));
    }

    private function cortar(string $texto, int $limite): string
    {
        return function_exists('mb_substr') ? mb_substr($texto, 0, $limite) : substr($texto, 0, $limite);
    }

    private function proteger(callable $accion)
    {
        try {
            $accion();
        } catch (Throwable $fallo) {
            // Un fallo de Centinela no debe convertirse en otro error de la aplicación.
        }
    }
}
