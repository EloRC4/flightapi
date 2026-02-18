<?php
// Cargar el autoloader de Composer para que PHP encuentre Flight y PHP-ML automáticamente
require_once __DIR__ . '/../vendor/autoload.php';

// Cargar manualmente los controladores (no usan namespaces, no los gestiona el autoloader)
require_once __DIR__ . '/../app/controllers/ProductosController.php';
require_once __DIR__ . '/../app/controllers/DummyJsonController.php';
require_once __DIR__ . '/../app/controllers/PublicApiController.php';
require_once __DIR__ . '/../app/controllers/EstadisticasController.php';

// Middleware que se ejecuta ANTES de que Flight procese cualquier ruta
// Añade cabeceras HTTP a todas las respuestas
Flight::before('start', function() {
    header('Content-Type: application/json; charset=utf-8'); // Indicar que respondemos JSON
    header('Access-Control-Allow-Origin: *');                 // Permitir peticiones desde cualquier origen (CORS)
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS'); // Métodos HTTP permitidos
    header('Access-Control-Allow-Headers: Content-Type');     // Cabeceras permitidas en peticiones
});

// ── APARTADO a) CRUD básico sobre la tabla productos ─────────────────────────

// GET /productos → devuelve todos los productos
Flight::route('GET /productos', function() {
    (new ProductosController())->index();
});

// GET /productos/@id → devuelve un producto por ID (@id captura el segmento de la URL)
Flight::route('GET /productos/@id', function($id) {
    // Validar que el ID sea un número entero positivo antes de consultar la BD
    if (!ctype_digit($id)) {
        Flight::json(['success' => false, 'error' => 'ID debe ser entero'], 400);
        return;
    }
    // Convertir a entero y pasar al controlador
    (new ProductosController())->show((int)$id);
});

// POST /productos → crea un nuevo producto con datos del body
Flight::route('POST /productos', function() {
    (new ProductosController())->store();
});

// ── APARTADO b) Sincronización con API externa DummyJSON ─────────────────────

// GET /sync/dummyjson → importa productos de DummyJSON, los mapea y guarda en BD
Flight::route('GET /sync/dummyjson', function() {
    (new DummyJsonController())->syncProductos();
});

// ── APARTADO c) Servicio con API pública de tipo de cambio ───────────────────

// GET /servicios/tipo-cambio → convierte precios de BD de USD a EUR en tiempo real
Flight::route('GET /servicios/tipo-cambio', function() {
    (new PublicApiController())->tipoCambio();
});

// ── APARTADO d) Estadísticas y Machine Learning con PHP-ML ──────────────────

// GET /estadisticas → calcula estadísticas descriptivas y correlación de Pearson
// y usa PHP-ML LeastSquares para regresión lineal sobre datos de la BD
Flight::route('GET /estadisticas', function() {
    (new EstadisticasController())->calcular();
});

// ── Ruta raíz: documentación de la API ──────────────────────────────────────

// GET / → devuelve un mapa de todos los endpoints disponibles como documentación
Flight::route('GET /', function() {
    Flight::json([
        'api'       => 'Flight PHP REST API',
        'version'   => '1.0',
        'endpoints' => [
            'GET  /productos'             => 'Todos los productos',
            'GET  /productos/{id}'        => 'Producto por ID (404 si no existe)',
            'POST /productos'             => 'Crear producto',
            'GET  /sync/dummyjson'        => 'Importar de DummyJSON a BD',
            'GET  /servicios/tipo-cambio' => 'Precios convertidos a EUR',
            'GET  /estadisticas'          => 'Estadísticas y correlación con PHP-ML',
        ]
    ]);
});

// Iniciar el framework Flight: procesa la petición HTTP actual y ejecuta la ruta coincidente
Flight::start();
