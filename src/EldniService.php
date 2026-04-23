<?php
/**
 * Eldni.com Scraper Service
 * Consulta DNI via scraping de eldni.com (datos Perú - RENIEC)
 */

namespace App;

class EldniService
{
    private const BASE_URL = 'https://eldni.com';
    private string $cookieFile;

    public function __construct()
    {
        $this->cookieFile = sys_get_temp_dir() . '/eldni_cookies_' . getmypid() . '.txt';
    }

    /**
     * Consultar DNI por número
     * Retorna nombres completos y apellidos
     */
    public function consultarDni(string $dni): array
    {
        if (!preg_match('/^\d{8}$/', $dni)) {
            return ['success' => false, 'error' => 'DNI inválido. Debe tener 8 dígitos.'];
        }

        try {
            // 1. Obtener página inicial y token CSRF
            $token = $this->getInitialPage();
            if (!$token) {
                return ['success' => false, 'error' => 'No se pudo obtener token de eldni.com.'];
            }

            // 2. Hacer la consulta
            $result = $this->postConsulta($dni, $token);

            return $result;

        } catch (\Exception $e) {
            return ['success' => false, 'error' => 'Error consultando eldni.com: ' . $e->getMessage()];
        }
    }

    private function getInitialPage(): string
    {
        $url = self::BASE_URL . '/pe/buscar-datos-por-dni';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                'Accept-Language: es-PE,es;q=0.9,en;q=0.8',
            ],
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return '';
        }

        // Extraer token CSRF
        if (preg_match('/name="_token"[^>]*value="([^"]+)"/', $response, $m)) {
            return $m[1];
        }

        return '';
    }

    private function postConsulta(string $dni, string $token): array
    {
        $url = self::BASE_URL . '/pe/buscar-datos-por-dni';

        $postFields = http_build_query([
            '_token' => $token,
            'dni' => $dni,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false, // Don't follow, we'll check response
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: es-PE,es;q=0.9',
                'Referer: ' . $url,
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_COOKIEFILE => $this->cookieFile,
        ]);

        $response = curl_exec($ch);
        curl_close($ch);

        if (!$response) {
            return ['success' => false, 'error' => 'eldni.com no respondió.'];
        }

        // Parsear la respuesta
        return $this->parseResponse($response, $dni);
    }

    private function parseResponse(string $html, string $dni): array
    {
        // Verificar si la página expiró
        if (preg_match('/page has expired| expired /i', $html)) {
            return ['success' => false, 'error' => 'Sesión expiró. Intenta de nuevo.'];
        }

        // Extraer valores de los inputs readonly
        $completos = $this->extractInputValue($html, 'completos');
        $nombres = $this->extractInputValue($html, 'nombres');
        $apellidop = $this->extractInputValue($html, 'apellidop');
        $apellidom = $this->extractInputValue($html, 'apellidom');

        if (empty($completos) && empty($nombres) && empty($apellidop)) {
            return ['success' => false, 'error' => 'DNI no encontrado en RENIEC.'];
        }

        $data = [
            'dni' => $dni,
            'nombres' => $nombres ?: '',
            'apellido_paterno' => $apellidop ?: '',
            'apellido_materno' => $apellidom ?: '',
        ];

        // Construir nombre completo
        $nombreCompleto = trim(($completos ?: $nombres . ' ' . $apellidop . ' ' . $apellidom));
        $data['nombre_completo'] = $nombreCompleto;

        return ['success' => true, 'data' => $data];
    }

    private function extractInputValue(string $html, string $inputId): string
    {
        // Buscar: <input...id="completos" value="VALOR"...>
        if (preg_match('/id="' . $inputId . '"[^>]*value="([^"]*)"/', $html, $m)) {
            $value = trim($m[1]);
            if (!empty($value)) {
                return $value;
            }
        }

        // Alternativa: buscar con patrón más flexible
        // value="algo" seguido de id="completos" en cualquier orden
        if (preg_match('/value="([^"]*)"[^>]*id="' . $inputId . '"/', $html, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    public function __destruct()
    {
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }
}