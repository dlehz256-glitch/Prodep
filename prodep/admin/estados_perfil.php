<?php
// admin/estados_perfil.php - Estados de Perfil Prodep (Light Tech / Minimalist)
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

// Procesar acciones
$accion = $_GET['accion'] ?? '';
$id = $_GET['id'] ?? '';
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['agregar_estado'])) {
        $nombre = trim($_POST['nombre']);
        
        if (!empty($nombre)) {
            $sql = "INSERT INTO estados_perfiles (nombre) VALUES (?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$nombre]);
            $_SESSION['mensaje'] = "✅ Estado agregado correctamente";
            $_SESSION['tipo_mensaje'] = 'success';
        } else {
            $_SESSION['mensaje'] = "❌ El nombre del estado es requerido";
            $_SESSION['tipo_mensaje'] = 'danger';
        }
        header("Location: estados_perfil.php");
        exit();
    }
    
    if (isset($_POST['editar_estado'])) {
        $id = $_POST['id'];
        $nombre = trim($_POST['nombre']);
        
        if (!empty($nombre)) {
            $sql = "UPDATE estados_perfiles SET nombre = ? WHERE id_estados_perfiles = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$nombre, $id]);
            $_SESSION['mensaje'] = "✅ Estado actualizado correctamente";
            $_SESSION['tipo_mensaje'] = 'success';
        } else {
            $_SESSION['mensaje'] = "❌ El nombre del estado es requerido";
            $_SESSION['tipo_mensaje'] = 'danger';
        }
        header("Location: estados_perfil.php");
        exit();
    }
}

// Eliminar estado
if ($accion === 'eliminar' && $id) {
    // Verificar si hay docentes usando este estado
    $sql = "SELECT COUNT(*) FROM perfiles_deseables WHERE id_estados_perfiles = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        $sql = "DELETE FROM estados_perfiles WHERE id_estados_perfiles = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);
        $_SESSION['mensaje'] = "✅ Estado eliminado correctamente";
        $_SESSION['tipo_mensaje'] = 'success';
    } else {
        $_SESSION['mensaje'] = "❌ No se puede eliminar: hay $count docente(s) usando este estado";
        $_SESSION['tipo_mensaje'] = 'danger';
    }
    header("Location: estados_perfil.php");
    exit();
}

// Obtener mensajes de sesión
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $mensaje_tipo = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Obtener todos los estados
$estados = $pdo->query("SELECT * FROM estados_perfiles ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

// Obtener estadísticas por estado
$stats = [];
foreach ($estados as $estado) {
    $sql = "SELECT COUNT(*) as total FROM perfiles_deseables WHERE id_estados_perfiles = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$estado['id_estados_perfiles']]);
    $total = $stmt->fetchColumn();
    $stats[$estado['id_estados_perfiles']] = $total;
}

// Obtener estado para editar
$estado_editar = null;
if ($accion === 'editar' && $id) {
    $sql = "SELECT * FROM estados_perfiles WHERE id_estados_perfiles = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $estado_editar = $stmt->fetch(PDO::FETCH_ASSOC);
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

// Función para obtener color del estado
function getEstadoColor($nombre) {
    $nombre = strtolower(trim($nombre));
    switch($nombre) {
        case 'vigente': return 'success';
        case 'en evaluacion': return 'warning';
        case 'pendiente de renovacion': return 'info';
        case 'no vigente': return 'secondary';
        case 'rechazado': return 'danger';
        default: return 'primary';
    }
}

// Descripciones estáticas de estados (solo para mostrar información)
$descripciones_estaticas = [
    'Vigente' => 'El docente cumple con todos los requisitos del programa Prodep. Puede postular a convocatorias activas.',
    'En evaluación' => 'El perfil del docente está siendo revisado por las autoridades correspondientes.',
    'Pendiente de renovación' => 'El docente requiere actualizar su documentación o cumplir con nuevos requisitos.',
    'No vigente' => 'El docente no cumple con los requisitos del programa Prodep.',
    'Rechazado' => 'La solicitud o perfil del docente ha sido rechazado por no cumplir con los criterios establecidos.'
];
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estados Prodep — ProDep</title>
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

    .main-content {
        flex: 1;
        min-width: 0;
        padding: 28px 32px 48px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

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

    /* Cards */
    .card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: background .3s;
        animation: cardIn 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
    }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(16px); }
        to { opacity: 1; transform: translateY(0); }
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

    /* Formulario */
    .form-container {
        padding: 24px;
    }

    .form-group {
        margin-bottom: 20px;
    }

    .form-group label {
        display: block;
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-bottom: 8px;
    }

    .form-group label i {
        margin-right: 6px;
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
    }

    .form-control:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    .form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 8px;
    }

    /* Botones */
    .btn-primary-custom {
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
        text-decoration: none;
    }

    .btn-primary-custom:hover {
        background: var(--blue-600);
        transform: translateY(-1px);
    }

    .btn-secondary-custom {
        background: var(--surface);
        border: 1px solid var(--border);
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-body);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
        cursor: pointer;
    }

    .btn-secondary-custom:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
    }

    /* Stats grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 16px;
    }

    .stat-card {
        background: var(--surface-2);
        border-radius: var(--radius-sm);
        padding: 20px;
        text-align: center;
        transition: all .2s;
        border: 1px solid var(--border);
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-sm);
    }

    .stat-number {
        font-family: 'Sora', sans-serif;
        font-size: 2rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1;
    }

    .stat-label {
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-top: 8px;
    }

    /* Descripción box */
    .desc-box {
        background: var(--surface-2);
        border-radius: var(--radius-sm);
        padding: 20px;
        border: 1px solid var(--border);
    }

    .desc-box h4 {
        font-family: 'Sora', sans-serif;
        font-size: .85rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .desc-item {
        padding: 12px 0;
        border-bottom: 1px solid var(--border);
    }

    .desc-item:last-child {
        border-bottom: none;
    }

    .desc-item strong {
        display: block;
        font-size: .8rem;
        color: var(--text-primary);
        margin-bottom: 6px;
    }

    .desc-item p {
        font-size: .75rem;
        color: var(--text-muted);
        margin: 0;
        line-height: 1.5;
    }

    /* Layout de dos columnas */
    .two-columns {
        display: grid;
        grid-template-columns: 1fr 1.6fr;
        gap: 24px;
    }

    /* Tabla */
    .table-wrapper {
        overflow-x: auto;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    thead th {
        padding: 14px 16px;
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-faint);
        border-bottom: 1px solid var(--border);
        text-align: left;
        background: var(--surface);
    }

    thead th.text-center {
        text-align: center;
    }

    tbody td {
        padding: 14px 16px;
        font-size: .85rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }

    tbody td.text-center {
        text-align: center;
    }

    tbody tr:last-child td { border-bottom: none; }
    tbody tr { transition: background .15s; }
    tbody tr:hover { background: var(--surface-2); }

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

    .badge-success { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-warning { background: rgba(245,158,11,.12); color: var(--amber); border: 1px solid rgba(245,158,11,.2); }
    .badge-info { background: rgba(14,165,233,.12); color: var(--teal); border: 1px solid rgba(14,165,233,.2); }
    .badge-danger { background: rgba(244,63,94,.12); color: var(--rose); border: 1px solid rgba(244,63,94,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-primary { background: rgba(59,130,246,.12); color: var(--blue-500); border: 1px solid rgba(59,130,246,.2); }

    /* Action buttons */
    .action-buttons {
        display: flex;
        gap: 8px;
        justify-content: center;
        align-items: center;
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

    .btn-icon-warning { background: rgba(245,158,11,.1); color: var(--amber); }
    .btn-icon-warning:hover { background: var(--amber); color: white; transform: translateY(-2px); }

    .btn-icon-danger { background: rgba(244,63,94,.1); color: var(--rose); }
    .btn-icon-danger:hover { background: var(--rose); color: white; transform: translateY(-2px); }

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
        50% { opacity: .3; }
    }

    /* Responsive */
    @media (max-width: 1000px) {
        .two-columns { grid-template-columns: 1fr; gap: 20px; }
    }

    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .card-header { flex-direction: column; align-items: stretch; }
        .form-actions { justify-content: stretch; }
        .form-actions button { width: 100%; justify-content: center; }
        .stats-grid { grid-template-columns: 1fr; gap: 12px; }
        thead th, tbody td { padding: 10px 12px; }
        .action-buttons { flex-wrap: wrap; }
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
            <a href="convocatorias.php" class="nav-item">
                <i class="fas fa-bullhorn"></i>
                Convocatorias
            </a>
            <a href="estados_perfil.php" class="nav-item active">
                <i class="fas fa-chart-line"></i>
                Estados Prodep
            </a>
            <a href="docentes.php" class="nav-item">
                <i class="fas fa-chalkboard-teacher"></i>
                Docentes
            </a>
            <a href="areas.php" class="nav-item">
                <i class="fas fa-book-open"></i>
                Áreas Académicas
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
                <h1>Estados de Perfil Prodep</h1>
                <p>Gestión de estados para perfiles deseables de docentes</p>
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
            <?= e($mensaje) ?>
        </div>
        <?php endif; ?>

        <!-- Two column layout -->
        <div class="two-columns">
            <!-- Columna izquierda: Formulario + Estadísticas + Descripciones -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <!-- Formulario para agregar/editar -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon">
                                <i class="fas fa-<?= $estado_editar ? 'edit' : 'plus' ?>"></i>
                            </div>
                            <div>
                                <div class="card-title">
                                    <?= $estado_editar ? 'Editar Estado' : 'Agregar Nuevo Estado' ?>
                                </div>
                                <div class="card-subtitle">
                                    <?= $estado_editar ? 'Modifica los datos del estado' : 'Completa el formulario para crear un nuevo estado' ?>
                                </div>
                            </div>
                        </div>
                        <?php if ($estado_editar): ?>
                            <a href="estados_perfil.php" class="btn-secondary-custom">
                                <i class="fas fa-times"></i> Cancelar
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="form-container">
                        <form method="POST" action="">
                            <?php if ($estado_editar): ?>
                                <input type="hidden" name="id" value="<?= $estado_editar['id_estados_perfiles'] ?>">
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label><i class="fas fa-tag"></i> Nombre del Estado <span style="color: var(--rose);">*</span></label>
                                <input type="text" class="form-control" id="nombre" name="nombre" 
                                       value="<?= $estado_editar ? e($estado_editar['nombre']) : '' ?>" 
                                       required placeholder="Ej: Vigente, En evaluación, Rechazado">
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" name="<?= $estado_editar ? 'editar_estado' : 'agregar_estado' ?>" class="btn-primary-custom">
                                    <i class="fas fa-save"></i> 
                                    <?= $estado_editar ? 'Actualizar Estado' : 'Agregar Estado' ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Estadísticas -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-chart-bar"></i></div>
                            <div>
                                <div class="card-title">Estadísticas</div>
                                <div class="card-subtitle">Resumen de estados y docentes</div>
                            </div>
                        </div>
                    </div>
                    <div style="padding: 20px;">
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-number"><?= count($estados) ?></div>
                                <div class="stat-label">Total de Estados</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-number">
                                    <?php 
                                    $total_docentes = $pdo->query("SELECT COUNT(*) FROM perfiles_deseables")->fetchColumn();
                                    echo $total_docentes;
                                    ?>
                                </div>
                                <div class="stat-label">Docentes con estado</div>
                            </div>
                        </div>
                        <div class="stat-card" style="margin-top: 16px;">
                            <div class="stat-number">
                                <?php 
                                $total_sin_estado = $pdo->query("
                                    SELECT COUNT(*) 
                                    FROM docentes d 
                                    LEFT JOIN perfiles_deseables pd ON d.id_num_tarjeta = pd.id_num_tarjeta 
                                    WHERE pd.id_estados_perfiles IS NULL
                                ")->fetchColumn();
                                echo $total_sin_estado;
                                ?>
                            </div>
                            <div class="stat-label">Docentes sin estado asignado</div>
                        </div>
                    </div>
                </div>

                <!-- Descripciones estáticas de estados -->
                <div class="desc-box">
                    <h4><i class="fas fa-info-circle"></i> Significado de los Estados</h4>
                    <?php foreach ($descripciones_estaticas as $estado => $desc): ?>
                    <div class="desc-item">
                        <strong><span class="badge badge-<?= getEstadoColor($estado) ?>"><?= $estado ?></span></strong>
                        <p><?= $desc ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Columna derecha: Listado de estados -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <div class="card-header-icon"><i class="fas fa-list"></i></div>
                        <div>
                            <div class="card-title">Listado de Estados</div>
                            <div class="card-subtitle"><?= count($estados) ?> estado(s) registrados</div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($estados)): ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nombre</th>
                                <th class="text-center">Docentes</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($estados as $estado): 
                                $total = $stats[$estado['id_estados_perfiles']] ?? 0;
                                $color_class = getEstadoColor($estado['nombre']);
                            ?>
                            <tr>
                                <td><span class="badge badge-secondary">#<?= $estado['id_estados_perfiles'] ?></span></td>
                                <td>
                                    <span class="badge badge-<?= $color_class ?>">
                                        <?= e($estado['nombre']) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $total > 0 ? 'badge-primary' : 'badge-secondary' ?>">
                                        <i class="fas fa-users"></i> <?= $total ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="action-buttons">
                                        <a href="estados_perfil.php?accion=editar&id=<?= $estado['id_estados_perfiles'] ?>" 
                                           class="btn-icon btn-icon-warning" title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <?php if ($total == 0): ?>
                                            <a href="estados_perfil.php?accion=eliminar&id=<?= $estado['id_estados_perfiles'] ?>" 
                                               class="btn-icon btn-icon-danger" 
                                               onclick="return confirm('¿Estás seguro de eliminar este estado?\n\nEsta acción no se puede deshacer.')"
                                               title="Eliminar">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <span class="btn-icon" style="background: rgba(100,116,139,.1); color: #94a3b8; cursor: not-allowed;" 
                                                  title="No se puede eliminar (hay <?= $total ?> docente(s) usando este estado)">
                                                <i class="fas fa-trash"></i>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-chart-line"></i>
                    <p>No hay estados configurados</p>
                    <p style="font-size:.75rem; margin-top:8px;">Agrega estados usando el formulario de la izquierda</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Información adicional -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-info-circle"></i></div>
                    <div>
                        <div class="card-title">Información del sistema</div>
                        <div class="card-subtitle">Gestión de estados de perfil Prodep</div>
                    </div>
                </div>
            </div>
            <div style="padding: 20px 24px;">
                <ul style="margin: 0; padding-left: 20px; color: var(--text-muted); font-size: .8rem; line-height: 1.8;">
                    <li>Los estados se asignan a los docentes a través de sus perfiles deseables</li>
                    <li>Los docentes con estado <strong class="text-success">"Vigente"</strong> pueden postular a convocatorias activas</li>
                    <li>No se puede eliminar un estado que esté siendo utilizado por docentes</li>
                    <li>Para asignar estados a docentes, ve a la sección <strong>Docentes</strong> y edita su perfil</li>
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
</script>
</body>
</html>
