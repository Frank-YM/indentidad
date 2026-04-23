<?php
/**
 * SUNAT Consulta API - Entry Point
 * API gratuita para consultar RUC y DNI via scraping de SUNAT
 * 
 * Endpoints:
 *   GET /?ruc=20604567891
 *   GET /?dni=12345678
 *   GET /ruc/{ruc}
 *   GET /dni/{dni}
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\SunatService;
use App\EldniService;

/**
 * Generar RUC de persona natural desde DNI
 * RUC = 10 + DNI(8) + dígito verificador(1) = 11 dígitos
 */
function generarRucDesdeDni(string $dni): ?string {
    if (strlen($dni) !== 8 || !ctype_digit($dni)) {
        return null;
    }
    
    $factores = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
    $base = '10' . $dni;
    
    $suma = 0;
    for ($i = 0; $i < 10; $i++) {
        $suma += (int)$base[$i] * $factores[$i];
    }
    
    $resto = $suma % 11;
    $digito = 11 - $resto;
    
    if ($digito === 10) $digito = 0;
    elseif ($digito === 11) $digito = 1;
    
    return '10' . $dni . $digito;
}

/**
 * Extraer nombres (todas las palabras menos los 2 últimos apellidos)
 */
function extraerNombres(string $nombreCompleto): string {
    $partes = preg_split('/\s+/', trim($nombreCompleto));
    if (count($partes) <= 2) return '';
    // Los últimos 2 son apellidos, el resto son nombres
    return implode(' ', array_slice($partes, 0, count($partes) - 2));
}

/**
 * Extraer apellido paterno (primera palabra)
 */
function extraerApellidoPaterno(string $nombreCompleto): string {
    $partes = preg_split('/\s+/', trim($nombreCompleto));
    return $partes[0] ?? '';
}

/**
 * Extraer apellido materno (segunda palabra)
 */
function extraerApellidoMaterno(string $nombreCompleto): string {
    $partes = preg_split('/\s+/', trim($nombreCompleto));
    return $partes[1] ?? '';
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Parse request
$uri = $_SERVER['REQUEST_URI'];
$query = $_GET;

// Extraer documento de la URL
$document = null;
$type = null;

if (isset($query['ruc']) && $query['ruc']) {
    $document = preg_replace('/[^0-9]/', '', $query['ruc']);
    $type = 'ruc';
} elseif (isset($query['dni']) && $query['dni']) {
    $document = preg_replace('/[^0-9]/', '', $query['dni']);
    $type = 'dni';
} elseif (preg_match('/\/ruc\/(\d+)/', $uri, $m)) {
    $document = $m[1];
    $type = 'ruc';
} elseif (preg_match('/\/dni\/(\d+)/', $uri, $m)) {
    $document = $m[1];
    $type = 'dni';
} else {
    // Help response
    echo json_encode([
        'api' => 'SUNAT Consulta API',
        'version' => '1.0',
        'description' => 'API gratuita para consultar RUC y DNI en SUNAT',
        'endpoints' => [
            'GET /?ruc=20604567891' => 'Consultar RUC de empresa',
            'GET /?dni=12345678' => 'Consultar DNI de persona',
            'GET /ruc/{ruc}' => 'Consultar RUC',
            'GET /dni/{dni}' => 'Consultar DNI',
        ],
        'note' => 'Esta API usa scraping del portal oficial de SUNAT. Sin garantías.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// Validate
if ($type === 'ruc' && strlen($document) !== 11) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El RUC debe tener 11 dígitos.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($type === 'dni' && strlen($document) !== 8) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El DNI debe tener 8 dígitos.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// Execute query
try {
    $sunat = new SunatService();
    $eldni = new EldniService();
    
    if ($type === 'ruc') {
        $result = $sunat->consultarRuc($document);
    } else {
        // Consultamos DNI - siempre retornamos formato DNI (nombres, apellidos)
        $rucGenerado = generarRucDesdeDni($document);
        $result = ['success' => false, 'source' => 'none'];
        
        if ($rucGenerado) {
            $sunatResult = $sunat->consultarRuc($rucGenerado);
            if ($sunatResult['success']) {
                $result = $sunatResult;
                $result['source'] = 'sunat_ruc';
                // Transformar RUC completo a formato DNI
                $result['data'] = [
                    'dni' => $document,
                    'nombres' => extraerNombres($sunatResult['data']['razon_social'] ?? ''),
                    'apellido_paterno' => extraerApellidoPaterno($sunatResult['data']['razon_social'] ?? ''),
                    'apellido_materno' => extraerApellidoMaterno($sunatResult['data']['razon_social'] ?? ''),
                    'nombre_completo' => $sunatResult['data']['razon_social'] ?? '',
                ];
            }
        }
        
        // Si no funcionó, intentar consulta DNI directa en SUNAT
        if (!$result['success']) {
            $sunatDniResult = $sunat->consultarDni($document);
            if ($sunatDniResult['success']) {
                $result = $sunatDniResult;
                $result['source'] = 'sunat_dni';
                // Transformar a formato DNI
                $result['data'] = [
                    'dni' => $document,
                    'nombres' => extraerNombres($sunatDniResult['data']['nombre'] ?? ''),
                    'apellido_paterno' => extraerApellidoPaterno($sunatDniResult['data']['nombre'] ?? ''),
                    'apellido_materno' => extraerApellidoMaterno($sunatDniResult['data']['nombre'] ?? ''),
                    'nombre_completo' => $sunatDniResult['data']['nombre'] ?? '',
                ];
            }
        }
        
        // Último recurso: eldni.com (RENIEC) - ya viene en formato correcto
        if (!$result['success']) {
            $eldniResult = $eldni->consultarDni($document);
            if ($eldniResult['success']) {
                $result = $eldniResult;
                $result['source'] = 'reniec';
            }
        }
    }

    if (!$result['success']) {
        http_response_code(404);
    }

    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error interno del servidor.',
        'detail' => $e->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
