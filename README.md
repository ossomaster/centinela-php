# Centinela para Laravel

Reporta a Centinela los errores de una aplicación Laravel. Compatible con PHP 7.1 o superior y Laravel 5.8 a 12.

## Instalar

```bash
composer require ossomaster/centinela
```

Agrega al `.env` la línea que da la app al crear el proyecto. Sin ella, el paquete no hace nada:

```
CENTINELA_URL=https://CLAVE@servidor/api/centinela/reportes
```

Comprueba que llega:

```bash
php artisan centinela:probar
```

Si usas `config:cache`, vuelve a ejecutarlo después de cambiar el `.env`.

## Qué reporta

- Todo lo que Laravel registra con nivel `error` o superior: excepciones no controladas, `report($e)`, `Log::error()` y trabajos de cola fallidos. Lo que Laravel no registra (validación, 404, sesión vencida) tampoco se reporta.
- Los errores fatales, incluida la memoria agotada.
- Las respuestas 5xx sin ningún registro, salvo el 503. De ellas solo se sabe la ruta: para ver la causa, llama a `report($e)` en el `catch`.

## Qué envía

Tipo y mensaje, archivo, línea y función, la ruta tal como está definida, las versiones de Laravel y PHP y las líneas de la traza que son del proyecto.

Nunca envía el cuerpo, las cabeceras, los parámetros ni los argumentos de la traza. En los mensajes se tapan los correos, los números de 8 o más cifras y los valores de las consultas SQL.

## Cuándo envía

Después de responder o al terminar el comando o el trabajo, con las repeticiones sumadas. Espera 2 segundos como máximo y, si Centinela no responde, no vuelve a intentarlo durante un minuto. Un fallo del envío nunca llega a la aplicación.
