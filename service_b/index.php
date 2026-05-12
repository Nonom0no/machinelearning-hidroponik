<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Konfigurasi MySQL
define('DB_HOST', '103.147.92.134');
define('DB_PORT', '3306');
define('DB_NAME', '2410511090_pertemuan10');
define('DB_USER', 'mahasiswa');
define('DB_PASS', 'akucintafik');

// Koneksi MySQL
try {
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Koneksi database gagal: ' . $e->getMessage()]);
    exit();
}

// Fungsi klasifikasi kondisi air hidroponik
function klasifikasi(float $ph, float $lembap): array {
    if ($ph < 5.5) {
        $prediksi   = 'Terlalu Asam';
        $confidence = round(1 - ($ph / 5.5), 2);
    } elseif ($ph > 7.5) {
        $prediksi   = 'Terlalu Basa';
        $confidence = round(min(($ph - 7.5) / 2.5, 1.0), 2);
    } elseif ($lembap < 60) {
        $prediksi   = 'Kering';
        $confidence = round(1 - ($lembap / 60), 2);
    } elseif ($lembap > 90) {
        $prediksi   = 'Terlalu Lembap';
        $confidence = round(min(($lembap - 90) / 10, 1.0), 2);
    } else {
        $prediksi    = 'Ideal';
        $phScore     = 1 - abs($ph - 6.5) / 1.0;
        $lembapScore = 1 - abs($lembap - 75) / 15.0;
        $confidence  = round(max(0.0, ($phScore + $lembapScore) / 2), 2);
    }

    return [
        'prediksi'         => $prediksi,
        'nilai_confidence' => max(0.0, min(1.0, $confidence))
    ];
}

// Router
$method = $_SERVER['REQUEST_METHOD'];
$uri    = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

// GET /health
if ($uri === '/health' && $method === 'GET') {
    echo json_encode([
        'status'  => 'Service B aktif',
        'service' => 'PHP REST API Hidroponik + MySQL',
        'php'     => phpversion()
    ]);

// POST /prediksi
} elseif ($uri === '/prediksi' && $method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);

    if (!$body) {
        http_response_code(400);
        echo json_encode(['error' => 'Body JSON tidak valid.']);
        exit();
    }

    $ph     = isset($body['ph'])           ? (float) $body['ph']           : null;
    $lembap = isset($body['lembap_udara']) ? (float) $body['lembap_udara'] : null;

    if ($ph === null || $lembap === null) {
        http_response_code(400);
        echo json_encode(['error' => "Field 'ph' dan 'lembap_udara' wajib diisi."]);
        exit();
    }

    $hasil = klasifikasi($ph, $lembap);

    // Simpan ke database
    $stmt = $pdo->prepare(
        "INSERT INTO riwayat_prediksi (ph, lembap_udara, prediksi, confidence)
         VALUES (?, ?, ?, ?)"
    );
    $stmt->execute([$ph, $lembap, $hasil['prediksi'], $hasil['nilai_confidence']]);
    $newId = $pdo->lastInsertId();

    http_response_code(201);
    echo json_encode([
        'status'           => 'success',
        'id'               => (int) $newId,
        'prediksi'         => $hasil['prediksi'],
        'nilai_confidence' => $hasil['nilai_confidence']
    ]);

// GET /riwayat atau GET /riwayat/{id}
} elseif (preg_match('#^/riwayat(?:/(\d+))?$#', $uri, $matches) && $method === 'GET') {
    $id = $matches[1] ?? null;

    if ($id) {
        $stmt = $pdo->prepare("SELECT * FROM riwayat_prediksi WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            http_response_code(404);
            echo json_encode(['error' => "Riwayat ID $id tidak ditemukan."]);
        } else {
            echo json_encode(['status' => 'success', 'data' => $row]);
        }
    } else {
        $stmt = $pdo->query("SELECT * FROM riwayat_prediksi ORDER BY id DESC");
        $data = $stmt->fetchAll();
        echo json_encode([
            'status'  => 'success',
            'service' => 'Service B (PHP + MySQL)',
            'total'   => count($data),
            'data'    => $data
        ]);
    }

// DELETE /riwayat/{id}
} elseif (preg_match('#^/riwayat/(\d+)$#', $uri, $matches) && $method === 'DELETE') {
    $id   = $matches[1];
    $stmt = $pdo->prepare("DELETE FROM riwayat_prediksi WHERE id = ?");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        echo json_encode(['error' => "Riwayat ID $id tidak ditemukan."]);
    } else {
        echo json_encode(['status' => 'success', 'message' => "Riwayat ID $id berhasil dihapus."]);
    }

} else {
    http_response_code(404);
    echo json_encode(['error' => 'Endpoint tidak ditemukan.']);
}