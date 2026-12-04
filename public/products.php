<?php

/**
 * 1. DEFINICIÓN DE CONSTANTES (Debe ir antes de cualquier require para evitar el error 'Undefined constant')
 */
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

require_once __DIR__ . '/../app/bootstrap.php';

// Generar token CSRF para formularios
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = true;
$can_manage_products = true;

/**
 * 2. CONTROLADORES Y LÓGICA DE NEGOCIO
 */
require_once __DIR__ . '/../app/Controllers/ProductController.php';

$message = $message ?? '';

// Procesar mensajes GET
if (isset($_GET['msg'])) {
    $productManager->processGetMessage($_GET['msg']);
    $message = $productManager->getMessage();
}

// Procesar la eliminación de un producto
if (isset($_GET['delete_id']) && $can_manage_products) {
    if ($productManager->deleteProduct($_GET['delete_id'])) {
        header('Location: products.php?msg=deleted');
        exit;
    }
    $message = $productManager->getMessage();
}

// Configurar filtros y paginación
$show_deleted = isset($_GET['show_deleted']) && $_GET['show_deleted'] == '1' && $is_admin;
$search = trim((string) ($_GET['q'] ?? ''));
$categoria_filtro = $_GET['categoria'] ?? '';
$proveedor_filtro = $_GET['proveedor'] ?? '';
$marca_filtro = $_GET['marca'] ?? '';
$page = $_GET['page'] ?? 1;

$productRepo->setFilters($show_deleted, $search, $categoria_filtro);
$productos = $productRepo->getPaginatedProducts($page);

// Respaldo de búsqueda por nombre, descripción, código o modelo si el repositorio no filtra descripción
if ($search !== '') {
    $needle = mb_strtolower($search, 'UTF-8');
    $productos = array_values(array_filter($productos, function ($item) use ($needle) {
        $nombre = mb_strtolower((string) ($item['nombre'] ?? ''), 'UTF-8');
        $descripcion = mb_strtolower((string) ($item['descripcion'] ?? ''), 'UTF-8');
        $codigo = mb_strtolower((string) ($item['codigo_barra'] ?? ''), 'UTF-8');
        $modelo = mb_strtolower((string) ($item['modelo'] ?? ''), 'UTF-8');

        return mb_strpos($nombre, $needle) !== false
            || mb_strpos($descripcion, $needle) !== false
            || mb_strpos($codigo, $needle) !== false
            || mb_strpos($modelo, $needle) !== false;
    }));
}

// Filtros adicionales en memoria para proveedor y marca si aún no están en ProductRepository
if ($proveedor_filtro !== '') {
    $productos = array_values(array_filter($productos, function ($item) use ($proveedor_filtro) {
        return (string) ($item['proveedor_id'] ?? '') === (string) $proveedor_filtro;
    }));
}

if ($marca_filtro !== '') {
    $productos = array_values(array_filter($productos, function ($item) use ($marca_filtro) {
        return (string) ($item['marca_id'] ?? '') === (string) $marca_filtro;
    }));
}

$pagination = $productRepo->getPaginationInfo();

// Datos auxiliares para filtros
$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
$unidades = $pdo->query("SELECT * FROM unidades_medida ORDER BY nombre")->fetchAll();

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

$marcasMap = [];
foreach ($marcas as $m) {
    $marcasMap[(int) $m['id']] = $m['nombre'];
}

$proveedoresMap = [];
foreach ($proveedores as $prov) {
    $proveedoresMap[(int) $prov['id']] = $prov['nombre'];
}

// Conteos de existencias (productos activos) por categoría, marca y proveedor
$catCounts = [];
$provCounts = [];
$marcaCounts = [];
$selectMarcaCol = $hasMarcas ? 'marca_id' : 'NULL AS marca_id';

$activeProductsMeta = $pdo->query("
    SELECT categoria_id, proveedor_id, {$selectMarcaCol}
    FROM productos
    WHERE deleted_at IS NULL
")->fetchAll(PDO::FETCH_ASSOC);

foreach ($activeProductsMeta as $meta) {
    $cId = (string) ($meta['categoria_id'] ?? '');
    if ($cId !== '') {
        $catCounts[$cId] = ($catCounts[$cId] ?? 0) + 1;
    }

    $pId = (string) ($meta['proveedor_id'] ?? '');
    if ($pId !== '') {
        $provCounts[$pId] = ($provCounts[$pId] ?? 0) + 1;
    }

    $mId = (string) ($meta['marca_id'] ?? '');
    if ($mId !== '') {
        $marcaCounts[$mId] = ($marcaCounts[$mId] ?? 0) + 1;
    }
}

$totalActiveProducts = count($activeProductsMeta);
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
    </style>
</head>

<body class="bg-gray-100 flex flex-col min-h-screen pb-10">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="max-w-7xl mx-auto px-4 py-4 w-full flex-1">

        <?php if (!empty($message)): ?>
            <?php echo $message; ?>
        <?php endif; ?>

        <!-- Encabezado del catálogo y acciones principales -->
        <section class="mb-4 bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-4 py-3 border-b border-gray-100">
                <div>
                    <h1 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-boxes mr-2 text-blue-600"></i>Catálogo
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">Administración y consulta de productos</p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <?php if ($can_manage_products): ?>
                        <a href="bulk_update.php" class="bg-orange-500 text-white px-3 py-2 rounded text-sm font-semibold hover:bg-orange-600 shadow-sm transition-all inline-flex items-center">
                            <i class="fas fa-layer-group mr-2"></i>Actualización masiva
                        </a>
                        <a href="product_create.php" id="newProductBtn" class="bg-blue-600 text-white px-3 py-2 rounded text-sm font-semibold hover:bg-blue-700 shadow-sm inline-flex items-center">
                            <i class="fas fa-plus mr-2"></i>Nuevo producto <span class="ml-1 text-blue-100 text-xs">F2</span>
                        </a>
                    <?php endif; ?>

                    <div class="flex items-center gap-1 pl-2 sm:border-l border-gray-200">
                        <button onclick="Exporter.exportPDF()" class="h-9 w-9 inline-flex items-center justify-center rounded border border-gray-200 text-red-600 hover:bg-red-50 hover:border-red-200" title="Exportar PDF (datos básicos)" aria-label="Exportar PDF">
                            <i class="fas fa-file-pdf"></i>
                        </button>
                        <button onclick="Exporter.exportExcel()" class="h-9 w-9 inline-flex items-center justify-center rounded border border-gray-200 text-green-600 hover:bg-green-50 hover:border-green-200" title="Exportar Excel" aria-label="Exportar Excel">
                            <i class="fas fa-file-excel"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Búsqueda y filtros -->
            <form action="" method="GET" class="p-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-2">
                    <div class="sm:col-span-2 xl:col-span-2">
                        <label for="search_input" class="block text-xs font-medium text-gray-600 mb-1">Buscar producto</label>
                        <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>"
                            class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="Nombre, descripción o código... [F3]" id="search_input">
                    </div>

                    <div>
                        <label for="categoria_filter" class="block text-xs font-medium text-gray-600 mb-1">Categoría</label>
                        <select name="categoria" id="categoria_filter" class="w-full border border-gray-300 rounded-md px-2.5 py-2 text-sm bg-white">
                            <option value="">Todas (<?php echo $totalActiveProducts; ?>)</option>
                            <?php foreach ($categorias as $cat): ?>
                                <?php $cCount = $catCounts[(string) $cat['id']] ?? 0; ?>
                                <option value="<?php echo $cat['id']; ?>" <?php echo $categoria_filtro == $cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['nombre']); ?> (<?php echo $cCount; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($hasMarcas): ?>
                        <div>
                            <label for="marca_filter" class="block text-xs font-medium text-gray-600 mb-1">Marca</label>
                            <select name="marca" id="marca_filter" class="w-full border border-gray-300 rounded-md px-2.5 py-2 text-sm bg-white">
                                <option value="">Todas (<?php echo $totalActiveProducts; ?>)</option>
                                <?php foreach ($marcas as $marca): ?>
                                    <?php $mCount = $marcaCounts[(string) $marca['id']] ?? 0; ?>
                                    <option value="<?php echo $marca['id']; ?>" <?php echo (string) $marca_filtro === (string) $marca['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($marca['nombre']); ?> (<?php echo $mCount; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div>
                        <label for="proveedor_filter" class="block text-xs font-medium text-gray-600 mb-1">Proveedor</label>
                        <select name="proveedor" id="proveedor_filter" class="w-full border border-gray-300 rounded-md px-2.5 py-2 text-sm bg-white">
                            <option value="">Todos (<?php echo $totalActiveProducts; ?>)</option>
                            <?php foreach ($proveedores as $prov): ?>
                                <?php $pCount = $provCounts[(string) $prov['id']] ?? 0; ?>
                                <option value="<?php echo $prov['id']; ?>" <?php echo (string) $proveedor_filtro === (string) $prov['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($prov['nombre']); ?> (<?php echo $pCount; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php
                $hasActiveFilters = ($search !== '')
                    || ($categoria_filtro !== '')
                    || ($marca_filtro !== '')
                    || ($proveedor_filtro !== '');
                $clearUrl = 'products.php' . ($show_deleted ? '?show_deleted=1' : '');
                ?>

                <div class="flex justify-end items-center gap-2 mt-3">
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?php echo htmlspecialchars($clearUrl); ?>"
                            class="inline-flex items-center justify-center bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 px-4 py-2 rounded-md text-sm font-medium transition-colors">
                            <i class="fas fa-times mr-2"></i>Limpiar filtros
                        </a>
                    <?php endif; ?>

                    <button type="submit" class="inline-flex items-center justify-center bg-gray-800 hover:bg-gray-900 text-white px-4 py-2 rounded-md text-sm font-medium transition-colors">
                        <i class="fas fa-search mr-2"></i>Aplicar filtros
                    </button>
                </div>

            </form>
        </section>

        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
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
                            <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase w-24">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($productos as $p): ?>
                            <?php
                            $marcaId = !empty($p['marca_id']) ? (int) $p['marca_id'] : '';
                            $marcaNombre = $p['marca'] ?? ($marcaId !== '' ? ($marcasMap[$marcaId] ?? '') : '');
                            $provId = !empty($p['proveedor_id']) ? (int) $p['proveedor_id'] : '';
                            $provNombre = $p['proveedor'] ?? ($provId !== '' ? ($proveedoresMap[$provId] ?? '') : '');
                            ?>
                            <tr class="group cursor-default hover:bg-blue-50 transition-colors <?php echo $p['deleted_at'] ? 'opacity-50 bg-gray-100' : ''; ?>"
                                data-id="<?php echo (int) $p['id']; ?>"
                                data-nombre="<?php echo htmlspecialchars($p['nombre'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                data-descripcion="<?php echo htmlspecialchars($p['descripcion'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                data-codigo="<?php echo htmlspecialchars($p['codigo_barra'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                data-marca-id="<?php echo htmlspecialchars((string) $marcaId, ENT_QUOTES, 'UTF-8'); ?>"
                                data-marca="<?php echo htmlspecialchars((string) $marcaNombre, ENT_QUOTES, 'UTF-8'); ?>"
                                data-proveedor-id="<?php echo htmlspecialchars((string) $provId, ENT_QUOTES, 'UTF-8'); ?>"
                                data-proveedor="<?php echo htmlspecialchars((string) $provNombre, ENT_QUOTES, 'UTF-8'); ?>">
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
                                <td class="px-3 py-2 text-center whitespace-nowrap">
                                    <a href="product_show.php?id=<?php echo $p['id']; ?>"
                                        class="text-gray-600 hover:text-gray-900 mx-1" title="Ver detalle">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($can_manage_products && !$p['deleted_at']): ?>
                                        <a href="product_edit.php?id=<?php echo $p['id']; ?>"
                                            class="text-blue-500 hover:text-blue-700 mx-1" title="Editar [Enter]">
                                            <i class="fas fa-edit"></i>
                                        </a>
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
        </section>

        <?php if ($pagination['total_pages'] > 1): ?>
            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mt-4 bg-white px-4 py-3 rounded-lg shadow-sm border border-gray-200">
                <div class="text-sm text-gray-600">Pág <?php echo $pagination['current_page']; ?> de <?php echo $pagination['total_pages']; ?></div>
                <div class="flex flex-wrap gap-1">
                    <?php for ($i = max(1, $page - 2); $i <= min($pagination['total_pages'], $page + 2); $i++): ?>
                        <a href="?page=<?php echo $i; ?>&q=<?php echo urlencode($search); ?>&categoria=<?php echo urlencode($categoria_filtro); ?>&marca=<?php echo urlencode($marca_filtro); ?>&proveedor=<?php echo urlencode($proveedor_filtro); ?>"
                            class="pagination-item <?php echo $i == $page ? 'active' : 'hover:bg-gray-50'; ?> rounded">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        const Utils = {
            showNotification: (msg, type = 'success') => {
                const el = document.createElement('div');
                el.className = `fixed bottom-5 right-5 z-[100] px-6 py-3 rounded-lg text-white font-bold shadow-2xl fade-out ${type === 'success' ? 'bg-green-600' : 'bg-red-600'}`;
                el.innerText = msg;
                document.body.appendChild(el);
                setTimeout(() => el.remove(), 3500);
            }
        };

        const Exporter = {
            getBasicPdfRows: () => {
                const rows = [];
                document.querySelectorAll('#products_table tbody tr').forEach(tr => {
                    const marcaId = tr.dataset.marcaId || '-';
                    const marcaNombre = tr.dataset.marca || '-';
                    const provId = tr.dataset.proveedorId || '-';
                    const provNombre = tr.dataset.proveedor || '-';

                    rows.push([
                        tr.dataset.id || '-',
                        tr.dataset.nombre || '-',
                        tr.dataset.descripcion || '-',
                        tr.dataset.codigo || '-',
                        marcaId !== '-' || marcaNombre !== '-' ? `${marcaId} - ${marcaNombre}` : '-',
                        provId !== '-' || provNombre !== '-' ? `${provId} - ${provNombre}` : '-'
                    ]);
                });
                return rows;
            },

            getTableRows: () => {
                const rows = [];
                document.querySelectorAll('#products_table tbody tr').forEach(tr => {
                    const cells = tr.querySelectorAll('td');
                    if (cells.length >= 6) {
                        rows.push([
                            cells[0].innerText.trim(),
                            cells[1].querySelector('.font-semibold')?.innerText.trim() || cells[1].innerText.trim(),
                            cells[2].innerText.trim(),
                            cells[3].innerText.trim(),
                            cells[4].innerText.trim(),
                            cells[5].innerText.trim()
                        ]);
                    }
                });
                return rows;
            },

            exportPDF: () => {
                if (!window.jspdf || !window.jspdf.jsPDF) {
                    Utils.showNotification('No se cargó la librería jsPDF', 'error');
                    return;
                }
                const {
                    jsPDF
                } = window.jspdf;
                const doc = new jsPDF({
                    orientation: 'landscape'
                });
                doc.setFontSize(14);
                doc.text('Listado Básico de Productos', 14, 15);
                doc.setFontSize(9);
                doc.text(`Generado: ${new Date().toLocaleString('es-AR')}`, 14, 21);

                if (typeof doc.autoTable === 'function') {
                    doc.autoTable({
                        startY: 25,
                        head: [
                            ['ID', 'Nombre', 'Descripción', 'Código Barras', 'Marca (ID - Nombre)', 'Proveedor (ID - Nombre)']
                        ],
                        body: Exporter.getBasicPdfRows(),
                        styles: {
                            fontSize: 8,
                            cellPadding: 2
                        },
                        headStyles: {
                            fillColor: [37, 99, 235]
                        }
                    });
                }
                doc.save('productos_basico.pdf');
            },

            exportExcel: () => {
                if (typeof XLSX === 'undefined') {
                    Utils.showNotification('No se cargó la librería XLSX', 'error');
                    return;
                }
                const data = [
                    ['Código', 'Descripción', 'Categoría', 'Costo', 'Precio', 'Stock'],
                    ...Exporter.getTableRows()
                ];
                const ws = XLSX.utils.aoa_to_sheet(data);
                const wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Productos');
                XLSX.writeFile(wb, 'productos.xlsx');
            }
        };

        function confirmDelete(id, name) {
            if (!confirm(`¿Eliminar el producto "${name}"?`)) {
                return;
            }

            const url = new URL(window.location.href);
            url.searchParams.set('delete_id', id);
            window.location.href = url.toString();
        }

        let selectedRow = null;
        document.querySelectorAll('#products_table tbody tr').forEach(tr => {
            tr.addEventListener('click', (e) => {
                if (e.target.closest('a, button')) return;
                if (selectedRow) selectedRow.classList.remove('row-selected');
                selectedRow = tr;
                selectedRow.classList.add('row-selected');
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'F2') {
                e.preventDefault();
                window.location.href = 'product_create.php';
            } else if (e.key === 'F3') {
                e.preventDefault();
                const input = document.getElementById('search_input');
                if (input) {
                    input.focus();
                    input.select();
                }
            } else if (e.key === 'Enter' && selectedRow && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'SELECT') {
                const id = selectedRow.dataset.id;
                if (id) {
                    window.location.href = `product_edit.php?id=${id}`;
                }
            }
        });
    </script>
</body>

</html>
