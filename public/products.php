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
$search = $_GET['q'] ?? '';
$categoria_filtro = $_GET['categoria'] ?? '';
$page = $_GET['page'] ?? 1;

$productRepo->setFilters($show_deleted, $search, $categoria_filtro);
$productos = $productRepo->getPaginatedProducts($page);
$pagination = $productRepo->getPaginationInfo();

// Datos auxiliares para filtros
$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
$unidades = $pdo->query("SELECT * FROM unidades_medida ORDER BY nombre")->fetchAll();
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
                    <a href="bulk_update.php" class="bg-orange-500 text-white px-3 py-1 rounded text-sm font-bold hover:bg-orange-600 shadow-sm transition-all inline-flex items-center">
                        <i class="fas fa-layer-group mr-1"></i> Act. Masiva
                    </a>
                    <a href="product_create.php" id="newProductBtn" class="bg-blue-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-blue-700 shadow-sm inline-flex items-center">
                        <i class="fas fa-plus mr-1"></i> [F2] Nuevo
                    </a>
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
                            <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase w-24">Acción</th>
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
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF();
                doc.text('Catálogo de Productos', 14, 15);
                if (typeof doc.autoTable === 'function') {
                    doc.autoTable({
                        startY: 22,
                        head: [['Código', 'Descripción', 'Categoría', 'Costo', 'Precio', 'Stock']],
                        body: Exporter.getTableRows()
                    });
                }
                doc.save('productos.pdf');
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
