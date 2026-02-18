<?php
// Cargar la clase SimplePdo para poder usar la conexión a BD
require_once __DIR__ . '/../models/SimplePdo.php';

// Controlador que gestiona las operaciones CRUD sobre la tabla productos
class ProductosController
{
    // Instancia de SimplePdo para interactuar con la BD
    private SimplePdo $db;

    // Nombre de la tabla sobre la que opera este controlador
    private string $tabla = 'productos';

    // Constructor: obtiene la instancia Singleton de SimplePdo
    public function __construct()
    {
        $this->db = SimplePdo::getInstance();
    }

    // GET /productos
    // Retorna todos los productos de la tabla en formato JSON
    public function index(): void
    {
        // Obtener todos los registros de la tabla productos
        $productos = $this->db->findAll($this->tabla);

        // Responder con JSON incluyendo flag de éxito, total y array de datos
        Flight::json([
            'success' => true,
            'total'   => count($productos), // Número total de productos encontrados
            'data'    => $productos          // Array con todos los productos
        ]);
    }

    // GET /productos/@id
    // Retorna un producto concreto por su ID o error 404 si no existe
    public function show(int $id): void
    {
        // Buscar el producto por su id en la BD
        $producto = $this->db->findById($this->tabla, $id);

        // Si findById retornó false, el producto no existe → responder 404
        if (!$producto) {
            Flight::json([
                'success' => false,
                'error'   => "Producto con id=$id no encontrado"
            ], 404); // Segundo parámetro es el código HTTP de respuesta
            return;  // Detener ejecución tras enviar la respuesta de error
        }

        // Producto encontrado → responder con sus datos
        Flight::json(['success' => true, 'data' => $producto]);
    }

    // POST /productos
    // Crea un nuevo producto con los datos recibidos en el body de la petición
    public function store(): void
    {
        // Leer los datos enviados en el body (application/x-www-form-urlencoded)
        $body = Flight::request()->data->getData();

        // Validar que los campos obligatorios estén presentes y no vacíos
        foreach (['nombre', 'precio'] as $campo) {
            if (empty($body[$campo])) {
                // Si falta un campo obligatorio → responder 422 Unprocessable Entity
                Flight::json([
                    'success' => false,
                    'error'   => "El campo '$campo' es obligatorio"
                ], 422);
                return; // Detener ejecución sin insertar nada
            }
        }

        // Construir array con los datos saneados y tipados correctamente
        $data = [
            // htmlspecialchars previene XSS convirtiendo caracteres especiales a entidades HTML
            'nombre'      => htmlspecialchars($body['nombre']),
            'descripcion' => $body['descripcion'] ?? '',            // Opcional, vacío por defecto
            'precio'      => (float) $body['precio'],               // Convertir a decimal
            'categoria'   => $body['categoria'] ?? 'Sin categoría', // Opcional con valor por defecto
            'stock'       => (int) ($body['stock'] ?? 0),           // Opcional, 0 por defecto
        ];

        // Insertar en BD y obtener el id del nuevo registro
        $id = $this->db->insert($this->tabla, $data);

        // Recuperar el registro completo recién creado (incluye creado_en generado por MySQL)
        // Responder con 201 Created y los datos del nuevo producto
        Flight::json(['success' => true, 'data' => $this->db->findById($this->tabla, $id)], 201);
    }
}
