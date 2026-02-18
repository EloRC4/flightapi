<?php
// Cargar SimplePdo para poder almacenar los datos importados en la BD
require_once __DIR__ . '/../models/SimplePdo.php';

// Controlador que recupera productos de la API pública DummyJSON
// y los almacena en nuestra BD local tras un proceso de mapeo y transformación
class DummyJsonController
{
    // Instancia de SimplePdo para insertar datos en la BD
    private SimplePdo $db;

    public function __construct()
    {
        $this->db = SimplePdo::getInstance();
    }

    // GET /sync/dummyjson
    // Llama a la API DummyJSON, mapea los campos y guarda los productos en la BD
    public function syncProductos(): void
    {
        // URL de la API externa con límite de 5 productos para no saturar la BD
        $url = 'https://dummyjson.com/products?limit=5';

        // Inicializar sesión cURL para hacer la petición HTTP GET
        $ch = curl_init($url);

        // Configurar opciones de cURL
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, // Retornar respuesta como string en lugar de imprimirla
            CURLOPT_TIMEOUT        => 10,   // Timeout máximo de 10 segundos para la petición
        ]);

        // Ejecutar la petición y guardar la respuesta
        $response = curl_exec($ch);

        // Obtener el código HTTP de la respuesta (200, 404, 500, etc.)
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // Cerrar la sesión cURL y liberar recursos
        curl_close($ch);

        // Si la API externa falló o no respondió → retornar error 502 Bad Gateway
        if ($httpCode !== 200 || !$response) {
            Flight::json(['success' => false, 'error' => 'Error al contactar DummyJSON'], 502);
            return;
        }

        // Decodificar el JSON de respuesta y extraer el array 'products'
        // Si no existe la clave 'products', usar array vacío como valor por defecto
        $externos   = json_decode($response, true)['products'] ?? [];
        $insertados = []; // Array para acumular los productos que se vayan insertando

        // Iterar cada producto recibido de DummyJSON
        foreach ($externos as $item) {
            // PROCESO DE MAPEO: transformar campos externos a nuestro esquema de BD
            // title       (DummyJSON) → nombre      (nuestra BD)
            // description (DummyJSON) → descripcion (nuestra BD)
            // price       (DummyJSON) → precio      (nuestra BD, con 10% de descuento aplicado)
            // category    (DummyJSON) → categoria   (nuestra BD, con primera letra en mayúscula)
            // stock       (DummyJSON) → stock       (nuestra BD, mismo valor)
            $data = [
                'nombre'      => $item['title'],
                'descripcion' => $item['description'],
                'precio'      => round($item['price'] * 0.90, 2), // Aplicar 10% de descuento
                'categoria'   => ucfirst($item['category']),       // Capitalizar primera letra
                'stock'       => $item['stock'],
            ];

            // Insertar el producto mapeado en nuestra BD y obtener su nuevo id
            $id = $this->db->insert('productos', $data);

            // Añadir el producto insertado al array de respuesta con su id asignado
            $insertados[] = array_merge(['id' => $id], $data);
        }

        // Responder con 201 Created, resumen y detalle de todos los productos importados
        Flight::json([
            'success'         => true,
            'mensaje'         => 'Productos importados con 10% de descuento aplicado',
            'total_insertado' => count($insertados), // Cuántos productos se insertaron
            'data'            => $insertados          // Detalle de cada producto insertado
        ], 201);
    }
}
