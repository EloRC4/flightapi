<?php
// Cargar SimplePdo para obtener los datos de la BD a analizar
require_once __DIR__ . '/../models/SimplePdo.php';

// Controlador que calcula estadísticas descriptivas y correlacionales
// usando datos de la BD y la librería PHP-ML para regresión lineal
class EstadisticasController
{
    // Instancia de SimplePdo para leer datos de la BD
    private SimplePdo $db;

    public function __construct()
    {
        $this->db = SimplePdo::getInstance();
    }

    // GET /estadisticas
    // Calcula media, mediana, desviación típica, correlación de Pearson
    // y regresión lineal con PHP-ML sobre los datos de productos
    public function calcular(): void
    {
        // Obtener todos los productos de la BD
        $productos = $this->db->findAll('productos');

        // Necesitamos al menos 2 productos para calcular estadísticas significativas
        if (count($productos) < 2) {
            Flight::json(['success' => false, 'error' => 'Se necesitan al menos 2 productos'], 422);
            return;
        }

        // Extraer columna 'precio' de todos los productos y convertir a float
        $precios = array_map('floatval', array_column($productos, 'precio'));

        // Extraer columna 'stock' de todos los productos y convertir a float
        $stocks  = array_map('floatval', array_column($productos, 'stock'));

        // Número total de elementos (mismo para precios y stocks)
        $n = count($precios);

        // MEDIA ARITMÉTICA: suma de todos los valores dividida entre n
        $mediaPrecios = array_sum($precios) / $n;
        $mediaStocks  = array_sum($stocks)  / $n;

        // MEDIANA: valor central al ordenar los datos de menor a mayor
        $preciosOrdenados = $precios;
        sort($preciosOrdenados); // Ordenar de menor a mayor

        // Si n es par: promedio de los dos valores centrales
        // Si n es impar: valor central exacto
        $mediana = ($n % 2 === 0)
            ? ($preciosOrdenados[$n/2 - 1] + $preciosOrdenados[$n/2]) / 2
            : $preciosOrdenados[(int)($n/2)];

        // VARIANZA: promedio de las distancias al cuadrado respecto a la media
        // Mide la dispersión de los datos respecto a la media
        $varianza = array_sum(array_map(fn($p) => ($p - $mediaPrecios) ** 2, $precios)) / $n;

        // DESVIACIÓN TÍPICA: raíz cuadrada de la varianza
        // En las mismas unidades que los datos originales (más interpretable que la varianza)
        $desviacionTipica = sqrt($varianza);

        // CORRELACIÓN DE PEARSON entre precio y stock
        // Mide la relación lineal entre dos variables: rango [-1, 1]
        // r = [n·Σxy - Σx·Σy] / sqrt([n·Σx² - (Σx)²] · [n·Σy² - (Σy)²])
        $sumX  = array_sum($precios);                                                   // Σx
        $sumY  = array_sum($stocks);                                                    // Σy
        $sumXY = array_sum(array_map(fn($x, $y) => $x * $y, $precios, $stocks));       // Σxy
        $sumX2 = array_sum(array_map(fn($x) => $x ** 2, $precios));                    // Σx²
        $sumY2 = array_sum(array_map(fn($y) => $y ** 2, $stocks));                     // Σy²

        // Numerador de la fórmula de Pearson
        $num = ($n * $sumXY) - ($sumX * $sumY);

        // Denominador de la fórmula de Pearson
        $den = sqrt((($n * $sumX2) - $sumX ** 2) * (($n * $sumY2) - $sumY ** 2));

        // Calcular coeficiente r (evitar división por cero si todos los valores son iguales)
        $correlacion = ($den != 0) ? round($num / $den, 4) : 0;

        // Interpretar el valor de correlación en lenguaje natural
        $interpretacion = match(true) {
            $correlacion >= 0.8  => 'Correlación positiva muy fuerte',  // r ∈ [0.8, 1]
            $correlacion >= 0.5  => 'Correlación positiva moderada',    // r ∈ [0.5, 0.8)
            $correlacion >= 0.2  => 'Correlación positiva débil',       // r ∈ [0.2, 0.5)
            $correlacion <= -0.8 => 'Correlación negativa muy fuerte',  // r ∈ [-1, -0.8]
            $correlacion <= -0.5 => 'Correlación negativa moderada',    // r ∈ (-0.8, -0.5]
            $correlacion <= -0.2 => 'Correlación negativa débil',       // r ∈ (-0.5, -0.2]
            default              => 'Sin correlación significativa',     // r ∈ (-0.2, 0.2)
        };

        // REGRESIÓN LINEAL con PHP-ML (LeastSquares = Mínimos Cuadrados Ordinarios)
        // Entrena un modelo para predecir stock a partir del precio
        // Cada muestra es un array con una feature (precio)
        $samples = array_map(fn($p) => [$p], $precios);

        // Instanciar el regresor de Mínimos Cuadrados de PHP-ML
        $regresion = new \Phpml\Regression\LeastSquares();

        // Entrenar el modelo con los pares (precio, stock)
        $regresion->train($samples, $stocks);

        // Predecir el stock estimado para el precio medio de nuestra BD
        $stockEstimado = $regresion->predict([$mediaPrecios]);

        // Responder con todas las estadísticas calculadas
        Flight::json([
            'success'          => true,
            'datos_analizados' => $n, // Número de productos usados en el análisis

            // Estadísticas descriptivas de los precios
            'estadisticas_precios' => [
                'media'             => round($mediaPrecios, 2),    // Precio promedio
                'mediana'           => round($mediana, 2),          // Valor central
                'desviacion_tipica' => round($desviacionTipica, 2), // Dispersión respecto a media
                'varianza'          => round($varianza, 2),         // Dispersión al cuadrado
                'min'               => min($precios),               // Precio más bajo
                'max'               => max($precios),               // Precio más alto
                'rango'             => round(max($precios) - min($precios), 2), // Amplitud total
            ],

            // Estadísticas descriptivas del stock
            'estadisticas_stock' => [
                'media' => round($mediaStocks, 2), // Stock promedio
                'min'   => min($stocks),            // Stock mínimo
                'max'   => max($stocks),            // Stock máximo
            ],

            // Resultado de la correlación de Pearson entre precio y stock
            'correlacion_precio_stock' => [
                'pearson'        => $correlacion,     // Coeficiente r [-1, 1]
                'interpretacion' => $interpretacion,  // Descripción en lenguaje natural
            ],

            // Resultado de la regresión lineal con PHP-ML
            'regresion_lineal_phpml' => [
                'descripcion'          => 'Stock estimado para precio medio usando PHP-ML LeastSquares',
                'precio_medio_entrada' => round($mediaPrecios, 2), // Input al modelo
                'stock_estimado'       => round($stockEstimado, 2), // Predicción del modelo
            ],
        ]);
    }
}
