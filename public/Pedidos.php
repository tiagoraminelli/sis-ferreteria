<?php
require_once __DIR__ . '/../app/bootstrap.php';
checkSession();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../app/Controllers/PedidoController.php';

$pedidoManager = new PedidoManager($pdo);

/* =========================
   PAGINACIÓN
========================= */

$items_per_page = 6; // Aumentado a 15 para mejor usabilidad
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

// Total registros
$total_items = $pdo->query("SELECT COUNT(*) FROM pedidos")->fetchColumn();
$total_pages = max(1, ceil($total_items / $items_per_page));

$page = min($page, $total_pages);
$offset = ($page - 1) * $items_per_page;

/* =========================
   POST
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($_POST['action'] === 'add') {
        if ($pedidoManager->addPedido($_POST)) {
            header("Location: pedidos.php?msg=added&page=" . $page);
            exit;
        }
    }

    if ($_POST['action'] === 'update') {
        if ($pedidoManager->updatePedido($_POST)) {
            header("Location: pedidos.php?msg=updated&page=" . $page);
            exit;
        }
    }

    if ($_POST['action'] === 'delete') {
        $pedidoManager->deletePedido($_POST['id']);
        
        // Verificar si después de eliminar la página actual queda vacía
        $remaining = $pdo->query("SELECT COUNT(*) FROM pedidos")->fetchColumn();
        $new_page = min($page, max(1, ceil($remaining / $items_per_page)));
        
        header("Location: pedidos.php?msg=deleted&page=" . $new_page);
        exit;
    }
}

if (isset($_GET['msg'])) {
    $pedidoManager->processGetMessage($_GET['msg']);
}

$message = $pedidoManager->getMessage();

/* =========================
   QUERY CON LIMIT
========================= */

$stmt = $pdo->prepare("
    SELECT p.*, c.nombre as categoria
    FROM pedidos p
    LEFT JOIN categorias c ON p.categoria_id = c.id
    ORDER BY p.id DESC
    LIMIT :limit OFFSET :offset
");

$stmt->bindValue(':limit', $items_per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();

// Calcular rango mostrado
$start_item = $offset + 1;
$end_item = min($offset + $items_per_page, $total_items);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos</title>
    <script src="assets/js/tailwindcss.js"></script>
    <link href="assets/css/fontawesome.min.css" rel="stylesheet">
    <style>
        .pagination-item {
            @apply px-3 py-1 border border-gray-300 text-sm font-medium transition-colors duration-200;
        }
        .pagination-item.active {
            @apply bg-blue-600 text-white border-blue-600;
        }
        .pagination-item:not(.active):not(.disabled):hover {
            @apply bg-gray-50;
        }
        .pagination-item.disabled {
            @apply text-gray-400 cursor-not-allowed bg-gray-50;
        }
        .badge {
            @apply inline-block px-2 py-1 rounded-full text-xs font-medium;
        }
        .badge-success {
            @apply bg-green-100 text-green-800;
        }
        .badge-warning {
            @apply bg-yellow-100 text-yellow-800;
        }
    </style>
</head>

<body class="bg-gray-100">
    <?php include __DIR__ . '/../includes/nav.php'; ?>
    
    <div class="max-w-6xl mx-auto py-6 px-4">

        <!-- Header con contador -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4 bg-white p-4 rounded-lg shadow-sm border">
            <div class="flex items-center gap-3">
                <div class="bg-blue-100 p-2 rounded-lg">
                    <i class="fas fa-clipboard-list text-blue-600"></i>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-gray-800">Pedidos</h1>
                    <p class="text-sm text-gray-500">
                        Total: <span class="font-semibold"><?= number_format($total_items) ?></span> pedidos
                        <?php if ($total_items > 0): ?>
                            · Mostrando <span class="font-semibold"><?= $start_item ?>-<?= $end_item ?></span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <button onclick="openModal()" 
                class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors duration-200 flex items-center gap-2 whitespace-nowrap">
                <i class="fas fa-plus"></i>
                <span>Nuevo Pedido</span>
            </button>
        </div>

        <!-- Mensajes -->
        <?php if ($message): ?>
            <div class="mb-4">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- Tabla -->
        <div class="bg-white rounded-lg shadow-sm border overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Código</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nombre</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Cant.</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Proveedor</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Categoría</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Estado</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($pedidos)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-12 text-gray-400">
                                    <i class="fas fa-clipboard-list text-4xl mb-2 block"></i>
                                    No hay pedidos cargados
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($pedidos as $p): ?>
                                <tr class="hover:bg-gray-50 transition-colors <?= $p['visible'] ? '' : 'opacity-40' ?>">
                                    <td class="px-4 py-3 font-mono text-sm">
                                        <?php if ($p['codigo']): ?>
                                            <span class="bg-gray-100 px-2 py-1 rounded"><?= htmlspecialchars($p['codigo']) ?></span>
                                        <?php else: ?>
                                            <span class="text-gray-400">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900"><?= htmlspecialchars($p['nombre']) ?></div>
                                        <?php if ($p['descripcion']): ?>
                                            <div class="text-xs text-gray-500 truncate max-w-xs"><?= htmlspecialchars($p['descripcion']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="bg-blue-100 text-blue-800 font-semibold px-2 py-1 rounded text-xs">
                                            <?= $p['cantidad'] ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= htmlspecialchars($p['proveedor'] ?? '-') ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="text-xs bg-gray-100 px-2 py-1 rounded text-gray-600">
                                            <?= htmlspecialchars($p['categoria'] ?? 'Sin categoría') ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <?php if ($p['estado'] === 'comprado'): ?>
                                            <span class="badge badge-success">
                                                <i class="fas fa-check-circle mr-1 text-xs"></i>Comprado
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">
                                                <i class="fas fa-clock mr-1 text-xs"></i>Pendiente
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <div class="flex justify-center items-center space-x-2">
                                            <button onclick='editPedido(<?= json_encode($p) ?>)' 
                                                class="text-blue-500 hover:text-blue-700 transition-colors duration-200"
                                                title="Editar">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <form method="POST" class="inline" 
                                                  onsubmit="return confirm('¿Estás seguro de eliminar este pedido?');">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                <button type="submit" 
                                                        class="text-red-500 hover:text-red-700 transition-colors duration-200"
                                                        title="Eliminar">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Paginación mejorada -->
        <?php if ($total_pages > 1): ?>
        <div class="mt-6 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-sm text-gray-600 order-2 sm:order-1">
                Página <span class="font-medium"><?= $page ?></span> de <span class="font-medium"><?= $total_pages ?></span>
            </div>
            
            <div class="flex gap-1 order-1 sm:order-2">
                <!-- Botón Primera página -->
                <a href="?page=1" 
                   class="pagination-item rounded-l <?= $page <= 1 ? 'disabled' : '' ?>"
                   <?= $page <= 1 ? 'aria-disabled="true"' : '' ?>>
                    <i class="fas fa-angle-double-left"></i>
                </a>
                
                <!-- Botón Anterior -->
                <a href="?page=<?= $page - 1 ?>" 
                   class="pagination-item <?= $page <= 1 ? 'disabled' : '' ?>"
                   <?= $page <= 1 ? 'aria-disabled="true"' : '' ?>>
                    <i class="fas fa-angle-left"></i>
                </a>
                
                <!-- Números de página (máximo 5) -->
                <?php
                $start = max(1, min($page - 2, $total_pages - 4));
                $end = min($total_pages, max($page + 2, 5));
                
                for ($i = $start; $i <= $end; $i++): 
                ?>
                    <a href="?page=<?= $i ?>" 
                       class="pagination-item <?= $i == $page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                
                <!-- Botón Siguiente -->
                <a href="?page=<?= $page + 1 ?>" 
                   class="pagination-item <?= $page >= $total_pages ? 'disabled' : '' ?>"
                   <?= $page >= $total_pages ? 'aria-disabled="true"' : '' ?>>
                    <i class="fas fa-angle-right"></i>
                </a>
                
                <!-- Botón Última página -->
                <a href="?page=<?= $total_pages ?>" 
                   class="pagination-item rounded-r <?= $page >= $total_pages ? 'disabled' : '' ?>"
                   <?= $page >= $total_pages ? 'aria-disabled="true"' : '' ?>>
                    <i class="fas fa-angle-double-right"></i>
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal -->
    <div id="modal" class="fixed inset-0 bg-black bg-opacity-50 hidden flex items-center justify-center z-50">
        <div class="bg-white w-full max-w-2xl rounded-lg shadow-xl p-6 m-4 max-h-screen overflow-y-auto">
            <div class="flex justify-between items-center mb-4 pb-2 border-b">
                <h2 class="text-lg font-bold text-gray-800" id="modalTitle">Nuevo Pedido</h2>
                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="id" id="pedidoId">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="page" value="<?= $page ?>">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-gray-500 mb-1">Nombre *</label>
                        <input type="text" name="nombre" id="nombre"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                            required>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Código</label>
                        <input type="text" name="codigo" id="codigo"
                            class="w-full border border-gray-300 rounded-lg p-2 font-mono focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Cantidad</label>
                        <input type="number" name="cantidad" id="cantidad" value="1" min="1"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Proveedor</label>
                        <input type="text" name="proveedor" id="proveedor"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Categoría</label>
                        <select name="categoria_id" id="categoria"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500">
                            <option value="">Sin categoría</option>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= $c['id'] ?>">
                                    <?= htmlspecialchars($c['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-1">Estado</label>
                        <select name="estado" id="estado"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500">
                            <option value="pendiente">Pendiente</option>
                            <option value="comprado">Comprado</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-gray-500 mb-1">Descripción</label>
                        <textarea name="descripcion" id="descripcion" rows="2"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500"></textarea>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-gray-500 mb-1">Observaciones</label>
                        <textarea name="observaciones" id="observaciones" rows="2"
                            class="w-full border border-gray-300 rounded-lg p-2 focus:ring-2 focus:ring-blue-500"></textarea>
                    </div>

                    <div class="md:col-span-2">
                        <label class="flex items-center gap-2 text-sm cursor-pointer">
                            <input type="checkbox" name="visible" id="visible" checked class="rounded text-blue-600">
                            <span>Visible en listados</span>
                        </label>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-3 pt-4 border-t">
                    <button type="button" onclick="closeModal()"
                        class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors duration-200">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors duration-200 flex items-center gap-2">
                        <i class="fas fa-save"></i>
                        Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    // Función para abrir el modal
    function openModal() {
        document.getElementById('modal').classList.remove('hidden');
        document.getElementById('modalTitle').innerText = 'Nuevo Pedido';
        document.getElementById('formAction').value = 'add';
        document.getElementById('pedidoForm')?.reset();
        document.getElementById('nombre').focus();
    }

    // Función para cerrar el modal
    function closeModal() {
        document.getElementById('modal').classList.add('hidden');
    }

    // Función para editar un pedido
    function editPedido(p) {
        openModal();

        document.getElementById('modalTitle').innerText = 'Editar Pedido';
        document.getElementById('formAction').value = 'update';

        document.getElementById('pedidoId').value = p.id;
        document.getElementById('nombre').value = p.nombre;
        document.getElementById('codigo').value = p.codigo || '';
        document.getElementById('cantidad').value = p.cantidad;
        document.getElementById('proveedor').value = p.proveedor || '';
        document.getElementById('descripcion').value = p.descripcion || '';
        document.getElementById('observaciones').value = p.observaciones || '';
        document.getElementById('categoria').value = p.categoria_id || '';
        document.getElementById('estado').value = p.estado;
        document.getElementById('visible').checked = p.visible == 1;
    }

    // Cerrar modal con ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && !document.getElementById('modal').classList.contains('hidden')) {
            closeModal();
        }
    });

    // Cerrar modal al hacer click fuera
    document.getElementById('modal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeModal();
        }
    });

    // Atajo de teclado para nuevo pedido (Ctrl+N)
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key === 'n') {
            e.preventDefault();
            openModal();
        }
    });
    </script>

</body>
</html>