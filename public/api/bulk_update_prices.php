<?php

require_once __DIR__ . '/../../app/bootstrap.php';

$product_ids = $_POST['product_ids'] ?? [];

// Detectar si viene del modal nuevo (con price_mode/stock_mode) o del viejo (con mode)
$price_mode = $_POST['price_mode'] ?? '';
$stock_mode = $_POST['stock_mode'] ?? '';
$mode = $_POST['mode'] ?? ''; // Para retrocompatibilidad

$price_value = isset($_POST['price_value']) ? floatval($_POST['price_value']) : 0;
$stock_value = isset($_POST['stock_value']) ? floatval($_POST['stock_value']) : 0;
$value = isset($_POST['value']) ? floatval($_POST['value']) : 0; // Para retrocompatibilidad

if (empty($product_ids)) {
    header("Location: ../products.php?msg=error_data");
    exit;
}

try {

    $pdo->beginTransaction();

    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));
    
    // ========== DETECTAR TIPO DE OPERACIÓN ==========
    // Si viene mode del modal viejo, usar la lógica anterior
    if (!empty($mode)) {
        // === LÓGICA ANTERIOR (para modal individual) ===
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

            // 6️⃣ Reemplazar stock
            case 'stock_replace':
                if ($value < 0) {
                    throw new Exception("El valor de stock no puede ser negativo para reemplazar");
                }
                $sql = "UPDATE productos
                        SET stock = ?,
                            updated_at = NOW()
                        WHERE id IN ($placeholders)";
                $params = array_merge([$value], $product_ids);
            break;

            // 7️⃣ Agregar cantidad al stock
            case 'stock_add':
                if ($value < 0) {
                    throw new Exception("Para agregar stock, el valor debe ser positivo");
                }
                $sql = "UPDATE productos
                        SET stock = stock + ?,
                            updated_at = NOW()
                        WHERE id IN ($placeholders)";
                $params = array_merge([$value], $product_ids);
            break;

            // 8️⃣ Restar cantidad del stock
            case 'stock_subtract':
                if ($value < 0) {
                    throw new Exception("Para restar stock, el valor debe ser positivo");
                }
                $sql = "UPDATE productos
                        SET stock = stock - ?,
                            updated_at = NOW()
                        WHERE id IN ($placeholders)
                        AND stock >= ?";
                $params = array_merge([$value, $value], $product_ids);
            break;

            // 9️⃣ Ajuste porcentual del stock
            case 'stock_percentage':
                $sql = "UPDATE productos
                        SET stock = stock * (1 + (?/100)),
                            updated_at = NOW()
                        WHERE id IN ($placeholders)";
                $params = array_merge([$value], $product_ids);
            break;

            default:
                throw new Exception("Modo inválido");
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        // Verificar filas afectadas para operaciones de stock
        if ($mode === 'stock_subtract' && $stmt->rowCount() < count($product_ids)) {
            $pdo->commit();
            $updated = $stmt->rowCount();
            $failed = count($product_ids) - $updated;
            header("Location: ../products.php?msg=stock_partial&updated=$updated&failed=$failed");
            exit;
        }

        $pdo->commit();

        $msg = 'bulk_success';
        if (strpos($mode, 'stock_') === 0) {
            $msg = 'stock_success';
        }
        
        header("Location: ../products.php?msg=$msg&count=" . count($product_ids));
        exit;
    }
    
    // ========== NUEVA LÓGICA (para modal con price_mode/stock_mode) ==========
    
    // Validar que al menos un modo esté seleccionado
    if (empty($price_mode) && empty($stock_mode)) {
        header("Location: ../products.php?msg=no_mode_selected");
        exit;
    }

    $updates = [];
    $params = [];
    $stock_condition = '';

    // ========== PROCESAR AJUSTES DE PRECIO ==========
    if (!empty($price_mode)) {
        
        switch ($price_mode) {
            
            case 'replace': // Reemplazar precio de venta
                $updates[] = "precio = ?";
                $params[] = $price_value;
                break;
                
            case 'replace_cost': // Reemplazar costo
                $updates[] = "precio_costo = ?";
                $params[] = $price_value;
                break;
                
            case 'margin': // Calcular precio desde costo + margen
                $updates[] = "precio = precio_costo * (1 + (?/100))";
                $updates[] = "margen_ganancia = ?";
                $params[] = $price_value;
                $params[] = $price_value;
                break;
                
            case 'set_margin': // Actualizar margen y recalcular precio
                $updates[] = "margen_ganancia = ?";
                $updates[] = "precio = precio_costo * (1 + (?/100))";
                $params[] = $price_value;
                $params[] = $price_value;
                break;
                
            case 'percentage': // Ajuste porcentual del precio
                $updates[] = "precio = precio * (1 + (?/100))";
                $params[] = $price_value;
                break;
        }
    }

    // ========== PROCESAR AJUSTES DE STOCK ==========
    if (!empty($stock_mode)) {
        
        switch ($stock_mode) {
            
            case 'replace': // Reemplazar stock
                if ($stock_value < 0) {
                    throw new Exception("El valor de stock no puede ser negativo para reemplazar");
                }
                $updates[] = "stock = ?";
                $params[] = $stock_value;
                break;
                
            case 'add': // Agregar cantidad al stock
                if ($stock_value < 0) {
                    throw new Exception("Para agregar stock, el valor debe ser positivo");
                }
                $updates[] = "stock = stock + ?";
                $params[] = $stock_value;
                break;
                
            case 'subtract': // Restar cantidad del stock
                if ($stock_value < 0) {
                    throw new Exception("Para restar stock, el valor debe ser positivo");
                }
                $updates[] = "stock = stock - ?";
                $params[] = $stock_value;
                // Agregar condición para evitar stock negativo
                $stock_condition = " AND stock >= ?";
                break;
                
            case 'percentage': // Ajuste porcentual del stock
                $updates[] = "stock = stock * (1 + (?/100))";
                $params[] = $stock_value;
                break;
        }
    }

    // ========== CONSTRUIR Y EJECUTAR QUERY ==========
    if (empty($updates)) {
        throw new Exception("No se especificaron cambios");
    }

    // Agregar updated_at a los updates
    $updates[] = "updated_at = NOW()";
    
    // Construir SQL base
    $sql = "UPDATE productos 
            SET " . implode(', ', $updates) . " 
            WHERE id IN ($placeholders)";
    
    // Agregar condición de stock si existe
    if (!empty($stock_condition)) {
        $sql .= $stock_condition;
    }

    // Combinar parámetros
    $params = array_merge($params, $product_ids);
    
    // Si hay condición de stock, agregar el valor nuevamente para la condición
    if (!empty($stock_condition)) {
        $params[] = $stock_value;
    }

    // Ejecutar la actualización
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // Verificar filas afectadas para operaciones de resta de stock
    if ($stock_mode === 'subtract' && $stmt->rowCount() < count($product_ids)) {
        $pdo->commit();
        $updated = $stmt->rowCount();
        $failed = count($product_ids) - $updated;
        header("Location: ../products.php?msg=stock_partial&updated=$updated&failed=$failed");
        exit;
    }

    $pdo->commit();

    // Mensaje de éxito según operaciones realizadas
    if (!empty($price_mode) && !empty($stock_mode)) {
        $msg = 'both_updated';
    } elseif (!empty($price_mode)) {
        $msg = 'price_updated';
    } else {
        $msg = 'stock_updated';
    }
    
    header("Location: ../products.php?msg=$msg&count=" . count($product_ids));

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Mapeo de mensajes de error
    $error_map = [
        "El valor de stock no puede ser negativo para reemplazar" => 'stock_negative',
        "Para agregar stock, el valor debe ser positivo" => 'stock_add_positive',
        "Para restar stock, el valor debe ser positivo" => 'stock_subtract_positive',
        "Modo inválido" => 'invalid_mode',
        "No se especificaron cambios" => 'no_changes'
    ];

    $error_msg = $error_map[$e->getMessage()] ?? 'error_db';
    header("Location: ../products.php?msg=$error_msg");
}

exit;