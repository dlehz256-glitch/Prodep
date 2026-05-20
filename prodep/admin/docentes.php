<?php
// admin/docentes.php - VERSIÓN LIGHT TECH / MINIMALIST (UN SOLO BOTÓN)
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

// Conexión a BD con manejo mejorado de errores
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

// Mensajes de éxito
$mensaje = '';
$mensaje_tipo = 'success';
if (isset($_GET['msg'])) {
    $msg = $_GET['msg'];
    $mensajes = [
        'creado' => '✅ Docente creado correctamente',
        'actualizado' => '✅ Docente actualizado correctamente',
        'eliminado' => '✅ Docente eliminado correctamente',
        'error_eliminar' => '❌ Error al eliminar docente',
        'error_estado' => '❌ Error al cambiar estado'
    ];
    
    if (isset($mensajes[$msg])) {
        $mensaje = $mensajes[$msg];
        if (strpos($msg, 'error') === 0) {
            $mensaje_tipo = 'danger';
        }
    }
}

// Eliminar docente con validación y seguridad mejorada
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $id_docente = filter_input(INPUT_GET, 'delete', FILTER_SANITIZE_STRING);
    
    if (!preg_match('/^[A-Za-z0-9\-_]+$/', $id_docente)) {
        header("Location: docentes.php?msg=error_eliminar");
        exit();
    }
    
    try {
        // Verificar que el docente existe
        $stmt = $pdo->prepare("SELECT id_num_tarjeta FROM docentes WHERE id_num_tarjeta = ?");
        $stmt->execute([$id_docente]);
        $docente = $stmt->fetch();
        
        if (!$docente) {
            header("Location: docentes.php?msg=error_eliminar");
            exit();
        }
        
        $pdo->beginTransaction();
        
        // Obtener el usuario asociado para eliminarlo después
        $stmt = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE id_num_tarjeta = ?");
        $stmt->execute([$id_docente]);
        $usuario = $stmt->fetch();
        
        // Eliminar registros en orden (primero los que tienen FK)
        $relaciones = [
            'perfiles_deseables' => 'id_num_tarjeta',
            'participacion_convocatoria' => 'id_num_tarjeta'
        ];
        
        foreach ($relaciones as $tabla => $campo) {
            $stmt = $pdo->prepare("DELETE FROM {$tabla} WHERE {$campo} = ?");
            $stmt->execute([$id_docente]);
        }
        
        // Eliminar el docente
        $stmt = $pdo->prepare("DELETE FROM docentes WHERE id_num_tarjeta = ?");
        $stmt->execute([$id_docente]);
        
        // Eliminar el usuario asociado si existe
        if ($usuario) {
            $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
            $stmt->execute([$usuario['id_usuario']]);
        }
        
        $pdo->commit();
        
        header("Location: docentes.php?msg=eliminado");
        exit();
        
    } catch(Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error al eliminar docente {$id_docente}: " . $e->getMessage());
        header("Location: docentes.php?msg=error_eliminar");
        exit();
    }
}

// ============================================================
// 🔧 CONSULTA CORREGIDA: Obtener todos los docentes
// ============================================================
try {
    $sql = "
        SELECT 
            d.id_num_tarjeta,
            d.nombre,
            d.ap_paterno,
            d.ap_materno,
            d.correo,
            d.telefono,
            d.fecha_registro,
            d.clave_plaza,
            a.nombre as area_nombre,
            a.id_area_academica,
            u.id_usuario,
            u.usuario,
            r.nombre as rol_nombre,
            r.id_rol,
            ep.nombre as estado_perfil,
            ep.id_estados_perfiles,
            COALESCE(ep.nombre, 'Sin perfil') as estado_display
        FROM docentes d
        LEFT JOIN areas_academicas a ON d.id_area_academica = a.id_area_academica
        LEFT JOIN usuarios u ON d.id_num_tarjeta = u.id_num_tarjeta
        LEFT JOIN roles r ON u.id_rol = r.id_rol
        LEFT JOIN perfiles_deseables pd ON d.id_num_tarjeta = pd.id_num_tarjeta
        LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles
        ORDER BY d.ap_paterno, d.ap_materno, d.nombre
    ";
    
    $stmt = $pdo->query($sql);
    $docentes = $stmt->fetchAll();
    $total_docentes = count($docentes);
    
} catch(Exception $e) {
    error_log("Error al obtener docentes: " . $e->getMessage());
    $docentes = [];
    $total_docentes = 0;
    $mensaje = "❌ Error al cargar los docentes";
    $mensaje_tipo = 'danger';
}

// Obtener datos del usuario para el perfil en sidebar
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Admin',
    'nombre_completo' => $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador',
    'rol_nombre' => $_SESSION['nombre_rol'] ?? 'Admin'
];
$initial = strtoupper(substr($user_info['usuario'], 0, 1));

// Función para obtener color según estado
function getColorEstado($estado) {
    $estado = strtolower(trim($estado));
    
    $colores = [
        'vigente' => 'success',
        'en evaluacion' => 'warning',
        'pendiente' => 'info',
        'pendiente de renovacion' => 'info',
        'rechazado' => 'danger',
        'no vigente' => 'secondary',
        'sin perfil' => 'light'
    ];
    
    foreach ($colores as $key => $color) {
        if (strpos($estado, $key) !== false) {
            return $color;
        }
    }
    
    return 'light';
}

// Función para escapar datos de manera segura
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Docentes — ProDep</title>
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

    /* Stats Cards */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
    }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 20px;
        box-shadow: var(--shadow-card);
        border: 1px solid var(--border);
        position: relative;
        overflow: hidden;
        transition: transform .2s, box-shadow .2s;
        animation: cardIn .5s cubic-bezier(.22,1,.36,1) both;
        text-align: center;
    }

    .stat-card:nth-child(1) { animation-delay: .05s; }
    .stat-card:nth-child(2) { animation-delay: .10s; }
    .stat-card:nth-child(3) { animation-delay: .15s; }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: var(--shadow-md);
    }

    .stat-card::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        border-radius: var(--radius) var(--radius) 0 0;
    }

    .stat-card.vigentes::before { background: var(--emerald); }
    .stat-card.novigentes::before { background: var(--rose); }
    .stat-card.proceso::before { background: var(--amber); }

    .stat-number {
        font-family: 'Sora', sans-serif;
        font-size: 2.5rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1;
        margin: 8px 0 4px;
        letter-spacing: -.03em;
    }

    .stat-label {
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
    }

    .stat-icon {
        font-size: 1.8rem;
        opacity: .7;
    }

    /* Card principal */
    .card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: background .3s;
        animation: cardIn .5s .2s cubic-bezier(.22,1,.36,1) both;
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

    /* Botón nuevo */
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
        letter-spacing: .02em;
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

    .btn-new:hover i {
        transform: scale(1.1);
    }

    /* ── TABLA MEJORADA ────────────────────────────────────── */
    .table-wrapper {
        overflow-x: auto;
        padding: 0;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    thead th {
        padding: 16px 20px;
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-faint);
        border-bottom: 2px solid var(--border);
        text-align: left;
        background: var(--surface);
        white-space: nowrap;
    }

    tbody td {
        padding: 16px 20px;
        font-size: .85rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: top;
    }

    tbody tr:last-child td { border-bottom: none; }
    tbody tr { transition: background .15s; }
    tbody tr:hover { background: var(--surface-2); }

    /* Estilos para cada columna */
    .col-id {
        width: 110px;
    }
    .col-docente {
        min-width: 200px;
    }
    .col-contacto {
        min-width: 220px;
    }
    .col-area-rol {
        min-width: 180px;
    }
    .col-estado {
        min-width: 140px;
    }
    .col-acciones {
        width: 100px;
        text-align: center;
    }

    /* Card de docente (información compacta) */
    .docente-nombre {
        font-weight: 600;
        color: var(--text-primary);
        font-size: .9rem;
        margin-bottom: 4px;
    }
    .docente-fecha {
        font-size: .7rem;
        color: var(--text-faint);
        display: flex;
        align-items: center;
        gap: 4px;
    }
    .docente-fecha i {
        font-size: .65rem;
    }

    /* Información de contacto */
    .contacto-item {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 6px;
        font-size: .8rem;
    }
    .contacto-item:last-child {
        margin-bottom: 0;
    }
    .contacto-item i {
        width: 14px;
        color: var(--blue-400);
        font-size: .7rem;
    }
    .contacto-item span {
        color: var(--text-body);
        word-break: break-all;
    }

    /* Área y Rol */
    .area-badge {
        display: inline-block;
        margin-bottom: 8px;
    }
    .info-usuario {
        margin-top: 6px;
        padding-top: 6px;
        border-top: 1px dashed var(--border);
    }
    .info-usuario small {
        font-size: .7rem;
        color: var(--text-faint);
        display: flex;
        align-items: center;
        gap: 4px;
    }
    .info-usuario i {
        font-size: .65rem;
        width: 14px;
    }

    /* Estado */
    .estado-main {
        margin-bottom: 8px;
    }
    .postulacion-status {
        font-size: .7rem;
        margin-top: 6px;
    }

    /* Badges */
    .badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 20px;
        font-size: .7rem;
        font-weight: 600;
        white-space: nowrap;
    }
    .badge-success { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-danger { background: rgba(244,63,94,.12); color: var(--rose); border: 1px solid rgba(244,63,94,.2); }
    .badge-warning { background: rgba(245,158,11,.12); color: var(--amber); border: 1px solid rgba(245,158,11,.2); }
    .badge-info { background: rgba(14,165,233,.12); color: var(--teal); border: 1px solid rgba(14,165,233,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-light { background: rgba(148,163,184,.12); color: var(--text-faint); border: 1px solid rgba(148,163,184,.2); }

    /* Action buttons */
    .action-buttons {
        display: flex;
        gap: 8px;
        justify-content: center;
        align-items: center;
    }

    .btn-icon {
        width: 34px;
        height: 34px;
        border-radius: var(--radius-sm);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition: all .2s;
        font-size: .85rem;
    }

    .btn-icon-primary { background: rgba(59,130,246,.1); color: var(--blue-500); }
    .btn-icon-primary:hover { background: var(--blue-500); color: white; transform: translateY(-2px); }

    .btn-icon-warning { background: rgba(245,158,11,.1); color: var(--amber); }
    .btn-icon-warning:hover { background: var(--amber); color: white; transform: translateY(-2px); }

    .btn-icon-danger { background: rgba(244,63,94,.1); color: var(--rose); }
    .btn-icon-danger:hover { background: var(--rose); color: white; transform: translateY(-2px); }

    /* Empty state */
    .empty-state {
        padding: 60px 24px;
        text-align: center;
        color: var(--text-faint);
    }
    .empty-state i { font-size: 3rem; margin-bottom: 16px; opacity: .4; }
    .empty-state p { margin-bottom: 8px; }

    /* Info card */
    .info-card {
        background: var(--surface-2);
        border-radius: var(--radius);
        padding: 20px 24px;
        border: 1px solid var(--border);
    }

    .info-card h6 {
        color: var(--text-primary);
        margin-bottom: 12px;
        font-size: .85rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .info-card ul {
        margin: 0;
        padding-left: 20px;
        color: var(--text-muted);
        font-size: .75rem;
        line-height: 1.8;
    }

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
    @media (max-width: 1100px) {
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
    }

    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .stats-grid { grid-template-columns: 1fr; }
        .main-content { padding: 16px; }
        .card-header { flex-direction: column; align-items: stretch; }
        .btn-new { justify-content: center; }
        .action-buttons { justify-content: flex-start; }
        .col-id, .col-acciones { white-space: nowrap; }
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
            <a href="docentes.php" class="nav-item active">
                <i class="fas fa-chalkboard-teacher"></i>
                Docentes
            </a>
            <a href="areas.php" class="nav-item">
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
                <h1>Gestión de Docentes</h1>
                <p>Administra los docentes registrados en el sistema</p>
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

        <!-- Stats Cards -->
        <?php if ($total_docentes > 0): ?>
        <div class="stats-grid">
            <?php 
            $vigentes = array_filter($docentes, function($d) {
                return strtolower($d['estado_display']) == 'vigente';
            });
            $no_vigentes = array_filter($docentes, function($d) {
                $estado = strtolower($d['estado_display']);
                return $estado == 'no vigente' || $estado == 'rechazado';
            });
            $en_proceso = array_filter($docentes, function($d) {
                $estado = strtolower($d['estado_display']);
                return strpos($estado, 'evaluacion') !== false || 
                       strpos($estado, 'pendiente') !== false;
            });
            ?>
            <div class="stat-card vigentes">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-number"><?= count($vigentes) ?></div>
                <div class="stat-label">Docentes Vigentes</div>
            </div>
            <div class="stat-card novigentes">
                <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
                <div class="stat-number"><?= count($no_vigentes) ?></div>
                <div class="stat-label">No Vigentes / Rechazados</div>
            </div>
            <div class="stat-card proceso">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-number"><?= count($en_proceso) ?></div>
                <div class="stat-label">En Evaluación / Pendientes</div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabla principal -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                    <div>
                        <div class="card-title">Lista de Docentes</div>
                        <div class="card-subtitle">Total: <?= $total_docentes ?> docentes registrados</div>
                    </div>
                </div>
                <a href="crear_docente.php" class="btn-new">
                    <i class="fas fa-plus-circle"></i> Nuevo Docente
                </a>
            </div>

            <?php if ($total_docentes > 0): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th class="col-id">ID Tarjeta</th>
                            <th class="col-docente">Docente</th>
                            <th class="col-contacto">Contacto</th>
                            <th class="col-area-rol">Área / Cuenta</th>
                            <th class="col-estado">Estado Prodep</th>
                            <th class="col-acciones">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($docentes as $docente): 
                            $color_estado = getColorEstado($docente['estado_display']);
                            $estado_texto = $docente['estado_display'];
                            $puede_postular = (strtolower($estado_texto) == 'vigente');
                            $nombre_completo = trim($docente['nombre'] . ' ' . $docente['ap_paterno'] . ' ' . $docente['ap_materno']);
                        ?>
                        <tr>
                            <!-- ID Tarjeta -->
                            <td class="col-id">
                                <span class="badge badge-secondary"><?= e($docente['id_num_tarjeta']) ?></span>
                            </td>

                            <!-- Docente -->
                            <td class="col-docente">
                                <div class="docente-nombre"><?= e($nombre_completo) ?></div>
                                <div class="docente-fecha">
                                    <i class="fas fa-calendar-alt"></i>
                                    Registro: <?= date('d/m/Y', strtotime($docente['fecha_registro'])) ?>
                                </div>
                            </td>

                            <!-- Contacto -->
                            <td class="col-contacto">
                                <div class="contacto-item">
                                    <i class="fas fa-envelope"></i>
                                    <span><?= e($docente['correo']) ?></span>
                                </div>
                                <?php if (!empty($docente['telefono'])): ?>
                                <div class="contacto-item">
                                    <i class="fas fa-phone-alt"></i>
                                    <span><?= e($docente['telefono']) ?></span>
                                </div>
                                <?php endif; ?>
                            </td>

                            <!-- Área / Cuenta -->
                            <td class="col-area-rol">
                                <div class="area-badge">
                                    <span class="badge badge-info">
                                        <i class="fas fa-building"></i> <?= e($docente['area_nombre'] ?? 'Sin área') ?>
                                    </span>
                                </div>
                                <div class="info-usuario">
                                    <small>
                                        <i class="fas fa-user-circle"></i>
                                        Usuario: <?= e($docente['usuario'] ?? 'Sin usuario') ?>
                                    </small>
                                    <small>
                                        <i class="fas fa-tag"></i>
                                        Rol: <?= e($docente['rol_nombre'] ?? 'Sin rol') ?>
                                    </small>
                                </div>
                            </td>

                            <!-- Estado Prodep -->
                            <td class="col-estado">
                                <div class="estado-main">
                                    <span class="badge badge-<?= $color_estado ?>">
                                        <?= e($estado_texto) ?>
                                    </span>
                                </div>
                                <div class="postulacion-status">
                                    <?php if ($puede_postular): ?>
                                        <span class="badge badge-success">
                                            <i class="fas fa-check-circle"></i> Puede postular
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">
                                            <i class="fas fa-times-circle"></i> No puede postular
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Acciones -->
                            <td class="col-acciones">
                                <div class="action-buttons">
                                    <a href="editar_docente.php?id=<?= urlencode($docente['id_num_tarjeta']) ?>" 
                                       class="btn-icon btn-icon-primary" title="Editar docente">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="cambiar_estado.php?id=<?= urlencode($docente['id_num_tarjeta']) ?>" 
                                       class="btn-icon btn-icon-warning" title="Cambiar estado Prodep">
                                        <i class="fas fa-exchange-alt"></i>
                                    </a>
                                    <a href="docentes.php?delete=<?= urlencode($docente['id_num_tarjeta']) ?>" 
                                       class="btn-icon btn-icon-danger" 
                                       onclick="return confirm('¿Está seguro de eliminar al docente <?= addslashes($nombre_completo) ?>?\n\nEsta acción eliminará:\n• El perfil del docente\n• Su cuenta de usuario\n• Su perfil Prodep\n• Todas sus postulaciones\n\nNo se puede deshacer.');"
                                       title="Eliminar docente">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users"></i>
                <p>No hay docentes registrados</p>
                <p class="text-muted" style="font-size:.75rem;">Utiliza el botón "Nuevo Docente" para comenzar</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Información del sistema -->
        <div class="info-card">
            <h6><i class="fas fa-info-circle"></i> Información del sistema</h6>
            <ul>
                <li>Cada docente registrado automáticamente tiene: cuenta de usuario, rol asignado y perfil Prodep con estado inicial</li>
                <li>Los docentes con estado <strong>"Vigente"</strong> pueden postular a convocatorias activas</li>
                <li>Los docentes tienen acceso a su panel personalizado donde pueden gestionar sus postulaciones</li>
                <li>Para cambiar el estado de un docente, utiliza el botón <i class="fas fa-exchange-alt"></i> en la columna de acciones</li>
            </ul>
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
