<?php

namespace Ossomaster\Centinela;

/**
 * Quita de los mensajes los datos personales y los valores de las consultas.
 */
class Limpiador
{
    /** Nombres que MySQL y SQLite ponen entre comillas: ayudan a corregir y no son datos. */
    private const IDENTIFICADORES = '(?:column|table|key|field|constraint|index|database|view|parameter)';

    public static function mensaje(string $texto): string
    {
        // Un error fatal pega la traza completa, que trae argumentos.
        $texto = explode("\nStack trace:", $texto, 2)[0];
        // Las respuestas de otros servicios llegan pegadas al mensaje de Guzzle y del cliente HTTP de Laravel.
        $texto = self::cambiar('/(resulted in an? `[^`]*` response):.*/s', '$1', $texto);
        $texto = self::cambiar('/(returned status code \d+):.*/s', '$1', $texto);
        if (strpos($texto, 'SQLSTATE[') !== false || strpos($texto, 'SQL: ') !== false) {
            $texto = self::baseDeDatos($texto);
        }

        return self::comunes($texto);
    }

    public static function baseDeDatos(string $texto): string
    {
        // Laravel agrega la consulta con los valores ya puestos.
        $texto = self::cambiar('/\s*\((?:Connection: |SQL: ).*$/s', '', $texto);
        // Un valor puede traer comillas propias: se toma hasta el texto fijo que le sigue.
        $texto = self::cambiar("/(Duplicate entry ').*(' for key)/s", '$1?$2', $texto);
        $texto = self::cambiar("/( value: ').*(' for column)/s", '$1?$2', $texto);
        $texto = self::cambiar("/( near ').*(' at line)/s", '$1?$2', $texto);
        $texto = self::cambiar('/\)=\(.*\)/s', ')=(?)', $texto);

        return self::comunes(self::valores($texto));
    }

    /** La consulta con sus marcadores; los valores escritos dentro de ella también se tapan. */
    public static function consulta(string $sql): string
    {
        return self::comunes(self::cambiar("/'(?:[^'\\\\]|\\\\.|'')*'/s", '?', $sql));
    }

    /** Ruta sin parámetros ni números, para las que no tienen una definida. La versión de la API (v1) se conserva. */
    public static function ruta(string $ruta): string
    {
        return self::comunes(self::cambiar('~(?:^|/)v\d{1,2}(?=/|$)(*SKIP)(*F)|\d+~', '#', $ruta));
    }

    private static function valores(string $texto): string
    {
        return self::cambiar('/(\b'.self::IDENTIFICADORES." )?'([^']*)'/i", function (array $partes) {
            return $partes[1] !== '' ? $partes[0] : "'?'";
        }, $texto);
    }

    private static function comunes(string $texto): string
    {
        $texto = self::cambiar('~(\w+://)[^\s/@]+@~', '$1', $texto);
        $texto = self::cambiar('~(\w+://[^\s?]+)\?[^\s\'"`)]*~', '$1', $texto);
        $texto = self::cambiar('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', '[correo]', $texto);

        return self::cambiar('/\d{8,}(?!\d| bytes)/', '[número]', $texto);
    }

    /** Si la expresión falla, es preferible perder el texto que enviar algo sin limpiar. */
    private static function cambiar(string $patron, $reemplazo, string $texto): string
    {
        $resultado = is_string($reemplazo) ? preg_replace($patron, $reemplazo, $texto) : preg_replace_callback($patron, $reemplazo, $texto);

        return $resultado === null ? '[mensaje no disponible]' : $resultado;
    }
}
