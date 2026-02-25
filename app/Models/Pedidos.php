<?php
require_once __DIR__ . '/../app/bootstrap.php';
checkSession();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../app/controllers/pedidocontroller.php';

$pedidoManager = new PedidoManager($pdo);

// Procesar POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'add') {
        if ($pedidoManager->addPedido($_POST)) {
            header("Location: pedidos.php?msg=added");
            exit;
        }
    }

    if ($_POST['action'] === 'update') {
        if ($pedidoManager->updatePedido($_POST)) {
            header("Location: pedidos.php?msg=updated");
            exit;
        }
    }

    if ($_POST['action'] === 'delete') {
        $pedidoManager->deletePedido($_POST['id']);
        header("Location: pedidos.php?msg=deleted");
        exit;
    }
}

// Mensajes
if (isset($_GET['msg'])) {
    $pedidoManager->processGetMessage($_GET['msg']);
}
$message = $pedidoManager->getMessage();

// Obtener pedidos
$pedidos = $pdo->query("
    SELECT p.*, c.nombre as categoria
    FROM pedidos p
    LEFT JOIN categorias c ON p.categoria_id = c.id
    WHERE p.deleted_at IS NULL
    ORDER BY p.id DESC
")->fetchAll();

$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Pedidos</title>
<script src="assets/js/tailwindcss.js"></script>
<link href="assets/css/fontawesome.min.css" rel="stylesheet">
</head>

<body class="bg-gray-100">

<div class="max-w-6xl mx-auto py-6 px-4">

    <!-- Header -->
    <div class="flex justify-between items-center mb-4 bg-white p-4 rounded shadow border">
        <h1 class="text-xl font-bold text-gray-800">
            <i class="fas fa-clipboard-list mr-2"></i>Pedidos
        </h1>
        <button onclick="openModal()" 
            class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            <i class="fas fa-plus mr-1"></i> Nuevo
        </button>
    </div>

    <?= $message ?>

    <!-- Tabla -->
    <div class="bg-white rounded shadow border overflow-hidden">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left text-xs text-gray-500">Código</th>
                    <th class="px-3 py-2 text-left text-xs text-gray-500">Nombre</th>
                    <th class="px-3 py-2 text-left text-xs text-gray-500">Proveedor</th>
                    <th class="px-3 py-2 text-left text-xs text-gray-500">Categoría</th>
                    <th class="px-3 py-2 text-center text-xs text-gray-500">Estado</th>
                    <th class="px-3 py-2 text-center text-xs text-gray-500">Acción</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($pedidos as $p): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-3 py-2 font-mono text-xs"><?= htmlspecialchars($p['codigo']) ?></td>
                    <td class="px-3 py-2 font-semibold"><?= htmlspecialchars($p['nombre']) ?></td>
                    <td class="px-3 py-2"><?= htmlspecialchars($p['proveedor'] ?? '-') ?></td>
                    <td class="px-3 py-2 text-xs text-gray-600">
                        <?= htmlspecialchars($p['categoria'] ?? 'Sin categoría') ?>
                    </td>
                    <td class="px-3 py-2 text-center">
                        <?php if ($p['comprado']): ?>
                            <span class="text-green-600 font-bold text-xs">Comprado</span>
                        <?php else: ?>
                            <span class="text-yellow-600 font-bold text-xs">Pendiente</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2 text-center">
                        <button onclick='editPedido(<?= json_encode($p) ?>)' 
                            class="text-blue-500 hover:text-blue-700 mx-1">
                            <i class="fas fa-edit"></i>
                        </button>
                        <form method="POST" class="inline">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                            <button class="text-red-500 hover:text-red-700">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if (empty($pedidos)): ?>
                <tr>
                    <td colspan="6" class="text-center py-6 text-gray-400">
                        No hay pedidos cargados
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div id="modal" class="fixed inset-0 bg-black bg-opacity-50 hidden flex items-center justify-center">
    <div class="bg-white w-full max-w-xl rounded shadow p-6">
        <h2 class="text-lg font-bold mb-4" id="modalTitle">Nuevo Pedido</h2>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="id" id="pedidoId">
            <input type="hidden" name="action" id="formAction" value="add">

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="text-xs font-bold text-gray-500">Nombre *</label>
                    <input type="text" name="nombre" id="nombre"
                        class="w-full border p-2 rounded" required>
                </div>

                <div>
                    <label class="text-xs font-bold text-gray-500">Código *</label>
                    <input type="text" name="codigo" id="codigo"
                        class="w-full border p-2 rounded font-mono" required>
                </div>

                <div>
                    <label class="text-xs font-bold text-gray-500">Proveedor</label>
                    <input type="text" name="proveedor" id="proveedor"
                        class="w-full border p-2 rounded">
                </div>

                <div>
                    <label class="text-xs font-bold text-gray-500">Categoría</label>
                    <select name="categoria_id" id="categoria"
                        class="w-full border p-2 rounded">
                        <option value="">Sin categoría</option>
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= $c['id'] ?>">
                                <?= htmlspecialchars($c['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mt-4">
                <label class="text-xs font-bold text-gray-500">Descripción</label>
                <textarea name="descripcion" id="descripcion"
                    class="w-full border p-2 rounded"></textarea>
            </div>

            <div class="mt-4 flex items-center gap-4">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="comprado" id="comprado">
                    Marcar como comprado
                </label>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="visible" id="visible" checked>
                    Visible
                </label>
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <button type="button" onclick="closeModal()"
                    class="px-4 py-2 text-gray-600 hover:bg-gray-100 rounded">
                    Cancelar
                </button>
                <button type="submit"
                    class="bg-blue-600 text-white px-6 py-2 rounded hover:bg-blue-700">
                    Guardar
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal() {
    document.getElementById('modal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('modal').classList.add('hidden');
}

function editPedido(p) {
    openModal();
    document.getElementById('modalTitle').innerText = 'Editar Pedido';
    document.getElementById('formAction').value = 'update';

    document.getElementById('pedidoId').value = p.id;
    document.getElementById('nombre').value = p.nombre;
    document.getElementById('codigo').value = p.codigo;
    document.getElementById('proveedor').value = p.proveedor || '';
    document.getElementById('descripcion').value = p.descripcion || '';
    document.getElementById('categoria').value = p.categoria_id || '';
    document.getElementById('comprado').checked = p.comprado == 1;
    document.getElementById('visible').checked = p.visible == 1;
}
</script>

</body>
</html>