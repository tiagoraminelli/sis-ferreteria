<?php

/**
 * 1. DEFINICIÓN DE CONSTANTES (Debe ir antes de cualquier require para evitar el error 'Undefined constant')
 */
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

require_once __DIR__ . '/../app/bootstrap.php';
checkSession();

// Generar token CSRF para seguridad
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = checkAdmin();
$can_manage_products = $is_admin || hasRole('kiosquero');

/**
 * 2. CONTROLADORES Y LÓGICA DE NEGOCIO
 */
require_once __DIR__ . '/../app/controllers/productcontroller.php';

// Procesar mensajes GET
if (isset($_GET['msg'])) {
    $productManager->processGetMessage($_GET['msg']);
    $message = $productManager->getMessage();
}

// Procesar la eliminación de un producto
if (isset($_GET['delete_id']) && $can_manage_products) {
    $productManager->deleteProduct($_GET['delete_id']);
    $message = $productManager->getMessage();
}

// Configurar filtros y paginación
$show_deleted = isset($_GET['show_deleted']) && $_GET['show_deleted'] == '1' && $is_admin;
$search = $_GET['q'] ?? '';
$categoria_filtro = $_GET['categoria'] ?? '';
$page = $_GET['page'] ?? 1;

$productRepo->setFilters($show_deleted, $search, $categoria_filtro);
$productos = $productRepo->getPaginatedProducts($page);
$pagination = $productRepo->getPaginationInfo();

// Datos auxiliares para formularios
$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
$unidades = $pdo->query("SELECT * FROM unidades_medida ORDER BY nombre")->fetchAll();

// Listado completo de productos para el Select2 (Actualización masiva) - AGREGADO stock
$all_products_list = $pdo->query("SELECT id, nombre, precio, precio_costo, margen_ganancia, stock FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Productos - <?php echo APP_NAME; ?></title>

    <script src="assets/js/tailwindcss.js"></script>
    <link href="assets/css/fontawesome.min.css" rel="stylesheet">

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script src="assets/js/jspdf.umd.min.js"></script>
    <script src="assets/js/jspdf.plugin.autotable.min.js"></script>
    <script src="assets/js/xlsx.full.min.js"></script>

    <style>
        .row-selected {
            background-color: #fef3c7;
            border-left: 4px solid #f59e0b;
        }

        .pagination-item {
            @apply px-3 py-1 border border-gray-300 text-sm font-medium;
        }

        .pagination-item.active {
            @apply bg-blue-600 text-white border-blue-600;
        }

        .fade-out {
            animation: fadeOut 0.5s ease-out forwards;
        }

        @keyframes fadeOut {
            from {
                opacity: 1;
            }

            to {
                opacity: 0;
            }
        }

        /* Ajustes Select2 para que luzca como Tailwind */
        .select2-container--default .select2-selection--multiple {
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            padding: 4px;
            max-height: 120px;
            overflow-y: auto;
        }

        .select2-container {
            max-width: fit-content !important;
            z-index: 9999;
        }

        /* Estilos para el dropdown de Select2 */
        .select2-dropdown {
            z-index: 10000 !important;
            border-radius: 0.5rem !important;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid #f59e0b !important;
        }

        .select2-results__option {
            padding: 8px 12px !important;
            border-bottom: 1px solid #f3f4f6;
            font-size: 0.875rem;
        }

        .select2-results__option:last-child {
            border-bottom: none;
        }

        .select2-results__option--highlighted {
            background-color: #fef3c7 !important;
            color: #92400e !important;
        }

        .select2-results__option[aria-selected=true] {
            background-color: #f59e0b !important;
            color: white !important;
        }

        .select2-selection__choice {
            background-color: #fef3c7 !important;
            border-color: #f59e0b !important;
            color: #92400e !important;
            border-radius: 0.375rem !important;
            padding: 4px 10px !important;
            margin: 2px !important;
            font-size: 0.875rem;
        }

        .select2-selection__choice__remove {
            color: #92400e !important;
            margin-right: 6px !important;
            font-weight: bold;
        }

        .select2-selection__choice__remove:hover {
            background-color: #f59e0b !important;
            color: white !important;
        }

        /* Scroll personalizado */
        .custom-scroll::-webkit-scrollbar {
            width: 6px;
        }

        .custom-scroll::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .custom-scroll::-webkit-scrollbar-thumb {
            background: #f59e0b;
            border-radius: 10px;
        }

        .custom-scroll::-webkit-scrollbar-thumb:hover {
            background: #d97706;
        }

        /* Estilos para las secciones del modal bulk */
        .price-section {
            border: 1px solid #fed7aa;
            background-color: #fff7ed;
            border-radius: 0.5rem;
            padding: 1rem;
        }

        .stock-section {
            border: 1px solid #bfdbfe;
            background-color: #eff6ff;
            border-radius: 0.5rem;
            padding: 1rem;
        }

        .section-title {
            font-weight: bold;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
        }

        .price-title {
            color: #9a3412;
        }

        .stock-title {
            color: #1e40af;
        }
    </style>
</head>

<body class="bg-gray-100 flex flex-col min-h-screen pb-10">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="max-w-7xl mx-auto px-4 py-4 w-full flex-1">

        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-4 bg-white p-3 rounded-lg shadow-sm border border-gray-200 gap-2">
            <h1 class="text-xl font-bold text-gray-800"><i class="fas fa-boxes mr-2 text-blue-600"></i>Catálogo</h1>

            <form action="" method="GET" class="flex-1 max-w-lg mx-0 md:mx-6 flex flex-col sm:flex-row gap-2 w-full">
                <div class="flex flex-1 gap-2">
                    <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>"
                        class="flex-1 border border-gray-300 rounded px-3 py-1 text-sm focus:ring-2 focus:ring-blue-500"
                        placeholder="Buscar... [F3]" id="search_input">

                    <select name="categoria" class="border border-gray-300 rounded px-3 py-1 text-sm">
                        <option value="">Categorías</option>
                        <?php foreach ($categorias as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>" <?php echo $categoria_filtro == $cat['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    

                    

                    <button type="submit" class="bg-gray-200 px-3 py-1 rounded hover:bg-gray-300 text-gray-600"> Buscar
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </form>

            <div class="flex gap-2 w-full md:w-auto justify-end">
                <?php if ($can_manage_products): ?>
                    <button onclick="openBulkUpdateModal()" class="bg-orange-500 text-white px-3 py-1 rounded text-sm font-bold hover:bg-orange-600 shadow-sm transition-all">
                        <i class="fas fa-layer-group mr-1"></i> Act. Masiva
                    </button>
                    <button onclick="openModal()" class="bg-blue-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-blue-700 shadow-sm">
                        <i class="fas fa-plus mr-1"></i> [F2] Nuevo
                    </button>
                <?php endif; ?>

                <button onclick="Exporter.exportPDF()" class="bg-red-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-red-700 shadow-sm">
                    <i class="fas fa-file-pdf"></i>
                </button>

                <button onclick="Exporter.exportExcel()" class="bg-green-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-green-700 shadow-sm">
                    <i class="fas fa-file-excel"></i>
                </button>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto max-h-[60vh]">
                <table class="min-w-full divide-y divide-gray-200" id="products_table">
                    <thead class="bg-gray-50 sticky top-0 z-10 shadow-sm">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Código</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Descripción</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Categoría</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Costo</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Precio</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Stock</th>
                            <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase w-20">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($productos as $p): ?>
                            <tr class="group cursor-default hover:bg-blue-50 transition-colors <?php echo $p['deleted_at'] ? 'opacity-50 bg-gray-100' : ''; ?>"
                                data-id="<?php echo $p['id']; ?>">
                                <td class="px-3 py-2 font-mono text-xs text-gray-500">
                                    <?php echo htmlspecialchars($p['codigo_barra'] ?: '-'); ?>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="font-semibold text-gray-800"><?php echo htmlspecialchars($p['nombre']); ?></div>
                                    <div class="text-xs text-gray-400 truncate max-w-xs"><?php echo htmlspecialchars($p['descripcion'] ?? ''); ?></div>
                                </td>
                                <td class="px-3 py-2">
                                    <span class="text-xs bg-gray-100 px-2 py-0.5 rounded text-gray-600">
                                        <?php echo htmlspecialchars($p['categoria'] ?? 'Sin categoría'); ?>
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-right font-mono text-xs text-gray-400">
                                    $<?php echo number_format($p['precio_costo'], 2); ?>
                                </td>
                                <td class="px-3 py-2 text-right font-mono font-bold text-gray-800">
                                    $<?php echo number_format($p['precio'], 2); ?>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <span class="font-mono font-bold <?php echo $p['stock'] <= $p['stock_minimo'] ? 'text-red-600' : 'text-green-600'; ?>">
                                        <?php echo round($p['stock'], 2); ?>
                                    </span>
                                    <span class="text-xs text-gray-400 ml-1"><?php echo htmlspecialchars($p['unidad'] ?? 'u'); ?></span>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <?php if ($can_manage_products && !$p['deleted_at']): ?>
                                        <button onclick='editProduct(<?php echo json_encode($p); ?>)'
                                            class="text-blue-500 hover:text-blue-700 mx-1" title="Editar [Enter]">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button onclick="confirmDelete(<?php echo $p['id']; ?>, '<?php echo addslashes($p['nombre']); ?>')"
                                            class="text-red-400 hover:text-red-600 mx-1" title="Eliminar">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($pagination['total_pages'] > 1): ?>
            <div class="flex justify-between items-center mt-4 bg-white p-3 rounded-lg shadow-sm border border-gray-200">
                <div class="text-sm text-gray-600">Pág <?php echo $pagination['current_page']; ?> de <?php echo $pagination['total_pages']; ?></div>
                <div class="flex gap-1">
                    <?php for ($i = max(1, $page - 2); $i <= min($pagination['total_pages'], $page + 2); $i++): ?>
                        <a href="?page=<?php echo $i; ?>&q=<?php echo urlencode($search); ?>&categoria=<?php echo $categoria_filtro; ?>"
                            class="pagination-item <?php echo $i == $page ? 'active' : 'hover:bg-gray-50'; ?> rounded">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal de Producto (Nuevo/Editar) -->
    <div id="productModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900 bg-opacity-60" onclick="closeModal()"></div>
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl z-10 overflow-hidden transform transition-all">
            <div class="bg-gray-800 text-white px-6 py-4 flex justify-between items-center">
                <h3 class="font-bold text-lg" id="modalTitle">Nuevo Producto</h3>
                <button onclick="closeModal()" class="text-gray-400 hover:text-white"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" class="p-6" id="productForm">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="id" id="prodId">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Nombre *</label>
                            <input type="text" name="nombre" id="prodNombre" required class="w-full border p-2 rounded focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Código Barras</label>
                            <input type="text" name="codigo_barra" id="prodCodigo" class="w-full border p-2 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Descripción</label>
                            <textarea name="descripcion" id="prodDescripcion" rows="3" class="w-full border p-2 rounded text-sm"></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Categoría *</label>
                            <select name="categoria_id" id="prodCategoria" required class="w-full border p-2 rounded">
                                <?php foreach ($categorias as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-4 bg-gray-50 p-4 rounded-lg">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Costo</label>
                                <input type="number" step="0.01" name="precio_costo" id="prodCosto" class="w-full border p-2 rounded" oninput="calcPrice()">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Margen %</label>
                                <input type="number" step="0.01" name="margen_ganancia" id="prodMargen" value="30" class="w-full border p-2 rounded" oninput="calcPrice()">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-blue-600 uppercase">Precio Venta *</label>
                            <input type="number" step="0.01" name="precio" id="prodPrecio" required class="w-full border-2 border-blue-500 p-2 rounded text-lg font-bold">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Stock</label>
                                <input type="number" step="0.01" name="stock" id="prodStock" value="0" class="w-full border p-2 rounded">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase">Unidad</label>
                                <select name="unidad_medida_id" id="prodUnidad" class="w-full border p-2 rounded text-sm">
                                    <option value="">Unidad</option>
                                    <?php foreach ($unidades as $u): ?>
                                        <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['abreviatura']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-8 flex justify-end gap-3 border-t pt-5">
                    <button type="button" onclick="closeModal()" class="px-6 py-2 text-gray-500 font-medium hover:bg-gray-100 rounded-lg">Cancelar</button>
                    <button type="submit" name="add_product" id="submitBtn" class="bg-blue-600 text-white px-8 py-2 rounded-lg font-bold hover:bg-blue-700 shadow-lg">Guardar Producto</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal de Actualización Masiva (MEJORADO - CON PRECIO Y STOCK SEPARADOS) -->
    <div id="bulkUpdateModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-black bg-opacity-60" onclick="closeBulkUpdateModal()"></div>
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-2xl z-10 overflow-hidden transform transition-all max-h-[90vh] flex flex-col">
            <!-- Header fijo -->
            <div class="bg-orange-600 text-white px-6 py-4 flex justify-between items-center flex-shrink-0">
                <h3 class="text-lg font-bold"><i class="fas fa-layer-group mr-2"></i>Ajuste Masivo</h3>
                <button onclick="closeBulkUpdateModal()" class="text-white hover:text-gray-200 transition-colors">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Contenido scrolleable -->
            <div class="overflow-y-auto flex-grow p-6 custom-scroll">
                <form action="api/bulk_update_prices.php" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                    <!-- Selector de productos mejorado -->
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-2 flex items-center">
                            <i class="fas fa-boxes mr-2 text-orange-500"></i>
                            Seleccione los Productos
                        </label>
                        <select id="bulk_product_select" name="product_ids[]" multiple="multiple" class="w-full" required>
                            <?php foreach ($all_products_list as $tp): ?>
                                <option value="<?php echo $tp['id']; ?>">
                                    <?php echo htmlspecialchars($tp['nombre']); ?> | Costo: $<?php echo number_format($tp['precio_costo'] ?? 0, 2); ?> | Venta: $<?php echo number_format($tp['precio'], 2); ?> | Stock: <?php echo number_format($tp['stock'] ?? 0, 2); ?> | Margen: <?php echo number_format($tp['margen_ganancia'] ?? 0, 2); ?>%
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-gray-500 mt-2 flex items-center bg-gray-50 p-2 rounded">
                            <i class="fas fa-info-circle mr-2 text-orange-500"></i>
                            <span><strong>Ctrl+Click</strong> para selección múltiple. Ya seleccionados: <span id="selectedCount">0</span> productos</span>
                        </p>
                    </div>

                    <!-- SECCIÓN PRECIOS -->
                    <div class="price-section">
                        <h4 class="section-title price-title">
                            <i class="fas fa-tag mr-2"></i>AJUSTE DE PRECIOS
                        </h4>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Tipo de Ajuste</label>
                                <select name="price_mode" class="w-full border-gray-300 rounded-lg p-2.5 shadow-sm border focus:ring-2 focus:ring-orange-500">
                                    <option value="">-- Sin cambios --</option>
                                    <option value="percentage">Ajuste porcentual desde el precio</option>
                                    <option value="replace">Reemplazar precio venta</option>
                                    <option value="replace_cost">Reemplazar costo</option>
                                    <option value="margin">Calcular desde costo + margen</option>
                                    <option value="set_margin">Actualizar margen %</option>

                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Valor</label>
                                <input type="number" name="price_value" step="0.01"
                                    class="w-full border-gray-300 rounded-lg p-2.5 shadow-sm border focus:ring-2 focus:ring-orange-500"
                                    placeholder="Ej: 10, -5">
                                <p class="text-xs text-gray-500 mt-1">Positivo para aumentar, negativo para disminuir</p>
                            </div>
                        </div>
                    </div>

                    <!-- SECCIÓN STOCK -->
                    <div class="stock-section">
                        <h4 class="section-title stock-title">
                            <i class="fas fa-cubes mr-2"></i>AJUSTE DE STOCK
                        </h4>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Tipo de Ajuste</label>
                                <select name="stock_mode" class="w-full border-gray-300 rounded-lg p-2.5 shadow-sm border focus:ring-2 focus:ring-blue-500">
                                    <option value="">-- Sin cambios --</option>
                                    <option value="replace"> Reemplazar stock</option>
                                    <option value="add"> Agregar cantidad</option>
                                    <option value="subtract"> Restar cantidad</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Valor</label>
                                <input type="number" name="stock_value" step="0.01"
                                    class="w-full border-gray-300 rounded-lg p-2.5 shadow-sm border focus:ring-2 focus:ring-blue-500"
                                    placeholder="Ej: 10, -5">
                                <p class="text-xs text-gray-500 mt-1">Usar positivo para aumentar</p>
                            </div>
                        </div>
                        
                        <div class="mt-3 text-xs text-gray-600 flex items-center">
                            <i class="fas fa-exclamation-triangle text-blue-500 mr-2"></i>
                            Las operaciones de resta validan stock suficiente
                        </div>
                    </div>

                    <!-- Botones de acción -->
                    <div class="flex justify-end gap-3 pt-5 mt-2 border-t border-gray-200 flex-shrink-0">
                        <button type="button" onclick="closeBulkUpdateModal()"
                            class="px-5 py-2.5 text-gray-600 font-medium hover:bg-gray-100 rounded-lg transition-colors border border-gray-300">
                            <i class="fas fa-times mr-1"></i>Cancelar
                        </button>
                        <button type="submit"
                            class="bg-orange-600 text-white px-8 py-2.5 rounded-lg font-bold hover:bg-orange-700 shadow-lg transition-all transform hover:scale-105 flex items-center">
                            <i class="fas fa-save mr-2"></i>Actualizar Seleccionados
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // --- UTILIDADES ---
        const Utils = {
            showNotification: (msg, type = 'success') => {
                const el = document.createElement('div');
                el.className = `fixed bottom-5 right-5 z-[100] px-6 py-3 rounded-lg text-white font-bold shadow-2xl fade-out ${type === 'success' ? 'bg-green-600' : 'bg-red-600'}`;
                el.innerText = msg;
                document.body.appendChild(el);
                setTimeout(() => el.remove(), 3500);
            }
        };

        // --- INICIALIZACIÓN SELECT2 ---
        $(document).ready(function() {
            $('#bulk_product_select').select2({
                placeholder: "Buscar productos por nombre...",
                closeOnSelect: false,
                allowClear: true,
                width: '100%',
                dropdownAutoWidth: true,
                language: {
                    noResults: function() {
                        return "No se encontraron productos";
                    }
                }
            });

            // Actualizar contador de seleccionados
            $('#bulk_product_select').on('change', function() {
                const count = $(this).val()?.length || 0;
                $('#selectedCount').text(count);
            });

            // Validación antes de enviar
            $('form').on('submit', function(e) {
                const priceMode = $('select[name="price_mode"]').val();
                const stockMode = $('select[name="stock_mode"]').val();
                const priceValue = $('input[name="price_value"]').val();
                const stockValue = $('input[name="stock_value"]').val();
              
                
                return true;
            });
        });

        // --- MODAL PRODUCTO (CRUD) ---
        function openModal(product = null) {
            const form = document.getElementById('productForm');
            const title = document.getElementById('modalTitle');
            const btn = document.getElementById('submitBtn');

            form.reset();
            document.getElementById('prodId').value = '';

            if (product) {
                title.innerText = 'Editar Producto';
                btn.name = 'update_product';
                document.getElementById('prodId').value = product.id;
                document.getElementById('prodNombre').value = product.nombre;
                document.getElementById('prodDescripcion').value = product.descripcion || '';
                document.getElementById('prodCodigo').value = product.codigo_barra || '';
                document.getElementById('prodCategoria').value = product.categoria_id;
                document.getElementById('prodCosto').value = product.precio_costo;
                document.getElementById('prodMargen').value = product.margen_ganancia;
                document.getElementById('prodPrecio').value = product.precio;
                document.getElementById('prodStock').value = product.stock;
                document.getElementById('prodUnidad').value = product.unidad_medida_id || '';
            } else {
                title.innerText = 'Nuevo Producto';
                btn.name = 'add_product';
            }
            document.getElementById('productModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('prodNombre').focus(), 100);
        }

        function closeModal() {
            document.getElementById('productModal').classList.add('hidden');
        }

        function editProduct(p) {
            openModal(p);
        }

        function calcPrice() {
            const costo = parseFloat(document.getElementById('prodCosto').value) || 0;
            const margen = parseFloat(document.getElementById('prodMargen').value) || 0;
            if (costo > 0) {
                document.getElementById('prodPrecio').value = (costo * (1 + (margen / 100))).toFixed(2);
            }
        }

        // --- MODAL MASIVO ---
        function openBulkUpdateModal() {
            document.getElementById('bulkUpdateModal').classList.remove('hidden');
            // Resetear contador
            setTimeout(() => {
                const count = $('#bulk_product_select').val()?.length || 0;
                $('#selectedCount').text(count);
            }, 100);
        }

        function closeBulkUpdateModal() {
            document.getElementById('bulkUpdateModal').classList.add('hidden');
        }

        // --- ATAJOS DE TECLADO ---
        document.addEventListener('keydown', (e) => {
            if (e.key === 'F2') {
                e.preventDefault();
                openModal();
            }
            if (e.key === 'F3') {
                e.preventDefault();
                document.getElementById('search_input').focus();
            }
            if (e.key === 'Escape') {
                closeModal();
                closeBulkUpdateModal();
            }
        });

        // --- EXPORTACIÓN ---
        const Exporter = {
            exportPDF: () => {
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF();
                doc.text("Listado de Productos - Ferretería", 14, 15);
                doc.autoTable({
                    html: '#products_table',
                    startY: 20,
                    theme: 'striped'
                });
                doc.save('productos.pdf');
            },
            exportExcel: () => {
                const wb = XLSX.utils.table_to_book(document.getElementById('products_table'));
                XLSX.writeFile(wb, 'productos.xlsx');
            }
        };

        // --- ELIMINACIÓN ---
        function confirmDelete(id, nombre) {
            if (confirm(`¿Seguro que deseas eliminar "${nombre}"?`)) {
                window.location.href = `products.php?delete_id=${id}&csrf_token=<?php echo $_SESSION['csrf_token']; ?>`;
            }
        }
    </script>
</body>

</html>