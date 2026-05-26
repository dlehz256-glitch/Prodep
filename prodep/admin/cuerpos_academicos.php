<?php
// admin/cuerpos_academicos.php - Gestión de Cuerpos Académicos (Light Tech / Minimalist)
session_start();

// Verificar autenticación y rol de administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['id_rol']) || $_SESSION['id_rol'] != 1) {
    header("Location: ../login.php");
    exit();
}

// Configuración de conexión PDO
$config = [
    'host' => 'localhost',
    'dbname' => 'prodep_bd',
    'charset' => 'utf8mb4',
    'username' => 'root',
    'password' => ''
];

// Conexión a BD
try {
    $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch(PDOException $e) {
    error_log("Error de conexión: " . $e->getMessage());
    die("<div class='alert alert-danger'>Error de conexión con la base de datos.</div>");
}

// Directorio para fotos de perfil
$upload_dir_abs = dirname(__DIR__) . '/uploads/perfiles/';
$upload_dir_url = '../uploads/perfiles/';
if (!is_dir($upload_dir_abs)) {
    mkdir($upload_dir_abs, 0777, true);
}

$foto_nombre = $_SESSION['foto_perfil_nombre'] ?? '';
$foto_url = '';
if ($foto_nombre && file_exists($upload_dir_abs . $foto_nombre)) {
    $foto_url = $upload_dir_url . $foto_nombre;
}

// Obtener ID del rol coordinador
$stmt_rol = $pdo->prepare("SELECT id_tipo_integrante FROM tipos_integrantes WHERE nombre = 'Coordinador' LIMIT 1");
$stmt_rol->execute();
$coordinador_rol_id = $stmt_rol->rowCount() > 0 ? $stmt_rol->fetchColumn() : 1;

// ==============================================
// OBTENER DATOS PARA LOS SELECTS
// ==============================================

// Obtener líneas de investigación (id_linea_investigacion es VARCHAR)
$lineas = $pdo->query("SELECT id_linea_investigacion, nombre FROM linea_investigacion ORDER BY nombre")->fetchAll();

// Obtener áreas académicas
$areas = $pdo->query("SELECT id_area_academica, nombre FROM areas_academicas ORDER BY nombre")->fetchAll();

// Obtener docentes
$docentes = $pdo->query("SELECT id_num_tarjeta, nombre, ap_paterno, ap_materno, correo 
                         FROM docentes ORDER BY ap_paterno, nombre")->fetchAll();

// ==============================================
// PROCESAMIENTO DEL FORMULARIO DE CREACIÓN
// ==============================================
$mensaje_form = '';
$tipo_mensaje_form = '';
$mostrar_formulario = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_cuerpo'])) {
    $nombre = trim($_POST['nombre'] ?? '');
    $id_linea_investigacion = trim($_POST['id_linea_investigacion'] ?? '');
    $id_area_academica = (int)($_POST['id_area_academica'] ?? 0);
    $docentes_seleccionados = $_POST['docentes'] ?? [];
    
    // Validaciones
    if (empty($nombre)) {
        $mensaje_form = "❌ El nombre del cuerpo académico es requerido.";
        $tipo_mensaje_form = 'danger';
        $mostrar_formulario = true;
    } elseif (empty($id_linea_investigacion)) {
        $mensaje_form = "❌ Debes seleccionar una línea de investigación.";
        $tipo_mensaje_form = 'danger';
        $mostrar_formulario = true;
    } elseif ($id_area_academica <= 0) {
        $mensaje_form = "❌ Debes seleccionar un área académica.";
        $tipo_mensaje_form = 'danger';
        $mostrar_formulario = true;
    } else {
        try {
            $pdo->beginTransaction();
            
            // Insertar cuerpo académico (sin columna 'clave', solo id_cuerpo auto-increment)
            $sql_insert = "INSERT INTO cuerpos_academicos (nombre, id_linea_investigacion, id_area_academica, fecha_asignacion) 
                           VALUES (?, ?, ?, CURDATE())";
            $stmt_insert = $pdo->prepare($sql_insert);
            $stmt_insert->execute([$nombre, $id_linea_investigacion, $id_area_academica]);
            $id_cuerpo = $pdo->lastInsertId();
            
            // Insertar docentes asociados (todos como miembros, tipo 2 = Miembro)
            $id_tipo_miembro = 2; // Asumiendo que 2 es "Miembro", ajustar según tu tabla tipos_integrantes
            if (!empty($docentes_seleccionados)) {
                $stmt_docente = $pdo->prepare("INSERT INTO docentes_cuerpos (id_cuerpo, id_num_tarjeta, id_tipo_integrante) VALUES (?, ?, ?)");
                foreach ($docentes_seleccionados as $id_num_tarjeta) {
                    $stmt_docente->execute([$id_cuerpo, $id_num_tarjeta, $id_tipo_miembro]);
                }
            }
            
            $pdo->commit();
            $_SESSION['mensaje'] = "✅ Cuerpo académico creado correctamente.";
            $_SESSION['tipo_mensaje'] = 'success';
            header("Location: cuerpos_academicos.php");
            exit();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $mensaje_form = "❌ Error: " . $e->getMessage();
            $tipo_mensaje_form = 'danger';
            $mostrar_formulario = true;
        }
    }
}

// Verificar si se solicitó mostrar el formulario
if (isset($_GET['agregar']) && $_GET['agregar'] == 1) {
    $mostrar_formulario = true;
}

// ==============================================
// CONSULTA PARA LISTAR CUERPOS ACADÉMICOS
// ==============================================

// Manejo de búsqueda
$buscar = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';

// Consulta SQL (sin columna 'clave', usando id_cuerpo como identificador)
$sql = "
    SELECT 
        ca.id_cuerpo,
        ca.nombre,
        ca.id_cuerpo AS clave,
        ca.fecha_asignacion AS fecha_creacion,
        li.nombre AS linea_investigacion,
        CONCAT('CA-', LPAD(ca.id_cuerpo, 3, '0')) AS numero_registro,
        (
            SELECT CONCAT(d.nombre, ' ', d.ap_paterno, ' ', COALESCE(d.ap_materno, ''))
            FROM docentes_cuerpos dc
            INNER JOIN docentes d ON dc.id_num_tarjeta = d.id_num_tarjeta
            WHERE dc.id_cuerpo = ca.id_cuerpo
            AND dc.id_tipo_integrante = :coordinador_rol_id
            LIMIT 1
        ) AS coordinador,
        (
            SELECT COUNT(*)
            FROM docentes_cuerpos dc
            WHERE dc.id_cuerpo = ca.id_cuerpo
        ) AS total_miembros
    FROM cuerpos_academicos ca
    LEFT JOIN linea_investigacion li ON ca.id_linea_investigacion = li.id_linea_investigacion
    WHERE 1 = 1
";

$params = [':coordinador_rol_id' => $coordinador_rol_id];

if (!empty($buscar)) {
    $sql .= " AND (ca.nombre LIKE :buscar 
              OR ca.id_cuerpo LIKE :buscar
              OR CONCAT('CA-', LPAD(ca.id_cuerpo, 3, '0')) LIKE :buscar
              OR li.nombre LIKE :buscar)";
    $params[':buscar'] = '%' . $buscar . '%';
}

$sql .= " ORDER BY ca.nombre ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$cuerpos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Procesar eliminación
$mensaje = '';
$error = '';

if (isset($_GET['eliminar']) && is_numeric($_GET['eliminar'])) {
    $id_eliminar = (int)$_GET['eliminar'];
    
    // Verificar si tiene docentes asociados
    $check = $pdo->prepare("SELECT COUNT(*) FROM docentes_cuerpos WHERE id_cuerpo = ?");
    $check->execute([$id_eliminar]);
    $asociados = $check->fetchColumn();
    
    if ($asociados == 0) {
        $del = $pdo->prepare("DELETE FROM cuerpos_academicos WHERE id_cuerpo = ?");
        $del->execute([$id_eliminar]);
        $_SESSION['mensaje'] = "Cuerpo académico eliminado correctamente.";
        $_SESSION['tipo_mensaje'] = 'success';
    } else {
        $_SESSION['mensaje'] = "No se puede eliminar porque tiene $asociados docente(s) asociado(s).";
        $_SESSION['tipo_mensaje'] = 'danger';
    }
    
    header("Location: cuerpos_academicos.php");
    exit();
}

// Obtener mensajes de sesión
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $tipo_mensaje = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Datos del usuario para sidebar
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Admin',
    'nombre_completo' => $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador',
    'rol_nombre' => $_SESSION['nombre_rol'] ?? 'Admin',
    'iniciales' => strtoupper(substr($_SESSION['usuario'] ?? 'A', 0, 1))
];

function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cuerpos Académicos — ProDep</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;1,9..40,300&family=Sora:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* ── TOKENS ──────────────────────────────────────────── */
    :root {
        --blue-950: #0c1a3a;
        --blue-900: #0f2452;
        --blue-800: #163380;
        --blue-700: #1d44b8;
        --blue-600: #2563eb;
        --blue-500: #3b82f6;
        --blue-400: #60a5fa;
        --blue-300: #93c5fd;
        --blue-200: #bfdbfe;
        --blue-100: #dbeafe;
        --blue-50:  #eff6ff;

        --teal:     #0ea5e9;
        --emerald:  #10b981;
        --amber:    #f59e0b;
        --violet:   #7c3aed;
        --rose:     #f43f5e;

        --bg-canvas:   #f0f4fc;
        --bg-page:     #e8eef8;
        --surface:     #ffffff;
        --surface-2:   #f8faff;
        --border:      rgba(37, 99, 235, 0.12);
        --border-med:  rgba(37, 99, 235, 0.22);
        --text-primary:#0f172a;
        --text-body:   #334155;
        --text-muted:  #64748b;
        --text-faint:  #94a3b8;
        --sidebar-bg:  var(--blue-900);
        --sidebar-text:rgba(255,255,255,0.75);
        --sidebar-active:rgba(255,255,255,0.12);
        --shadow-sm:   0 1px 4px rgba(15,36,92,.06), 0 4px 16px rgba(15,36,92,.06);
        --shadow-md:   0 2px 8px rgba(15,36,92,.08), 0 8px 32px rgba(15,36,92,.08);
        --shadow-card: 0 0 0 1px var(--border), var(--shadow-sm);
        --radius:      14px;
        --radius-sm:   8px;
        --radius-lg:   20px;
    }

    [data-theme="dark"] {
        --bg-canvas:   #080f1f;
        --bg-page:     #0d1730;
        --surface:     #111f3c;
        --surface-2:   #162347;
        --border:      rgba(96,165,250,0.12);
        --border-med:  rgba(96,165,250,0.22);
        --text-primary:#e8f0fe;
        --text-body:   #b8cef0;
        --text-muted:  #7b9cc4;
        --text-faint:  #4a6fa5;
        --sidebar-bg:  #07101f;
        --sidebar-text:rgba(255,255,255,0.65);
        --sidebar-active:rgba(96,165,250,0.14);
        --shadow-sm:   0 1px 4px rgba(0,0,0,.3), 0 4px 16px rgba(0,0,0,.25);
        --shadow-md:   0 2px 8px rgba(0,0,0,.35), 0 8px 32px rgba(0,0,0,.3);
        --shadow-card: 0 0 0 1px var(--border), var(--shadow-sm);
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
        font-family: 'DM Sans', sans-serif;
        background: var(--bg-canvas);
        color: var(--text-body);
        min-height: 100vh;
        display: flex;
        transition: background .3s, color .3s;
        line-height: 1.6;
    }

    body::before {
        content: '';
        position: fixed;
        inset: 0;
        background-image: radial-gradient(circle, var(--border-med) 1px, transparent 1px);
        background-size: 28px 28px;
        pointer-events: none;
        z-index: 0;
        opacity: .5;
    }

    body::after {
        content: '';
        position: fixed;
        inset: 0;
        background:
            radial-gradient(ellipse 60% 40% at 80% 0%, rgba(37,99,235,.07) 0%, transparent 60%),
            radial-gradient(ellipse 50% 50% at 0% 100%, rgba(14,165,233,.05) 0%, transparent 55%);
        pointer-events: none;
        z-index: 0;
    }

    .layout { display: flex; width: 100%; position: relative; z-index: 1; }

    /* Sidebar */
    .sidebar {
        width: 260px;
        flex-shrink: 0;
        background: var(--sidebar-bg);
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        position: sticky;
        top: 0;
        height: 100vh;
        overflow-y: auto;
        transition: background .3s;
    }

    .sidebar::-webkit-scrollbar { width: 4px; }
    .sidebar::-webkit-scrollbar-track { background: transparent; }
    .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.15); border-radius: 4px; }

    .sidebar::after {
        content: '';
        position: absolute;
        top: 0; right: 0; bottom: 0;
        width: 1px;
        background: linear-gradient(180deg, transparent, rgba(96,165,250,.25) 30%, rgba(96,165,250,.25) 70%, transparent);
    }

    .sidebar-logo {
        padding: 28px 24px 20px;
        border-bottom: 1px solid rgba(255,255,255,.07);
    }

    .logo-mark {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .logo-icon {
        width: 38px;
        height: 38px;
        background: var(--blue-600);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        color: #fff;
        flex-shrink: 0;
        box-shadow: 0 4px 14px rgba(37,99,235,.45);
    }

    .logo-text {
        font-family: 'Sora', sans-serif;
        font-weight: 700;
        font-size: 1.1rem;
        color: #fff;
        letter-spacing: .03em;
    }

    .logo-sub {
        font-size: .72rem;
        color: rgba(255,255,255,.4);
        margin-top: 1px;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    /* Admin Card */
    .admin-card {
        margin: 18px 16px;
        background: rgba(255,255,255,.05);
        border: 1px solid rgba(255,255,255,.08);
        border-radius: var(--radius);
        padding: 16px;
        display: flex;
        align-items: center;
        gap: 12px;
        position: relative;
        overflow: hidden;
    }

    .admin-card::before {
        content: '';
        position: absolute;
        top: -20px; right: -20px;
        width: 80px; height: 80px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(96,165,250,.2), transparent 70%);
        pointer-events: none;
    }

    .admin-avatar-wrap {
        position: relative;
        flex-shrink: 0;
    }

    .admin-avatar {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        object-fit: cover;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        transition: transform .2s;
    }

    .admin-avatar-svg {
        width: 46px;
        height: 46px;
    }

    .admin-status-dot {
        position: absolute;
        bottom: 1px; right: 1px;
        width: 10px; height: 10px;
        background: var(--emerald);
        border-radius: 50%;
        border: 2px solid var(--sidebar-bg);
        box-shadow: 0 0 6px var(--emerald);
    }

    .admin-info { min-width: 0; }

    .admin-name {
        font-family: 'Sora', sans-serif;
        font-size: .85rem;
        font-weight: 600;
        color: #fff;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .admin-role-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: rgba(37,99,235,.35);
        border: 1px solid rgba(96,165,250,.3);
        border-radius: 20px;
        padding: 2px 9px;
        font-size: .68rem;
        font-weight: 500;
        color: var(--blue-300);
        margin-top: 3px;
        letter-spacing: .03em;
    }

    /* Nav */
    .sidebar-nav {
        flex: 1;
        padding: 8px 12px;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .nav-section-label {
        font-size: .65rem;
        font-weight: 600;
        letter-spacing: .1em;
        text-transform: uppercase;
        color: rgba(255,255,255,.25);
        padding: 10px 12px 6px;
    }

    .nav-item {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 10px 13px;
        border-radius: var(--radius-sm);
        color: var(--sidebar-text);
        text-decoration: none;
        font-size: .88rem;
        font-weight: 500;
        transition: background .18s, color .18s;
        position: relative;
    }

    .nav-item i {
        width: 18px;
        text-align: center;
        font-size: .9rem;
        opacity: .75;
        transition: opacity .18s;
    }

    .nav-item:hover {
        background: var(--sidebar-active);
        color: #fff;
    }

    .nav-item:hover i { opacity: 1; }

    .nav-item.active {
        background: var(--sidebar-active);
        color: #fff;
    }

    .nav-item.active i { opacity: 1; }

    .nav-item.active::before {
        content: '';
        position: absolute;
        left: 0; top: 25%; bottom: 25%;
        width: 3px;
        background: var(--blue-400);
        border-radius: 0 3px 3px 0;
    }

    .sidebar-footer {
        padding: 16px 12px;
        border-top: 1px solid rgba(255,255,255,.07);
    }

    .logout-btn {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 13px;
        border-radius: var(--radius-sm);
        color: rgba(255,100,100,.7);
        text-decoration: none;
        font-size: .88rem;
        font-weight: 500;
        transition: background .18s, color .18s;
    }

    .logout-btn:hover {
        background: rgba(244,63,94,.1);
        color: #fca5a5;
    }

    /* Main Content */
    .main-content {
        flex: 1;
        min-width: 0;
        padding: 28px 32px 48px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    /* Topbar */
    .topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }

    .topbar-title h1 {
        font-family: 'Sora', sans-serif;
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--text-primary);
        letter-spacing: -.02em;
        line-height: 1.2;
    }

    .topbar-title p {
        font-size: .85rem;
        color: var(--text-muted);
        margin-top: 3px;
    }

    .topbar-actions {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .dark-toggle {
        width: 40px;
        height: 40px;
        border-radius: var(--radius-sm);
        background: var(--surface);
        border: 1px solid var(--border);
        color: var(--text-muted);
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: .95rem;
        transition: all .2s;
        box-shadow: var(--shadow-sm);
    }

    .dark-toggle:hover {
        background: var(--blue-600);
        border-color: var(--blue-600);
        color: #fff;
        transform: rotate(15deg);
        box-shadow: 0 4px 14px rgba(37,99,235,.35);
    }

    .date-chip {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 8px 14px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        font-size: .82rem;
        color: var(--text-muted);
        box-shadow: var(--shadow-sm);
    }

    .date-chip i { color: var(--blue-500); }

    /* Botón volver discreto */
    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: var(--radius-sm);
        font-size: .75rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        transition: all .2s ease;
        background: transparent;
        border: 1px solid transparent;
    }

    .back-link:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
        color: var(--blue-500);
        transform: translateX(-2px);
    }

    /* Card Panel */
    .card-panel {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: all .3s ease;
        animation: fadeInUp 0.5s both;
    }

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(24px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .panel-header {
        padding: 20px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: var(--surface-2);
        flex-wrap: wrap;
        gap: 16px;
    }

    .panel-header h4 {
        font-family: 'Sora', sans-serif;
        font-size: 1rem;
        font-weight: 600;
        color: var(--text-primary);
        margin: 0;
    }

    /* Botón Agregar */
    .btn-agregar {
        background: var(--emerald);
        border: none;
        padding: 8px 18px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
        box-shadow: 0 2px 8px rgba(16,185,129,.2);
    }

    .btn-agregar:hover {
        background: #0d9488;
        transform: translateY(-1px);
        color: white;
    }

    /* Botón Cancelar */
    .btn-cancelar {
        background: var(--surface);
        border: 1px solid var(--border);
        padding: 8px 18px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
    }

    .btn-cancelar:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
        transform: translateY(-1px);
    }

    /* Formulario de creación */
    .form-container {
        padding: 24px;
        border-bottom: 1px solid var(--border);
        background: var(--surface-2);
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 20px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .form-group.full-width {
        grid-column: span 2;
    }

    .form-group label {
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
    }

    .form-group label.required::after {
        content: '*';
        color: var(--rose);
        margin-left: 4px;
    }

    .form-control, .form-select {
        padding: 10px 12px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
        width: 100%;
    }

    .form-control:focus, .form-select:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    /* Checkbox group */
    .checkbox-group {
        max-height: 250px;
        overflow-y: auto;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        padding: 12px;
        background: var(--surface);
    }

    .checkbox-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 0;
        border-bottom: 1px solid var(--border-med);
    }

    .checkbox-item:last-child {
        border-bottom: none;
    }

    .checkbox-item input {
        width: 18px;
        height: 18px;
        cursor: pointer;
    }

    .checkbox-item label {
        font-size: .8rem;
        color: var(--text-body);
        cursor: pointer;
        margin: 0;
        text-transform: none;
        font-weight: normal;
    }

    .checkbox-item small {
        font-size: .7rem;
        color: var(--text-muted);
        display: block;
    }

    .form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 20px;
        padding-top: 16px;
        border-top: 1px solid var(--border);
    }

    .btn-save {
        background: var(--blue-500);
        border: none;
        padding: 10px 24px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        cursor: pointer;
        transition: all .2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-save:hover {
        background: var(--blue-600);
        transform: translateY(-1px);
    }

    /* Search Box */
    .search-wrapper {
        padding: 16px 24px;
        border-bottom: 1px solid var(--border);
        position: relative;
    }

    .search-wrapper i {
        position: absolute;
        left: 35px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted);
        font-size: .85rem;
    }

    .search-wrapper input {
        width: 100%;
        padding: 10px 12px 10px 38px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
    }

    .search-wrapper input:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    /* Tabla */
    .table-wrapper {
        overflow-x: auto;
        padding: 0;
    }

    .table-clean {
        width: 100%;
        border-collapse: collapse;
    }

    .table-clean thead th {
        padding: 14px 20px;
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-faint);
        border-bottom: 1px solid var(--border);
        text-align: left;
        background: var(--surface);
    }

    .table-clean tbody td {
        padding: 14px 20px;
        font-size: .85rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }

    .table-clean tbody tr:last-child td { border-bottom: none; }
    .table-clean tbody tr { transition: background .15s; }
    .table-clean tbody tr:hover { background: var(--surface-2); }

    /* Badges */
    .badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 20px;
        font-size: .7rem;
        font-weight: 600;
    }

    .badge-miembros {
        background: rgba(16,185,129,.12);
        color: var(--emerald);
        border: 1px solid rgba(16,185,129,.2);
    }

    .badge-linea {
        background: rgba(59,130,246,.12);
        color: var(--blue-500);
        border: 1px solid rgba(59,130,246,.2);
    }

    .reg-num {
        font-family: monospace;
        font-size: .75rem;
        background: var(--surface-2);
        padding: 4px 8px;
        border-radius: 6px;
        color: var(--text-muted);
    }

    /* Action Buttons */
    .action-buttons {
        display: flex;
        gap: 8px;
        justify-content: center;
    }

    .btn-action {
        width: 32px;
        height: 32px;
        border-radius: var(--radius-sm);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition: all .2s;
        font-size: .8rem;
        border: none;
        cursor: pointer;
        background: transparent;
        color: var(--text-muted);
    }

    .btn-action:hover {
        background: rgba(59,130,246,.1);
        color: var(--blue-500);
        transform: translateY(-2px);
    }

    .btn-action.btn-delete:hover {
        background: rgba(244,63,94,.1);
        color: var(--rose);
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 48px 24px;
        color: var(--text-faint);
    }

    .empty-state i {
        font-size: 2.5rem;
        margin-bottom: 12px;
        opacity: .4;
    }

    /* Alert Fixed */
    .alert-fixed {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        max-width: 380px;
        padding: 14px 20px;
        border-radius: var(--radius);
        background: var(--surface);
        border-left: 3px solid;
        box-shadow: var(--shadow-md);
        animation: slideIn .3s ease;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: .84rem;
    }

    @keyframes slideIn {
        from { opacity: 0; transform: translateX(20px); }
        to { opacity: 1; transform: translateX(0); }
    }

    .alert-success { border-left-color: var(--emerald); color: var(--emerald); }
    .alert-danger { border-left-color: var(--rose); color: var(--rose); }

    /* Footer */
    .page-footer {
        margin-top: auto;
        padding-top: 8px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: .78rem;
        color: var(--text-faint);
    }

    .footer-dot {
        display: inline-block;
        width: 5px;
        height: 5px;
        border-radius: 50%;
        background: var(--emerald);
        margin-right: 6px;
        animation: blink 2s ease-in-out infinite;
    }

    @keyframes blink {
        0%,100% { opacity: 1; }
        50% { opacity: .3; }
    }

    /* Responsive */
    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
        .form-grid { grid-template-columns: 1fr; }
        .form-group.full-width { grid-column: span 1; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .panel-header { flex-direction: column; align-items: stretch; }
        .btn-agregar { justify-content: center; }
        .table-wrapper { font-size: .8rem; }
        .table-clean td, .table-clean th { padding: 10px 12px; }
        .action-buttons { justify-content: center; }
        .topbar { flex-direction: column; align-items: flex-start; }
        .form-container { padding: 16px; }
    }
    </style>
</head>
<body>
<div class="layout">

    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <div class="logo-mark">
                <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
                <div>
                    <div class="logo-text">PRODEP</div>
                    <div class="logo-sub">Administración</div>
                </div>
            </div>
        </div>

        <div class="admin-card">
            <div class="admin-avatar-wrap">
                <?php if ($foto_url): ?>
                    <img class="admin-avatar" src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <svg class="admin-avatar-svg" viewBox="0 0 46 46" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="23" cy="23" r="23" fill="#1d44b8"/>
                        <circle cx="23" cy="23" r="23" fill="url(#avatarGrad)" opacity=".5"/>
                        <rect x="14" y="30" width="18" height="10" rx="5" fill="#3b82f6"/>
                        <rect x="20" y="26" width="6" height="5" rx="2" fill="#fbbf24"/>
                        <ellipse cx="23" cy="21" rx="7" ry="8" fill="#fbbf24"/>
                        <circle cx="20.5" cy="20" r="1.2" fill="#1e293b"/>
                        <circle cx="25.5" cy="20" r="1.2" fill="#1e293b"/>
                        <path d="M20.5 23.5 Q23 25.5 25.5 23.5" stroke="#1e293b" stroke-width="1" stroke-linecap="round" fill="none"/>
                        <path d="M16.5 19 Q17 13 23 13 Q29 13 29.5 19 Q28 15 23 15.5 Q18 15 16.5 19Z" fill="#1e293b"/>
                        <circle cx="23" cy="35" r="2" fill="#60a5fa" opacity=".8"/>
                        <defs>
                            <radialGradient id="avatarGrad" cx="30%" cy="20%" r="70%">
                                <stop offset="0%" stop-color="#60a5fa" stop-opacity=".6"/>
                                <stop offset="100%" stop-color="#1d44b8" stop-opacity="0"/>
                            </radialGradient>
                        </defs>
                    </svg>
                <?php endif; ?>
                <div class="admin-status-dot"></div>
            </div>
            <div class="admin-info">
                <div class="admin-name"><?= e($user_info['usuario']) ?></div>
                <div class="admin-role-badge">
                    <i class="fas fa-shield-halved" style="font-size:.6rem;"></i>
                    <?= e($user_info['rol_nombre']) ?>
                </div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Menú principal</div>
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="docentes.php" class="nav-item">
                <i class="fas fa-chalkboard-teacher"></i> Docentes
            </a>
            <a href="areas.php" class="nav-item">
                <i class="fas fa-book-open"></i> Áreas Académicas
            </a>
            <a href="convocatorias.php" class="nav-item">
                <i class="fas fa-bullhorn"></i> Convocatorias
            </a>
            <a href="cuerpos_academicos.php" class="nav-item active">
                <i class="fas fa-people-arrows"></i> Cuerpos Académicos
            </a>
            <a href="lineas_investigacion.php" class="nav-item">
                <i class="fas fa-diagram-project"></i> Líneas de Investigación
            </a>
            <!-- ===== NUEVO ÍTEM AÑADIDO: CONFIGURACIÓN ===== -->
            <a href="configuracion.php" class="nav-item">
                <i class="fas fa-sliders-h"></i> Configuración
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Cuerpos Académicos</h1>
                <p>Gestión de cuerpos académicos registrados en el sistema</p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip">
                    <i class="fas fa-calendar-days"></i>
                    <?= date('d M Y') ?>
                </div>
                <button class="dark-toggle" id="darkToggle" title="Cambiar modo">
                    <i class="fas fa-moon" id="darkIcon"></i>
                </button>
            </div>
        </div>

        <!-- Mensajes flotantes -->
        <?php if ($mensaje): ?>
        <div class="alert-fixed alert-<?= $tipo_mensaje ?>" id="alertMessage">
            <i class="fas fa-<?= $tipo_mensaje === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= e($mensaje) ?>
        </div>
        <?php endif; ?>

        <?php if ($mensaje_form): ?>
        <div class="alert-fixed alert-<?= $tipo_mensaje_form ?>" id="alertMessageForm">
            <i class="fas fa-<?= $tipo_mensaje_form === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= e($mensaje_form) ?>
        </div>
        <?php endif; ?>

        <!-- Card Principal -->
        <div class="card-panel">
            <div class="panel-header">
                <h4><i class="fas fa-people-arrows"></i> Listado de Cuerpos Académicos</h4>
                <a href="?agregar=1" class="btn-agregar" id="btnMostrarFormulario">
                    <i class="fas fa-plus-circle"></i> Agregar cuerpo académico
                </a>
            </div>

            <!-- Formulario de creación (visible si se solicita) -->
            <?php if ($mostrar_formulario): ?>
            <div class="form-container" id="formularioContainer">
                <form method="POST" action="">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="required">Nombre del cuerpo académico</label>
                            <input type="text" name="nombre" class="form-control" 
                                   placeholder="Ej: Ingeniería de Software" required>
                        </div>
                        <div class="form-group">
                            <label class="required">Línea de Investigación</label>
                            <select name="id_linea_investigacion" class="form-select" required>
                                <option value="">-- Seleccionar línea --</option>
                                <?php foreach ($lineas as $linea): ?>
                                    <option value="<?= e($linea['id_linea_investigacion']) ?>"><?= e($linea['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="required">Área Académica</label>
                            <select name="id_area_academica" class="form-select" required>
                                <option value="">-- Seleccionar área --</option>
                                <?php foreach ($areas as $area): ?>
                                    <option value="<?= $area['id_area_academica'] ?>"><?= e($area['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group full-width">
                            <label>Docentes del cuerpo académico</label>
                            <div class="checkbox-group">
                                <?php foreach ($docentes as $docente): ?>
                                    <div class="checkbox-item">
                                        <input type="checkbox" name="docentes[]" value="<?= e($docente['id_num_tarjeta']) ?>" id="docente_<?= e($docente['id_num_tarjeta']) ?>">
                                        <label for="docente_<?= e($docente['id_num_tarjeta']) ?>">
                                            <?= e($docente['nombre'] . ' ' . $docente['ap_paterno'] . ' ' . ($docente['ap_materno'] ?? '')) ?>
                                            <small><?= e($docente['correo']) ?></small>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (empty($docentes)): ?>
                                    <p class="text-muted">No hay docentes registrados.</p>
                                <?php endif; ?>
                            </div>
                            <small class="form-text">Selecciona los docentes que pertenecen a este cuerpo académico.</small>
                        </div>
                    </div>
                    <div class="form-actions">
                        <a href="cuerpos_academicos.php" class="btn-cancelar">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                        <button type="submit" name="crear_cuerpo" class="btn-save">
                            <i class="fas fa-save"></i> Guardar cuerpo académico
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Buscador con placeholder en minúsculas -->
            <div class="search-wrapper">
                <i class="fas fa-search"></i>
                <form method="GET" action="" id="searchForm">
                    <input type="text" name="buscar" placeholder="Buscar por nombre, id o línea de investigación" 
                           value="<?= e($buscar) ?>" autocomplete="off" onchange="this.form.submit()">
                </form>
            </div>

            <?php if (count($cuerpos) > 0): ?>
            <div class="table-wrapper">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Núm. de Registro</th>
                            <th>Línea de Investigación</th>
                            <th>Fecha de Creación</th>
                            <th>Coordinador</th>
                            <th>Miembros</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cuerpos as $ca): ?>
                        <tr>
                            <td><span class="reg-num"><?= (int)$ca['id_cuerpo'] ?></span></td>
                            <td><strong><?= e($ca['nombre']) ?></strong></td>
                            <td><span class="reg-num"><?= e($ca['numero_registro']) ?></span></td>
                            <td>
                                <?php if (!empty($ca['linea_investigacion'])): ?>
                                    <span class="badge badge-linea"><i class="fas fa-diagram-project"></i> <?= e($ca['linea_investigacion']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                             </td
                            <td><?= $ca['fecha_creacion'] ? date('d/m/Y', strtotime($ca['fecha_creacion'])) : '—' ?> </td
                            <td>
                                <?php 
                                $coord = trim($ca['coordinador'] ?? '');
                                if ($coord !== ''): ?>
                                    <i class="fas fa-user-tie"></i> <?= e($coord) ?>
                                <?php else: ?>
                                    <span class="text-muted">Sin asignar</span>
                                <?php endif; ?>
                             </td
                            <td><span class="badge badge-miembros"><i class="fas fa-users"></i> <?= (int)$ca['total_miembros'] ?></span> </td
                            <td class="action-buttons">
                                <a href="ver_cuerpo.php?id=<?= (int)$ca['id_cuerpo'] ?>" class="btn-action" title="Ver detalle">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="?eliminar=<?= (int)$ca['id_cuerpo'] ?>" class="btn-action btn-delete" title="Eliminar" 
                                   onclick="return confirm('¿Estás seguro de que deseas eliminar este cuerpo académico?\n\nEsta acción no se puede deshacer.');">
                                    <i class="fas fa-trash-alt"></i>
                                </a>
                             </td
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-people-arrows"></i>
                <p>No se encontraron cuerpos académicos.</p>
                <p class="text-muted" style="font-size:.75rem;">Utiliza el botón "Agregar cuerpo académico" para comenzar.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Footer con botón volver discreto -->
        <footer class="page-footer">
            <span>
                <span class="footer-dot"></span>
                ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?>
            </span>
            <div class="footer-actions">
                <a href="dashboard.php" class="back-link">
                    <i class="fas fa-arrow-left"></i> Volver al Dashboard
                </a>
            </div>
        </footer>

    </main>
</div>

<script>
    // Dark Mode
    const html = document.documentElement;
    const btn = document.getElementById('darkToggle');
    const icon = document.getElementById('darkIcon');
    const saved = localStorage.getItem('prodep-theme');
    if (saved) applyTheme(saved);
    btn.addEventListener('click', () => {
        const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        applyTheme(next);
        localStorage.setItem('prodep-theme', next);
    });
    function applyTheme(theme) {
        html.setAttribute('data-theme', theme);
        if (theme === 'dark') {
            icon.classList.replace('fa-moon', 'fa-sun');
            btn.title = 'Modo claro';
        } else {
            icon.classList.replace('fa-sun', 'fa-moon');
            btn.title = 'Modo oscuro';
        }
    }

    // Auto-cerrar alertas
    const alertMsg = document.getElementById('alertMessage');
    if (alertMsg) {
        setTimeout(() => {
            alertMsg.style.transition = 'opacity .4s';
            alertMsg.style.opacity = '0';
            setTimeout(() => alertMsg.remove(), 400);
        }, 4000);
    }
    const alertMsgForm = document.getElementById('alertMessageForm');
    if (alertMsgForm) {
        setTimeout(() => {
            alertMsgForm.style.transition = 'opacity .4s';
            alertMsgForm.style.opacity = '0';
            setTimeout(() => alertMsgForm.remove(), 400);
        }, 4000);
    }

    // Scroll al formulario si está visible
    <?php if ($mostrar_formulario): ?>
    document.addEventListener('DOMContentLoaded', function() {
        const formContainer = document.getElementById('formularioContainer');
        if (formContainer) {
            formContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
    <?php endif; ?>
</script>
</body>
</html>
