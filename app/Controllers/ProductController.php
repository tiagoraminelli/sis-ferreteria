<?php

class ProductManager
{
    private $pdo;
    private $message = '';

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    public function getMessage()
    {
        return $this->message;
    }

    /**
     * Valida los datos principales del producto
     */
    private function validateProductData($data)
    {
        $errors = [];

        if (empty($data['nombre'])) {
            $errors[] = 'El nombre es obligatorio';
        }

        if (!isset($data['precio']) || floatval($data['precio']) <= 0) {
            $errors[] = 'El precio debe ser mayor a 0';
        }

        return $errors;
    }

    /**
     * Verifica si el código de barras ya existe
     */
    private function barcodeExists($codigo_barra, $exclude_id = null)
    {
        if (empty($codigo_barra)) {
            return false;
        }

        $sql = "SELECT id FROM productos WHERE codigo_barra = ?";
        $params = [$codigo_barra];

        if ($exclude_id) {
            $sql .= " AND id != ?";
            $params[] = $exclude_id;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch() ? true : false;
    }

    /**
     * Genera un código de barras numérico único
     */
    private function generateUniqueBarcode($length = 12)
    {
        do {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= (string) random_int(0, 9);
            }
        } while ($this->barcodeExists($code));

        return $code;
    }

    /**
     * Agrega un nuevo producto
     */
    public function addProduct($data)
    {
        $errors = $this->validateProductData($data);

        if (!empty($errors)) {
            $this->message = $this->formatMessage(implode('<br>', $errors), 'error');
            return false;
        }

        $codigoBarra = trim((string) ($data['codigo_barra'] ?? ''));
        if ($codigoBarra === '') {
            $codigoBarra = $this->generateUniqueBarcode(12);
        } elseif ($this->barcodeExists($codigoBarra)) {
            $this->message = $this->formatMessage('El código de barras ya existe', 'error');
            return false;
        }

        $sql = "INSERT INTO productos (
            nombre, descripcion, modelo, precio, stock, categoria_id,
            marca_id, proveedor_id, codigo_barra, unidad_medida_id,
            stock_minimo, ubicacion_deposito, precio_costo, margen_ganancia, activo
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $this->pdo->prepare($sql);

        $params = [
            sanitize($data['nombre']),
            sanitize($data['descripcion'] ?? ''),
            !empty($data['modelo']) ? sanitize($data['modelo']) : null,
            floatval($data['precio']),
            floatval($data['stock'] ?? 0),
            intval($data['categoria_id']),
            !empty($data['marca_id']) ? intval($data['marca_id']) : null,
            !empty($data['proveedor_id']) ? intval($data['proveedor_id']) : null,
            sanitize($codigoBarra),
            !empty($data['unidad_medida_id']) ? intval($data['unidad_medida_id']) : 1,
            floatval($data['stock_minimo'] ?? 0),
            !empty($data['ubicacion_deposito']) ? sanitize($data['ubicacion_deposito']) : null,
            floatval($data['precio_costo'] ?? 0),
            floatval($data['margen_ganancia'] ?? 30),
            isset($data['activo']) ? intval($data['activo']) : 1
        ];

        if ($stmt->execute($params)) {
            return true;
        }

        $this->message = $this->formatMessage('Error al guardar en la base de datos', 'error');
        return false;
    }

    /**
     * Actualiza un producto existente
     */
    public function updateProduct($data)
    {
        $errors = $this->validateProductData($data);

        if (!empty($errors)) {
            $this->message = $this->formatMessage(implode('<br>', $errors), 'error');
            return false;
        }

        $productId = intval($data['id'] ?? 0);
        $codigoBarra = trim((string) ($data['codigo_barra'] ?? ''));

        if ($codigoBarra === '') {
            $codigoBarra = $this->generateUniqueBarcode(12);
        } elseif ($this->barcodeExists($codigoBarra, $productId)) {
            $this->message = $this->formatMessage('El código de barras ya existe', 'error');
            return false;
        }

        $sql = "UPDATE productos SET
            nombre = ?, descripcion = ?, modelo = ?, precio = ?, stock = ?,
            categoria_id = ?, marca_id = ?, proveedor_id = ?, codigo_barra = ?,
            unidad_medida_id = ?, stock_minimo = ?, ubicacion_deposito = ?,
            precio_costo = ?, margen_ganancia = ?, activo = ?,
            updated_at = NOW()
            WHERE id = ?";

        $stmt = $this->pdo->prepare($sql);

        $params = [
            sanitize($data['nombre']),
            sanitize($data['descripcion'] ?? ''),
            !empty($data['modelo']) ? sanitize($data['modelo']) : null,
            floatval($data['precio']),
            floatval($data['stock'] ?? 0),
            intval($data['categoria_id']),
            !empty($data['marca_id']) ? intval($data['marca_id']) : null,
            !empty($data['proveedor_id']) ? intval($data['proveedor_id']) : null,
            sanitize($codigoBarra),
            !empty($data['unidad_medida_id']) ? intval($data['unidad_medida_id']) : 1,
            floatval($data['stock_minimo'] ?? 0),
            !empty($data['ubicacion_deposito']) ? sanitize($data['ubicacion_deposito']) : null,
            floatval($data['precio_costo'] ?? 0),
            floatval($data['margen_ganancia'] ?? 30),
            isset($data['activo']) ? intval($data['activo']) : 1,
            $productId
        ];

        if ($stmt->execute($params)) {
            return true;
        }

        $this->message = $this->formatMessage('Error al actualizar el producto', 'error');
        return false;
    }

    /**
     * Elimina un producto (soft delete)
     */
    public function deleteProduct($id)
    {
        $stmt = $this->pdo->prepare("UPDATE productos SET deleted_at = NOW() WHERE id = ?");
        if ($stmt->execute([intval($id)])) {
            return true;
        }

        $this->message = $this->formatMessage('Error al eliminar el producto', 'error');
        return false;
    }

    /**
     * Restaura un producto eliminado
     */
    public function restoreProduct($id)
    {
        $stmt = $this->pdo->prepare("UPDATE productos SET deleted_at = NULL WHERE id = ?");
        if ($stmt->execute([intval($id)])) {
            return true;
        }

        $this->message = $this->formatMessage('Error al restaurar el producto', 'error');
        return false;
    }

    /**
     * Formatea mensajes para la interfaz
     */
    private function formatMessage($text, $type = 'success')
    {
        $colors = [
            'success' => 'bg-green-100 text-green-700',
            'error' => 'bg-red-100 text-red-700',
            'info' => 'bg-blue-100 text-blue-700',
            'warning' => 'bg-yellow-100 text-yellow-700'
        ];

        $color = $colors[$type] ?? $colors['info'];

        return "<div class=\"{$color} px-4 py-2 rounded mb-4\">{$text}</div>";
    }

    /**
     * Procesa los mensajes GET
     */
    public function processGetMessage($msg)
    {
        $messages = [
            'added' => ['Producto agregado correctamente', 'success'],
            'updated' => ['Producto actualizado', 'info'],
            'deleted' => ['Producto eliminado', 'warning'],
            'restored' => ['Producto restaurado', 'success']
        ];

        if (isset($messages[$msg])) {
            $this->message = $this->formatMessage($messages[$msg][0], $messages[$msg][1]);
        }
    }
}

/**
 * Clase para manejar la paginación y filtros
 */
class ProductRepository
{
    private $pdo;
    private $totalItems = 0;
    private $currentPage = 1;
    private $itemsPerPage;
    private $filters = [];
    private ?bool $hasMarcasTable = null;
    private ?bool $hasProveedoresTable = null;

    public function __construct($pdo, $itemsPerPage = ITEMS_PER_PAGE)
    {
        $this->pdo = $pdo;
        $this->itemsPerPage = min($itemsPerPage, MAX_ITEMS_PER_PAGE);
    }

    private function tableExists(string $tableName): bool
    {
        try {
            $stmt = $this->pdo->prepare("SHOW TABLES LIKE ?");
            $stmt->execute([$tableName]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function hasMarcas(): bool
    {
        if ($this->hasMarcasTable === null) {
            $this->hasMarcasTable = $this->tableExists('marcas');
        }
        return $this->hasMarcasTable;
    }

    private function hasProveedores(): bool
    {
        if ($this->hasProveedoresTable === null) {
            $this->hasProveedoresTable = $this->tableExists('proveedores');
        }
        return $this->hasProveedoresTable;
    }

    /**
     * Configura los filtros de búsqueda
     */
    public function setFilters($show_deleted = false, $search = '', $categoria_id = null, $proveedor_id = null, $marca_id = null)
    {
        $this->filters = [
            'show_deleted' => $show_deleted,
            'search' => $search,
            'categoria_id' => $categoria_id,
            'proveedor_id' => $proveedor_id,
            'marca_id' => $marca_id
        ];
    }

    /**
     * Construye la consulta base con filtros
     */
    private function buildBaseQuery($countOnly = false)
    {
        $marcaSelect = $this->hasMarcas() ? ', m.nombre as marca' : ', NULL as marca';
        $marcaJoin = $this->hasMarcas() ? ' LEFT JOIN marcas m ON p.marca_id = m.id' : '';

        $provSelect = $this->hasProveedores() ? ', pr.nombre as proveedor' : ', NULL as proveedor';
        $provJoin = $this->hasProveedores() ? ' LEFT JOIN proveedores pr ON p.proveedor_id = pr.id' : '';

        $sql = $countOnly
            ? "SELECT COUNT(*) as total FROM productos p WHERE 1=1"
            : "SELECT p.*, c.nombre as categoria, u.abreviatura as unidad{$marcaSelect}{$provSelect}
               FROM productos p
               LEFT JOIN categorias c ON p.categoria_id = c.id
               LEFT JOIN unidades_medida u ON p.unidad_medida_id = u.id{$marcaJoin}{$provJoin}
               WHERE 1=1";

        $params = [];

        if ($this->filters['show_deleted']) {
            $sql .= " AND p.deleted_at IS NOT NULL";
        } else {
            $sql .= " AND p.deleted_at IS NULL";
        }

        if (!empty($this->filters['search'])) {
            $sql .= " AND (p.nombre LIKE :search1 OR p.codigo_barra LIKE :search2 OR p.modelo LIKE :search3 OR p.descripcion LIKE :search4)";
            $params[':search1'] = "%{$this->filters['search']}%";
            $params[':search2'] = "%{$this->filters['search']}%";
            $params[':search3'] = "%{$this->filters['search']}%";
            $params[':search4'] = "%{$this->filters['search']}%";
        }

        if (!empty($this->filters['categoria_id'])) {
            $sql .= " AND p.categoria_id = :categoria_id";
            $params[':categoria_id'] = $this->filters['categoria_id'];
        }

        if (!empty($this->filters['proveedor_id'])) {
            $sql .= " AND p.proveedor_id = :proveedor_id";
            $params[':proveedor_id'] = $this->filters['proveedor_id'];
        }

        if (!empty($this->filters['marca_id'])) {
            $sql .= " AND p.marca_id = :marca_id";
            $params[':marca_id'] = $this->filters['marca_id'];
        }

        return ['sql' => $sql, 'params' => $params];
    }

    /**
     * Obtiene el total de items según los filtros
     */
    public function getTotalItems()
    {
        $query = $this->buildBaseQuery(true);
        $stmt = $this->pdo->prepare($query['sql']);
        $stmt->execute($query['params']);
        $this->totalItems = $stmt->fetchColumn();

        return $this->totalItems;
    }

    /**
     * Obtiene los productos paginados
     */
    public function getPaginatedProducts($page = 1)
    {
        $this->currentPage = max(1, intval($page));
        $offset = ($this->currentPage - 1) * $this->itemsPerPage;

        $this->getTotalItems();

        $query = $this->buildBaseQuery(false);
        $sql = $query['sql'] . " ORDER BY p.nombre LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);

        foreach ($query['params'] as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $this->itemsPerPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Genera la información de paginación
     */
    public function getPaginationInfo()
    {
        $totalPages = ceil($this->totalItems / $this->itemsPerPage);

        return [
            'current_page' => $this->currentPage,
            'total_pages' => $totalPages,
            'total_items' => $this->totalItems,
            'items_per_page' => $this->itemsPerPage,
            'has_previous' => $this->currentPage > 1,
            'has_next' => $this->currentPage < $totalPages,
            'previous_page' => $this->currentPage - 1,
            'next_page' => $this->currentPage + 1
        ];
    }

    /**
     * Obtiene todos los productos sin paginación (para exportación)
     */
    public function getAllProducts()
    {
        $query = $this->buildBaseQuery(false);
        $sql = $query['sql'] . " ORDER BY p.nombre";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($query['params']);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Inicializar manejadores
$productManager = new ProductManager($pdo);
$productRepo = new ProductRepository($pdo);

// Procesar formularios POST
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $can_manage_products) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = '<div class="bg-red-100 text-red-700 px-4 py-2 rounded mb-4">Error de seguridad CSRF.</div>';
    } else {
        if (isset($_POST['add_product'])) {
            if ($productManager->addProduct($_POST)) {
                header("Location: products.php?msg=added");
                exit;
            }
        } elseif (isset($_POST['update_product'])) {
            if ($productManager->updateProduct($_POST)) {
                header("Location: products.php?msg=updated");
                exit;
            }
        } elseif (isset($_POST['delete_product'])) {
            if ($productManager->deleteProduct($_POST['id'])) {
                header("Location: products.php?msg=deleted");
                exit;
            }
        } elseif (isset($_POST['restore_product']) && $is_admin) {
            if ($productManager->restoreProduct($_POST['id'])) {
                header("Location: products.php?msg=restored");
                exit;
            }
        }

        $message = $productManager->getMessage();
    }
}
