<?php
/**
 * CFP-ProvaReal - Sistema de Gestió d'Empreses
 * index.php - Punt d'entrada principal i lògica de servidor
 */

session_start();
require_once 'config.php';

// Inicialitzar BD si cal
try {
    initDatabase();
} catch (Exception $e) {
    // Silenciar errors d'inicialització si la BD ja existeix
}

// ─── GESTIÓ DE PETICIONS AJAX ───────────────────────────────────────────────
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
    header('Content-Type: application/json; charset=utf-8');
    
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    
    switch ($action) {
        case 'login':
            handleLogin();
            break;
        case 'logout':
            handleLogout();
            break;
        case 'get_empreses':
            requireAuth();
            getEmpreses();
            break;
        case 'get_empresa':
            requireAuth();
            getEmpresa($_GET['id'] ?? 0);
            break;
        case 'save_empresa':
            requireAuth();
            saveEmpresa();
            break;
        case 'delete_empresa':
            requireAuth();
            deleteEmpresa($_POST['id'] ?? 0);
            break;
        case 'get_contactes':
            requireAuth();
            getContactes($_GET['id_empresa'] ?? 0);
            break;
        case 'save_contacte':
            requireAuth();
            saveContacte();
            break;
        case 'delete_contacte':
            requireAuth();
            deleteContacte($_POST['id'] ?? 0);
            break;
        case 'get_conveni':
            requireAuth();
            getConveni($_GET['id_empresa'] ?? 0);
            break;
        case 'save_conveni':
            requireAuth();
            saveConveni();
            break;
        default:
            echo json_encode(['error' => 'Acció no reconeguda']);
    }
    exit;
}

// ─── FUNCIONS D'AUTENTICACIÓ ─────────────────────────────────────────────────
function requireAuth(): void {
    if (empty($_SESSION['usuari'])) {
        http_response_code(401);
        echo json_encode(['error' => 'No autenticat']);
        exit;
    }
}

function handleLogin(): void {
    $nom = trim($_POST['nom_usuari'] ?? '');
    $clau = $_POST['mot_clau'] ?? '';

    if (empty($nom) || empty($clau)) {
        echo json_encode(['success' => false, 'message' => 'Omple tots els camps']);
        return;
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id_usuari, nom_usuari, mot_clau, permis FROM USUARIS WHERE nom_usuari = ?");
        $stmt->execute([$nom]);
        $usuari = $stmt->fetch();

        if ($usuari && password_verify($clau, $usuari['mot_clau'])) {
            $_SESSION['usuari'] = [
                'id'     => $usuari['id_usuari'],
                'nom'    => $usuari['nom_usuari'],
                'permis' => $usuari['permis'],
            ];
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Credencials incorrectes']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error del servidor']);
    }
}

function handleLogout(): void {
    session_destroy();
    echo json_encode(['success' => true]);
}

// ─── FUNCIONS D'EMPRESES ─────────────────────────────────────────────────────
function getEmpreses(): void {
    $pdo = getDBConnection();
    $search = trim($_GET['search'] ?? '');
    
    if ($search) {
        $stmt = $pdo->prepare("SELECT id_empresa, nom_empresa, adreça, idoneitat, actiu FROM EMPRESA WHERE nom_empresa LIKE ? ORDER BY nom_empresa");
        $stmt->execute(['%' . $search . '%']);
    } else {
        $stmt = $pdo->query("SELECT id_empresa, nom_empresa, adreça, idoneitat, actiu FROM EMPRESA ORDER BY nom_empresa");
    }
    
    echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
}

function getEmpresa(int $id): void {
    if (!$id) { echo json_encode(['error' => 'ID invàlid']); return; }
    
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT * FROM EMPRESA WHERE id_empresa = ?");
    $stmt->execute([$id]);
    $empresa = $stmt->fetch();
    
    if (!$empresa) { echo json_encode(['error' => 'Empresa no trobada']); return; }
    
    // Obtenir convenis
    $stmt2 = $pdo->prepare("SELECT * FROM CONVENI WHERE id_empresa = ?");
    $stmt2->execute([$id]);
    $empresa['convenis'] = $stmt2->fetchAll();
    
    // Obtenir contactes
    $stmt3 = $pdo->prepare("SELECT * FROM CONTACTE WHERE id_empresa = ? AND actiu = 1");
    $stmt3->execute([$id]);
    $empresa['contactes'] = $stmt3->fetchAll();
    
    echo json_encode(['success' => true, 'data' => $empresa]);
}

function saveEmpresa(): void {
    $pdo = getDBConnection();
    $id = (int)($_POST['id_empresa'] ?? 0);
    
    $data = [
        'nom_empresa'        => trim($_POST['nom_empresa'] ?? ''),
        'adreça'             => trim($_POST['adreça'] ?? ''),
        'sens_div_func'      => isset($_POST['sens_div_func']) ? 1 : 0,
        'idoneitat'          => !empty($_POST['idoneitat']) ? (int)$_POST['idoneitat'] : null,
        'historial_incidents'=> trim($_POST['historial_incidents'] ?? ''),
        'comentaris_generals'=> trim($_POST['comentaris_generals'] ?? ''),
        'actiu'              => isset($_POST['actiu']) ? 1 : 0,
    ];
    
    if (empty($data['nom_empresa'])) {
        echo json_encode(['success' => false, 'message' => 'El nom de l\'empresa és obligatori']);
        return;
    }

    try {
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE EMPRESA SET nom_empresa=?, adreça=?, sens_div_func=?, idoneitat=?, historial_incidents=?, comentaris_generals=?, actiu=? WHERE id_empresa=?");
            $stmt->execute(array_values($data) + [$id]);
            $stmt->execute([...array_values($data), $id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO EMPRESA (nom_empresa, adreça, sens_div_func, idoneitat, historial_incidents, comentaris_generals, actiu) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute(array_values($data));
            $id = (int)$pdo->lastInsertId();
        }
        echo json_encode(['success' => true, 'id' => $id]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error en guardar: ' . $e->getMessage()]);
    }
}

function deleteEmpresa(int $id): void {
    if (!$id) { echo json_encode(['error' => 'ID invàlid']); return; }
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("UPDATE EMPRESA SET actiu = 0 WHERE id_empresa = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true]);
}

// ─── FUNCIONS DE CONTACTES ───────────────────────────────────────────────────
function getContactes(int $id_empresa): void {
    if (!$id_empresa) { echo json_encode(['error' => 'ID invàlid']); return; }
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT * FROM CONTACTE WHERE id_empresa = ? AND actiu = 1");
    $stmt->execute([$id_empresa]);
    echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
}

function saveContacte(): void {
    $pdo = getDBConnection();
    $id = (int)($_POST['id_contacte'] ?? 0);
    
    $data = [
        'id_empresa'   => (int)($_POST['id_empresa'] ?? 0),
        'departament'  => trim($_POST['departament'] ?? ''),
        'nom_contacte' => trim($_POST['nom_contacte'] ?? ''),
        'telefon1'     => trim($_POST['telefon1'] ?? ''),
        'telefon2'     => trim($_POST['telefon2'] ?? ''),
        'email'        => trim($_POST['email'] ?? ''),
        'comentaris'   => trim($_POST['comentaris'] ?? ''),
        'actiu'        => 1,
    ];

    try {
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE CONTACTE SET id_empresa=?, departament=?, nom_contacte=?, telefon1=?, telefon2=?, email=?, comentaris=?, actiu=? WHERE id_contacte=?");
            $stmt->execute([...array_values($data), $id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO CONTACTE (id_empresa, departament, nom_contacte, telefon1, telefon2, email, comentaris, actiu) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute(array_values($data));
            $id = (int)$pdo->lastInsertId();
        }
        echo json_encode(['success' => true, 'id' => $id]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function deleteContacte(int $id): void {
    if (!$id) { echo json_encode(['error' => 'ID invàlid']); return; }
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("UPDATE CONTACTE SET actiu = 0 WHERE id_contacte = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true]);
}

// ─── FUNCIONS DE CONVENI ─────────────────────────────────────────────────────
function getConveni(int $id_empresa): void {
    if (!$id_empresa) { echo json_encode(['error' => 'ID invàlid']); return; }
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT * FROM CONVENI WHERE id_empresa = ? LIMIT 1");
    $stmt->execute([$id_empresa]);
    echo json_encode(['success' => true, 'data' => $stmt->fetch() ?: null]);
}

function saveConveni(): void {
    $pdo = getDBConnection();
    $id = (int)($_POST['id_conveni'] ?? 0);
    
    $data = [
        'id_empresa'              => (int)($_POST['id_empresa'] ?? 0),
        'conveni_signat'          => isset($_POST['conveni_signat']) ? 1 : 0,
        'data_signatura'          => $_POST['data_signatura'] ?: null,
        'data_revisio'            => $_POST['data_revisio'] ?: null,
        'correu_enviat'           => isset($_POST['correu_enviat']) ? 1 : 0,
        'darrer_any_colaboracio'  => $_POST['darrer_any_colaboracio'] ?: null,
        'solapament_altres_branques' => trim($_POST['solapament_altres_branques'] ?? ''),
        'comentaris'              => trim($_POST['comentaris'] ?? ''),
    ];

    try {
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE CONVENI SET id_empresa=?, conveni_signat=?, data_signatura=?, data_revisio=?, correu_enviat=?, darrer_any_colaboracio=?, solapament_altres_branques=?, comentaris=? WHERE id_conveni=?");
            $stmt->execute([...array_values($data), $id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO CONVENI (id_empresa, conveni_signat, data_signatura, data_revisio, correu_enviat, darrer_any_colaboracio, solapament_altres_branques, comentaris) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute(array_values($data));
            $id = (int)$pdo->lastInsertId();
        }
        echo json_encode(['success' => true, 'id' => $id]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// ─── RENDERITZAR HTML PRINCIPAL ───────────────────────────────────────────────
$isLoggedIn = !empty($_SESSION['usuari']);
$userName   = $isLoggedIn ? htmlspecialchars($_SESSION['usuari']['nom']) : '';
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>C-FP · Gestió d'Empreses</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
</head>
<body data-logged="<?= $isLoggedIn ? 'true' : 'false' ?>">

<!-- ═══ PANTALLA LOGIN ═══════════════════════════════════════════════════════ -->
<div id="screen-login" class="screen <?= $isLoggedIn ? 'hidden' : 'active' ?>">
    <header class="login-header">
        <span class="brand">C-FP</span>
    </header>
    <div class="login-card">
        <div class="login-body">
            <input type="text"     id="login-user" class="field" placeholder="Username" autocomplete="username">
            <input type="password" id="login-pass" class="field" placeholder="Password" autocomplete="current-password">
            <button id="btn-login" class="btn-login">Login</button>
            <p id="login-error" class="login-error hidden"></p>
        </div>
    </div>
</div>

<!-- ═══ APP SHELL (post-login) ═══════════════════════════════════════════════ -->
<div id="app" class="<?= $isLoggedIn ? '' : 'hidden' ?>">

    <!-- Sidebar -->
    <nav class="sidebar">
        <button class="sidebar-toggle" id="sidebar-toggle" title="Menú">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <button class="nav-item active" data-view="list" title="Inici">
            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>
        </button>
        <button class="nav-item" data-view="new" title="Nova empresa">
            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z" opacity=".4"/><circle cx="18" cy="18" r="5" fill="#f4c840"/><path d="M18 15v6M15 18h6" stroke="#222" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
        <div class="sidebar-spacer"></div>
        <button class="nav-item nav-logout" id="btn-logout" title="Sortir">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </button>
    </nav>

    <!-- Main content -->
    <main class="main-content">

        <!-- Top bar -->
        <div class="topbar">
            <span class="brand-topbar">C-FP</span>
            <div class="search-wrap">
                <input type="search" id="search-input" class="search-field" placeholder="Cercar empresa...">
                <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </div>
        </div>

        <!-- ── VISTA: LLISTAT ──────────────────────────────────────────────── -->
        <section id="view-list" class="view active">
            <div class="table-card">
                <table class="empresa-table" id="empresa-table">
                    <thead>
                        <tr>
                            <th>Empresa</th>
                            <th>Adreça</th>
                            <th>Idoneïtat</th>
                            <th>Estat</th>
                            <th class="th-actions">Accions</th>
                        </tr>
                    </thead>
                    <tbody id="empresa-tbody">
                        <tr class="skeleton-row"><td colspan="5"><div class="skeleton"></div></td></tr>
                        <tr class="skeleton-row"><td colspan="5"><div class="skeleton"></div></td></tr>
                        <tr class="skeleton-row"><td colspan="5"><div class="skeleton"></div></td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- ── VISTA: DETALL ──────────────────────────────────────────────── -->
        <section id="view-detail" class="view">
            <div class="detail-layout">
                <!-- Panel esquerre -->
                <div class="detail-left">
                    <h1 id="detail-nom" class="detail-nom"></h1>
                    <div id="detail-tags" class="detail-tags"></div>
                    <dl class="detail-fields">
                        <dt>Adreça:</dt>
                        <dd id="detail-adreça"></dd>
                        <dt>Vies de contacte:</dt>
                        <dd id="detail-contacte"></dd>
                        <dt>Sensible a la diversitat funcional:</dt>
                        <dd id="detail-sens"></dd>
                        <dt>Nivell d'idoneïtat:</dt>
                        <dd id="detail-idoneitat"></dd>
                        <dt>Estat:</dt>
                        <dd id="detail-actiu"></dd>
                    </dl>
                    <button class="btn-edit-detail" id="btn-edit-detail">✎ Editar</button>
                    <button class="btn-back" id="btn-back-detail">← Tornar</button>
                </div>
                <!-- Panel dret -->
                <div class="detail-right">
                    <div class="detail-box">
                        <h3>Comentaris Generals:</h3>
                        <p id="detail-comentaris"></p>
                    </div>
                    <div class="detail-box">
                        <h3>Historial d'incidents:</h3>
                        <p id="detail-incidents"></p>
                    </div>
                    <!-- Contactes -->
                    <div class="detail-box" id="detail-contactes-box">
                        <h3>Contactes:</h3>
                        <div id="detail-contactes-list"></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ── VISTA: FORMULARI (crear/editar) ───────────────────────────── -->
        <section id="view-form" class="view">
            <div class="form-layout">
                <!-- Panel esquerre -->
                <div class="form-left">
                    <input type="hidden" id="form-id">
                    <h1 class="form-nom-label">Nom de la empresa:</h1>
                    <input type="text" id="form-nom" class="form-field-inline" placeholder="Nom de l'empresa">
                    
                    <!-- Badge de conveni -->
                    <div id="form-conveni-badges" class="form-badges">
                        <button type="button" class="badge-btn" id="btn-toggle-conveni" title="Gestionar conveni">+</button>
                    </div>

                    <div class="form-field-group">
                        <label>Adreça:</label>
                        <textarea id="form-adreça" class="form-textarea-sm" rows="2"></textarea>
                    </div>
                    <div class="form-field-group">
                        <label>Vies de contacte:</label>
                        <input type="text" id="form-contacte-via" class="form-input">
                    </div>
                    <div class="form-field-group">
                        <label>Sensible a la diversitat funcional:</label>
                        <select id="form-sens" class="form-input">
                            <option value="0">No</option>
                            <option value="1">Sí</option>
                        </select>
                    </div>
                    <div class="form-field-group">
                        <label>Nivell d'idoneïtat:</label>
                        <input type="number" id="form-idoneitat" class="form-input" min="1" max="5">
                    </div>
                    <div class="form-field-group">
                        <label>Estat:</label>
                        <select id="form-actiu" class="form-input">
                            <option value="1">Actiu</option>
                            <option value="0">Inactiu</option>
                        </select>
                    </div>
                    <div class="form-actions-left">
                        <button class="btn-save" id="btn-save-empresa">Guardar</button>
                        <button class="btn-back" id="btn-back-form">← Cancel·lar</button>
                    </div>
                </div>

                <!-- Panel dret -->
                <div class="form-right">
                    <div class="form-box">
                        <label>Comentaris Generals:</label>
                        <textarea id="form-comentaris" class="form-textarea" rows="5"></textarea>
                    </div>
                    <div class="form-box">
                        <label>Historial d'incidents:</label>
                        <textarea id="form-incidents" class="form-textarea" rows="5"></textarea>
                    </div>
                </div>
            </div>

            <!-- Modal Conveni -->
            <div id="modal-conveni" class="modal hidden">
                <div class="modal-card">
                    <h2>Gestió del Conveni</h2>
                    <input type="hidden" id="conv-id">
                    <input type="hidden" id="conv-empresa-id">
                    <div class="modal-grid">
                        <div class="form-field-group">
                            <label>Conveni signat:</label>
                            <input type="checkbox" id="conv-signat" class="form-check">
                        </div>
                        <div class="form-field-group">
                            <label>Data signatura:</label>
                            <input type="date" id="conv-data-sign" class="form-input">
                        </div>
                        <div class="form-field-group">
                            <label>Data revisió:</label>
                            <input type="date" id="conv-data-rev" class="form-input">
                        </div>
                        <div class="form-field-group">
                            <label>Correu enviat:</label>
                            <input type="checkbox" id="conv-correu" class="form-check">
                        </div>
                        <div class="form-field-group">
                            <label>Darrer any col·laboració:</label>
                            <input type="number" id="conv-any" class="form-input" min="2000" max="2099">
                        </div>
                        <div class="form-field-group" style="grid-column:1/-1">
                            <label>Solapament altres branques:</label>
                            <input type="text" id="conv-solapament" class="form-input">
                        </div>
                        <div class="form-field-group" style="grid-column:1/-1">
                            <label>Comentaris:</label>
                            <textarea id="conv-comentaris" class="form-textarea" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-actions">
                        <button class="btn-save" id="btn-save-conveni">Guardar conveni</button>
                        <button class="btn-back" id="btn-close-modal">Tancar</button>
                    </div>
                </div>
            </div>
        </section>

    </main>
</div>

<!-- Toast notification -->
<div id="toast" class="toast hidden"></div>

<script>
    window.CFP_USER = <?= json_encode($_SESSION['usuari'] ?? null) ?>;
</script>
<script src="scripts.js"></script>
</body>
</html>