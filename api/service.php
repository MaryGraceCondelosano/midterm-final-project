<?php
header("Content-Type: application/json");
require '../db_config.php';
require '../vendor/autoload.php';

use JsonSchema\Validator;
use JsonSchema\Constraints\Constraint;

// --- Define schemas (objects) ---
$requestSchema = (object)[
    "type" => "object",
    "properties" => (object)[
        "shop_id" => (object)["type" => "integer"],
        "service_name" => (object)["type" => "string"],
        "description" => (object)["type" => "string"],
        "price" => (object)["type" => "number"],
        "estimated_time" => (object)["type" => "string"]
    ],
    "required" => ["shop_id", "service_name", "description", "price", "estimated_time"]
];

$responseSchema = (object)[
    "type" => "object",
    "properties" => (object)[
        "status" => (object)["type" => "string"],
        "message" => (object)["type" => "string"],
        "data" => (object)[
            "type" => ["array", "object", "null"]
        ]
    ],
    "required" => ["status"]
];

// --- Helper: validate and return boolean (prints error JSON & exits on failure) ---
function validate_json_schema_or_exit($data, $schema) {
    $validator = new Validator();
    // validator expects objects (stdClass), so ensure $data and $schema are objects
    $validator->validate($data, $schema, Constraint::CHECK_MODE_APPLY_DEFAULTS);

    if (!$validator->isValid()) {
        $errors = [];
        foreach ($validator->getErrors() as $error) {
            $errors[] = [
                "property" => $error['property'],
                "message"  => $error['message']
            ];
        }
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Schema validation failed", "errors" => $errors], JSON_PRETTY_PRINT);
        exit;
    }
}

// --- Router ---
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {

    // GET - fetch all or one
    case 'GET':
        if (isset($_GET['id'])) {
            $id = intval($_GET['id']);
            $stmt = $conn->prepare("SELECT id, shop_id, service_name, description, price, estimated_time FROM services WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res->num_rows > 0) {
                $service = $res->fetch_assoc();
                // cast types
                $service['id'] = (int)$service['id'];
                $service['shop_id'] = (int)$service['shop_id'];
                $service['price'] = (float)$service['price'];

                $response = ["status" => "success", "data" => (object)$service];
            } else {
                $response = ["status" => "error", "message" => "Service not found.", "data" => null];
            }
            $stmt->close();
        } else {
            $res = $conn->query("SELECT id, shop_id, service_name, description, price, estimated_time FROM services");
            $services = [];
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int)$row['id'];
                $row['shop_id'] = (int)$row['shop_id'];
                $row['price'] = (float)$row['price'];
                $services[] = (object)$row;
            }
            $response = ["status" => "success", "data" => $services];
        }

        // Validate response
        validate_json_schema_or_exit((object)$response, $responseSchema);
        echo json_encode($response, JSON_PRETTY_PRINT);
        break;

    // POST - add
    case 'POST':
        $raw = file_get_contents("php://input");
        $data = json_decode($raw);

        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Invalid JSON input."]);
            exit;
        }

        // Validate request body
        validate_json_schema_or_exit($data, $requestSchema);

        // Insert
        $stmt = $conn->prepare("INSERT INTO services (shop_id, service_name, description, price, estimated_time) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param(
            "issds",
            $data->shop_id,
            $data->service_name,
            $data->description,
            $data->price,
            $data->estimated_time
        );

        if ($stmt->execute()) {
            $response = ["status" => "success", "message" => "Service added successfully.", "data" => (object)["service_id" => $conn->insert_id]];
            http_response_code(201);
        } else {
            $response = ["status" => "error", "message" => "Failed to add service.", "data" => null];
            http_response_code(500);
        }
        $stmt->close();

        // Validate response
        validate_json_schema_or_exit((object)$response, $responseSchema);
        echo json_encode($response, JSON_PRETTY_PRINT);
        break;

    // PUT - update (id via query ?id=)
    case 'PUT':
        if (!isset($_GET['id'])) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Missing service ID."]);
            exit;
        }

        $id = intval($_GET['id']);
        $raw = file_get_contents("php://input");
        $data = json_decode($raw);

        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Invalid JSON input."]);
            exit;
        }

        validate_json_schema_or_exit($data, $requestSchema);

        $stmt = $conn->prepare("UPDATE services SET shop_id=?, service_name=?, description=?, price=?, estimated_time=? WHERE id=?");
        $stmt->bind_param(
            "issdsi",
            $data->shop_id,
            $data->service_name,
            $data->description,
            $data->price,
            $data->estimated_time,
            $id
        );

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $response = ["status" => "success", "message" => "Service updated successfully.", "data" => null];
            } else {
                $response = ["status" => "error", "message" => "Service not found or no change.", "data" => null];
            }
        } else {
            $response = ["status" => "error", "message" => "Failed to update service.", "data" => null];
        }
        $stmt->close();

        validate_json_schema_or_exit((object)$response, $responseSchema);
        echo json_encode($response, JSON_PRETTY_PRINT);
        break;

    // DELETE
    case 'DELETE':
        if (!isset($_GET['id'])) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Missing service ID."]);
            exit;
        }

        $id = intval($_GET['id']);
        $stmt = $conn->prepare("DELETE FROM services WHERE id=?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $response = ["status" => "success", "message" => "Service deleted successfully.", "data" => null];
            } else {
                $response = ["status" => "error", "message" => "Service not found.", "data" => null];
            }
        } else {
            $response = ["status" => "error", "message" => "Failed to delete service.", "data" => null];
        }
        $stmt->close();

        validate_json_schema_or_exit((object)$response, $responseSchema);
        echo json_encode($response, JSON_PRETTY_PRINT);
        break;

    default:
        http_response_code(405);
        echo json_encode(["status" => "error", "message" => "Invalid request method."]);
        break;
}

$conn->close();
