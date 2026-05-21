<?php
// admin/convocatorias.php - Gestión de Convocatorias (Light Tech / Minimalist)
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
$id = $_GET['id'] ?? 0;
$mensaje = '';
$error = '';

// Obtener datos para selects
$tipos_convocatoria = $pdo->query("SELECT * FROM tipos_convocatorias ORDER BY nombre")->fetchAll();
$estatus_convocatoria = $pdo->query("SELECT id_estatus_convocatoria, nombre FROM estatus_convocatoria ORDER BY id_estatus_convocatoria")->fetchAll();

// ============================================================
// ELIMINAR TIPO DE CONVOCATORIA
// ============================================================
if (isset($_GET['eliminar_tipo']) && !empty($_GET['eliminar_tipo'])) {
    $id_tipo_eliminar = filter_input(INPUT_GET, 'eliminar_tipo', FILTER_VALIDATE_INT);
    
    if ($id_tipo_eliminar) {
        try {
            // Verificar si el tipo está siendo usado en alguna convocatoria
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM convocatorias WHERE id_tipo_convocatoria = ?");
            $stmt->execute([$id_tipo_eliminar]);
            $count = $stmt->fetchColumn();
            
            if ($count > 0) {
                $_SESSION['mensaje'] = "❌ No se puede eliminar el tipo porque está siendo usado en $count convocatoria(s)";
                $_SESSION['tipo_mensaje'] = 'danger';
            } else {
                $stmt = $pdo->prepare("DELETE FROM tipos_convocatorias WHERE id_tipo_convocatoria = ?");
                $stmt->execute([$id_tipo_eliminar]);
                $_SESSION['mensaje'] = "✅ Tipo de convocatoria eliminado correctamente";
                $_SESSION['tipo_mensaje'] = 'success';
            }
        } catch(PDOException $e) {
            $_SESSION['mensaje'] = "❌ Error al eliminar el tipo: " . $e->getMessage();
            $_SESSION['tipo_mensaje'] = 'danger';
        }
    } else {
        $_SESSION['mensaje'] = "❌ ID de tipo inválido";
        $_SESSION['tipo_mensaje'] = 'danger';
    }
    
    header("Location: convocatorias.php");
    exit();
}

// CRUD de Convocatorias
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre_convocatoria = trim($_POST['nombre_convocatoria']);
    $descripcion = trim($_POST['descripcion']);
    $fecha_inicio = $_POST['fecha_inicio'];
    $fecha_fin = $_POST['fecha_fin'];
    
    // Manejar tipo de convocatoria
    $id_tipo_convocatoria = $_POST['id_tipo_convocatoria'] ?? null;
    
    // Manejar nuevo tipo si se creó
    if (isset($_POST['nuevo_tipo_nombre']) && !empty(trim($_POST['nuevo_tipo_nombre']))) {
        $nuevo_tipo_nombre = trim($_POST['nuevo_tipo_nombre']);
        
        // Insertar nuevo tipo (solo nombre)
        $sql_tipo = "INSERT INTO tipos_convocatorias (nombre) VALUES (?)";
        $stmt_tipo = $pdo->prepare($sql_tipo);
        if ($stmt_tipo->execute([$nuevo_tipo_nombre])) {
            $id_tipo_convocatoria = $pdo->lastInsertId();
            $nuevo_tipo_creado = true;
        }
    }
    
    // Estatus de convocatoria - por defecto "Publicada" (id: 204 en tu BD)
    $id_estatus_convocatoria = $_POST['id_estatus_convocatoria'] ?? 204;
    
    // Validaciones
    if (empty($nombre_convocatoria)) {
        $error = "El nombre de la convocatoria es obligatorio";
    } elseif (empty($descripcion) || empty($fecha_inicio) || empty($fecha_fin)) {
        $error = "Todos los campos marcados con * son obligatorios";
    } elseif ($fecha_fin < $fecha_inicio) {
        $error = "La fecha de fin no puede ser anterior a la fecha de inicio";
    } elseif (empty($id_tipo_convocatoria)) {
        $error = "Debes seleccionar o crear un tipo de convocatoria";
    } else {
        if (isset($_POST['crear'])) {
            // Crear nueva convocatoria (incluyendo nombre_convocatoria)
            $sql = "INSERT INTO convocatorias (nombre_convocatoria, descripcion, fecha_inicio, fecha_fin, id_tipo_convocatoria, id_estatus_convocatoria) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$nombre_convocatoria, $descripcion, $fecha_inicio, $fecha_fin, $id_tipo_convocatoria, $id_estatus_convocatoria])) {
                $mensaje = "Convocatoria creada exitosamente";
                if (isset($nuevo_tipo_creado)) {
                    $mensaje .= " (Nuevo tipo de convocatoria creado)";
                }
                $_SESSION['mensaje'] = $mensaje;
                $_SESSION['tipo_mensaje'] = 'success';
                header("Location: convocatorias.php");
                exit();
            } else {
                $error = "Error al crear la convocatoria";
            }
        } elseif (isset($_POST['editar'])) {
            // Editar convocatoria existente (incluyendo nombre_convocatoria)
            $id = $_POST['id'];
            $sql = "UPDATE convocatorias SET 
                    nombre_convocatoria = ?,
                    descripcion = ?, 
                    fecha_inicio = ?, 
                    fecha_fin = ?, 
                    id_tipo_convocatoria = ?, 
                    id_estatus_convocatoria = ?
                    WHERE id_convocatoria = ?";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$nombre_convocatoria, $descripcion, $fecha_inicio, $fecha_fin, $id_tipo_convocatoria, $id_estatus_convocatoria, $id])) {
                $_SESSION['mensaje'] = "Convocatoria actualizada exitosamente";
                $_SESSION['tipo_mensaje'] = 'success';
                header("Location: convocatorias.php");
                exit();
            } else {
                $error = "Error al actualizar la convocatoria";
            }
        }
    }
}

// Eliminar convocatoria
if ($accion === 'eliminar' && $id) {
    // Verificar si hay participaciones
    $sql = "SELECT COUNT(*) FROM participacion_convocatoria WHERE id_convocatoria = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        $sql = "DELETE FROM convocatorias WHERE id_convocatoria = ?";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([$id])) {
            $_SESSION['mensaje'] = "Convocatoria eliminada exitosamente";
            $_SESSION['tipo_mensaje'] = 'success';
        } else {
            $_SESSION['mensaje'] = "Error al eliminar la convocatoria";
            $_SESSION['tipo_mensaje'] = 'danger';
        }
    } else {
        $_SESSION['mensaje'] = "No se puede eliminar: hay $count participaciones registradas";
        $_SESSION['tipo_mensaje'] = 'danger';
    }
    header("Location: convocatorias.php");
    exit();
}

// Mensajes de sesión
$mensaje = '';
$mensaje_tipo = 'success';
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $mensaje_tipo = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Obtener convocatoria para editar
$convocatoria_editar = null;
if ($accion === 'editar' && $id) {
    $sql = "SELECT * FROM convocatorias WHERE id_convocatoria = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $convocatoria_editar = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$convocatoria_editar) {
        $_SESSION['mensaje'] = "Convocatoria no encontrada";
        $_SESSION['tipo_mensaje'] = 'danger';
        header("Location: convocatorias.php");
        exit();
    }
}

// Obtener convocatoria para ver
$convocatoria_ver = null;
if ($accion === 'ver' && $id) {
    $sql = "SELECT c.*, tc.nombre as tipo_nombre, ec.nombre as estatus_nombre 
            FROM convocatorias c
            LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
            LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
            WHERE c.id_convocatoria = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $convocatoria_ver = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Obtener todas las convocatorias
$sql = "SELECT c.*, tc.nombre as tipo_nombre, ec.nombre as estatus_nombre 
        FROM convocatorias c
        LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
        LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
        ORDER BY c.fecha_inicio DESC";
$convocatorias = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Contar participaciones por convocatoria
$participaciones = [];
foreach ($convocatorias as $conv) {
    $sql = "SELECT COUNT(*) FROM participacion_convocatoria WHERE id_convocatoria = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$conv['id_convocatoria']]);
    $participaciones[$conv['id_convocatoria']] = $stmt->fetchColumn();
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

// Función para obtener color del estatus
function getEstatusClass($estatus_nombre) {
    $estatus = strtolower($estatus_nombre);
    switch($estatus) {
        case 'activa': return 'success';
        case 'publicada': return 'info';
        case 'cerrada': return 'warning';
        case 'cancelada': return 'danger';
        case 'finalizada': return 'secondary';
        default: return 'light';
    }
}

// Calcular fechas mínimas y máximas para los inputs (12 meses hacia atrás y 12 meses hacia adelante)
$fecha_min_inicio = date('Y-m-d', strtotime('-12 months'));
$fecha_max_inicio = date('Y-m-d', strtotime('+12 months'));
$fecha_max_fin = date('Y-m-d', strtotime('+12 months'));
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Convocatorias — ProDep</title>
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

    /* ── STATS GRID ──────────────────────────────────────── */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(6, 1fr);
        gap: 12px;
    }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 16px 12px;
        text-align: center;
        border: 1px solid var(--border);
        transition: all 0.3s cubic-bezier(0.22, 1, 0.36, 1);
        cursor: pointer;
        animation: fadeInUp 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
        position: relative;
        overflow: hidden;
    }

    .stat-card:nth-child(1) { animation-delay: 0.02s; }
    .stat-card:nth-child(2) { animation-delay: 0.07s; }
    .stat-card:nth-child(3) { animation-delay: 0.12s; }
    .stat-card:nth-child(4) { animation-delay: 0.17s; }
    .stat-card:nth-child(5) { animation-delay: 0.22s; }
    .stat-card:nth-child(6) { animation-delay: 0.27s; }

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(20px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .stat-card::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        transition: transform 0.3s;
        transform: scaleX(0);
        transform-origin: left;
    }

    .stat-card:hover::before { transform: scaleX(1); }
    .stat-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
    .stat-card:hover .stat-number { transform: scale(1.05); }

    .stat-card .stat-number {
        font-family: 'Sora', sans-serif;
        font-size: 1.8rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1;
        transition: transform 0.2s;
    }

    .stat-card .stat-label {
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-top: 6px;
    }

    .stat-card .stat-sub {
        font-size: .65rem;
        color: var(--text-faint);
        margin-top: 4px;
    }

    .stat-card.total::before      { background: var(--blue-500); }
    .stat-card.publicadas::before { background: var(--teal); }
    .stat-card.activas::before    { background: var(--emerald); }
    .stat-card.cerradas::before   { background: var(--amber); }
    .stat-card.canceladas::before { background: var(--rose); }
    .stat-card.finalizadas::before{ background: #6c757d; }

    /* ── CARD ─────────────────────────────────────────────── */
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

    .btn-new:hover {
        background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(16,185,129,.4);
        color: white;
    }

    .btn-secondary-custom {
        background: var(--surface);
        border: 1px solid var(--border);
        padding: 8px 16px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-body);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
    }

    .btn-secondary-custom:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
    }

    .btn-save {
        background: var(--blue-500);
        border: none;
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        cursor: pointer;
        transition: all .2s;
    }

    .btn-save:hover {
        background: var(--blue-600);
        transform: translateY(-1px);
    }

    /* ── FORMULARIO ───────────────────────────────────────── */
    .form-container { padding: 24px; }

    .form-group { margin-bottom: 20px; }

    .form-group label {
        display: block;
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-bottom: 8px;
    }

    .form-control, .form-select {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
    }

    .form-control:focus, .form-select:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    textarea.form-control { resize: vertical; min-height: 100px; }

    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }

    .input-group { display: flex; gap: 8px; }
    .input-group .form-select { flex: 1; }

    .btn-outline {
        background: transparent;
        border: 1px solid var(--border);
        padding: 0 16px;
        border-radius: var(--radius-sm);
        color: var(--text-muted);
        cursor: pointer;
        transition: all .2s;
    }

    .btn-outline:hover {
        background: var(--surface-2);
        border-color: var(--blue-500);
        color: var(--blue-500);
    }

    .form-actions {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        margin-top: 24px;
        padding-top: 16px;
        border-top: 1px solid var(--border);
    }

    .info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-top: 24px;
        padding-top: 20px;
        border-top: 1px solid var(--border);
    }

    .info-box {
        background: var(--surface-2);
        border-radius: var(--radius-sm);
        padding: 18px;
        transition: transform 0.2s, box-shadow 0.2s;
    }

    .info-box:hover { transform: translateY(-2px); box-shadow: var(--shadow-sm); }

    .info-box h4 {
        font-family: 'Sora', sans-serif;
        font-size: .85rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .info-box ul { margin: 0; padding-left: 0; list-style: none; }

    .info-box li {
        font-size: .75rem;
        color: var(--text-muted);
        margin-bottom: 8px;
        display: flex;
        align-items: flex-start;
        gap: 8px;
    }

    .info-box li i { margin-top: 2px; font-size: .7rem; }
    .info-box li strong { color: var(--text-body); font-weight: 600; }

    .how-it-works {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 20px;
        margin-top: 8px;
    }

    .how-card {
        background: var(--surface-2);
        border-radius: var(--radius-sm);
        padding: 20px;
        text-align: center;
        transition: all 0.3s ease;
        animation: fadeInUp 0.5s both;
    }

    .how-card:nth-child(1) { animation-delay: 0.1s; }
    .how-card:nth-child(2) { animation-delay: 0.2s; }
    .how-card:nth-child(3) { animation-delay: 0.3s; }
    .how-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }

    .how-icon {
        width: 50px; height: 50px;
        background: rgba(37,99,235,.1);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 16px;
        font-size: 1.4rem;
        color: var(--blue-500);
    }

    .how-card h4 {
        font-family: 'Sora', sans-serif;
        font-size: .9rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 8px;
    }

    .how-card p { font-size: .75rem; color: var(--text-muted); line-height: 1.5; }

    /* ── TABLA ────────────────────────────────────────────── */
    .table-wrapper { overflow-x: auto; }

    table { width: 100%; border-collapse: collapse; }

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
        white-space: nowrap;
    }

    tbody td {
        padding: 14px 16px;
        font-size: .85rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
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
        white-space: nowrap;
    }

    .badge-success   { background: rgba(16,185,129,.12);  color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-info      { background: rgba(14,165,233,.12);  color: var(--teal);    border: 1px solid rgba(14,165,233,.2); }
    .badge-warning   { background: rgba(245,158,11,.12);  color: var(--amber);   border: 1px solid rgba(245,158,11,.2); }
    .badge-danger    { background: rgba(244,63,94,.12);   color: var(--rose);    border: 1px solid rgba(244,63,94,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-primary   { background: rgba(59,130,246,.12);  color: var(--blue-500); border: 1px solid rgba(59,130,246,.2); }

    /* Action buttons */
    .action-buttons {
        display: flex;
        gap: 6px;
        align-items: center;
        justify-content: center;
        flex-wrap: nowrap;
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
        flex-shrink: 0;
    }

    .btn-icon-info    { background: rgba(14,165,233,.1);  color: var(--teal); }
    .btn-icon-info:hover    { background: var(--teal);    color: white; transform: translateY(-2px); }

    .btn-icon-warning { background: rgba(245,158,11,.1);  color: var(--amber); }
    .btn-icon-warning:hover { background: var(--amber);   color: white; transform: translateY(-2px); }

    .btn-icon-primary { background: rgba(59,130,246,.1);  color: var(--blue-500); }
    .btn-icon-primary:hover { background: var(--blue-500); color: white; transform: translateY(-2px); }

    .btn-icon-danger  { background: rgba(244,63,94,.1);   color: var(--rose); }
    .btn-icon-danger:hover  { background: var(--rose);    color: white; transform: translateY(-2px); }

    .btn-icon-success { background: rgba(16,185,129,.1);  color: var(--emerald); }
    .btn-icon-success:hover { background: var(--emerald); color: white; transform: translateY(-2px); }

    /* Columna acciones — ancho fijo para que no se comprima */
    .col-acciones { width: 160px; text-align: center; }
    .col-part     { width: 80px;  text-align: center; }
    .col-estatus  { width: 110px; text-align: center; }
    .col-id       { width: 60px; }

    /* Estilos para el select con opción de eliminar */
    .tipo-select-wrapper {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .tipo-select-wrapper select {
        flex: 1;
    }
    .btn-icon-sm {
        width: 36px;
        height: 36px;
        border-radius: var(--radius-sm);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(244,63,94,.1);
        color: var(--rose);
        border: none;
        cursor: pointer;
        transition: all .2s;
        font-size: .85rem;
    }
    .btn-icon-sm:hover {
        background: var(--rose);
        color: white;
        transform: translateY(-2px);
    }
    .btn-icon-sm.disabled {
        opacity: 0.5;
        cursor: not-allowed;
        background: rgba(100,116,139,.1);
        color: var(--text-muted);
    }
    .btn-icon-sm.disabled:hover {
        transform: none;
        background: rgba(100,116,139,.1);
        color: var(--text-muted);
    }

    /* Modal */
    .modal-overlay {
        position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 1000;
        opacity: 0;
        visibility: hidden;
        transition: all .3s;
    }

    .modal-overlay.active { opacity: 1; visibility: visible; }

    .modal-container {
        background: var(--surface);
        border-radius: var(--radius);
        width: 90%;
        max-width: 500px;
        box-shadow: var(--shadow-md);
        animation: modalIn .3s ease;
    }

    @keyframes modalIn {
        from { transform: scale(0.95); opacity: 0; }
        to   { transform: scale(1);    opacity: 1; }
    }

    .modal-header {
        padding: 18px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-header h3 { font-family: 'Sora', sans-serif; font-size: 1rem; color: var(--text-primary); }
    .modal-close { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: var(--text-muted); }
    .modal-body  { padding: 24px; }

    .modal-footer {
        padding: 16px 24px;
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: flex-end;
        gap: 12px;
    }

    /* Empty state */
    .empty-state { padding: 48px 24px; text-align: center; color: var(--text-faint); }
    .empty-state i { font-size: 2.5rem; margin-bottom: 12px; opacity: .4; }

    /* Alert */
    .alert-fixed {
        position: fixed;
        top: 20px; right: 20px;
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
        to   { opacity: 1; transform: translateX(0); }
    }

    .alert-success { border-left-color: var(--emerald); color: var(--emerald); }
    .alert-danger  { border-left-color: var(--rose);    color: var(--rose); }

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
        width: 5px; height: 5px;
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
    @media (max-width: 1100px) {
        .stats-grid { grid-template-columns: repeat(3, 1fr); }
        .how-it-works { grid-template-columns: 1fr; gap: 16px; }
    }

    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .info-grid { grid-template-columns: 1fr; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .form-row { grid-template-columns: 1fr; }
        .card-header { flex-direction: column; align-items: stretch; }
        .btn-new { justify-content: center; }
        tbody td, thead th { padding: 10px 12px; }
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
            <a href="convocatorias.php" class="nav-item active">
                <i class="fas fa-bullhorn"></i>
                Convocatorias
            </a>
            <a href="estados_perfil.php" class="nav-item">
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
                <h1>Gestión de Convocatorias</h1>
                <p>Crea y gestiona convocatorias para que los docentes puedan participar</p>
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

        <?php if ($accion === 'nueva' || $accion === 'editar'): ?>
            <!-- ── FORMULARIO CREAR / EDITAR ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <div class="card-header-icon">
                            <i class="fas fa-<?= $accion === 'editar' ? 'edit' : 'plus' ?>"></i>
                        </div>
                        <div>
                            <div class="card-title">
                                <?= $accion === 'editar' ? 'Editar Convocatoria' : 'Nueva Convocatoria' ?>
                            </div>
                            <div class="card-subtitle">
                                <?= $accion === 'editar' ? 'Modifica los datos de la convocatoria' : 'Completa el formulario para crear una nueva convocatoria' ?>
                            </div>
                        </div>
                    </div>
                    <a href="convocatorias.php" class="btn-secondary-custom">
                        <i class="fas fa-arrow-left"></i> Cancelar
                    </a>
                </div>

                <div class="form-container">
                    <form method="POST" action="" id="formConvocatoria">
                        <?php if ($accion === 'editar'): ?>
                            <input type="hidden" name="id" value="<?= $convocatoria_editar['id_convocatoria'] ?>">
                        <?php endif; ?>
                        
                        <!-- NUEVO CAMPO: Nombre de la Convocatoria -->
                        <div class="form-group">
                            <label><i class="fas fa-heading"></i> Nombre de la Convocatoria *</label>
                            <input type="text" class="form-control" id="nombre_convocatoria" name="nombre_convocatoria" 
                                   value="<?= $convocatoria_editar ? e($convocatoria_editar['nombre_convocatoria']) : '' ?>" 
                                   required placeholder="Ej: Convocatoria 2024-1 para Apoyo a la Productividad">
                            <span class="form-text" style="font-size: 0.7rem; color: var(--text-faint); margin-top: 4px;">Nombre descriptivo que identifique la convocatoria</span>
                        </div>
                        
                        <div class="form-group">
                            <label><i class="fas fa-align-left"></i> Descripción *</label>
                            <textarea class="form-control" id="descripcion" name="descripcion" rows="4" required
                                      placeholder="Describe claramente la convocatoria, requisitos y beneficios..."><?= $convocatoria_editar ? e($convocatoria_editar['descripcion']) : '' ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-calendar-alt"></i> Fecha de Inicio *</label>
                                <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" 
                                       value="<?= $convocatoria_editar ? $convocatoria_editar['fecha_inicio'] : date('Y-m-d') ?>" 
                                       min="<?= $fecha_min_inicio ?>" max="<?= $fecha_max_inicio ?>" required>
                                <span class="form-text" style="font-size: 0.65rem;">Rango permitido: 12 meses atrás hasta 12 meses adelante</span>
                            </div>
                            <div class="form-group">
                                <label><i class="fas fa-calendar-check"></i> Fecha de Cierre *</label>
                                <input type="date" class="form-control" id="fecha_fin" name="fecha_fin" 
                                       value="<?= $convocatoria_editar ? $convocatoria_editar['fecha_fin'] : date('Y-m-d', strtotime('+30 days')) ?>" 
                                       min="<?= $fecha_min_inicio ?>" max="<?= $fecha_max_fin ?>" required>
                                <span class="form-text" style="font-size: 0.65rem;">Rango permitido: 12 meses atrás hasta 12 meses adelante</span>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-tag"></i> Tipo de Convocatoria *</label>
                                <div class="tipo-select-wrapper">
                                    <select class="form-select" id="id_tipo_convocatoria" name="id_tipo_convocatoria" required>
                                        <option value="">Seleccionar tipo</option>
                                        <?php foreach ($tipos_convocatoria as $tipo): ?>
                                        <option value="<?= $tipo['id_tipo_convocatoria'] ?>" 
                                            <?= ($convocatoria_editar && $convocatoria_editar['id_tipo_convocatoria'] == $tipo['id_tipo_convocatoria']) ? 'selected' : '' ?>>
                                            <?= e($tipo['nombre']) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn-outline" id="btnNuevoTipo" title="Crear nuevo tipo">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                                <div class="tipo-select-wrapper" style="margin-top: 8px;">
                                    <span style="font-size: 0.7rem; color: var(--text-faint);">¿Eliminar un tipo?</span>
                                    <select id="selectEliminarTipo" class="form-select" style="width: auto; flex: 1;">
                                        <option value="">Seleccionar tipo a eliminar...</option>
                                        <?php foreach ($tipos_convocatoria as $tipo): 
                                            // Verificar si el tipo está siendo usado
                                            $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM convocatorias WHERE id_tipo_convocatoria = ?");
                                            $stmt_check->execute([$tipo['id_tipo_convocatoria']]);
                                            $en_uso = $stmt_check->fetchColumn() > 0;
                                        ?>
                                        <option value="<?= $tipo['id_tipo_convocatoria'] ?>" data-en-uso="<?= $en_uso ? '1' : '0' ?>">
                                            <?= e($tipo['nombre']) ?> <?= $en_uso ? '(En uso)' : '' ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" id="btnEliminarTipo" class="btn-icon-sm" title="Eliminar tipo seleccionado">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </div>
                                <input type="hidden" id="nuevo_tipo_nombre" name="nuevo_tipo_nombre" value="">
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-flag-checkered"></i> Estatus *</label>
                                <select class="form-select" id="id_estatus_convocatoria" name="id_estatus_convocatoria" required>
                                    <?php foreach ($estatus_convocatoria as $estatus): ?>
                                    <option value="<?= $estatus['id_estatus_convocatoria'] ?>" 
                                        <?php 
                                        if ($accion === 'nueva' && !$convocatoria_editar && $estatus['id_estatus_convocatoria'] == 204) {
                                            echo 'selected';
                                        } elseif ($convocatoria_editar && $convocatoria_editar['id_estatus_convocatoria'] == $estatus['id_estatus_convocatoria']) {
                                            echo 'selected';
                                        }
                                        ?>>
                                        <?= e($estatus['nombre']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <a href="convocatorias.php" class="btn-secondary-custom">
                                <i class="fas fa-times"></i> Cancelar
                            </a>
                            <button type="submit" name="<?= $accion === 'editar' ? 'editar' : 'crear' ?>" class="btn-save">
                                <i class="fas fa-save"></i> 
                                <?= $accion === 'editar' ? 'Actualizar Convocatoria' : 'Crear Convocatoria' ?>
                            </button>
                        </div>
                    </form>

                    <div class="info-grid">
                        <div class="info-box">
                            <h4><i class="fas fa-flag-checkered"></i> Gestión de Estatus</h4>
                            <ul>
                                <li><i class="fas fa-circle" style="color: var(--teal); font-size: 0.6rem;"></i> <strong>Publicada:</strong> Visible pero aún no inicia. Nadie puede postularse.</li>
                                <li><i class="fas fa-circle" style="color: var(--emerald); font-size: 0.6rem;"></i> <strong>Activa:</strong> Abierta. Los docentes pueden postularse.</li>
                                <li><i class="fas fa-circle" style="color: var(--amber); font-size: 0.6rem;"></i> <strong>Cerrada:</strong> Ya terminó el tiempo de inscripción.</li>
                                <li><i class="fas fa-circle" style="color: var(--rose); font-size: 0.6rem;"></i> <strong>Cancelada:</strong> Cancelada por el administrador.</li>
                                <li><i class="fas fa-circle" style="color: #6c757d; font-size: 0.6rem;"></i> <strong>Finalizada:</strong> Convocatoria completamente terminada.</li>
                            </ul>
                        </div>
                        <div class="info-box">
                            <h4><i class="fas fa-lightbulb"></i> Consejos</h4>
                            <ul>
                                <li><i class="fas fa-plus-circle" style="color: var(--blue-500);"></i> Puedes crear nuevos tipos con el botón "Nuevo"</li>
                                <li><i class="fas fa-calendar-alt"></i> Al crear, se establece automáticamente como "Publicada"</li>
                                <li><i class="fas fa-play-circle"></i> Cambia a "Activa" cuando sea la fecha de inicio</li>
                                <li><i class="fas fa-lock"></i> Cambia a "Cerrada" cuando termine el plazo</li>
                                <li><i class="fas fa-user-shield"></i> Solo el admin puede cambiar a "Cancelada"</li>
                                <li><i class="fas fa-trash-alt"></i> Los tipos que estén en uso no se pueden eliminar</li>
                                <li><i class="fas fa-calendar-week"></i> Las fechas permiten seleccionar desde hace 12 meses hasta 12 meses en el futuro</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal para nuevo tipo -->
            <div id="modalNuevoTipo" class="modal-overlay">
                <div class="modal-container">
                    <div class="modal-header">
                        <h3><i class="fas fa-plus-circle"></i> Nuevo Tipo de Convocatoria</h3>
                        <button class="modal-close" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label>Nombre del Tipo *</label>
                            <input type="text" id="modal_nuevo_tipo_nombre" class="form-control" 
                                   placeholder="Ej: Apoyo para Publicación Científica">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn-secondary-custom" onclick="closeModal()">Cancelar</button>
                        <button class="btn-save" onclick="agregarNuevoTipo()">Agregar Tipo</button>
                    </div>
                </div>
            </div>

        <?php elseif ($accion === 'ver' && $convocatoria_ver): ?>
            <!-- ── VER DETALLES ── -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <div class="card-header-icon"><i class="fas fa-eye"></i></div>
                        <div>
                            <div class="card-title">Detalles de Convocatoria #<?= $convocatoria_ver['id_convocatoria'] ?></div>
                            <div class="card-subtitle">Información completa de la convocatoria</div>
                        </div>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <a href="convocatorias.php?accion=editar&id=<?= $convocatoria_ver['id_convocatoria'] ?>" class="btn-secondary-custom">
                            <i class="fas fa-edit"></i> Editar
                        </a>
                        <a href="postulantes_convocatoria.php?id=<?= $convocatoria_ver['id_convocatoria'] ?>" class="btn-secondary-custom">
                            <i class="fas fa-users"></i> Ver Postulantes
                        </a>
                        <a href="convocatorias.php" class="btn-secondary-custom">
                            <i class="fas fa-arrow-left"></i> Volver
                        </a>
                    </div>
                </div>
                <div style="padding: 24px;">
                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
                        <div>
                            <h4 style="color: var(--text-primary); margin-bottom: 8px;"><?= e($convocatoria_ver['nombre_convocatoria']) ?></h4>
                            <p style="line-height: 1.7; margin-top: 12px;"><?= nl2br(e($convocatoria_ver['descripcion'])) ?></p>
                        </div>
                        <div style="background: var(--surface-2); border-radius: var(--radius-sm); padding: 20px;">
                            <h5 style="margin-bottom: 16px; color: var(--text-primary);">Información General</h5>
                            <p style="margin-bottom:10px;"><strong>Nombre:</strong> <?= e($convocatoria_ver['nombre_convocatoria']) ?></p>
                            <p style="margin-bottom:10px;"><strong>Tipo:</strong> <span class="badge badge-info"><?= e($convocatoria_ver['tipo_nombre']) ?></span></p>
                            <p style="margin-bottom:10px;"><strong>Estatus:</strong> <span class="badge badge-<?= getEstatusClass($convocatoria_ver['estatus_nombre']) ?>"><?= e($convocatoria_ver['estatus_nombre']) ?></span></p>
                            <p style="margin-bottom:10px;"><strong>Inicio:</strong> <?= date('d/m/Y', strtotime($convocatoria_ver['fecha_inicio'])) ?></p>
                            <p style="margin-bottom:10px;"><strong>Cierre:</strong> <?= date('d/m/Y', strtotime($convocatoria_ver['fecha_fin'])) ?></p>
                            <p><strong>Participantes:</strong> 
                                <?php
                                $sql_part = "SELECT COUNT(*) FROM participacion_convocatoria WHERE id_convocatoria = ?";
                                $stmt_part = $pdo->prepare($sql_part);
                                $stmt_part->execute([$convocatoria_ver['id_convocatoria']]);
                                $total_part = $stmt_part->fetchColumn();
                                ?>
                                <span class="badge badge-primary"><?= $total_part ?> docentes</span>
                            </p>
                        </div>
                    </div>
                    
                    <?php if ($total_part > 0): ?>
                    <div style="margin-top: 24px;">
                        <h5 style="margin-bottom:12px;"><i class="fas fa-users"></i> Participantes inscritos</h5>
                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Docente</th>
                                        <th>Correo</th>
                                        <th>Fecha Registro</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $sql_participantes = "SELECT pc.*, d.nombre, d.ap_paterno, d.ap_materno, d.correo,
                                                          ecd.nombre as estado_participacion
                                                          FROM participacion_convocatoria pc
                                                          LEFT JOIN docentes d ON pc.id_num_tarjeta = d.id_num_tarjeta
                                                          LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
                                                          WHERE pc.id_convocatoria = ?
                                                          ORDER BY pc.fecha_registro DESC";
                                    $stmt_part = $pdo->prepare($sql_participantes);
                                    $stmt_part->execute([$convocatoria_ver['id_convocatoria']]);
                                    $participantes_lista = $stmt_part->fetchAll();
                                    foreach ($participantes_lista as $part):
                                    ?>
                                    <tr>
                                        <td><?= e($part['ap_paterno'] . ' ' . $part['ap_materno'] . ', ' . $part['nombre']) ?></td>
                                        <td><?= e($part['correo']) ?></td>
                                        <td><?= date('d/m/Y', strtotime($part['fecha_registro'])) ?></td>
                                        <td><span class="badge badge-info"><?= e($part['estado_participacion'] ?? 'Inscrito') ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php else: ?>
            <!-- ── LISTADO DE CONVOCATORIAS ── -->
            
            <?php
            $totales = [
                'total'      => count($convocatorias),
                'publicadas' => count(array_filter($convocatorias, fn($c) => $c['estatus_nombre'] == 'Publicada')),
                'activas'    => count(array_filter($convocatorias, fn($c) => $c['estatus_nombre'] == 'Activa')),
                'cerradas'   => count(array_filter($convocatorias, fn($c) => $c['estatus_nombre'] == 'Cerrada')),
                'canceladas' => count(array_filter($convocatorias, fn($c) => $c['estatus_nombre'] == 'Cancelada')),
                'finalizadas'=> count(array_filter($convocatorias, fn($c) => $c['estatus_nombre'] == 'Finalizada'))
            ];
            ?>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card total">
                    <div class="stat-number"><?= $totales['total'] ?></div>
                    <div class="stat-label">Total</div>
                    <div class="stat-sub">Convocatorias</div>
                </div>
                <div class="stat-card publicadas">
                    <div class="stat-number"><?= $totales['publicadas'] ?></div>
                    <div class="stat-label">Publicadas</div>
                    <div class="stat-sub">Por iniciar</div>
                </div>
                <div class="stat-card activas">
                    <div class="stat-number"><?= $totales['activas'] ?></div>
                    <div class="stat-label">Activas</div>
                    <div class="stat-sub">Disponibles</div>
                </div>
                <div class="stat-card cerradas">
                    <div class="stat-number"><?= $totales['cerradas'] ?></div>
                    <div class="stat-label">Cerradas</div>
                    <div class="stat-sub">Sin inscripción</div>
                </div>
                <div class="stat-card canceladas">
                    <div class="stat-number"><?= $totales['canceladas'] ?></div>
                    <div class="stat-label">Canceladas</div>
                    <div class="stat-sub">Anuladas</div>
                </div>
                <div class="stat-card finalizadas">
                    <div class="stat-number"><?= $totales['finalizadas'] ?></div>
                    <div class="stat-label">Finalizadas</div>
                    <div class="stat-sub">Completadas</div>
                </div>
            </div>

            <!-- Tabla -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <div class="card-header-icon"><i class="fas fa-bullhorn"></i></div>
                        <div>
                            <div class="card-title">Todas las Convocatorias</div>
                            <div class="card-subtitle">Listado de convocatorias registradas en el sistema</div>
                        </div>
                    </div>
                    <a href="convocatorias.php?accion=nueva" class="btn-new">
                        <i class="fas fa-plus-circle"></i> Nueva Convocatoria
                    </a>
                </div>

                <?php if (!empty($convocatorias)): ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th class="col-id">#</th>
                                <th>Nombre de la Convocatoria</th>
                                <th>Tipo</th>
                                <th>Fechas</th>
                                <th class="col-part" style="text-align:center;">Part.</th>
                                <th class="col-estatus" style="text-align:center;">Estatus</th>
                                <th class="col-acciones" style="text-align:center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($convocatorias as $conv): ?>
                            <tr>
                                <td class="col-id">
                                    <span class="badge badge-secondary">#<?= $conv['id_convocatoria'] ?></span>
                                </td>
                                <td>
                                    <strong><?= e(substr($conv['nombre_convocatoria'] ?? $conv['descripcion'], 0, 60)) ?><?= strlen($conv['nombre_convocatoria'] ?? $conv['descripcion']) > 60 ? '…' : '' ?></strong>
                                    <div style="margin-top:2px;">
                                        <small style="color:var(--text-faint);">Inicio: <?= date('d/m/Y', strtotime($conv['fecha_inicio'])) ?></small>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?= e($conv['tipo_nombre'] ?: 'Sin tipo') ?></span>
                                </td>
                                <td>
                                    <div><small style="color:var(--text-faint);">Inicio:</small> <?= date('d/m/Y', strtotime($conv['fecha_inicio'])) ?></div>
                                    <div><small style="color:var(--text-faint);">Cierre:</small> <?= date('d/m/Y', strtotime($conv['fecha_fin'])) ?></div>
                                </td>
                                <td class="col-part" style="text-align:center;">
                                    <span class="badge <?= ($participaciones[$conv['id_convocatoria']] ?? 0) > 0 ? 'badge-primary' : 'badge-secondary' ?>">
                                        <?= $participaciones[$conv['id_convocatoria']] ?? 0 ?>
                                    </span>
                                </td>
                                <td class="col-estatus" style="text-align:center;">
                                    <span class="badge badge-<?= getEstatusClass($conv['estatus_nombre']) ?>">
                                        <?= e($conv['estatus_nombre']) ?>
                                    </span>
                                </td>
                                <td class="col-acciones" style="text-align:center;">
                                    <div class="action-buttons">
                                        <a href="convocatorias.php?accion=ver&id=<?= $conv['id_convocatoria'] ?>"
                                           class="btn-icon btn-icon-info" title="Ver detalles">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="convocatorias.php?accion=editar&id=<?= $conv['id_convocatoria'] ?>"
                                           class="btn-icon btn-icon-warning" title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="postulantes_convocatoria.php?id=<?= $conv['id_convocatoria'] ?>"
                                           class="btn-icon btn-icon-success" title="Ver Postulantes">
                                            <i class="fas fa-users"></i>
                                        </a>
                                        <?php if (($participaciones[$conv['id_convocatoria']] ?? 0) == 0): ?>
                                            <a href="convocatorias.php?accion=eliminar&id=<?= $conv['id_convocatoria'] ?>"
                                               class="btn-icon btn-icon-danger"
                                               onclick="return confirm('¿Eliminar esta convocatoria? Esta acción no se puede deshacer.')"
                                               title="Eliminar">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <span class="btn-icon"
                                                  style="background:rgba(100,116,139,.1);color:#94a3b8;cursor:not-allowed;"
                                                  title="No se puede eliminar (tiene participantes)">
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
                    <i class="fas fa-bullhorn"></i>
                    <p>No hay convocatorias registradas</p>
                    <p style="font-size:.75rem; margin-top:8px;">Haz clic en "Nueva Convocatoria" para comenzar</p>
                </div>
                <?php endif; ?>
            </div>

            <!-- ¿Cómo funcionan? -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <div class="card-header-icon"><i class="fas fa-question-circle"></i></div>
                        <div>
                            <div class="card-title">¿Cómo funcionan las convocatorias?</div>
                            <div class="card-subtitle">Guía rápida para gestionar convocatorias</div>
                        </div>
                    </div>
                </div>
                <div style="padding: 24px;">
                    <div class="how-it-works">
                        <div class="how-card">
                            <div class="how-icon"><i class="fas fa-plus-circle"></i></div>
                            <h4>Crear Convocatoria</h4>
                            <p>Define un nombre, descripción, fechas y estatus. Solo los administradores pueden crear convocatorias.</p>
                        </div>
                        <div class="how-card">
                            <div class="how-icon"><i class="fas fa-users"></i></div>
                            <h4>Docentes se Postulan</h4>
                            <p>Los docentes con perfil "Vigente" pueden unirse a convocatorias con estatus "Activa".</p>
                        </div>
                        <div class="how-card">
                            <div class="how-icon"><i class="fas fa-clipboard-list"></i></div>
                            <h4>Gestionar Participantes</h4>
                            <p>Revisa y aprueba/rechaza las postulaciones desde el botón "Ver Postulantes".</p>
                        </div>
                    </div>
                </div>
            </div>

        <?php endif; ?>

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
    const html  = document.documentElement;
    const btn   = document.getElementById('darkToggle');
    const icon  = document.getElementById('darkIcon');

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

    // Modal para nuevo tipo
    const modal = document.getElementById('modalNuevoTipo');

    document.getElementById('btnNuevoTipo')?.addEventListener('click', () => {
        modal.classList.add('active');
    });

    function closeModal() {
        modal.classList.remove('active');
        document.getElementById('modal_nuevo_tipo_nombre').value = '';
    }

    function agregarNuevoTipo() {
        const nombre = document.getElementById('modal_nuevo_tipo_nombre').value.trim();
        if (!nombre) {
            alert('Por favor ingresa el nombre del nuevo tipo');
            return;
        }
        document.getElementById('nuevo_tipo_nombre').value = nombre;

        const select = document.getElementById('id_tipo_convocatoria');
        const nuevaOpcion = document.createElement('option');
        nuevaOpcion.value = 'nuevo_tipo';
        nuevaOpcion.textContent = nombre + ' (Nuevo)';
        nuevaOpcion.selected = true;

        // Recargar la página para mostrar el nuevo tipo
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'nuevo_tipo_nombre';
        input.value = nombre;
        form.appendChild(input);
        document.body.appendChild(form);
        form.submit();
        
        closeModal();
    }

    // Eliminar tipo de convocatoria
    const btnEliminarTipo = document.getElementById('btnEliminarTipo');
    const selectEliminarTipo = document.getElementById('selectEliminarTipo');

    if (btnEliminarTipo && selectEliminarTipo) {
        btnEliminarTipo.addEventListener('click', function() {
            const idTipo = selectEliminarTipo.value;
            const optionSelected = selectEliminarTipo.options[selectEliminarTipo.selectedIndex];
            const enUso = optionSelected.getAttribute('data-en-uso') === '1';
            const nombreTipo = optionSelected.textContent.replace(' (En uso)', '');
            
            if (!idTipo) {
                alert('Por favor, selecciona un tipo de convocatoria para eliminar');
                return;
            }
            
            if (enUso) {
                alert(`No se puede eliminar el tipo "${nombreTipo}" porque está siendo utilizado en una o más convocatorias.`);
                return;
            }
            
            if (confirm(`¿Estás seguro de eliminar el tipo de convocatoria "${nombreTipo}"?\n\nEsta acción no se puede deshacer.`)) {
                window.location.href = `convocatorias.php?eliminar_tipo=${idTipo}`;
            }
        });
    }

    // Validar fechas (sin restricción de min en fecha_inicio para permitir fechas pasadas)
    const fechaInicio = document.getElementById('fecha_inicio');
    const fechaFin    = document.getElementById('fecha_fin');

    if (fechaInicio && fechaFin) {
        // No se establece min para permitir fechas anteriores
        // Solo se valida que fecha_fin no sea menor que fecha_inicio
        fechaInicio.addEventListener('change', function () {
            if (fechaFin.value < this.value) {
                fechaFin.value = this.value;
            }
        });
    }

    // Validar formulario
    const form = document.getElementById('formConvocatoria');
    if (form) {
        form.addEventListener('submit', function (e) {
            const selectTipo = document.getElementById('id_tipo_convocatoria');
            if (selectTipo.value === '') {
                e.preventDefault();
                alert('Debes seleccionar o crear un tipo de convocatoria');
            }
        });
    }

    // Cerrar modal con Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal?.classList.contains('active')) closeModal();
    });
</script>
</body>
</html>
