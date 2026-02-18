<?php
// Cargar SimplePdo para recuperar productos de la BD y enriquecerlos con datos externos
require_once __DIR__ . '/../models/SimplePdo.php';

// Controlador que implementa un servicio de conversión de divisas
// usando la API pública open.er-api.com (sin necesidad de clave API)
class PublicApiController
{
    // Instancia de SimplePdo para leer productos de la BD
    private SimplePdo $db;

    public function __construct()
    {
        $this->db = SimplePdo::getInstance();
    }

    // GET /servicios/tipo-cambio
    // Obtiene la tasa de cambio USD→EUR en tiempo real y convierte los precios de la BD
    public function tipoCambio(): void
    {
        // URL de la API pública de tasas de cambio (gratuita, sin registro ni API key)
        $url = 'https://open.er-api.com/v6/latest/USD';

        // Configurar y ejecutar petición cURL a la API de tipo de cambio
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, // Capturar respuesta en variable
            CURLOPT_TIMEOUT        => 10,   // Máximo 10 segundos de espera
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); // Código HTTP de respuesta
        curl_close($ch);

        // Si la API externa no responde correctamente → error 502
        if ($httpCode !== 200) {
            Flight::json(['success' => false, 'error' => 'Error al obtener tipo de cambio'], 502);
            return;
        }

        // Decodificar respuesta JSON de la API de tasas de cambio
        $tasas = json_decode($response, true);

        // Extraer la tasa EUR del array de tasas (0.92 como fallback si no está disponible)
        $eurRate = $tasas['rates']['EUR'] ?? 0.92;

        // Recuperar todos los productos almacenados en nuestra BD
        $productos = $this->db->findAll('productos');

        // Transformar cada producto añadiendo el precio convertido a EUR
        // array_map aplica la función anónima a cada elemento del array
        $resultado = array_map(function($p) use ($eurRate) {
            return [
                'id'           => $p['id'],
                'nombre'       => $p['nombre'],
                'precio_usd'   => (float) $p['precio'],                    // Precio original en USD
                'precio_eur'   => round($p['precio'] * $eurRate, 2),       // Precio convertido a EUR
                'tasa_usd_eur' => $eurRate,                                 // Tasa aplicada
            ];
        }, $productos);

        // Responder con los precios convertidos y metadatos de la tasa usada
        Flight::json([
            'success'         => true,
            'fuente_tasa'     => 'open.er-api.com',                        // Fuente de la tasa
            'fecha_tasa'      => $tasas['time_last_update_utc'] ?? 'N/A',  // Fecha de actualización
            'total_productos' => count($resultado),                         // Número de productos
            'data'            => $resultado                                 // Productos con precios en EUR
        ]);
    }
}
