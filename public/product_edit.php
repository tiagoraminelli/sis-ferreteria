<?php

/**
 * Vista de edición de producto
 */
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?? filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: products.php');
    exit;
}

$is_admin = true;
$can_manage_products = true;

require_once __DIR__ . '/../app/Controllers/ProductController.php';

$message = $message ?? '';

if (isset($_GET['msg'])) {
    $productManager->processGetMessage($_GET['msg']);
    $message = $productManager->getMessage();
}

$stmt = $pdo->prepare("SELECT * FROM productos WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $id]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: products.php');
    exit;
}

$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
$unidades = $pdo->query("SELECT * FROM unidades_medida ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Producto - <?php echo APP_NAME; ?></title>

    <script src="assets/js/tailwindcss.js"></script>
    <link href="assets/css/fontawesome.min.css" rel="stylesheet">
</head>

<body class="bg-gray-100 flex flex-col min-h-screen pb-10">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="max-w-4xl mx-auto px-4 py-6 w-full flex-1">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200 gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-edit mr-2 text-blue-600"></i>Editar Producto #<?php echo $product['id']; ?>
                </h1>
                <p class="text-sm text-gray-500"><?php echo htmlspecialchars($product['nombre']); ?></p>
            </div>
            <div class="flex gap-2">
                <a href="product_show.php?id=<?php echo $product['id']; ?>" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
                    <i class="fas fa-eye mr-1"></i> Ver Detalle
                </a>
                <a href="products.php" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
                    <i class="fas fa-arrow-left mr-1"></i> Catálogo
                </a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <?php echo $message; ?>
        <?php endif; ?>

        <div class="bg-white rounded-xl shadow border border-gray-200 p-6">
            <form method="POST" action="" id="productEditForm">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="id" value="<?php echo $product['id']; ?>">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Nombre *</label>
                            <input type="text" name="nombre" id="prodNombre" required
                                value="<?php echo htmlspecialchars($product['nombre']); ?>"
                                class="w-full border p-2 rounded focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Código Barras</label>
                            <input type="text" name="codigo_barra" id="prodCodigo"
                                value="<?php echo htmlspecialchars($product['codigo_barra'] ?? ''); ?>"
                                class="w-full border p-2 rounded font-mono">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Descripción</label>
                            <textarea name="descripcion" id="prodDescripcion" rows="3"
                                class="w-full border p-2 rounded text-sm"><?php echo htmlspecialchars($product['descripcion'] ?? ''); ?></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Categoría *</label>
                            <select name="categoria_id" id="prodCategoria" required class="w-full border p-2 rounded">
                                <?php foreach ($categorias as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo $product['categoria_id'] == $c['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($c['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-4 bg-gray-50 p-4 rounded-lg">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Costo</label>
                                <input type="number" step="0.01" name="precio_costo" id="prodCosto"
                                    value="<?php echo htmlspecialchars((string) $product['precio_costo']); ?>"
                                    class="w-full border p-2 rounded bg-white" oninput="calcPrice()">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Margen %</label>
                                <input type="number" step="0.01" name="margen_ganancia" id="prodMargen"
                                    value="<?php echo htmlspecialchars((string) ($product['margen_ganancia'] ?? 30)); ?>"
                                    class="w-full border p-2 rounded bg-white" oninput="calcPrice()">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-bold text-blue-600 uppercase">Precio Venta *</label>
                            <input type="number" step="0.01" name="precio" id="prodPrecio" required
                                value="<?php echo htmlspecialchars((string) $product['precio']); ?>"
                                class="w-full border-2 border-blue-500 p-2 rounded text-lg font-bold bg-white">
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Stock</label>
                                <input type="number" step="0.01" name="stock" id="prodStock"
                                    value="<?php echo htmlspecialchars((string) $product['stock']); ?>"
                                    class="w-full border p-2 rounded bg-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Unidad</label>
                                <select name="unidad_medida_id" id="prodUnidad" class="w-full border p-2 rounded text-sm bg-white">
                                    <option value="">Unidad</option>
                                    <?php foreach ($unidades as $u): ?>
                                        <option value="<?php echo $u['id']; ?>" <?php echo ($product['unidad_medida_id'] ?? '') == $u['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($u['abreviatura']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-8 flex justify-end gap-3 border-t pt-5">
                    <a href="products.php" class="px-6 py-2 text-gray-500 font-medium hover:bg-gray-100 rounded-lg">
                        Cancelar
                    </a>
                    <button type="submit" name="update_product" class="bg-blue-600 text-white px-8 py-2 rounded-lg font-bold hover:bg-blue-700 shadow-lg">
                        Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function calcPrice() {
            const costo = parseFloat(document.getElementById('prodCosto').value) || 0;
            const margen = parseFloat(document.getElementById('prodMargen').value) || 0;
            if (costo > 0) {
                document.getElementById('prodPrecio').value = (costo * (1 + (margen / 100))).toFixed(2);
            }
        }
    </script>
</body>

</html>
