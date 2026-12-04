<?php
require_once __DIR__ . '/../app/bootstrap.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: products.php');
    exit;
}

$can_manage_products = true;

$stmt = $pdo->prepare("
    SELECT p.*, c.nombre AS categoria, u.abreviatura AS unidad
    FROM productos p
    LEFT JOIN categorias c ON p.categoria_id = c.id
    LEFT JOIN unidades_medida u ON p.unidad_medida_id = u.id
    WHERE p.id = :id
    LIMIT 1
");
$stmt->execute(['id' => $id]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: products.php');
    exit;
}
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

    <div class="max-w-4xl mx-auto px-4 py-6 w-full flex-1">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200 gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-box-open mr-2 text-blue-600"></i><?php echo htmlspecialchars($product['nombre']); ?>
                </h1>
                <p class="text-xs font-mono text-gray-500 mt-1">
                    ID #<?php echo $product['id']; ?> · Código: <?php echo htmlspecialchars($product['codigo_barra'] ?: 'Sin código'); ?>
                </p>
            </div>
            <div class="flex gap-2">
                <a href="products.php" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
                    <i class="fas fa-arrow-left mr-1"></i> Volver
                </a>
                <?php if ($can_manage_products && empty($product['deleted_at'])): ?>
                    <a href="product_edit.php?id=<?php echo $product['id']; ?>" class="px-4 py-2 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm">
                        <i class="fas fa-edit mr-1"></i> Editar
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="md:col-span-2 bg-white rounded-xl shadow border border-gray-200 p-6 space-y-4">
                <h2 class="text-sm font-bold uppercase text-gray-500 border-b pb-2">Información General</h2>

                <div>
                    <span class="block text-xs text-gray-400 uppercase">Descripción</span>
                    <p class="text-gray-800 mt-1"><?php echo nl2br(htmlspecialchars($product['descripcion'] ?: 'Sin descripción')); ?></p>
                </div>

                <div class="grid grid-cols-2 gap-4 pt-2">
                    <div>
                        <span class="block text-xs text-gray-400 uppercase">Categoría</span>
                        <span class="inline-block mt-1 text-sm bg-gray-100 px-3 py-1 rounded text-gray-700">
                            <?php echo htmlspecialchars($product['categoria'] ?? 'Sin categoría'); ?>
                        </span>
                    </div>
                    <div>
                        <span class="block text-xs text-gray-400 uppercase">Estado</span>
                        <span class="inline-block mt-1 text-sm px-3 py-1 rounded font-semibold <?php echo !empty($product['deleted_at']) ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'; ?>">
                            <?php echo !empty($product['deleted_at']) ? 'Eliminado' : 'Activo'; ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow border border-gray-200 p-6 space-y-4">
                <h2 class="text-sm font-bold uppercase text-gray-500 border-b pb-2">Precios y Stock</h2>

                <div>
                    <span class="block text-xs text-gray-400 uppercase">Costo</span>
                    <span class="font-mono text-lg text-gray-700">$<?php echo number_format((float) $product['precio_costo'], 2); ?></span>
                </div>

                <div>
                    <span class="block text-xs text-gray-400 uppercase">Margen</span>
                    <span class="font-mono text-base text-gray-700"><?php echo number_format((float) $product['margen_ganancia'], 2); ?>%</span>
                </div>

                <div class="pt-2 border-t">
                    <span class="block text-xs text-blue-600 font-bold uppercase">Precio de Venta</span>
                    <span class="font-mono text-2xl font-bold text-gray-900">$<?php echo number_format((float) $product['precio'], 2); ?></span>
                </div>

                <div class="pt-2 border-t">
                    <span class="block text-xs text-gray-400 uppercase">Stock Actual</span>
                    <span class="font-mono text-xl font-bold <?php echo $product['stock'] <= ($product['stock_minimo'] ?? 0) ? 'text-red-600' : 'text-green-600'; ?>">
                        <?php echo round((float) $product['stock'], 2); ?>
                    </span>
                    <span class="text-sm text-gray-500 ml-1"><?php echo htmlspecialchars($product['unidad'] ?? 'u'); ?></span>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
