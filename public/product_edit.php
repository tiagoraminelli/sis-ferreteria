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

$categorias = $pdo->query("SELECT id, nombre FROM categorias ORDER BY nombre ASC")->fetchAll();
$unidades = $pdo->query("SELECT id, nombre, abreviatura FROM unidades_medida ORDER BY nombre ASC")->fetchAll();

$marcas = [];
try {
    $marcas = $pdo->query("SELECT id, nombre FROM marcas ORDER BY nombre ASC")->fetchAll();
} catch (Throwable $e) {
    $marcas = [];
}

$proveedores = [];
try {
    $proveedores = $pdo->query("SELECT id, nombre FROM proveedores ORDER BY nombre ASC")->fetchAll();
} catch (Throwable $e) {
    $proveedores = [];
}

$currentModelo = $_POST['modelo'] ?? ($product['modelo'] ?? '');
$currentCategoria = $_POST['categoria_id'] ?? ($product['categoria_id'] ?? '');
$currentMarca = $_POST['marca_id'] ?? ($product['marca_id'] ?? '');
$currentProveedor = $_POST['proveedor_id'] ?? ($product['proveedor_id'] ?? '');
$currentCosto = $_POST['precio_costo'] ?? ($product['precio_costo'] ?? '0.00');
$currentMargen = $_POST['margen_ganancia'] ?? ($product['margen_ganancia'] ?? '30.00');
$currentPrecio = $_POST['precio'] ?? ($product['precio'] ?? '');
$currentStock = $_POST['stock'] ?? ($product['stock'] ?? '0.000');
$currentStockMin = $_POST['stock_minimo'] ?? ($product['stock_minimo'] ?? '0.000');
$currentUnidad = $_POST['unidad_medida_id'] ?? ($product['unidad_medida_id'] ?? 1);
$currentUbicacion = $_POST['ubicacion_deposito'] ?? ($product['ubicacion_deposito'] ?? '');
$currentActivo = $_POST['activo'] ?? ($product['activo'] ?? 1);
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

    <div class="max-w-5xl mx-auto px-4 py-6 w-full flex-1">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200 gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-edit mr-2 text-blue-600"></i>Editar Producto #<?php echo (int) $product['id']; ?>
                </h1>
                <p class="text-sm text-gray-500"><?php echo htmlspecialchars($product['nombre']); ?></p>
            </div>
            <div class="flex gap-2">
                <a href="product_show.php?id=<?php echo (int) $product['id']; ?>" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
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
            <form method="POST" action="" id="productEditForm" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="id" value="<?php echo (int) $product['id']; ?>">

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Columna izquierda: Identificación y clasificación -->
                    <div class="space-y-4">
                        <h2 class="text-xs font-bold uppercase text-gray-500 border-b pb-2">Identificación y Clasificación</h2>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Nombre *</label>
                            <input type="text" name="nombre" id="prodNombre" required
                                value="<?php echo htmlspecialchars($_POST['nombre'] ?? $product['nombre']); ?>"
                                class="w-full border p-2 rounded focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Código Barras</label>
                                <input type="text" name="codigo_barra" id="prodCodigo" maxlength="50"
                                    value="<?php echo htmlspecialchars($_POST['codigo_barra'] ?? ($product['codigo_barra'] ?? '')); ?>"
                                    placeholder="Vacío = generar automático"
                                    class="w-full border p-2 rounded font-mono text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Modelo</label>
                                <input type="text" name="modelo" id="prodModelo" maxlength="100"
                                    value="<?php echo htmlspecialchars((string) $currentModelo); ?>"
                                    placeholder="Ej: 18V Brushless"
                                    class="w-full border p-2 rounded text-sm">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Descripción</label>
                            <textarea name="descripcion" id="prodDescripcion" rows="3"
                                class="w-full border p-2 rounded text-sm"><?php echo htmlspecialchars($_POST['descripcion'] ?? ($product['descripcion'] ?? '')); ?></textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Categoría *</label>
                                <select name="categoria_id" id="prodCategoria" required class="w-full border p-2 rounded text-sm bg-white">
                                    <?php foreach ($categorias as $c): ?>
                                        <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) $currentCategoria === (string) $c['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($c['nombre']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Marca</label>
                                <?php if (!empty($marcas)): ?>
                                    <select name="marca_id" id="prodMarca" class="w-full border p-2 rounded text-sm bg-white">
                                        <option value="">-- Sin marca --</option>
                                        <?php foreach ($marcas as $m): ?>
                                            <option value="<?php echo (int) $m['id']; ?>" <?php echo (string) $currentMarca === (string) $m['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($m['nombre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="number" name="marca_id" id="prodMarca"
                                        value="<?php echo htmlspecialchars((string) $currentMarca); ?>"
                                        placeholder="ID marca"
                                        class="w-full border p-2 rounded text-sm bg-white">
                                <?php endif; ?>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Proveedor</label>
                                <?php if (!empty($proveedores)): ?>
                                    <select name="proveedor_id" id="prodProveedor" class="w-full border p-2 rounded text-sm bg-white">
                                        <option value="">-- Sin proveedor --</option>
                                        <?php foreach ($proveedores as $prov): ?>
                                            <option value="<?php echo (int) $prov['id']; ?>" <?php echo (string) $currentProveedor === (string) $prov['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($prov['nombre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="number" name="proveedor_id" id="prodProveedor"
                                        value="<?php echo htmlspecialchars((string) $currentProveedor); ?>"
                                        placeholder="ID proveedor"
                                        class="w-full border p-2 rounded text-sm bg-white">
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Columna derecha: Precios, stock y depósito -->
                    <div class="space-y-4 bg-gray-50 p-4 rounded-lg border border-gray-200">
                        <h2 class="text-xs font-bold uppercase text-gray-500 border-b pb-2">Precios, Stock y Depósito</h2>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Costo</label>
                                <input type="number" step="0.01" name="precio_costo" id="prodCosto"
                                    value="<?php echo htmlspecialchars((string) $currentCosto); ?>"
                                    class="w-full border p-2 rounded bg-white" oninput="calcPrice()">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Margen %</label>
                                <input type="number" step="0.01" name="margen_ganancia" id="prodMargen"
                                    value="<?php echo htmlspecialchars((string) $currentMargen); ?>"
                                    class="w-full border p-2 rounded bg-white" oninput="calcPrice()">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-bold text-blue-600 uppercase">Precio Venta *</label>
                            <input type="number" step="0.01" name="precio" id="prodPrecio" required
                                value="<?php echo htmlspecialchars((string) $currentPrecio); ?>"
                                class="w-full border-2 border-blue-500 p-2 rounded text-lg font-bold bg-white">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Stock</label>
                                <input type="number" step="0.001" name="stock" id="prodStock"
                                    value="<?php echo htmlspecialchars((string) $currentStock); ?>"
                                    class="w-full border p-2 rounded bg-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Stock Mínimo</label>
                                <input type="number" step="0.001" name="stock_minimo" id="prodStockMin"
                                    value="<?php echo htmlspecialchars((string) $currentStockMin); ?>"
                                    class="w-full border p-2 rounded bg-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Unidad</label>
                                <select name="unidad_medida_id" id="prodUnidad" class="w-full border p-2 rounded text-sm bg-white">
                                    <?php foreach ($unidades as $u): ?>
                                        <option value="<?php echo (int) $u['id']; ?>" <?php echo (string) $currentUnidad === (string) $u['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($u['abreviatura'] ?? $u['nombre']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Ubicación Depósito</label>
                                <input type="text" name="ubicacion_deposito" id="prodUbicacion" maxlength="50"
                                    value="<?php echo htmlspecialchars((string) $currentUbicacion); ?>"
                                    placeholder="Ej: Pasillo 2 - Estante B"
                                    class="w-full border p-2 rounded text-sm bg-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Estado</label>
                                <select name="activo" id="prodActivo" class="w-full border p-2 rounded text-sm bg-white">
                                    <option value="1" <?php echo (string) $currentActivo === '1' ? 'selected' : ''; ?>>Activo</option>
                                    <option value="0" <?php echo (string) $currentActivo === '0' ? 'selected' : ''; ?>>Inactivo</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t pt-5">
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
