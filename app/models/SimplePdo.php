<?php
// Clase SimplePdo: encapsula la conexión y operaciones básicas con la BD
// Implementa el patrón Singleton para reutilizar una única conexión PDO
class SimplePdo
{
    // Propiedad que almacena el objeto PDO de conexión activa
    private PDO $pdo;

    // Propiedad estática que guarda la única instancia de la clase (patrón Singleton)
    private static ?SimplePdo $instance = null;

    // Constructor privado: solo se puede llamar desde dentro de la clase
    // Recibe el array de configuración y crea la conexión PDO
    private function __construct(array $config)
    {
        // Construir el DSN (Data Source Name) con host, nombre de BD y charset
        $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";

        // Crear la conexión PDO con opciones de configuración
        $this->pdo = new PDO($dsn, $config['username'], $config['password'], [
            // Lanzar excepciones en caso de error SQL en lugar de retornar false
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Retornar resultados como arrays asociativos por defecto
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Usar prepared statements nativos del driver (más seguro)
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    // Método estático público que devuelve siempre la misma instancia (Singleton)
    // Si no existe instancia previa, la crea; si ya existe, la reutiliza
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            // Cargar configuración desde el archivo database.php
            $config = require __DIR__ . '/../config/database.php';
            // Crear la única instancia llamando al constructor privado
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    // Obtener todos los registros de una tabla
    // $table: nombre de la tabla a consultar
    // Retorna array de filas como arrays asociativos
    public function findAll(string $table): array
    {
        // Ejecutar SELECT * directo (sin parámetros de usuario, no necesita prepared statement)
        return $this->pdo->query("SELECT * FROM `$table`")->fetchAll();
    }

    // Obtener un único registro por su clave primaria id
    // Retorna el array con los datos o false si no existe
    public function findById(string $table, int $id): array|false
    {
        // Preparar la consulta con placeholder :id para evitar SQL injection
        $stmt = $this->pdo->prepare("SELECT * FROM `$table` WHERE id = :id");
        // Ejecutar vinculando el valor real al placeholder
        $stmt->execute([':id' => $id]);
        // fetch() retorna una fila o false si no hay resultado
        return $stmt->fetch();
    }

    // Insertar un nuevo registro en la tabla
    // $data: array asociativo [columna => valor]
    // Retorna el id autogenerado del nuevo registro
    public function insert(string $table, array $data): int
    {
        // Extraer nombres de columnas del array y unirlos con comas
        $columns      = implode(', ', array_keys($data));
        // Crear los placeholders :columna para cada campo
        $placeholders = ':' . implode(', :', array_keys($data));
        // Construir y preparar la sentencia INSERT completa
        $stmt = $this->pdo->prepare("INSERT INTO `$table` ($columns) VALUES ($placeholders)");
        // Ejecutar con los valores reales del array $data
        $stmt->execute($data);
        // Retornar el id generado por AUTO_INCREMENT
        return (int) $this->pdo->lastInsertId();
    }

    // Ejecutar cualquier consulta SELECT personalizada con parámetros
    // Útil para consultas complejas con JOINs, WHEREs múltiples, etc.
    public function query(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
