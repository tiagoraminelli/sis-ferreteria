<?php
require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$can_manage_products = true;
$all_products_list = $pdo->query("SELECT id, nombre, precio, precio_costo, margen_ganancia, stock FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualización Masiva - <?php echo APP_NAME; ?></title>

    <script src="assets/js/tailwindcss.js"></script>
    <link href="assets/css/fontawesome.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
</head>

<body class="bg-gray-100 flex flex-col min-h-screen pb-10">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="max-w-5xl mx-auto px-4 py-6 w-full flex-1">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 bg-white p-4 rounded-lg shadow-sm border border-gray-200 gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-800">
                    <i class="fas fa-layer-group mr-2 text-orange-600"></i>Actualización Masiva de Precios y Stock
                </h1>
                <p class="text-sm text-gray-500">Seleccioná uno o más productos y aplicá ajustes por lote.</p>
            </div>
            <a href="products.php" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
                <i class="fas fa-arrow-left mr-1"></i> Volver al Catálogo
            </a>
        </div>

        <div class="bg-white rounded-xl shadow border border-gray-200 p-6">
            <form action="api/bulk_update_prices.php" method="POST" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <div>
                    <div class="flex justify-between items-center mb-2">
                        <label class="block text-sm font-bold text-gray-700">
                            <i class="fas fa-boxes mr-2 text-orange-500"></i>Seleccione los Productos
                        </label>
                        <button type="button" id="selectAllProducts" class="text-xs font-semibold text-orange-600 hover:underline">
                            Seleccionar todos
                        </button>
                    </div>
                    <select id="bulk_product_select" name="product_ids[]" multiple="multiple" class="w-full" required>
                        <?php foreach ($all_products_list as $tp): ?>
                            <option value="<?php echo $tp['id']; ?>">
                                <?php echo htmlspecialchars($tp['nombre']); ?> | Costo: $<?php echo number_format($tp['precio_costo'] ?? 0, 2); ?> | Venta: $<?php echo number_format($tp['precio'], 2); ?> | Stock: <?php echo number_format($tp['stock'] ?? 0, 2); ?> | Margen: <?php echo number_format($tp['margen_ganancia'] ?? 0, 2); ?>%
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-xs text-gray-500 mt-2">
                        Productos seleccionados: <strong id="selectedCount">0</strong>
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="border border-orange-200 bg-orange-50 rounded-lg p-4">
                        <h2 class="font-bold text-orange-900 mb-3">
                            <i class="fas fa-tag mr-2"></i>AJUSTE DE PRECIOS
                        </h2>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-1">Tipo de Ajuste</label>
                                <select name="price_mode" class="w-full border-gray-300 rounded-lg p-2.5 bg-white border">
                                    <option value="">-- Sin cambios --</option>
                                    <option value="percentage">Ajuste porcentual desde el precio</option>
                                    <option value="replace">Reemplazar precio venta</option>
                                    <option value="replace_cost">Reemplazar costo</option>
                                    <option value="margin">Calcular desde costo + margen</option>
                                    <option value="set_margin">Actualizar margen %</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-1">Valor</label>
                                <input type="number" name="price_value" step="0.01" class="w-full border-gray-300 rounded-lg p-2.5 bg-white border" placeholder="Ej: 10, -5">
                                <p class="text-xs text-gray-500 mt-1">Positivo para aumentar, negativo para disminuir</p>
                            </div>
                        </div>
                    </div>

                    <div class="border border-blue-200 bg-blue-50 rounded-lg p-4">
                        <h2 class="font-bold text-blue-900 mb-3">
                            <i class="fas fa-cubes mr-2"></i>AJUSTE DE STOCK
                        </h2>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-1">Tipo de Ajuste</label>
                                <select name="stock_mode" class="w-full border-gray-300 rounded-lg p-2.5 bg-white border">
                                    <option value="">-- Sin cambios --</option>
                                    <option value="replace">Reemplazar stock</option>
                                    <option value="add">Agregar cantidad</option>
                                    <option value="subtract">Restar cantidad</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-1">Valor</label>
                                <input type="number" name="stock_value" step="0.01" class="w-full border-gray-300 rounded-lg p-2.5 bg-white border" placeholder="Ej: 10, -5">
                                <p class="text-xs text-gray-500 mt-1">Usar positivo para aumentar</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="products.php" class="px-5 py-2.5 text-gray-600 font-medium hover:bg-gray-100 rounded-lg border border-gray-300">
                        Cancelar
                    </a>
                    <button type="submit" class="bg-orange-600 text-white px-8 py-2.5 rounded-lg font-bold hover:bg-orange-700 shadow">
                        <i class="fas fa-save mr-2"></i>Actualizar Seleccionados
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            $('#bulk_product_select').select2({
                placeholder: "Buscar productos por nombre...",
                closeOnSelect: false,
                allowClear: true,
                width: '100%'
            });

            $('#bulk_product_select').on('change', function() {
                const count = $(this).val()?.length || 0;
                $('#selectedCount').text(count);
            });

            $('#selectAllProducts').on('click', function() {
                const allValues = $('#bulk_product_select option').map(function() {
                    return $(this).val();
                }).get();
                $('#bulk_product_select').val(allValues).trigger('change');
            });
        });
    </script>
</body>

</html>
