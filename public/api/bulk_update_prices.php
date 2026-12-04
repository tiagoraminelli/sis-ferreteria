<?php

/**
 * Endpoint de actualización masiva: Costo, Margen (con recálculo automático de Venta) y Stock
 */
define('ITEMS_PER_PAGE', 25);
define('MAX_ITEMS_PER_PAGE', 100);

require_once __DIR__ . '/../../app/bootstrap.php';

function redirectBulk(string $type, string $text): void
{
    $param = $type === 'error' ? 'error' : 'msg';
    header('Location: ../bulk_update.php?' . $param . '=' . urlencode($text));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectBulk('error', 'Método no permitido.');
}

if (empty($_SESSION['csrf_token']) || !isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    redirectBulk('error', 'Token de seguridad inválido. Recargá la página e intentá nuevamente.');
}

$priceMode = trim((string) ($_POST['price_mode'] ?? ''));
$stockMode = trim((string) ($_POST['stock_mode'] ?? ''));

$validPriceModes = ['', 'only_cost', 'only_margin', 'cost_and_margin'];
$validStockModes = ['', 'replace', 'add', 'subtract'];

if (!in_array($priceMode, $validPriceModes, true)) {
    redirectBulk('error', 'Modo de actualización de costo/margen no válido.');
}

if (!in_array($stockMode, $validStockModes, true)) {
    redirectBulk('error', 'Modo de actualización de stock no válido.');
}

if ($priceMode === '' && $stockMode === '') {
    redirectBulk('error', 'Seleccioná al menos un modo de actualización para costo/margen o para stock.');
}

$costInput = isset($_POST['cost_value']) && $_POST['cost_value'] !== '' ? (float) $_POST['cost_value'] : null;
$marginInput = isset($_POST['margin_value']) && $_POST['margin_value'] !== '' ? (float) $_POST['margin_value'] : null;
$stockInput = isset($_POST['stock_value']) && $_POST['stock_value'] !== '' ? (float) $_POST['stock_value'] : null;

if (($priceMode === 'only_cost' || $priceMode === 'cost_and_margin') && ($costInput === null || $costInput < 0)) {
    redirectBulk('error', 'Ingresá un costo válido mayor o igual a 0.');
}

if (($priceMode === 'only_margin' || $priceMode === 'cost_and_margin') && $marginInput === null) {
    redirectBulk('error', 'Ingresá un margen porcentual válido.');
}

if ($stockMode !== '' && $stockInput === null) {
    redirectBulk('error', 'Ingresá una cantidad válida para el ajuste de stock.');
}

$updateAll = isset($_POST['bulk_update_all']) && $_POST['bulk_update_all'] == '1';
$rawIds = $_POST['product_ids'] ?? [];
$productIds = [];

if (is_array($rawIds)) {
    foreach ($rawIds as $rawId) {
        $idInt = filter_var($rawId, FILTER_VALIDATE_INT);
        if ($idInt && $idInt > 0) {
            $productIds[$idInt] = $idInt;
        }
    }
}
$productIds = array_values($productIds);

try {
    if ($updateAll && empty($productIds)) {
        $stmtAll = $pdo->query("SELECT id FROM productos WHERE deleted_at IS NULL ORDER BY id ASC");
        $productIds = array_map('intval', $stmtAll->fetchAll(PDO::FETCH_COLUMN));
    }

    if (empty($productIds)) {
        redirectBulk('error', 'No se seleccionaron productos válidos para actualizar.');
    }

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $sqlSelect = "
        SELECT id, precio, precio_costo, margen_ganancia, stock
        FROM productos
        WHERE deleted_at IS NULL AND id IN ({$placeholders})
    ";
    $stmtSelect = $pdo->prepare($sqlSelect);
    $stmtSelect->execute($productIds);
    $products = $stmtSelect->fetchAll(PDO::FETCH_ASSOC);

    if (empty($products)) {
        redirectBulk('error', 'No se encontraron productos activos coincidentes.');
    }

    $sqlUpdate = "
        UPDATE productos
        SET precio_costo = :precio_costo,
            margen_ganancia = :margen_ganancia,
            precio = :precio,
            stock = :stock,
            updated_at = NOW()
        WHERE id = :id AND deleted_at IS NULL
    ";
    $stmtUpdate = $pdo->prepare($sqlUpdate);

    $pdo->beginTransaction();

    $updatedCount = 0;
    foreach ($products as $prod) {
        $currentCost = (float) ($prod['precio_costo'] ?? 0);
        $currentMargin = isset($prod['margen_ganancia']) && $prod['margen_ganancia'] !== null
            ? (float) $prod['margen_ganancia']
            : 30.0;
        $currentPrice = (float) ($prod['precio'] ?? 0);
        $currentStock = (float) ($prod['stock'] ?? 0);

        $newCost = $currentCost;
        $newMargin = $currentMargin;
        $newPrice = $currentPrice;
        $newStock = $currentStock;

        if ($priceMode === 'only_cost') {
            $newCost = round($costInput, 2);
            $newPrice = round($newCost * (1 + ($newMargin / 100)), 2);
        } elseif ($priceMode === 'only_margin') {
            $newMargin = round($marginInput, 2);
            $newPrice = round($newCost * (1 + ($newMargin / 100)), 2);
        } elseif ($priceMode === 'cost_and_margin') {
            $newCost = round($costInput, 2);
            $newMargin = round($marginInput, 2);
            $newPrice = round($newCost * (1 + ($newMargin / 100)), 2);
        }

        if ($stockMode === 'replace') {
            $newStock = round($stockInput, 3);
        } elseif ($stockMode === 'add') {
            $newStock = round($currentStock + $stockInput, 3);
        } elseif ($stockMode === 'subtract') {
            $newStock = round(max(0, $currentStock - $stockInput), 3);
        }

        $stmtUpdate->execute([
            ':precio_costo' => $newCost,
            ':margen_ganancia' => $newMargin,
            ':precio' => $newPrice,
            ':stock' => $newStock,
            ':id' => (int) $prod['id']
        ]);

        $updatedCount++;
    }

    $pdo->commit();

    redirectBulk('msg', "Se actualizaron {$updatedCount} producto(s) correctamente.");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    redirectBulk('error', 'Error al aplicar la actualización masiva: ' . $e->getMessage());
}
