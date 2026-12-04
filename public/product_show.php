<?php

/**
 * Vista de detalle de producto
 */
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: products.php');
    exit;
}

$is_admin = true;
$can_manage_products = true;

require_once __DIR__ . '/../app/Controllers/ProductController.php';

$message = $message ?? '';

// Intentar consulta enriquecida con marcas y proveedores; caer a consulta base si alguna tabla no existe
$product = false;
try {
    $stmt = $pdo->prepare("
        SELECT p.*,
               c.nombre AS categoria,
               u.abreviatura AS unidad_abrev,
               u.nombre AS unidad_nombre,
               m.nombre AS marca,
               pr.nombre AS proveedor
        FROM productos p
        LEFT JOIN categorias c ON p.categoria_id = c.id
        LEFT JOIN unidades_medida u ON p.unidad_medida_id = u.id
        LEFT JOIN marcas m ON p.marca_id = m.id
        LEFT JOIN proveedores pr ON p.proveedor_id = pr.id
        WHERE p.id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $product = $stmt->fetch();
} catch (Throwable $e) {
    $stmt = $pdo->prepare("
        SELECT p.*,
               c.nombre AS categoria,
               u.abreviatura AS unidad_abrev,
               u.nombre AS unidad_nombre,
               NULL AS marca,
               NULL AS proveedor
        FROM productos p
        LEFT JOIN categorias c ON p.categoria_id = c.id
        LEFT JOIN unidades_medida u ON p.unidad_medida_id = u.id
        WHERE p.id = :id
        LIMIT 1
    ");
    $stmt->execute(['id' => $id]);
    $product = $stmt->fetch();
}

if (!$product) {
    header('Location: products.php');
    exit;
}

$unidadLabel = $product['unidad_abrev'] ?: ($product['unidad_nombre'] ?: ($product['unidad_medida'] ?? 'u'));
$isDeleted = !empty($product['deleted_at']);
$isActive = isset($product['activo']) ? ((int) $product['activo'] === 1) : true;
$stockMin = (float) ($product['stock_minimo'] ?? 0);
$stockActual = (float) ($product['stock'] ?? 0);
$lowStock = $stockActual <= $stockMin;
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['nombre']); ?> - <?php echo APP_NAME; ?></title>

    <script src="assets/js/tailwindcss.js"></script>
    <link href="assets/css/fontawesome.min.css" rel="stylesheet">
</head>

<body class="bg-gray-100 flex flex-col min-h-screen pb-10">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="max-w-5xl mx-auto px-4 py-6 w-full flex-1">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200 gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-box-open mr-2 text-blue-600"></i><?php echo htmlspecialchars($product['nombre']); ?>
                    </h1>
                    <?php if ($isDeleted): ?>
                        <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-red-100 text-red-700">Eliminado</span>
                    <?php elseif (!$isActive): ?>
                        <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-yellow-100 text-yellow-800">Inactivo</span>
                    <?php else: ?>
                        <span class="text-xs px-2.5 py-0.5 rounded-full font-bold bg-green-100 text-green-700">Activo</span>
                    <?php endif; ?>
                </div>
                <p class="text-xs font-mono text-gray-500 mt-1">
                    ID #<?php echo (int) $product['id']; ?>
                    · Código: <strong><?php echo htmlspecialchars($product['codigo_barra'] ?: 'Sin código'); ?></strong>
                    <?php if (!empty($product['modelo'])): ?>
                        · Modelo: <strong><?php echo htmlspecialchars($product['modelo']); ?></strong>
                    <?php endif; ?>
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <a href="products.php" class="px-3.5 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
                    <i class="fas fa-arrow-left mr-1"></i> Catálogo
                </a>
                <button type="button" onclick="window.print()" class="px-3.5 py-2 text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 rounded-lg border border-gray-300">
                    <i class="fas fa-print mr-1"></i> Imprimir
                </button>
                <?php if ($can_manage_products && !$isDeleted): ?>
                    <a href="product_edit.php?id=<?php echo (int) $product['id']; ?>" class="px-4 py-2 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm">
                        <i class="fas fa-edit mr-1"></i> Editar
                    </a>
                    <form method="POST" action="" class="inline" onsubmit="return confirm('¿Eliminar este producto?');">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="id" value="<?php echo (int) $product['id']; ?>">
                        <button type="submit" name="delete_product" class="px-3.5 py-2 text-sm font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm">
                            <i class="fas fa-trash mr-1"></i> Eliminar
                        </button>
                    </form>
                <?php elseif ($is_admin && $isDeleted): ?>
                    <form method="POST" action="" class="inline">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="id" value="<?php echo (int) $product['id']; ?>">
                        <button type="submit" name="restore_product" class="px-4 py-2 text-sm font-bold text-white bg-green-600 hover:bg-green-700 rounded-lg shadow-sm">
                            <i class="fas fa-undo mr-1"></i> Restaurar
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <?php echo $message; ?>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Detalle técnico y clasificación -->
            <div class="lg:col-span-2 space-y-6">
                <div class="bg-white rounded-xl shadow border border-gray-200 p-6 space-y-4">
                    <h2 class="text-sm font-bold uppercase text-gray-500 border-b pb-2">Información General</h2>

                    <div>
                        <span class="block text-xs text-gray-400 uppercase font-semibold">Descripción</span>
                        <p class="text-gray-800 mt-1 leading-relaxed">
                            <?php echo nl2br(htmlspecialchars($product['descripcion'] ?: 'Sin descripción')); ?>
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-gray-100">
                        <div>
                            <span class="block text-xs text-gray-400 uppercase font-semibold">Categoría</span>
                            <span class="inline-block mt-1 text-sm bg-gray-100 px-3 py-1 rounded text-gray-700 font-medium">
                                <?php echo htmlspecialchars($product['categoria'] ?? 'Sin categoría'); ?>
                            </span>
                        </div>
                        <div>
                            <span class="block text-xs text-gray-400 uppercase font-semibold">Marca</span>
                            <span class="inline-block mt-1 text-sm bg-gray-100 px-3 py-1 rounded text-gray-700 font-medium">
                                <?php echo htmlspecialchars($product['marca'] ?: ($product['marca_id'] ? 'ID #' . $product['marca_id'] : 'Sin marca')); ?>
                            </span>
                        </div>
                        <div>
                            <span class="block text-xs text-gray-400 uppercase font-semibold">Proveedor</span>
                            <span class="inline-block mt-1 text-sm bg-gray-100 px-3 py-1 rounded text-gray-700 font-medium">
                                <?php echo htmlspecialchars($product['proveedor'] ?: ($product['proveedor_id'] ? 'ID #' . $product['proveedor_id'] : 'Sin proveedor')); ?>
                            </span>
                        </div>
                        <div>
                            <span class="block text-xs text-gray-400 uppercase font-semibold">Ubicación en Depósito</span>
                            <span class="inline-block mt-1 text-sm bg-blue-50 text-blue-800 px-3 py-1 rounded font-medium">
                                <i class="fas fa-map-marker-alt mr-1"></i>
                                <?php echo htmlspecialchars($product['ubicacion_deposito'] ?: 'No asignada'); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow border border-gray-200 p-6">
                    <h2 class="text-sm font-bold uppercase text-gray-500 border-b pb-2 mb-4">Registro y Auditoría</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                        <div>
                            <span class="block text-xs text-gray-400 uppercase">Creado</span>
                            <span class="font-mono text-gray-700"><?php echo htmlspecialchars($product['created_at'] ?? '-'); ?></span>
                        </div>
                        <div>
                            <span class="block text-xs text-gray-400 uppercase">Última actualización</span>
                            <span class="font-mono text-gray-700"><?php echo htmlspecialchars($product['updated_at'] ?? '-'); ?></span>
                        </div>
                        <div>
                            <span class="block text-xs text-gray-400 uppercase">Baja lógica</span>
                            <span class="font-mono <?php echo $isDeleted ? 'text-red-600 font-semibold' : 'text-gray-500'; ?>">
                                <?php echo htmlspecialchars($product['deleted_at'] ?? 'No eliminado'); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tarjeta lateral de precios y stock -->
            <div class="bg-white rounded-xl shadow border border-gray-200 p-6 space-y-4 h-fit">
                <h2 class="text-sm font-bold uppercase text-gray-500 border-b pb-2">Precios y Stock</h2>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="block text-xs text-gray-400 uppercase">Costo</span>
                        <span class="font-mono text-lg text-gray-700">$<?php echo number_format((float) ($product['precio_costo'] ?? 0), 2); ?></span>
                    </div>
                    <div>
                        <span class="block text-xs text-gray-400 uppercase">Margen</span>
                        <span class="font-mono text-lg text-gray-700"><?php echo number_format((float) ($product['margen_ganancia'] ?? 0), 2); ?>%</span>
                    </div>
                </div>

                <?php if (isset($product['iva']) && $product['iva'] !== null && $product['iva'] !== ''): ?>
                    <div>
                        <span class="block text-xs text-gray-400 uppercase">IVA</span>
                        <span class="font-mono text-sm text-gray-700"><?php echo number_format((float) $product['iva'], 2); ?>%</span>
                    </div>
                <?php endif; ?>

                <div class="pt-3 border-t">
                    <span class="block text-xs text-blue-600 font-bold uppercase">Precio de Venta</span>
                    <span class="font-mono text-3xl font-bold text-gray-900">
                        $<?php echo number_format((float) $product['precio'], 2); ?>
                    </span>
                </div>

                <div class="pt-3 border-t space-y-2">
                    <div class="flex items-baseline justify-between">
                        <span class="text-xs text-gray-400 uppercase font-semibold">Stock Actual</span>
                        <span class="text-xs font-mono text-gray-500">Mín: <?php echo round($stockMin, 3); ?></span>
                    </div>
                    <div class="flex items-baseline gap-2">
                        <span class="font-mono text-2xl font-bold <?php echo $lowStock ? 'text-red-600' : 'text-green-600'; ?>">
                            <?php echo round($stockActual, 3); ?>
                        </span>
                        <span class="text-sm text-gray-500"><?php echo htmlspecialchars($unidadLabel); ?></span>
                    </div>
                    <?php if ($lowStock): ?>
                        <p class="text-xs text-red-600 font-medium bg-red-50 px-2.5 py-1.5 rounded">
                            <i class="fas fa-exclamation-triangle mr-1"></i>Stock igual o por debajo del mínimo.
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
