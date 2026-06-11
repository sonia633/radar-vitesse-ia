<?php
/**
 * =====================================================================
 *  TRAFFIC INTERSECTION INTELLIGENCE — Application complète (PHP + MySQL)
 * =====================================================================
 * Version exécutable SANS Laravel/Composer. Inclut :
 *   - Authentification (login / logout / session)
 *   - Dashboard protégé (accessible seulement connecté)
 *   - API de réception des infractions (radar Python, via clé API)
 *   - Stockage MySQL + images base64
 *
 * Lancement :
 *   php -S 0.0.0.0:8000 -t rader/standalone rader/standalone/index.php
 *
 * Identifiants par défaut :  admin  /  admin123
 *
 * Routes :
 *   GET  /login              -> formulaire de connexion
 *   POST /login              -> authentification
 *   GET  /logout             -> déconnexion
 *   GET  /                   -> dashboard (protégé)
 *   GET  /api/infractions    -> flux JSON (protégé, pour le dashboard)
 *   POST /api/infractions    -> réception radar Python (clé API)
 *   GET  /storage/<fichier>  -> images des infractions
 * =====================================================================
 */

session_start();

// ---------------------------- Configuration ----------------------------
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'rader';
const API_KEY = 'radar-secret-key';                 // = API_KEY côté Python
const STORAGE_DIR = __DIR__ . '/storage';

// ---------------------------- Base de données --------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $root = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $root->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4');

    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    // Table des infractions (= migration Laravel).
    $pdo->exec("CREATE TABLE IF NOT EXISTS infractions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_vehicule VARCHAR(64) NOT NULL,
        vitesse FLOAT NOT NULL,
        zone VARCHAR(120) NOT NULL,
        image_path VARCHAR(255) NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_zone_date (zone, created_at)
    ) ENGINE=InnoDB");

    // Table des utilisateurs (authentification).
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(64) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB");

    // Seed : crée l'admin par défaut si la table est vide.
    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password, created_at) VALUES (?, ?, ?)');
        $stmt->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    }
    return $pdo;
}

// ---------------------------- Helpers auth -----------------------------
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_auth(): void
{
    if (!current_user()) {
        header('Location: /login');
        exit;
    }
}

// ---------------------------- Routeur ----------------------------------
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// --- Images (publiques, le dashboard en a besoin) ---
if (str_starts_with($uri, '/storage/')) {
    $file = STORAGE_DIR . '/' . basename($uri);
    if (is_file($file)) {
        header('Content-Type: image/jpeg');
        readfile($file);
    } else {
        http_response_code(404);
    }
    return true;
}

// --- POST /api/infractions : réception radar Python (clé API, sans session) ---
if ($uri === '/api/infractions' && $method === 'POST') {
    header('Content-Type: application/json');
    if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== API_KEY) {
        http_response_code(401);
        echo json_encode(['message' => 'Clé API invalide.']);
        return true;
    }
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    if (empty($data['id_vehicule']) || !isset($data['vitesse']) || empty($data['zone'])) {
        http_response_code(422);
        echo json_encode(['message' => 'Champs requis manquants.']);
        return true;
    }
    $imagePath = null;
    if (!empty($data['image'])) {
        $raw = $data['image'];
        if (str_contains($raw, ',')) {
            $raw = substr($raw, strpos($raw, ',') + 1);
        }
        $bin = base64_decode($raw, true);
        if ($bin !== false) {
            if (!is_dir(STORAGE_DIR)) {
                mkdir(STORAGE_DIR, 0777, true);
            }
            $name = date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
            file_put_contents(STORAGE_DIR . '/' . $name, $bin);
            $imagePath = $name;
        }
    }
    $stmt = db()->prepare('INSERT INTO infractions (id_vehicule, vitesse, zone, image_path, created_at)
                           VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([(string) $data['id_vehicule'], (float) $data['vitesse'],
                    (string) $data['zone'], $imagePath, date('Y-m-d H:i:s')]);
    http_response_code(201);
    echo json_encode(['message' => 'Infraction enregistrée.', 'id' => db()->lastInsertId()]);
    return true;
}

// --- GET /api/infractions : flux JSON pour le dashboard (protégé) ---
if ($uri === '/api/infractions' && $method === 'GET') {
    if (!current_user()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Non authentifié.']);
        return true;
    }
    header('Content-Type: application/json');
    $rows = db()->query('SELECT * FROM infractions ORDER BY id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(array_map(fn ($r) => [
        'id'          => (int) $r['id'],
        'id_vehicule' => $r['id_vehicule'],
        'vitesse'     => (float) $r['vitesse'],
        'zone'        => $r['zone'],
        'image_url'   => $r['image_path'] ? '/storage/' . $r['image_path'] : null,
        'created_at'  => date('d/m/Y H:i:s', strtotime($r['created_at'])),
    ], $rows));
    return true;
}

// --- /login ---
if ($uri === '/login') {
    $error = null;
    if ($method === 'POST') {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$u]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && password_verify($p, $user['password'])) {
            $_SESSION['user'] = ['id' => (int) $user['id'], 'username' => $user['username']];
            header('Location: /');
            exit;
        }
        $error = 'Identifiants incorrects.';
    }
    require __DIR__ . '/login.php';
    return true;
}

// --- /logout ---
if ($uri === '/logout') {
    session_destroy();
    header('Location: /login');
    exit;
}

// --- / : dashboard (protégé) ---
require_auth();
require __DIR__ . '/dashboard.php';
return true;
