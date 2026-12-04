<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

$id = $_GET['id'] ?? null;

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

function send_json(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function is_valid_id($id): bool
{
    return $id !== null && preg_match('/^[0-9]+$/', (string) $id) && (int) $id > 0;
}

function find_product(PDO $pdo, int $id)
{
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function format_product(array $row): array
{
    return [
        'id'    => (int) $row['id'],
        'name'  => $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

function validate_product(array $input): array
{
    $fields = [];

    $name = trim((string) ($input['name'] ?? ''));
    if (empty($name)) {
        $fields['name'] = 'required';
    } elseif (strlen($name) > 100) {
        $fields['name'] = 'must be 1-100 characters';
    }

    if (!isset($input['price']) || !is_numeric($input['price'])) {
        $fields['price'] = 'required number';
    } elseif ($input['price'] < 0) {
        $fields['price'] = 'must be >= 0';
    }

    if (isset($input['stock'])) {
        if (!is_numeric($input['stock']) || (int) $input['stock'] != $input['stock'] || $input['stock'] < 0) {
            $fields['stock'] = 'must be a whole number >= 0';
        }
    }

    return $fields;
}

try {
    switch ($method) {
        case 'GET':
            if ($id === null) {
                $stmt = $pdo->prepare("SELECT * FROM products ORDER BY id");
                $stmt->execute();

                $products = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $products[] = format_product($row);
                }
                send_json(200, $products);
            }

            if (!is_valid_id($id)) {
                send_json(404, ['error' => 'not found']);
            }

            $row = find_product($pdo, (int) $id);
            if (!$row) {
                send_json(404, ['error' => 'not found']);
            }
            send_json(200, format_product($row));
            break;

        case 'POST':
            $fields = validate_product($input);
            if (!empty($fields)) {
                send_json(422, ['error' => 'validation', 'fields' => $fields]);
            }

            $name  = trim($input['name']);
            $price = (float) $input['price'];
            $stock = isset($input['stock']) ? (int) $input['stock'] : 0;

            $stmt = $pdo->prepare("INSERT INTO products (name, price, stock) VALUES (?, ?, ?)");
            $stmt->execute([$name, $price, $stock]);

            $newId = (int) $pdo->lastInsertId();

            send_json(201, format_product(find_product($pdo, $newId)));
            break;

        case 'PUT':
            if (!is_valid_id($id) || !find_product($pdo, (int) $id)) {
                send_json(404, ['error' => 'not found']);
            }

            $fields = validate_product($input);
            if (!empty($fields)) {
                send_json(422, ['error' => 'validation', 'fields' => $fields]);
            }

            $name  = trim($input['name']);
            $price = (float) $input['price'];
            $stock = isset($input['stock']) ? (int) $input['stock'] : 0;

            $stmt = $pdo->prepare("UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?");
            $stmt->execute([$name, $price, $stock, (int) $id]);

            send_json(200, format_product(find_product($pdo, (int) $id)));
            break;

        case 'DELETE':
            if (!is_valid_id($id) || !find_product($pdo, (int) $id)) {
                send_json(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([(int) $id]);

            send_json(200, ['deleted' => true]);
            break;

        default:
            send_json(405, ['error' => 'method not allowed']);
    }
} catch (PDOException $e) {
    send_json(500, ['error' => 'server error']);
}

