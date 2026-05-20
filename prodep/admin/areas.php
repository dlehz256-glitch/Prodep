<?php
// admin/areas.php - Gestión de Áreas Académicas (Light Tech / Minimalist)
session_start();

// Verificar sesión y rol admin
if (!isset($_SESSION['usuario_id']) || $_SESSION['id_rol'] != 1) {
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
    die("<div class='alert alert-danger'>Error de conexión con la base de datos. Por favor, intente más tarde.</div>");
}

// Mensajes de sesión
$mensaje = '';
$mensaje_tipo = 'success';
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $mensaje_tipo = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Procesar formulario de nueva área (con descripción)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['crear_area'])) {
    $nombre = trim($_POST['nombre']);
    $descripcion = trim($_POST['descripcion'] ?? ''); // Campo opcional
    
    if (!empty($nombre)) {
        try {
            // Si la descripción está vacía, guardar como NULL
            $sql = "INSERT INTO areas_academicas (nombre, descripcion) VALUES (?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$nombre, $descripcion === '' ? null : $descripcion]);
            
            $_SESSION['mensaje'] = "✅ Área académica creada correctamente";
            $_SESSION['tipo_mensaje'] = "success";
            header('Location: areas.php');
            exit();
        } catch (PDOException $e) {
            $_SESSION['mensaje'] = "❌ Error: " . $e->getMessage();
            $_SESSION['tipo_mensaje'] = "danger";
            header('Location: areas.php');
            exit();
        }
    } else {
        $_SESSION['mensaje'] = "❌ El nombre del área es requerido";
        $_SESSION['tipo_mensaje'] = "danger";
        header('Location: areas.php');
        exit();
    }
}

// Procesar eliminación de área
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
    
    if ($id) {
        try {
            // Verificar si el área tiene docentes asociados
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM docentes WHERE id_area_academica = ?");
            $stmt->execute([$id]);
            $count = $stmt->fetchColumn();
            
            if ($count > 0) {
                $_SESSION['mensaje'] = "❌ No se puede eliminar el área porque tiene $count docente(s) asociado(s)";
                $_SESSION['tipo_mensaje'] = "danger";
            } else {
                $stmt = $pdo->prepare("DELETE FROM areas_academicas WHERE id_area_academica = ?");
                $stmt->execute([$id]);
                $_SESSION['mensaje'] = "✅ Área eliminada correctamente";
                $_SESSION['tipo_mensaje'] = "success";
            }
        } catch (PDOException $e) {
            $_SESSION['mensaje'] = "❌ Error al eliminar: " . $e->getMessage();
            $_SESSION['tipo_mensaje'] = "danger";
        }
    } else {
        $_SESSION['mensaje'] = "❌ ID inválido";
        $_SESSION['tipo_mensaje'] = "danger";
    }
    
    header('Location: areas.php');
    exit();
}

// Obtener todas las áreas (incluyendo descripción)
try {
    $sql = "SELECT id_area_academica, nombre, descripcion FROM areas_academicas ORDER BY nombre";
    $stmt = $pdo->query($sql);
    $areas = $stmt->fetchAll();
    $total_areas = count($areas);
} catch (PDOException $e) {
    error_log("Error al obtener áreas: " . $e->getMessage());
    $areas = [];
    $total_areas = 0;
}

// Obtener datos del usuario para el perfil en sidebar
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Admin',
    'nombre_completo' => $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador',
    'rol_nombre' => $_SESSION['nombre_rol'] ?? 'Admin'
];

// Función para escapar datos
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

// Función para truncar texto si es muy largo
function truncate($text, $length = 80) {
    if (strlen($text) <= $length) return $text;
    return substr($text, 0, $length) . '...';
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Áreas Académicas — ProDep</title>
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

        /* Light mode */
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

    /* ── RESET ───────────────────────────────────────────── */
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

    /* Fondo con patrón sutil de puntos */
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

    /* Gradiente de fondo suave */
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

    /* ── LAYOUT ──────────────────────────────────────────── */
    .layout { display: flex; width: 100%; position: relative; z-index: 1; }

    /* ── SIDEBAR ─────────────────────────────────────────── */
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
        overflow: hidden;
        transition: background .3s;
    }

    .sidebar::after {
        content: '';
        position: absolute;
        top: 0; right: 0; bottom: 0;
        width: 1px;
        background: linear-gradient(180deg, transparent, rgba(96,165,250,.25) 30%, rgba(96,165,250,.25) 70%, transparent);
    }

    .sidebar::before {
        content: '';
        position: absolute;
        top: -120px; left: -80px;
        width: 300px;
        height: 300px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(37,99,235,.18) 0%, transparent 70%);
        pointer-events: none;
    }

    /* ── LOGO ─────────────────────────────────────────────── */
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

    /* ── ADMIN CARD ──────────────────────────────────────── */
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

    /* ── NAV ──────────────────────────────────────────────── */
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

    /* ── MAIN CONTENT ─────────────────────────────────────── */
    .main-content {
        flex: 1;
        min-width: 0;
        padding: 28px 32px 48px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    /* ── TOPBAR ───────────────────────────────────────────── */
    .topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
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
        transition: background .2s, color .2s, border-color .2s, box-shadow .2s;
        box-shadow: var(--shadow-sm);
    }

    .dark-toggle:hover {
        background: var(--blue-600);
        border-color: var(--blue-600);
        color: #fff;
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

    /* ── CARD PRINCIPAL ───────────────────────────────────── */
    .card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: background .3s;
        animation: cardIn .5s cubic-bezier(.22,1,.36,1) both;
    }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .card-header {
        padding: 18px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: var(--surface-2);
        flex-wrap: wrap;
        gap: 12px;
    }

    .card-header-left {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .card-header-icon {
        width: 36px;
        height: 36px;
        border-radius: var(--radius-sm);
        background: rgba(37,99,235,.1);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--blue-500);
        font-size: .9rem;
    }

    .card-title {
        font-family: 'Sora', sans-serif;
        font-size: .95rem;
        font-weight: 600;
        color: var(--text-primary);
    }

    .card-subtitle {
        font-size: .75rem;
        color: var(--text-muted);
        margin-top: 2px;
    }

    /* ── BOTONES ──────────────────────────────────────────── */
    .btn-new {
        background: linear-gradient(135deg, var(--emerald) 0%, #0d9488 100%);
        border: none;
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        transition: all .25s ease;
        box-shadow: 0 4px 12px rgba(16,185,129,.3);
        cursor: pointer;
    }

    .btn-new i {
        font-size: .9rem;
        transition: transform .2s;
    }

    .btn-new:hover {
        background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(16,185,129,.4);
        color: white;
    }

    .btn-new.cancel {
        background: linear-gradient(135deg, #64748b 0%, #475569 100%);
        box-shadow: none;
    }

    .btn-new.cancel:hover {
        background: linear-gradient(135deg, #475569 0%, #334155 100%);
    }

    /* ── BUSCADOR ─────────────────────────────────────────── */
    .search-bar {
        padding: 16px 24px;
        background: var(--surface-2);
        border-bottom: 1px solid var(--border);
        display: flex;
        gap: 12px;
        align-items: center;
        flex-wrap: wrap;
    }

    .search-input-wrapper {
        flex: 1;
        position: relative;
        min-width: 200px;
    }

    .search-input-wrapper i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted);
        font-size: .8rem;
    }

    .search-input {
        width: 100%;
        padding: 10px 12px 10px 36px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
    }

    .search-input:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    /* ── TABLA ────────────────────────────────────────────── */
    .table-wrapper {
        overflow-x: auto;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    thead th {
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

    tbody td {
        padding: 14px 20px;
        font-size: .85rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }

    tbody tr:last-child td { border-bottom: none; }
    tbody tr { transition: background .15s; }
    tbody tr:hover { background: var(--surface-2); }

    /* Descripción con estilo */
    .descripcion-cell {
        max-width: 300px;
        color: var(--text-muted);
        font-size: .8rem;
        line-height: 1.4;
    }
    .descripcion-cell i {
        color: var(--text-faint);
        font-style: italic;
    }
    .descripcion-empty {
        color: var(--text-faint);
        font-style: italic;
        font-size: .75rem;
    }

    /* Badges */
    .badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 9px;
        border-radius: 20px;
        font-size: .7rem;
        font-weight: 600;
    }

    .badge-id {
        background: rgba(59,130,246,.1);
        color: var(--blue-500);
        font-family: monospace;
    }

    /* Action buttons */
    .action-buttons {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .btn-icon {
        width: 32px;
        height: 32px;
        border-radius: var(--radius-sm);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition: all .2s;
        font-size: .8rem;
    }

    .btn-icon-primary { background: rgba(59,130,246,.1); color: var(--blue-500); }
    .btn-icon-primary:hover { background: var(--blue-500); color: white; transform: translateY(-2px); }

    .btn-icon-danger { background: rgba(244,63,94,.1); color: var(--rose); }
    .btn-icon-danger:hover { background: var(--rose); color: white; transform: translateY(-2px); }

    /* Formulario inline - más compacto y discreto */
    .form-inline {
        background: var(--surface-2);
        border-bottom: 1px solid var(--border);
        padding: 20px 24px;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .form-row {
        display: flex;
        gap: 16px;
        align-items: flex-start;
        flex-wrap: wrap;
    }

    .form-group {
        flex: 1;
        min-width: 250px;
    }

    .form-group label {
        display: block;
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-bottom: 6px;
    }

    .form-group label i {
        margin-right: 4px;
    }

    /* Campo descripción más discreto - debajo del nombre */
    .descripcion-group {
        width: 100%;
    }
    .descripcion-group label {
        font-size: .65rem;
        color: var(--text-faint);
        font-weight: normal;
        text-transform: none;
        letter-spacing: normal;
    }
    .descripcion-group .form-textarea {
        font-size: .8rem;
        padding: 8px 12px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        width: 100%;
        resize: vertical;
        font-family: inherit;
        transition: all .2s;
    }
    .descripcion-group .form-textarea:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }
    .optional-badge {
        font-size: .6rem;
        font-weight: normal;
        background: rgba(100,116,139,.15);
        padding: 2px 6px;
        border-radius: 12px;
        margin-left: 8px;
        color: var(--text-muted);
    }
    .form-hint {
        font-size: .65rem;
        color: var(--text-faint);
        margin-top: 4px;
    }

    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
        font-family: inherit;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    .form-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
    }

    /* Empty state */
    .empty-state {
        padding: 48px 24px;
        text-align: center;
        color: var(--text-faint);
    }
    .empty-state i { font-size: 2.5rem; margin-bottom: 12px; opacity: .4; }

    /* Alert */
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
        50%      { opacity: .3; }
    }

    /* Responsive */
    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .card-header { flex-direction: column; align-items: stretch; }
        .btn-new { justify-content: center; }
        .form-row { flex-direction: column; }
        .form-group { width: 100%; }
        .form-actions { justify-content: flex-end; }
        .action-buttons { justify-content: center; }
        tbody td, thead th { padding: 10px 12px; }
        .descripcion-cell { max-width: 200px; }
    }
    </style>
</head>
<body>
<div class="layout">

    <!-- ═══════════════ SIDEBAR ═══════════════ -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <div class="logo-mark">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <div>
                    <div class="logo-text">PRODEP</div>
                    <div class="logo-sub">Administración</div>
                </div>
            </div>
        </div>

        <div class="admin-card">
            <div class="admin-avatar-wrap">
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
                <i class="fas fa-chart-pie"></i>
                Dashboard
            </a>
            <a href="docentes.php" class="nav-item">
                <i class="fas fa-chalkboard-teacher"></i>
                Docentes
            </a>
            <a href="areas.php" class="nav-item active">
                <i class="fas fa-book-open"></i>
                Áreas Académicas
            </a>
            <a href="convocatorias.php" class="nav-item">
                <i class="fas fa-bullhorn"></i>
                Convocatorias
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-arrow-right-from-bracket"></i>
                Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- ═══════════════ MAIN ═══════════════ -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Áreas Académicas</h1>
                <p>Gestiona las áreas académicas del sistema</p>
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

        <!-- Mensaje flotante -->
        <?php if ($mensaje): ?>
        <div class="alert-fixed alert-<?= $mensaje_tipo ?>" id="alertMessage">
            <?= $mensaje ?>
        </div>
        <?php endif; ?>

        <!-- Card principal -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-book-open"></i></div>
                    <div>
                        <div class="card-title">Gestión de Áreas Académicas</div>
                        <div class="card-subtitle">Total: <?= $total_areas ?> área(s) registradas</div>
                    </div>
                </div>
                <button class="btn-new" id="showFormBtn">
                    <i class="fas fa-plus-circle"></i> Nueva Área
                </button>
            </div>

            <!-- Formulario nueva área (con campo descripción debajo del nombre) -->
            <div id="areaForm" style="display: none;">
                <form method="POST" action="" class="form-inline">
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Nombre del Área <span style="color: var(--rose);">*</span></label>
                            <input type="text" name="nombre" class="form-control" placeholder="Ej: Ciencias Sociales, Ingeniería..." required autocomplete="off">
                        </div>
                    </div>
                    <div class="descripcion-group">
                        <label><i class="fas fa-align-left"></i> Descripción <span class="optional-badge">Opcional</span></label>
                        <textarea name="descripcion" class="form-textarea" placeholder="Breve descripción del área (opcional)..." rows="2"></textarea>
                        <div class="form-hint">
                            <i class="fas fa-info-circle"></i> Puedes agregar una descripción para identificar mejor el área
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="button" id="cancelFormBtn" class="btn-new cancel">
                            <i class="fas fa-times"></i> Cancelar
                        </button>
                        <button type="submit" name="crear_area" class="btn-new">
                            <i class="fas fa-save"></i> Guardar
                        </button>
                    </div>
                </form>
            </div>

            <!-- Buscador -->
            <div class="search-bar">
                <div class="search-input-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" class="search-input" placeholder="Buscar área por nombre...">
                </div>
            </div>

            <!-- Tabla de áreas (con columna de descripción) -->
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 70px;">ID</th>
                            <th>Nombre del Área</th>
                            <th>Descripción</th>
                            <th style="width: 100px; text-align: center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="areasTableBody">
                        <?php if (empty($areas)): ?>
                        <tr id="emptyRow">
                            <td colspan="4" class="empty-state">
                                <i class="fas fa-folder-open"></i>
                                <p>No hay áreas registradas</p>
                                <p style="font-size:.75rem;">Haz clic en "Nueva Área" para comenzar</p>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($areas as $area): ?>
                            <tr data-area-name="<?= e(strtolower($area['nombre'])) ?>">
                                <td><span class="badge badge-id">#<?= $area['id_area_academica'] ?></span></td>
                                <td><strong><?= e($area['nombre']) ?></strong></td>
                                <td class="descripcion-cell">
                                    <?php if (!empty($area['descripcion'])): ?>
                                        <i class="fas fa-quote-left" style="font-size: .65rem; opacity: .6; margin-right: 4px;"></i>
                                        <?= e(truncate($area['descripcion'], 80)) ?>
                                    <?php else: ?>
                                        <span class="descripcion-empty">
                                            <i class="fas fa-minus-circle"></i> Sin descripción
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <div class="action-buttons">
                                        <a href="editar_area.php?id=<?= $area['id_area_academica'] ?>" 
                                           class="btn-icon btn-icon-primary" title="Editar área">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="areas.php?delete=<?= $area['id_area_academica'] ?>" 
                                           class="btn-icon btn-icon-danger" 
                                           onclick="return confirm('¿Eliminar el área «<?= e($area['nombre']) ?>»?\n\nEsta acción eliminará el área del sistema.\nLos docentes asociados no se verán afectados.');"
                                           title="Eliminar área">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Información adicional -->
        <div class="card" style="margin-top: 0;">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-info-circle"></i></div>
                    <div>
                        <div class="card-title">Información del sistema</div>
                        <div class="card-subtitle">Gestión de áreas académicas</div>
                    </div>
                </div>
            </div>
            <div style="padding: 20px 24px;">
                <ul style="margin: 0; padding-left: 20px; color: var(--text-muted); font-size: .8rem; line-height: 1.8;">
                    <li>Las áreas académicas son necesarias para clasificar a los docentes</li>
                    <li>Cada docente debe pertenecer a un área académica</li>
                    <li>No se puede eliminar un área que tenga docentes asociados</li>
                    <li>Las áreas se muestran ordenadas alfabéticamente</li>
                    <li>La descripción es opcional y puede ayudarte a identificar mejor cada área</li>
                </ul>
            </div>
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span>
                <span class="footer-dot"></span>
                ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?>
            </span>
            <span>Rol: <?= e($user_info['rol_nombre']) ?></span>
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

    // Auto-cerrar alerta
    const alertMsg = document.getElementById('alertMessage');
    if (alertMsg) {
        setTimeout(() => {
            alertMsg.style.opacity = '0';
            setTimeout(() => alertMsg.remove(), 300);
        }, 4000);
    }

    // Mostrar/ocultar formulario de nueva área
    const showFormBtn = document.getElementById('showFormBtn');
    const cancelFormBtn = document.getElementById('cancelFormBtn');
    const areaForm = document.getElementById('areaForm');

    if (showFormBtn) {
        showFormBtn.addEventListener('click', () => {
            areaForm.style.display = 'block';
            showFormBtn.style.display = 'none';
        });
    }

    if (cancelFormBtn) {
        cancelFormBtn.addEventListener('click', () => {
            areaForm.style.display = 'none';
            if (showFormBtn) showFormBtn.style.display = 'inline-flex';
            // Limpiar el formulario al cancelar
            const form = areaForm.querySelector('form');
            if (form) form.reset();
        });
    }

    // BÚSQUEDA EN TIEMPO REAL
    const searchInput = document.getElementById('searchInput');
    const tableBody = document.getElementById('areasTableBody');
    const rows = tableBody ? tableBody.querySelectorAll('tr:not(#emptyRow)') : [];

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            
            const currentRows = tableBody.querySelectorAll('tr:not(#emptyRow)');
            
            let hasVisibleRows = false;
            
            currentRows.forEach(row => {
                const areaName = row.getAttribute('data-area-name') || 
                                (row.cells[1] ? row.cells[1].textContent.toLowerCase() : '');
                
                if (areaName.includes(searchTerm) || searchTerm === '') {
                    row.style.display = '';
                    hasVisibleRows = true;
                } else {
                    row.style.display = 'none';
                }
            });
            
            let noResultsRow = tableBody.querySelector('#noResultsRow');
            
            if (!hasVisibleRows && currentRows.length > 0) {
                if (!noResultsRow) {
                    noResultsRow = document.createElement('tr');
                    noResultsRow.id = 'noResultsRow';
                    noResultsRow.innerHTML = `
                        <td colspan="4" class="empty-state">
                            <i class="fas fa-search"></i>
                            <p>No se encontraron áreas</p>
                            <p style="font-size:.75rem;">Intenta con otro término de búsqueda</p>
                        </td>
                    `;
                    tableBody.appendChild(noResultsRow);
                }
            } else if (noResultsRow) {
                noResultsRow.remove();
            }
        });
    }
</script>
</body>
</html>

