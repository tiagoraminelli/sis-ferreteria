<?php
class PedidoManager {
    private $pdo;
    private $message = '';
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    public function getMessage() {
        return $this->message;
    }

    /**
     * Validación básica
     */
    private function validatePedidoData($data) {
        $errors = [];
        
        if (empty($data['nombre'])) {
            $errors[] = 'El nombre es obligatorio';
        }

        if (empty($data['codigo'])) {
            $errors[] = 'El código es obligatorio';
        }

        if (!empty($data['cantidad']) && !is_numeric($data['cantidad'])) {
            $errors[] = 'La cantidad debe ser numérica';
        }

        return $errors;
    }

    /**
     * Verifica si el código ya existe
     */
    private function codigoExists($codigo, $exclude_id = null) {
        $sql = "SELECT id FROM pedidos WHERE codigo = ?";
        $params = [$codigo];

        if ($exclude_id) {
            $sql .= " AND id != ?";
            $params[] = $exclude_id;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch() ? true : false;
    }

    /**
     * Agregar pedido
     */
    public function addPedido($data) {
        $errors = $this->validatePedidoData($data);

        if (!empty($errors)) {
            $this->message = $this->formatMessage(implode('<br>', $errors), 'error');
            return false;
        }

        if ($this->codigoExists($data['codigo'])) {
            $this->message = $this->formatMessage('El código ya existe', 'error');
            return false;
        }

        $sql = "INSERT INTO pedidos (
            nombre, descripcion, codigo, cantidad,
            categoria_id, proveedor, estado,
            visible, observaciones
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $this->pdo->prepare($sql);

        $params = [
            sanitize($data['nombre']),
            !empty($data['descripcion']) ? sanitize($data['descripcion']) : null,
            sanitize($data['codigo']),
            !empty($data['cantidad']) ? intval($data['cantidad']) : 1,
            !empty($data['categoria_id']) ? intval($data['categoria_id']) : null,
            !empty($data['proveedor']) ? sanitize($data['proveedor']) : null,
            isset($data['estado']) ? $data['estado'] : 'pendiente',
            isset($data['visible']) ? 1 : 0,
            !empty($data['observaciones']) ? sanitize($data['observaciones']) : null
        ];

        if ($stmt->execute($params)) {
            return true;
        }

        $this->message = $this->formatMessage('Error al guardar en la base de datos', 'error');
        return false;
    }

    /**
     * Actualizar pedido
     */
    public function updatePedido($data) {
        $errors = $this->validatePedidoData($data);

        if (!empty($errors)) {
            $this->message = $this->formatMessage(implode('<br>', $errors), 'error');
            return false;
        }

        if ($this->codigoExists($data['codigo'], $data['id'])) {
            $this->message = $this->formatMessage('El código ya existe', 'error');
            return false;
        }

        $sql = "UPDATE pedidos SET
            nombre = ?,
            descripcion = ?,
            codigo = ?,
            cantidad = ?,
            categoria_id = ?,
            proveedor = ?,
            estado = ?,
            visible = ?,
            observaciones = ?,
            updated_at = NOW()
            WHERE id = ?";

        $stmt = $this->pdo->prepare($sql);

        $params = [
            sanitize($data['nombre']),
            !empty($data['descripcion']) ? sanitize($data['descripcion']) : null,
            sanitize($data['codigo']),
            !empty($data['cantidad']) ? intval($data['cantidad']) : 1,
            !empty($data['categoria_id']) ? intval($data['categoria_id']) : null,
            !empty($data['proveedor']) ? sanitize($data['proveedor']) : null,
            isset($data['estado']) ? $data['estado'] : 'pendiente',
            isset($data['visible']) ? 1 : 0,
            !empty($data['observaciones']) ? sanitize($data['observaciones']) : null,
            intval($data['id'])
        ];

        if ($stmt->execute($params)) {
            return true;
        }

        $this->message = $this->formatMessage('Error al actualizar el pedido', 'error');
        return false;
    }

    /**
     * Eliminación simple (hard delete)
     */
    public function deletePedido($id) {
        $stmt = $this->pdo->prepare("DELETE FROM pedidos WHERE id = ?");
        return $stmt->execute([intval($id)]);
    }

    /**
     * Formatear mensajes
     */
    private function formatMessage($text, $type = 'success') {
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
     * Procesar mensajes GET
     */
    public function processGetMessage($msg) {
        $messages = [
            'added' => ['Pedido agregado correctamente', 'success'],
            'updated' => ['Pedido actualizado', 'info'],
            'deleted' => ['Pedido eliminado', 'warning']
        ];

        if (isset($messages[$msg])) {
            $this->message = $this->formatMessage($messages[$msg][0], $messages[$msg][1]);
        }
    }
}