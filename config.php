<?php
/**
 * CFP-ProvaReal - Configuració de la Base de Dades
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'BD_EstadesCFP');

function getDBConnection(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die(json_encode(['error' => 'Error de connexió: ' . $e->getMessage()]));
        }
    }
    return $pdo;
}

// SQL d'inicialització (executar una vegada)
function initDatabase(): void {
    $pdo = getDBConnection();
    
    // Crear taula USUARIS si no existeix i inserir usuari de prova
    $pdo->exec("CREATE TABLE IF NOT EXISTS USUARIS (
        id_usuari INT AUTO_INCREMENT PRIMARY KEY,
        nom_usuari VARCHAR(20) UNIQUE NOT NULL,
        mot_clau VARCHAR(60) NOT NULL,
        permis VARCHAR(1)
    )");

    // Inserir usuari admin de prova si no existeix
    $stmt = $pdo->prepare("SELECT id_usuari FROM USUARIS WHERE nom_usuari = 'admin'");
    $stmt->execute();
    if (!$stmt->fetch()) {
        $hash = password_hash('admin123', PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("INSERT INTO USUARIS (nom_usuari, mot_clau, permis) VALUES ('admin', ?, 'A')");
        $stmt->execute([$hash]);
    }
}