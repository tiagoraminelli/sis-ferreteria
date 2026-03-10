<?php

require_once __DIR__ . '/../../app/bootstrap.php';

$product_ids = $_POST['product_ids'] ?? [];
$mode = $_POST['mode'] ?? 'replace';
$value = floatval($_POST['value'] ?? 0);

if (empty($product_ids)) {
    header("Location: ../products.php?msg=error_data");
    exit;
}

try {

    $pdo->beginTransaction();

    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));

    switch ($mode) {

        // 1️⃣ Reemplazar precio
        case 'replace':

            $sql = "UPDATE productos
                    SET precio = ?, updated_at = NOW()
                    WHERE id IN ($placeholders)";

            $params = array_merge([$value], $product_ids);

        break;


        // 2️⃣ Recalcular desde costo + margen
        case 'margin':

            $sql = "UPDATE productos
                    SET precio = precio_costo * (1 + (?/100)),
                        margen_ganancia = ?,
                        updated_at = NOW()
                    WHERE id IN ($placeholders)";

            $params = array_merge([$value, $value], $product_ids);

        break;


        // 3️⃣ Cambiar margen y recalcular precio
        case 'set_margin':

            $sql = "UPDATE productos
                    SET margen_ganancia = ?,
                        precio = precio_costo * (1 + (?/100)),
                        updated_at = NOW()
                    WHERE id IN ($placeholders)";

            $params = array_merge([$value, $value], $product_ids);

        break;

        // 4️⃣ Actualizar precio en base a un %
        case 'percentage':

            $sql = "UPDATE productos
                    SET precio = precio * (1 + (?/100)),
                        updated_at = NOW()
                    WHERE id IN ($placeholders)";

            $params = array_merge([$value], $product_ids);

        break;


        // 5️⃣ Reemplazar costo
        case 'replace_cost':

            $sql = "UPDATE productos
                    SET precio_costo = ?,
                        updated_at = NOW()
                    WHERE id IN ($placeholders)";

            $params = array_merge([$value], $product_ids);

        break;

        default:
            throw new Exception("Modo inválido");
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $pdo->commit();

    header("Location: ../products.php?msg=bulk_success&count=" . count($product_ids));

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    header("Location: ../products.php?msg=error_db");
}

exit;