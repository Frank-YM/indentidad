# SUNAT Consulta API

API gratuita para consultar **RUC** y **DNI** usando scraping del portal oficial de SUNAT.

> ⚠️ **Nota:** Esta API usa scraping del portal e-consultaruc.sunat.gob.pe. SUNAT puede bloquear IPs si se hacen demasiadas consultas. Úsala responsablemente.

## Instalación

```bash
composer install
```

## Ejecutar

```bash
php -S 0.0.0.0:8050 -t public
```

## Endpoints

```
GET /?ruc=20604567891
GET /?dni=12345678
GET /ruc/20604567891
GET /dni/12345678
GET /              # Info de la API
```

## Respuesta RUC

```json
{
  "success": true,
  "data": {
    "ruc": "20604567891",
    "razon_social": "TOTAL SERVICES TALARA E.I.R.L.",
    "tipo_contribuyente": "EMPRESA INDIVIDUAL DE RESP. LTDA",
    "nombre_comercial": "TST RENTING",
    "fecha_inscripcion": "15/04/2019",
    "fecha_inicio": "15/04/2019",
    "estado": "ACTIVO",
    "condicion": "HABIDO",
    "domicilio_fiscal": "CAL.LEONCIO PRADO NRO. SN CERCADO PIURA - TALARA - LA BREA",
    "sistema_emision": "MANUAL/COMPUTARIZADO",
    "emisor_desde": "03/05/2019"
  }
}
```

## Rate Limiting

- Máximo **30 consultas por minuto** por IP
- Si excedes, recibirás HTTP 429

## Integración con Ferretería IA

En `.env` de Ferretería IA, cambiar:
```
SUNAT_TOKEN=gratis  (o cualquier valor - la API local es gratuita)
SUNAT_API_URL=http://localhost:8050
```

En `JsonPeService.php`, cambiar el base URL a la API local.
