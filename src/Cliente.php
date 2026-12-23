<?php

namespace Ossomaster\Centinela;

/**
 * Envía los reportes. Nunca lanza y, si Centinela no responde, deja de intentarlo un minuto.
 */
class Cliente
{
    private const ESPERA_MS = 2000;

    private const PAUSA_SEGUNDOS = 60;

    /** @var string */
    private $url;

    /** @var string */
    private $clave;

    /** @var string */
    private $marca;

    private function __construct(string $url, string $clave)
    {
        $this->url = $url;
        $this->clave = $clave;
        // Cada petición es otro proceso: la pausa se comparte con un archivo temporal.
        $this->marca = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'centinela-'.md5($url.$clave).'.pausa';
    }

    /** Separa la clave de la dirección, para enviarla en una cabecera y que no quede en los registros del servidor web. */
    public static function desde($direccion)
    {
        $partes = is_string($direccion) ? parse_url(trim($direccion)) : false;
        if (! $partes || empty($partes['host']) || empty($partes['user']) || ! in_array($partes['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }
        $puerto = isset($partes['port']) ? ':'.$partes['port'] : '';

        return new self($partes['scheme'].'://'.$partes['host'].$puerto.($partes['path'] ?? '/'), $partes['user']);
    }

    public function enPausa(): bool
    {
        $desde = @filemtime($this->marca);

        return $desde !== false && time() - $desde < self::PAUSA_SEGUNDOS;
    }

    /** Devuelve `null` si se recibió o el motivo del fallo. */
    public function enviar(array $reporte)
    {
        // PHP 7.1 no tiene JSON_INVALID_UTF8_SUBSTITUTE: ahí un texto mal codificado llega vacío.
        $tolerante = defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : JSON_PARTIAL_OUTPUT_ON_ERROR;
        $cuerpo = json_encode($reporte, JSON_UNESCAPED_SLASHES | $tolerante);
        $curl = curl_init($this->url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $cuerpo,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Expect:', 'X-Centinela-Clave: '.$this->clave],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => self::ESPERA_MS,
            CURLOPT_TIMEOUT_MS => self::ESPERA_MS,
            CURLOPT_NOSIGNAL => true,
        ]);
        curl_exec($curl);
        $codigo = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $motivo = curl_error($curl);
        if ($codigo >= 200 && $codigo < 300) {
            @unlink($this->marca);

            return null;
        }
        // Un reporte rechazado por su contenido no impide enviar los demás.
        if ($codigo !== 422) {
            @touch($this->marca);
        }

        return $motivo !== '' ? $motivo : 'El servidor respondió '.$codigo;
    }
}
