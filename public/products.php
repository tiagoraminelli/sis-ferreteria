<?php
require_once __DIR__ . '/../app/bootstrap.php';
checkSession();

// Configuración inicial
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

// Generar token CSRF para seguridad
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = checkAdmin();
$can_manage_products = $is_admin || hasRole('kiosquero');

/**
 * Clase para manejar la lógica de productos
 */
require_once __DIR__ . '/../app/controllers/productcontroller.php';

// Procesar mensajes GET
if (isset($_GET['msg'])) {
    $productManager->processGetMessage($_GET['msg']);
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
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Productos - <?php echo APP_NAME; ?></title>
    <script src="assets/js/tailwindcss.js"></script>
    <link href="assets/css/fontawesome.min.css" rel="stylesheet">
    <!-- Librerías para exportación -->
    <script src="assets/js/jspdf.umd.min.js"></script>
    <script src="assets/js/jspdf.plugin.autotable.min.js"></script>
    <script src="assets/js/xlsx.full.min.js"></script>
    <style>
        .row-selected { background-color: #fef3c7; }
        .pagination-item {
            @apply px-3 py-1 border border-gray-300 text-sm font-medium;
        }
        .pagination-item.active {
            @apply bg-blue-600 text-white border-blue-600;
        }
        .pagination-item.disabled {
            @apply text-gray-400 cursor-not-allowed;
        }
        .fade-out {
            animation: fadeOut 0.5s ease-out;
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
    </style>
</head>
<body class="bg-gray-100 flex flex-col min-h-screen pb-10">
    <?php include __DIR__ . '/../includes/nav.php'; ?>

    <div class="max-w-7xl mx-auto px-4 py-4 w-full flex-1">

        <!-- Toolbar Superior -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-4 bg-white p-3 rounded-lg shadow-sm border border-gray-200 gap-2">
            <h1 class="text-xl font-bold text-gray-800"><i class="fas fa-boxes mr-2"></i>Catálogo</h1>
            
            <form action="" method="GET" class="flex-1 max-w-lg mx-0 md:mx-6 flex flex-col sm:flex-row gap-2 w-full md:w-auto">
                <div class="flex flex-1 gap-2">
                    <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" 
                           class="flex-1 border border-gray-300 rounded px-3 py-1 text-sm focus:ring-2 focus:ring-blue-500" 
                           placeholder="Buscar por nombre o código... [F3]" id="search_input">
                    
                    <select name="categoria" class="border border-gray-300 rounded px-3 py-1 text-sm">
                        <option value="">Todas las categorías</option>
                        <?php foreach ($categorias as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>" <?php echo $categoria_filtro == $cat['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <button type="submit" class="bg-gray-200 px-3 py-1 rounded hover:bg-gray-300 text-gray-600">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </form>

            <div class="flex gap-2 w-full md:w-auto justify-end">
                <?php if ($can_manage_products): ?>
                    <button onclick="openModal()" class="bg-blue-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-blue-700 shadow-sm whitespace-nowrap">
                        <i class="fas fa-plus mr-1"></i> [F2] Nuevo
                    </button>
                <?php endif; ?>
                
                <button onclick="exportPDF()" class="bg-red-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-red-700 shadow-sm whitespace-nowrap">
                    <i class="fas fa-file-pdf mr-1"></i> PDF
                </button>

                <button onclick="exportExcel()" class="bg-green-600 text-white px-3 py-1 rounded text-sm font-bold hover:bg-green-700 shadow-sm whitespace-nowrap">
                    <i class="fas fa-file-excel mr-1"></i> EXCEL
                </button>

                <?php if ($is_admin): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['show_deleted' => $show_deleted ? '0' : '1', 'page' => 1])); ?>" 
                       class="text-xs text-gray-500 hover:text-red-500 underline flex items-center ml-2">
                        <?php echo $show_deleted ? 'Ocultar Papelera' : 'Ver Papelera'; ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Información de resultados -->
        <div class="flex justify-between items-center mb-2 text-sm text-gray-600">
            <span>Mostrando <?php echo count($productos); ?> de <?php echo $pagination['total_items']; ?> productos</span>
            <?php if (!empty($search) || !empty($categoria_filtro)): ?>
                <a href="products.php" class="text-blue-600 hover:underline">
                    <i class="fas fa-times-circle mr-1"></i>Limpiar filtros
                </a>
            <?php endif; ?>
        </div>

        <!-- Tabla Densa -->
        <div class="bg-white rounded-lg shadow border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto max-h-[60vh]">
                <table class="min-w-full divide-y divide-gray-200" id="products_table">
                    <thead class="bg-gray-50 sticky top-0 shadow-sm">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-32">Código</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Descripción</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Categoría</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Costo</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Precio</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Stock</th>
                            <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-20">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($productos as $p): ?>
                            <tr class="group cursor-default hover:bg-gray-50 transition-colors <?php echo $p['deleted_at'] ? 'opacity-50 bg-gray-100' : ''; ?>" 
                                data-id="<?php echo $p['id']; ?>">
                                <td class="px-3 py-2 font-mono text-xs text-gray-500">
                                    <?php if ($p['codigo_barra']): ?>
                                        <i class="fas fa-barcode mr-1 opacity-50"></i>
                                        <span class="font-mono"><?php echo htmlspecialchars($p['codigo_barra']); ?></span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="font-semibold text-gray-800"><?php echo htmlspecialchars($p['nombre']); ?></div>
                                    <?php if ($p['descripcion']): ?>
                                        <div class="text-xs text-gray-400 truncate max-w-xs"><?php echo htmlspecialchars($p['descripcion']); ?></div>
                                    <?php endif; ?>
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
                                        <?php echo round($p['stock'], 3); ?>
                                    </span>
                                    <span class="text-xs font-normal text-gray-400 ml-1">
                                        <?php echo htmlspecialchars($p['unidad'] ?? 'u'); ?>
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <?php if ($can_manage_products): ?>
                                        <?php if (!$p['deleted_at']): ?>
                                            <button onclick='editProduct(<?php echo json_encode($p); ?>)' 
                                                    class="text-blue-500 hover:text-blue-700 mx-1" 
                                                    title="Editar [Enter]">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button onclick="confirmDelete(<?php echo $p['id']; ?>, '<?php echo addslashes($p['nombre']); ?>')" 
                                                    class="text-red-400 hover:text-red-600 mx-1" 
                                                    title="Eliminar">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        <?php elseif ($is_admin): ?>
                                            <button onclick="confirmRestore(<?php echo $p['id']; ?>, '<?php echo addslashes($p['nombre']); ?>')" 
                                                    class="text-green-500 hover:text-green-700 mx-1" 
                                                    title="Restaurar">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($productos)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-12 text-gray-400">
                                    <i class="fas fa-box-open text-4xl mb-2 block"></i>
                                    No se encontraron productos
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Paginación -->
        <?php if ($pagination['total_pages'] > 1): ?>
        <div class="flex justify-between items-center mt-4 bg-white p-3 rounded-lg shadow-sm border border-gray-200">
            <div class="text-sm text-gray-600">
                Página <?php echo $pagination['current_page']; ?> de <?php echo $pagination['total_pages']; ?>
            </div>
            <div class="flex gap-1">
                <?php if ($pagination['has_previous']): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>" 
                       class="pagination-item rounded-l hover:bg-gray-50">
                        <i class="fas fa-angle-double-left"></i>
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['previous_page']])); ?>" 
                       class="pagination-item hover:bg-gray-50">
                        <i class="fas fa-angle-left"></i>
                    </a>
                <?php endif; ?>
                
                <?php
                $start = max(1, $pagination['current_page'] - 2);
                $end = min($pagination['total_pages'], $pagination['current_page'] + 2);
                
                for ($i = $start; $i <= $end; $i++): 
                ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                       class="pagination-item <?php echo $i == $pagination['current_page'] ? 'active' : 'hover:bg-gray-50'; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($pagination['has_next']): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['next_page']])); ?>" 
                       class="pagination-item hover:bg-gray-50">
                        <i class="fas fa-angle-right"></i>
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $pagination['total_pages']])); ?>" 
                       class="pagination-item rounded-r hover:bg-gray-50">
                        <i class="fas fa-angle-double-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal Producto (Agregar/Editar) -->
    <div id="productModal" class="fixed inset-0 z-50 hidden flex items-center justify-center">
        <div class="fixed inset-0 bg-gray-900 bg-opacity-50" onclick="closeModal()"></div>
        <div class="bg-white rounded-lg shadow-xl w-full max-w-3xl z-10 overflow-hidden transform transition-all">
            <div class="bg-gray-800 text-white px-4 py-3 flex justify-between items-center">
                <h3 class="font-bold border-l-4 border-yellow-500 pl-2" id="modalTitle">Nuevo Producto</h3>
                <button onclick="closeModal()" class="text-gray-400 hover:text-white"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" class="p-6" id="productForm">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="id" id="prodId">
                
                <div class="grid grid-cols-2 gap-4">
                    <!-- Columna 1 -->
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-500">Nombre *</label>
                            <input type="text" name="nombre" id="prodNombre" required 
                                   class="w-full border p-2 rounded focus:ring-2 focus:ring-blue-500">
                        </div>
                         <div>
                            <label class="block text-xs font-bold text-gray-500">Código Barras</label>
                            <div class="relative">
                                <i class="fas fa-barcode absolute left-2 top-3 text-gray-400"></i>
                                <input type="text" name="codigo_barra" id="prodCodigo" 
                                       class="w-full border p-2 pl-8 rounded focus:ring-2 focus:ring-blue-500 font-mono">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500">Categoría *</label>
                            <select name="categoria_id" id="prodCategoria" required class="w-full border p-2 rounded">
                                <?php foreach ($categorias as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                             <label class="block text-xs font-bold text-gray-500">Descripción</label>
                             <textarea name="descripcion" id="prodDesc" rows="2" 
                                       class="w-full border p-2 rounded"></textarea>
                        </div>
                    </div>
                    
                    <!-- Columna 2 -->
                    <div class="space-y-3 bg-gray-50 p-3 rounded">
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-bold text-gray-500">Costo</label>
                                <input type="number" step="0.01" name="precio_costo" id="prodCosto" 
                                       class="w-full border p-2 rounded" oninput="calcPrice()">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500">Margen %</label>
                                <input type="number" step="0.01" name="margen_ganancia" id="prodMargen" value="30" 
                                       class="w-full border p-2 rounded" oninput="calcPrice()">
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-bold text-blue-600">PRECIO VENTA *</label>
                            <input type="number" step="0.01" name="precio" id="prodPrecio" required 
                                   class="w-full border-2 border-blue-500 p-2 rounded text-lg font-bold">
                        </div>
                        
                        <div class="grid grid-cols-2 gap-2">
                             <div>
                                <label class="block text-xs font-bold text-gray-500">Stock Inicial</label>
                                <input type="number" step="0.001" name="stock" id="prodStock" required value="0" 
                                       class="w-full border p-2 rounded">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500">Mínimo (Alerta)</label>
                                <input type="number" step="0.001" name="stock_minimo" id="prodMin" value="5" 
                                       class="w-full border p-2 rounded">
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-bold text-gray-500">Unidad Medida</label>
                            <select name="unidad_medida_id" id="prodUnidad" class="w-full border p-2 rounded text-sm">
                                <option value="">Estándar (Unidad)</option>
                                <?php foreach ($unidades as $u): ?>
                                    <option value="<?php echo $u['id']; ?>">
                                        <?php echo htmlspecialchars($u['nombre']); ?> (<?php echo htmlspecialchars($u['abreviatura']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-3 border-t pt-4">
                    <button type="button" onclick="closeModal()" 
                            class="px-4 py-2 text-gray-600 hover:bg-gray-100 rounded transition-colors">
                        Cancelar
                    </button>
                    <button type="submit" name="add_product" id="submitBtn" 
                            class="bg-blue-600 text-white px-6 py-2 rounded font-bold hover:bg-blue-700 transition-colors">
                        Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Script de Lógica UI -->
    <script>
        // ==================== UTILIDADES ====================
        const Utils = {
            formatCurrency: (value) => {
                return new Intl.NumberFormat('es-AR', { 
                    minimumFractionDigits: 2, 
                    maximumFractionDigits: 2 
                }).format(value);
            },
            
            showNotification: (message, type = 'success') => {
                const colors = {
                    success: 'bg-green-100 text-green-700 border-green-400',
                    error: 'bg-red-100 text-red-700 border-red-400',
                    warning: 'bg-yellow-100 text-yellow-700 border-yellow-400',
                    info: 'bg-blue-100 text-blue-700 border-blue-400'
                };
                
                const notification = document.createElement('div');
                notification.className = `fixed top-4 right-4 z-50 px-4 py-2 rounded-lg border ${colors[type]} shadow-lg transition-opacity duration-500`;
                notification.innerHTML = message;
                
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    notification.classList.add('fade-out');
                    setTimeout(() => notification.remove(), 500);
                }, 3000);
            }
        };

        // ==================== NAVEGACIÓN POR TECLADO ====================
        class KeyboardNavigation {
            constructor() {
                this.selectedIndex = -1;
                this.rows = [];
                this.init();
            }
            
            init() {
                this.updateRows();
                document.addEventListener('keydown', (e) => this.handleKeyDown(e));
            }
            
            updateRows() {
                this.rows = Array.from(document.querySelectorAll('#products_table tbody tr'));
            }
            
            handleKeyDown(e) {
                if (document.getElementById('productModal').classList.contains('hidden')) {
                    switch(e.key) {
                        case 'ArrowDown':
                            e.preventDefault();
                            this.selectRow(Math.min(this.selectedIndex + 1, this.rows.length - 1));
                            break;
                        case 'ArrowUp':
                            e.preventDefault();
                            this.selectRow(Math.max(this.selectedIndex - 1, 0));
                            break;
                        case 'Enter':
                            if (this.selectedIndex >= 0) {
                                const btn = this.rows[this.selectedIndex].querySelector('button[title*="Editar"]');
                                if (btn) btn.click();
                            }
                            break;
                        case 'Delete':
                            if (this.selectedIndex >= 0) {
                                const btn = this.rows[this.selectedIndex].querySelector('button[title*="Eliminar"]');
                                if (btn) btn.click();
                            }
                            break;
                    }
                }
            }
            
            selectRow(index) {
                if (index < 0 || index >= this.rows.length) return;
                
                if (this.selectedIndex >= 0) {
                    this.rows[this.selectedIndex].classList.remove('row-selected');
                }
                
                this.selectedIndex = index;
                this.rows[this.selectedIndex].classList.add('row-selected');
                this.rows[this.selectedIndex].scrollIntoView({block: 'nearest'});
            }
        }

        // ==================== MODAL PRODUCTO ====================
        class ProductModal {
            constructor() {
                this.modal = document.getElementById('productModal');
                this.form = document.getElementById('productForm');
                this.title = document.getElementById('modalTitle');
                this.submitBtn = document.getElementById('submitBtn');
                this.init();
            }
            
            init() {
                // Atajos de teclado
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'F2') {
                        e.preventDefault();
                        this.open();
                    }
                    if (e.key === 'Escape') {
                        this.close();
                    }
                });
            }
            
            open(product = null) {
                if (product) {
                    this.title.innerText = 'Editar Producto';
                    this.submitBtn.name = 'update_product';
                    this.submitBtn.innerText = 'Actualizar';
                    
                    document.getElementById('prodId').value = product.id;
                    document.getElementById('prodNombre').value = product.nombre;
                    document.getElementById('prodCodigo').value = product.codigo_barra || '';
                    document.getElementById('prodDesc').value = product.descripcion || '';
                    document.getElementById('prodCosto').value = product.precio_costo;
                    document.getElementById('prodMargen').value = product.margen_ganancia;
                    document.getElementById('prodPrecio').value = product.precio;
                    document.getElementById('prodStock').value = product.stock;
                    document.getElementById('prodMin').value = product.stock_minimo;
                    document.getElementById('prodUnidad').value = product.unidad_medida_id || '';
                    document.getElementById('prodCategoria').value = product.categoria_id;
                } else {
                    this.title.innerText = 'Nuevo Producto';
                    this.submitBtn.name = 'add_product';
                    this.submitBtn.innerText = 'Guardar';
                    
                    // Resetear campos
                    document.getElementById('prodId').value = '';
                    document.getElementById('prodNombre').value = '';
                    document.getElementById('prodCodigo').value = '';
                    document.getElementById('prodDesc').value = '';
                    document.getElementById('prodCosto').value = '';
                    document.getElementById('prodMargen').value = '30';
                    document.getElementById('prodPrecio').value = '';
                    document.getElementById('prodStock').value = '0';
                    document.getElementById('prodMin').value = '5';
                    document.getElementById('prodUnidad').value = '';
                    document.getElementById('prodCategoria').value = '';
                }
                
                this.modal.classList.remove('hidden');
                document.getElementById('prodNombre').focus();
            }
            
            close() {
                this.modal.classList.add('hidden');
            }
            
            calcPrice() {
                const costo = parseFloat(document.getElementById('prodCosto').value) || 0;
                const margen = parseFloat(document.getElementById('prodMargen').value) || 0;
                
                if (costo > 0) {
                    const precio = costo * (1 + (margen / 100));
                    document.getElementById('prodPrecio').value = precio.toFixed(2);
                }
            }
        }

        // ==================== EXPORTADORES ====================
        class Exporter {
            static async exportPDF() {
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF();
                
                // Título
                doc.setFontSize(16);
                doc.text("Listado de Productos", 14, 22);
                
                // Fecha y filtros
                const fecha = new Date().toLocaleDateString('es-AR');
                doc.setFontSize(10);
                doc.text(`Fecha: ${fecha}`, 14, 28);
                
                const searchParams = new URLSearchParams(window.location.search);
                if (searchParams.get('q')) {
                    doc.text(`Búsqueda: ${searchParams.get('q')}`, 14, 34);
                }
                
                // Obtener datos de la tabla
                const table = document.getElementById('products_table');
                const rows = Array.from(table.querySelectorAll('tbody tr:not(.no-data)'));
                
                const data = rows.map(row => {
                    const cells = Array.from(row.querySelectorAll('td'));
                    return [
                        cells[0]?.textContent.trim().replace(/[−-]/g, '') || '',
                        cells[1]?.querySelector('.font-semibold')?.textContent.trim() || '',
                        cells[2]?.textContent.trim() || '',
                        cells[3]?.textContent.trim() || '',
                        cells[4]?.textContent.trim() || '',
                        cells[5]?.textContent.trim().split(' ')[0] || ''
                    ];
                });
                
                doc.autoTable({
                    startY: 40,
                    head: [["Código", "Producto", "Categoría", "Costo", "Precio", "Stock"]],
                    body: data,
                    styles: { fontSize: 8 },
                    headStyles: { fillColor: [220, 38, 38] }
                });
                
                doc.save(`productos_${new Date().toISOString().slice(0,10)}.pdf`);
                
                Utils.showNotification('PDF exportado correctamente', 'success');
            }
            
            static exportExcel() {
                const table = document.getElementById('products_table');
                const rows = Array.from(table.querySelectorAll('tbody tr:not(.no-data)'));
                
                const data = [];
                
                // Encabezados
                data.push(['Código', 'Producto', 'Descripción', 'Categoría', 'Costo', 'Precio', 'Stock', 'Unidad', 'Stock Mínimo']);
                
                // Datos
                rows.forEach(row => {
                    const cells = Array.from(row.querySelectorAll('td'));
                    if (cells.length > 0) {
                        const codigo = cells[0]?.textContent.trim().replace(/[−-]/g, '') || '';
                        const nombre = cells[1]?.querySelector('.font-semibold')?.textContent.trim() || '';
                        const descripcion = cells[1]?.querySelector('.text-xs.text-gray-400')?.textContent.trim() || '';
                        const categoria = cells[2]?.textContent.trim() || '';
                        const costo = cells[3]?.textContent.trim().replace('$', '') || '0';
                        const precio = cells[4]?.textContent.trim().replace('$', '') || '0';
                        const stockTexto = cells[5]?.textContent.trim() || '';
                        
                        const stockMatch = stockTexto.match(/([\d.]+)\s*(.*)/);
                        const stock = stockMatch ? stockMatch[1] : stockTexto;
                        const unidad = stockMatch ? stockMatch[2] : '';
                        
                        const stockMinimo = row.dataset.stockMinimo || '0';
                        
                        data.push([codigo, nombre, descripcion, categoria, costo, precio, stock, unidad, stockMinimo]);
                    }
                });
                
                const wb = XLSX.utils.book_new();
                const ws = XLSX.utils.aoa_to_sheet(data);
                
                const colWidths = [
                    { wch: 15 }, { wch: 30 }, { wch: 40 }, { wch: 15 },
                    { wch: 12 }, { wch: 12 }, { wch: 10 }, { wch: 8 }, { wch: 12 }
                ];
                ws['!cols'] = colWidths;
                
                XLSX.utils.book_append_sheet(wb, ws, "Productos");
                XLSX.writeFile(wb, `productos_${new Date().toISOString().slice(0,10)}.xlsx`);
                
                Utils.showNotification('Excel exportado correctamente', 'success');
            }
        }

        // ==================== CONFIRMACIONES ====================
        class ConfirmDialog {
            static delete(id, name) {
                if (confirm(`¿Está seguro que desea eliminar "${name}"?`)) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="delete_product" value="1">
                        <input type="hidden" name="id" value="${id}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            }
            
            static restore(id, name) {
                if (confirm(`¿Restaurar el producto "${name}"?`)) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="restore_product" value="1">
                        <input type="hidden" name="id" value="${id}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            }
        }

        // ==================== INICIALIZACIÓN ====================
        const keyboardNav = new KeyboardNavigation();
        const productModal = new ProductModal();
        
        // Exponer funciones globales para compatibilidad
        window.openModal = () => productModal.open();
        window.closeModal = () => productModal.close();
        window.editProduct = (p) => productModal.open(p);
        window.calcPrice = () => productModal.calcPrice();
        window.confirmDelete = (id, name) => ConfirmDialog.delete(id, name);
        window.confirmRestore = (id, name) => ConfirmDialog.restore(id, name);
        window.exportPDF = () => Exporter.exportPDF();
        window.exportExcel = () => Exporter.exportExcel();
        
        // Enfocar búsqueda con F3
        document.addEventListener('keydown', (e) => {
            if (e.key === 'F3') {
                e.preventDefault();
                document.getElementById('search_input').focus();
            }
        });
    </script>   
</body>
</html>