<?php

/**
 * Vista de actualización masiva: Costo, Margen (con cálculo automático de Venta) y Stock
 */
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = true;
$can_manage_products = true;

$feedbackMessage = '';
if (!empty($_GET['msg'])) {
    $feedbackMessage = '<div class="bg-green-100 text-green-800 border border-green-200 px-4 py-3 rounded-lg mb-4 text-sm font-medium">'
        . htmlspecialchars($_GET['msg']) . '</div>';
} elseif (!empty($_GET['error'])) {
    $feedbackMessage = '<div class="bg-red-100 text-red-800 border border-red-200 px-4 py-3 rounded-lg mb-4 text-sm font-medium">'
        . htmlspecialchars($_GET['error']) . '</div>';
}

$categorias = $pdo->query("SELECT id, nombre FROM categorias ORDER BY nombre ASC")->fetchAll();

$proveedores = [];
try {
    $proveedores = $pdo->query("SELECT id, nombre FROM proveedores ORDER BY nombre ASC")->fetchAll();
} catch (Throwable $e) {
    $proveedores = [];
}

$marcas = [];
$hasMarcas = false;
try {
    $marcas = $pdo->query("SELECT id, nombre FROM marcas ORDER BY nombre ASC")->fetchAll();
    $hasMarcas = true;
} catch (Throwable $e) {
    $marcas = [];
    $hasMarcas = false;
}

$selectMarcaCol = $hasMarcas ? 'p.marca_id' : 'NULL AS marca_id';

$all_products_list = $pdo->query("
    SELECT p.id, p.nombre, p.categoria_id, p.proveedor_id, {$selectMarcaCol},
           p.codigo_barra, p.precio, p.precio_costo, p.margen_ganancia, p.stock
    FROM productos p
    WHERE p.deleted_at IS NULL
    ORDER BY p.nombre ASC
")->fetchAll();

// Conteos de coincidencias (N°) por categoría, proveedor, marca y producto
$catCounts = [];
$provCounts = [];
$marcaCounts = [];
$prodNameCounts = [];

foreach ($all_products_list as $prod) {
    $cId = (string) ($prod['categoria_id'] ?? '');
    if ($cId !== '') {
        $catCounts[$cId] = ($catCounts[$cId] ?? 0) + 1;
    }

    $pId = (string) ($prod['proveedor_id'] ?? '');
    if ($pId !== '') {
        $provCounts[$pId] = ($provCounts[$pId] ?? 0) + 1;
    }

    $mId = (string) ($prod['marca_id'] ?? '');
    if ($mId !== '') {
        $marcaCounts[$mId] = ($marcaCounts[$mId] ?? 0) + 1;
    }

    $normName = mb_strtolower(trim((string) $prod['nombre']), 'UTF-8');
    $prodNameCounts[$normName] = ($prodNameCounts[$normName] ?? 0) + 1;
}

$totalProductsCount = count($all_products_list);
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
                    <i class="fas fa-layer-group mr-2 text-orange-600"></i>Actualización Masiva (Costo, Margen y Stock)
                </h1>
                <p class="text-sm text-gray-500">El precio de venta siempre se calcula automáticamente desde costo y margen sobre <?php echo $totalProductsCount; ?> productos activos.</p>
            </div>
            <a href="products.php" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-300">
                <i class="fas fa-arrow-left mr-1"></i> Volver al Catálogo
            </a>
        </div>

        <?php if ($feedbackMessage !== ''): ?>
            <?php echo $feedbackMessage; ?>
        <?php endif; ?>

        <div class="bg-white rounded-xl shadow border border-gray-200 p-6">
            <form action="api/bulk_update_prices.php" method="POST" id="bulkUpdateForm" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <!-- Selección y filtros de productos -->
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="block text-sm font-bold text-gray-700">
                            <i class="fas fa-boxes mr-2 text-orange-500"></i>Productos a actualizar
                        </label>
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" id="selectAllProducts" class="text-xs font-bold text-blue-600 hover:underline">
                                Seleccionar todos (<?php echo $totalProductsCount; ?>)
                            </button>
                            <button type="button" id="selectVisibleProducts" class="text-xs font-semibold text-orange-600 hover:underline">
                                Seleccionar filtrados
                            </button>
                            <button type="button" id="clearSelectedProducts" class="text-xs font-semibold text-gray-500 hover:underline">
                                Limpiar selección
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-gray-50 p-3 rounded-lg border border-gray-200">
                        <div>
                            <label for="filterCategoria" class="block text-xs font-bold text-gray-500 uppercase mb-1">Categoría</label>
                            <select id="filterCategoria" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                                <option value="">Todas las categorías (<?php echo $totalProductsCount; ?>)</option>
                                <?php foreach ($categorias as $cat): ?>
                                    <?php $cCount = $catCounts[(string) $cat['id']] ?? 0; ?>
                                    <option value="<?php echo (int) $cat['id']; ?>">
                                        <?php echo htmlspecialchars($cat['nombre']); ?> (<?php echo $cCount; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="filterProveedor" class="block text-xs font-bold text-gray-500 uppercase mb-1">Proveedor</label>
                            <select id="filterProveedor" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                                <option value="">Todos los proveedores (<?php echo $totalProductsCount; ?>)</option>
                                <?php foreach ($proveedores as $prov): ?>
                                    <?php $pCount = $provCounts[(string) $prov['id']] ?? 0; ?>
                                    <option value="<?php echo (int) $prov['id']; ?>">
                                        <?php echo htmlspecialchars($prov['nombre']); ?> (<?php echo $pCount; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ($hasMarcas): ?>
                            <div>
                                <label for="filterMarca" class="block text-xs font-bold text-gray-500 uppercase mb-1">Marca</label>
                                <select id="filterMarca" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                                    <option value="">Todas las marcas (<?php echo $totalProductsCount; ?>)</option>
                                    <?php foreach ($marcas as $marca): ?>
                                        <?php $mCount = $marcaCounts[(string) $marca['id']] ?? 0; ?>
                                        <option value="<?php echo (int) $marca['id']; ?>">
                                            <?php echo htmlspecialchars($marca['nombre']); ?> (<?php echo $mCount; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>

                    <select id="bulk_product_select" name="product_ids[]" multiple="multiple" class="w-full" required>
                        <?php foreach ($all_products_list as $tp): ?>
                            <?php
                            $normName = mb_strtolower(trim((string) $tp['nombre']), 'UTF-8');
                            $matchCount = $prodNameCounts[$normName] ?? 1;
                            $margenVal = (float) ($tp['margen_ganancia'] ?? 30);
                            ?>
                            <option value="<?php echo (int) $tp['id']; ?>"
                                data-categoria="<?php echo htmlspecialchars((string) ($tp['categoria_id'] ?? '')); ?>"
                                data-proveedor="<?php echo htmlspecialchars((string) ($tp['proveedor_id'] ?? '')); ?>"
                                data-marca="<?php echo htmlspecialchars((string) ($tp['marca_id'] ?? '')); ?>"
                                data-costo="<?php echo (float) ($tp['precio_costo'] ?? 0); ?>"
                                data-venta="<?php echo (float) $tp['precio']; ?>"
                                data-margen="<?php echo $margenVal > 0 ? $margenVal : 30; ?>"
                                data-stock="<?php echo (float) ($tp['stock'] ?? 0); ?>">
                                <?php echo htmlspecialchars($tp['nombre']); ?> (<?php echo $matchCount; ?>)
                                <?php if (!empty($tp['codigo_barra'])): ?>
                                    [<?php echo htmlspecialchars($tp['codigo_barra']); ?>]
                                <?php endif; ?>
                                | Costo: $<?php echo number_format((float) ($tp['precio_costo'] ?? 0), 2); ?>
                                | Margen: <?php echo number_format($margenVal > 0 ? $margenVal : 30, 1); ?>%
                                | Venta: $<?php echo number_format((float) $tp['precio'], 2); ?>
                                | Stock: <?php echo number_format((float) ($tp['stock'] ?? 0), 2); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="flex flex-wrap justify-between items-center text-xs text-gray-500 pt-1 gap-2">
                        <span>Productos seleccionados: <strong id="selectedCount" class="text-gray-800">0</strong></span>
                        <span id="summaryText" class="text-orange-700 font-medium">Sin cambios configurados</span>
                    </div>
                </div>

                <!-- Costo y Margen (Venta calculada automáticamente) -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="border border-orange-200 bg-orange-50 rounded-lg p-4">
                        <h2 class="font-bold text-orange-900 mb-3">
                            <i class="fas fa-calculator mr-2"></i>COSTO Y MARGEN (VENTA CALCULADA)
                        </h2>
                        <div class="space-y-4">
                            <div>
                                <label for="price_mode" class="block text-sm font-bold text-gray-700 mb-1">Modo de actualización</label>
                                <select name="price_mode" id="price_mode" class="w-full border-gray-300 rounded-lg p-2.5 bg-white border">
                                    <option value="">-- Sin cambios --</option>
                                    <option value="only_cost">Solo costo: actualiza costo y recalcula venta con su margen</option>
                                    <option value="only_margin">Solo margen %: actualiza margen y recalcula venta con su costo</option>
                                    <option value="cost_and_margin">Costo y margen a la vez: actualiza ambos y recalcula venta</option>
                                </select>
                            </div>

                            <div id="costInputGroup" class="hidden">
                                <label for="cost_value" class="block text-sm font-bold text-gray-700 mb-1">Nuevo Costo ($)</label>
                                <input type="number" name="cost_value" id="cost_value" step="0.01" min="0"
                                    class="w-full border-gray-300 rounded-lg p-2.5 bg-white border" placeholder="Ej: 1500.00">
                            </div>

                            <div id="marginInputGroup" class="hidden">
                                <label for="margin_value" class="block text-sm font-bold text-gray-700 mb-1">Nuevo Margen (%)</label>
                                <input type="number" name="margin_value" id="margin_value" step="0.01"
                                    class="w-full border-gray-300 rounded-lg p-2.5 bg-white border" placeholder="Ej: 35">
                            </div>

                            <p id="priceHelpText" class="text-xs text-gray-600 leading-relaxed">
                                Elegí <strong>Solo costo</strong>, <strong>Solo margen</strong> o <strong>Costo y margen a la vez</strong>. El precio de venta siempre se calcula como <code>costo * (1 + margen / 100)</code>.
                            </p>
                        </div>
                    </div>

                    <div class="border border-blue-200 bg-blue-50 rounded-lg p-4">
                        <h2 class="font-bold text-blue-900 mb-3">
                            <i class="fas fa-cubes mr-2"></i>STOCK
                        </h2>
                        <div class="space-y-4">
                            <div>
                                <label for="stock_mode" class="block text-sm font-bold text-gray-700 mb-1">Cómo actualizar stock</label>
                                <select name="stock_mode" id="stock_mode" class="w-full border-gray-300 rounded-lg p-2.5 bg-white border">
                                    <option value="">-- Sin cambios --</option>
                                    <option value="replace">Reemplazar stock</option>
                                    <option value="add">Sumar stock</option>
                                    <option value="subtract">Restar stock</option>
                                </select>
                            </div>
                            <div>
                                <label for="stock_value" class="block text-sm font-bold text-gray-700 mb-1">Cantidad</label>
                                <input type="number" name="stock_value" id="stock_value" step="0.01"
                                    class="w-full border-gray-300 rounded-lg p-2.5 bg-white border" placeholder="Ej: 10">
                                <p class="text-xs text-gray-500 mt-1">Ingresá la cantidad a asignar, sumar o restar</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Vista previa de cálculo automático -->
                <div id="previewBox" class="hidden bg-amber-50 border border-amber-200 rounded-lg p-4 text-xs text-gray-800 space-y-1">
                    <div class="font-bold uppercase text-amber-900">Vista previa del cálculo (primer producto seleccionado):</div>
                    <div id="previewDetail" class="font-mono"></div>
                </div>

                <div class="flex flex-wrap justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="products.php" class="px-5 py-2.5 text-gray-600 font-medium hover:bg-gray-100 rounded-lg border border-gray-300">
                        Cancelar
                    </a>
                    <button type="submit" name="bulk_update_all" value="1" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg font-bold hover:bg-blue-700 shadow">
                        <i class="fas fa-check-double mr-2"></i>Actualizar Todos (<?php echo $totalProductsCount; ?>)
                    </button>
                    <button type="submit" class="bg-orange-600 text-white px-8 py-2.5 rounded-lg font-bold hover:bg-orange-700 shadow">
                        <i class="fas fa-save mr-2"></i>Actualizar Seleccionados
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const $productSelect = $('#bulk_product_select');

        function getActiveFilters() {
            return {
                categoria: String($('#filterCategoria').val() || ''),
                proveedor: String($('#filterProveedor').val() || ''),
                marca: String($('#filterMarca').val() || '')
            };
        }

        function optionMatchesFilters($option, filters) {
            if (filters.categoria !== '' && String($option.data('categoria') || '') !== filters.categoria) {
                return false;
            }
            if (filters.proveedor !== '' && String($option.data('proveedor') || '') !== filters.proveedor) {
                return false;
            }
            if (filters.marca !== '' && String($option.data('marca') || '') !== filters.marca) {
                return false;
            }
            return true;
        }

        function initProductSelect2() {
            if ($productSelect.hasClass('select2-hidden-accessible')) {
                $productSelect.select2('destroy');
            }

            $productSelect.select2({
                placeholder: "Buscar productos por nombre o código...",
                closeOnSelect: false,
                allowClear: true,
                width: '100%',
                matcher: function(params, data) {
                    if (!data.element || typeof data.text === 'undefined') {
                        return null;
                    }

                    const filters = getActiveFilters();
                    if (!optionMatchesFilters($(data.element), filters)) {
                        return null;
                    }

                    const term = $.trim(params.term || '').toLowerCase();
                    if (term === '' || data.text.toLowerCase().indexOf(term) > -1) {
                        return data;
                    }

                    return null;
                }
            });
        }

        function getVisibleOptionValues() {
            const filters = getActiveFilters();
            const values = [];

            $productSelect.find('option').each(function() {
                const $opt = $(this);
                if (optionMatchesFilters($opt, filters)) {
                    values.push(String($opt.val()));
                }
            });

            return values;
        }

        function selectAllOptions() {
            const allValues = $productSelect.find('option').map(function() {
                return String($(this).val());
            }).get();
            $productSelect.val(allValues).trigger('change');
        }

        function selectVisibleOptions() {
            const current = new Set(($productSelect.val() || []).map(String));
            getVisibleOptionValues().forEach(val => current.add(val));
            $productSelect.val(Array.from(current)).trigger('change');
        }

        function clearSelectedOptions() {
            $productSelect.val(null).trigger('change');
        }

        function togglePriceInputs() {
            const mode = $('#price_mode').val();
            const showCost = mode === 'only_cost' || mode === 'cost_and_margin';
            const showMargin = mode === 'only_margin' || mode === 'cost_and_margin';

            $('#costInputGroup').toggleClass('hidden', !showCost);
            $('#marginInputGroup').toggleClass('hidden', !showMargin);

            const descriptions = {
                '': 'Elegí <strong>Solo costo</strong>, <strong>Solo margen</strong> o <strong>Costo y margen a la vez</strong>. El precio de venta siempre se calcula como <code>costo * (1 + margen / 100)</code>.',
                'only_cost': '<strong>Solo costo:</strong> reemplaza el <em>costo</em> por el valor indicado y recalcula el <em>precio de venta</em> usando el margen actual de cada producto.',
                'only_margin': '<strong>Solo margen %:</strong> reemplaza el <em>margen</em> por el porcentaje indicado y recalcula el <em>precio de venta</em> sobre el costo actual de cada producto.',
                'cost_and_margin': '<strong>Costo y margen a la vez:</strong> actualiza <em>costo</em> y <em>margen %</em> en la misma operación y calcula automáticamente el nuevo <em>precio de venta</em>.'
            };

            $('#priceHelpText').html(descriptions[mode] || descriptions['']);
        }

        function updateSelectedCounterAndPreview() {
            const selectedIds = $productSelect.val() || [];
            const count = selectedIds.length;
            $('#selectedCount').text(count);

            const priceMode = $('#price_mode').val();
            const costVal = parseFloat($('#cost_value').val());
            const marginVal = parseFloat($('#margin_value').val());
            const hasCost = !Number.isNaN(costVal);
            const hasMargin = !Number.isNaN(marginVal);

            const stockMode = $('#stock_mode').val();
            const stockVal = parseFloat($('#stock_value').val());
            const hasStock = !Number.isNaN(stockVal);

            const parts = [];
            if (priceMode === 'only_cost') {
                parts.push(`Costo: ${hasCost ? '$' + costVal.toFixed(2) : 'pendiente'}`);
            } else if (priceMode === 'only_margin') {
                parts.push(`Margen: ${hasMargin ? marginVal + '%' : 'pendiente'}`);
            } else if (priceMode === 'cost_and_margin') {
                parts.push(`Costo: ${hasCost ? '$' + costVal.toFixed(2) : 'pendiente'} + Margen: ${hasMargin ? marginVal + '%' : 'pendiente'}`);
            }

            if (stockMode) {
                parts.push(`Stock (${$('#stock_mode option:selected').text()}): ${hasStock ? stockVal : 0}`);
            }

            $('#summaryText').text(parts.length ? parts.join(' · ') : 'Sin cambios configurados');

            if (count === 0 || (!priceMode && !stockMode)) {
                $('#previewBox').addClass('hidden');
                return;
            }

            const firstOpt = $productSelect.find(`option[value="${selectedIds[0]}"]`);
            let costo = parseFloat(firstOpt.data('costo')) || 0;
            let margen = parseFloat(firstOpt.data('margen')) || 30;
            let venta = parseFloat(firstOpt.data('venta')) || (costo * (1 + (margen / 100)));
            let stock = parseFloat(firstOpt.data('stock')) || 0;

            if (priceMode === 'only_cost' && hasCost) {
                costo = costVal;
                venta = costo * (1 + (margen / 100));
            } else if (priceMode === 'only_margin' && hasMargin) {
                margen = marginVal;
                venta = costo * (1 + (margen / 100));
            } else if (priceMode === 'cost_and_margin') {
                if (hasCost) costo = costVal;
                if (hasMargin) margen = marginVal;
                venta = costo * (1 + (margen / 100));
            }

            if (stockMode && hasStock) {
                if (stockMode === 'replace') {
                    stock = stockVal;
                } else if (stockMode === 'add') {
                    stock = stock + stockVal;
                } else if (stockMode === 'subtract') {
                    stock = Math.max(0, stock - stockVal);
                }
            }

            $('#previewDetail').text(
                `Costo: $${costo.toFixed(2)} | Margen: ${margen.toFixed(2)}% | Venta calculada: $${venta.toFixed(2)} | Stock: ${stock.toFixed(2)}`
            );
            $('#previewBox').removeClass('hidden');
        }

        function validateBulkForm(e) {
            const isUpdateAll = document.activeElement && document.activeElement.name === 'bulk_update_all';
            if (isUpdateAll) {
                selectAllOptions();
            }

            const selectedIds = $productSelect.val() || [];
            const priceMode = $('#price_mode').val();
            const stockMode = $('#stock_mode').val();

            if (selectedIds.length === 0) {
                e.preventDefault();
                alert('Seleccioná al menos un producto o usá "Actualizar Todos".');
                return;
            }

            if (!priceMode && !stockMode) {
                e.preventDefault();
                alert('Elegí un modo para Costo/Margen o para Stock.');
                return;
            }

            if ((priceMode === 'only_cost' || priceMode === 'cost_and_margin') && Number.isNaN(parseFloat($('#cost_value').val()))) {
                e.preventDefault();
                alert('Ingresá el nuevo costo.');
                return;
            }

            if ((priceMode === 'only_margin' || priceMode === 'cost_and_margin') && Number.isNaN(parseFloat($('#margin_value').val()))) {
                e.preventDefault();
                alert('Ingresá el nuevo margen %.');
            }
        }

        $(document).ready(function() {
            initProductSelect2();
            togglePriceInputs();
            updateSelectedCounterAndPreview();

            $('#filterCategoria, #filterProveedor, #filterMarca').on('change', function() {
                initProductSelect2();
            });

            $('#selectAllProducts').on('click', selectAllOptions);
            $('#selectVisibleProducts').on('click', selectVisibleOptions);
            $('#clearSelectedProducts').on('click', clearSelectedOptions);

            $productSelect.on('change', updateSelectedCounterAndPreview);
            $('#price_mode').on('change', function() {
                togglePriceInputs();
                updateSelectedCounterAndPreview();
            });
            $('#cost_value, #margin_value, #stock_mode, #stock_value').on('input change', updateSelectedCounterAndPreview);
            $('#bulkUpdateForm').on('submit', validateBulkForm);
        });
    </script>
</body>

</html>
