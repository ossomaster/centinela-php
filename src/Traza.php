<?php

namespace Ossomaster\Centinela;

use Throwable;

/**
 * Extrae de una traza las líneas del código propio, sin argumentos.
 */
class Traza
{
    private const MAXIMO = 15;

    private const AJENAS = ['vendor/', 'storage/', 'bootstrap/', 'public/index.php', 'index.php', 'artisan', 'server.php'];

    /** Convierte los avisos de PHP en excepciones: no es parte del recorrido. */
    private const CONVERSOR = 'Illuminate\\Foundation\\Bootstrap\\HandleExceptions';

    /** @var string */
    private $raiz;

    public function __construct(string $raiz)
    {
        $this->raiz = $this->normalizar($raiz);
    }

    public function deExcepcion(Throwable $error): array
    {
        $pasos = $error->getTrace();
        array_unshift($pasos, ['file' => $error->getFile(), 'line' => $error->getLine()]);

        return $this->propias($pasos);
    }

    /** Desde dónde se escribió un registro que no trae excepción. */
    public function actual(): array
    {
        return $this->propias(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60));
    }

    public function linea(string $archivo, int $linea): array
    {
        return ['archivo' => $this->relativa($archivo), 'linea' => $linea, 'funcion' => null];
    }

    /** Cada paso dice dónde se hizo la llamada; la función que la contiene está en el siguiente. */
    private function propias(array $pasos): array
    {
        $pasos = array_values(array_filter($pasos, static function (array $paso): bool {
            return ($paso['class'] ?? null) !== self::CONVERSOR;
        }));
        $lineas = [];
        foreach ($pasos as $indice => $paso) {
            if (count($lineas) === self::MAXIMO) {
                break;
            }
            if (empty($paso['file'])) {
                continue;
            }
            $archivo = $this->relativa($paso['file']);
            if (! $this->esPropio($archivo)) {
                continue;
            }
            $linea = ['archivo' => $archivo, 'linea' => $paso['line'] ?? null, 'funcion' => $this->funcion($pasos[$indice + 1] ?? [])];
            $anterior = end($lineas);
            // Una función de PHP que falla repite la línea desde la que se llamó: queda la función propia.
            if ($anterior && $anterior['archivo'] === $linea['archivo'] && $anterior['linea'] === $linea['linea']) {
                array_pop($lineas);
            }
            $lineas[] = $linea;
        }

        return $lineas;
    }

    private function esPropio(string $archivo): bool
    {
        // Las rutas de fuera del proyecto quedan absolutas.
        if ($archivo === '' || $archivo[0] === '/' || strpos($archivo, ':') !== false) {
            return false;
        }
        foreach (self::AJENAS as $ajena) {
            if (strpos($archivo, $ajena) === 0) {
                return false;
            }
        }

        return true;
    }

    private function relativa(string $archivo): string
    {
        $archivo = $this->normalizar($archivo);

        return stripos($archivo, $this->raiz.'/') === 0 ? substr($archivo, strlen($this->raiz) + 1) : $archivo;
    }

    private function normalizar(string $ruta): string
    {
        return rtrim(str_replace('\\', '/', realpath($ruta) ?: $ruta), '/');
    }

    private function funcion(array $paso)
    {
        $funcion = $paso['function'] ?? null;
        if ($funcion === null || in_array($funcion, ['include', 'include_once', 'require', 'require_once'], true)) {
            return null;
        }
        $corta = static function (string $nombre): string {
            return substr(strrchr('\\'.$nombre, '\\'), 1);
        };
        // PHP 8.4 escribe {closure:App\Clase::metodo():12}: basta con saber que es una función anónima.
        $funcion = strpos($funcion, '{closure') !== false ? '{closure}' : $corta($funcion);

        return isset($paso['class']) ? $corta(explode("\0", $paso['class'])[0]).'::'.$funcion : $funcion;
    }
}
