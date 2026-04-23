<?php
/**
 * SUNAT Scraper Service
 * Consulta RUC/DNI gratis desde e-consultaruc.sunat.gob.pe
 */

namespace App;

class SunatService
{
    private const BASE_URL = 'https://e-consultaruc.sunat.gob.pe';
    private const LOGIN_PATH = '/cl-ti-itmrconsruc/FrameCriterioBusquedaWeb.jsp';
    private const QUERY_PATH = '/cl-ti-itmrconsruc/jcrS00Alias';

    private string $cookieFile;

    public function __construct()
    {
        $this->cookieFile = sys_get_temp_dir() . '/sunat_cookies_' . getmypid() . '.txt';
    }

    public function consultarRuc(string $ruc): array
    {
        if (!preg_match('/^\d{11}$/', $ruc)) {
            return ['success' => false, 'error' => 'RUC inválido. Debe tener 11 dígitos.'];
        }

        $this->fetchInitialPage();
        $token = $this->generateFakeToken();
        $html = $this->postConsulta($ruc, $token);

        if (!$html || strlen($html) < 1000) {
            return ['success' => false, 'error' => 'SUNAT no respondió correctamente.'];
        }

        return $this->parseHtml($html);
    }

    public function consultarDni(string $dni): array
    {
        if (!preg_match('/^\d{8}$/', $dni)) {
            return ['success' => false, 'error' => 'DNI inválido. Debe tener 8 dígitos.'];
        }

        $this->fetchInitialPage();
        $token = $this->generateFakeToken();
        $html = $this->postConsultaDni($dni, $token);

        if (!$html || strlen($html) < 1000) {
            return ['success' => false, 'error' => 'SUNAT no respondió correctamente.'];
        }

        return $this->parseHtmlDni($html, $dni);
    }

    private function fetchInitialPage(): void
    {
        $url = self::BASE_URL . self::LOGIN_PATH;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: es-PE,es;q=0.9',
            ],
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
        ]);
        curl_exec($ch);
        @curl_close($ch);
    }

    private function postConsulta(string $ruc, string $token): string
    {
        $url = self::BASE_URL . self::QUERY_PATH;
        $postFields = http_build_query([
            'accion' => 'consPorRuc',
            'razSoc' => '',
            'nroRuc' => $ruc,
            'nrodoc' => '',
            'token' => $token,
            'contexto' => 'ti-it',
            'modo' => '1',
            'search1' => $ruc,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: es-PE,es;q=0.9',
                'Referer: ' . self::BASE_URL . self::LOGIN_PATH,
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_COOKIEFILE => $this->cookieFile,
        ]);

        $response = curl_exec($ch);
        @curl_close($ch);
        return $response ?: '';
    }

    private function postConsultaDni(string $dni, string $token): string
    {
        $url = self::BASE_URL . self::QUERY_PATH;
        $postFields = http_build_query([
            'accion' => 'consPorTipdoc',
            'razSoc' => '',
            'nroRuc' => '',
            'nrodoc' => $dni,
            'token' => $token,
            'contexto' => 'ti-it',
            'modo' => '1',
            'search2' => $dni,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: es-PE,es;q=0.9',
                'Referer: ' . self::BASE_URL . self::LOGIN_PATH,
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_COOKIEFILE => $this->cookieFile,
        ]);

        $response = curl_exec($ch);
        @curl_close($ch);
        return $response ?: '';
    }

    private function parseHtml(string $html): array
    {
        // Errores conocidos de SUNAT
        if (preg_match('#no existe|N.*?encontr|RUC.*?no v#i', $html)) {
            return ['success' => false, 'error' => 'RUC no encontrado en SUNAT.'];
        }

        $data = [];

        // RUC y Razón Social
        if (preg_match('#(\d{11})\s*-\s*([^<]+)#', $html, $m)) {
            $data['ruc'] = $m[1];
            $data['razon_social'] = trim($m[2]);
        }

        // Tipo Contribuyente
        if (preg_match('#Tipo Contribuyente:.*?<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['tipo_contribuyente'] = trim($m[1]);
        }

        // Nombre Comercial
        if (preg_match('#Nombre Comercial:.*?<p[^>]*>([\s\S]*?)</p>#s', $html, $m)) {
            $data['nombre_comercial'] = trim(strip_tags($m[1]));
        }

        // Fecha Inscripción
        if (preg_match('#Fecha de Inscripci.*?:\s*</h4>.*?<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['fecha_inscripcion'] = trim($m[1]);
        }

        // Fecha Inicio
        if (preg_match('#Fecha de Inicio de Actividades:.*?<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['fecha_inicio'] = trim($m[1]);
        }

        // Estado
        if (preg_match('#Estado del Contribuyente:.*?<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['estado'] = trim($m[1]);
        }

        // Condición
        if (preg_match('#Condici.*?n del Contribuyente:.*?<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['condicion'] = trim($m[1]);
        }

        // Domicilio Fiscal
        if (preg_match('#Domicilio Fiscal:.*?<p[^>]*>([\s\S]*?)</p>#s', $html, $m)) {
            $addr = strip_tags($m[1]);
            $addr = preg_replace('/\s+/', ' ', $addr);
            $data['domicilio_fiscal'] = trim($addr);
        }

        // Sistema Emisión
        if (preg_match('#Sistema Emisi.*?n de Comprobante:.*?<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['sistema_emision'] = trim($m[1]);
        }

        // Emisor electrónico desde
        if (preg_match('#Emisor electr.*? desde:\s*</h4>([\s\S]*?)</div>#s', $html, $m)) {
            $data['emisor_desde'] = trim(strip_tags($m[1]));
        }

        if (empty($data['ruc'])) {
            return ['success' => false, 'error' => 'No se pudo parsear la respuesta de SUNAT.'];
        }

        // Fix malformed UTF-8 (CP1252-encoded characters in otherwise UTF-8 HTML)
        $data = $this->fixUtf8Strings($data);

        return ['success' => true, 'data' => $data];
    }

    /**
     * Fix strings with CP1252 byte sequences misidentified as UTF-8
     */
    private function fixUtf8Strings(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value) && strlen($value) > 0) {
                $data[$key] = iconv('CP1252', 'UTF-8//IGNORE', $value) ?: $value;
            }
        }
        return $data;
    }

    private function parseHtmlDni(string $html, string $dni): array
    {
        $data = [];

        if (preg_match('#(\d{8})\s*-\s*([^<]+)#', $html, $m)) {
            $data['dni'] = $m[1];
            $data['nombre'] = trim($m[2]);
        } elseif (preg_match('#Nombre/Raz.*?Social:\s*</h4>\s*<p[^>]*>([^<]+)#s', $html, $m)) {
            $data['dni'] = $dni;
            $data['nombre'] = trim(strip_tags($m[1]));
        }

        if (empty($data['dni'])) {
            return ['success' => false, 'error' => 'DNI no encontrado en SUNAT.'];
        }

        return ['success' => true, 'data' => $data];
    }

    private function generateFakeToken(): string
    {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $token = '';
        for ($i = 0; $i < 52; $i++) {
            $token .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $token;
    }

    public function __destruct()
    {
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }
}
