<?php

// Al agotarse la memoria, a Laravel no le alcanza ni para registrar el error y el fallo se pierde.
// Este archivo se carga con el autoloader, así que su función se ejecuta antes que la de Laravel y le da margen.
// Sin CENTINELA_URL la clase no llega a cargarse y no hace nada.
register_shutdown_function(static function () {
    $error = error_get_last();
    if ($error && strpos($error['message'], 'Allowed memory size of ') === 0 && class_exists(\Ossomaster\Centinela\Centinela::class, false)) {
        @ini_set('memory_limit', (string) (memory_get_usage(true) + 16 * 1024 * 1024));
    }
});
