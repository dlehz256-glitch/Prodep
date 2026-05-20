<?php
// docente/mis_postulaciones.php - Mis Postulaciones (Light Tech / Minimalist)
session_start();

if (!isset($_SESSION['usuario_id']) || $_SESSION['id_rol'] != 2) {
    header("Location: ../login.php");
    exit();
}

$config = [
    'host' => 'localhost',
    'dbname' => 'prodep_bd',
    'charset' => 'utf8mb4',
    'username' => 'root',
    'password' => ''
];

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

function e($string) { return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8'); }

function getEstadoPerfilDocente($id_num_tarjeta, $pdo) {
    $sql = "SELECT ep.nombre as estado 
            FROM perfiles_deseables pd 
            LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles 
            WHERE pd.id_num_tarjeta = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    $result = $stmt->fetch();
    return $result['estado'] ?? 'Sin perfil asignado';
}

function getColorEstadoPostulacion($estado) {
    $e = strtolower($estado ?? '');
    if (strpos($e, 'acept') !== false) return 'badge-success';
    if (strpos($e, 'rechaz') !== false) return 'badge-danger';
    if (strpos($e, 'revisión') !== false || strpos($e, 'revision') !== false) return 'badge-warning';
    if (strpos($e, 'apel') !== false) return 'badge-info';
    return 'badge-secondary';
}

function getEstatusConvocatoriaColor($estatus) {
    $e = strtolower($estatus ?? '');
    if ($e == 'activa') return 'badge-success';
    if ($e == 'cerrada') return 'badge-secondary';
    if ($e == 'finalizada') return 'badge-info';
    if ($e == 'cancelada') return 'badge-danger';
    return 'badge-secondary';
}

function getEstadoPerfilColor($estado) {
    $e = strtolower($estado ?? '');
    if (strpos($e, 'vigente') !== false) return 'success';
    if (strpos($e, 'evalu') !== false) return 'warning';
    if (strpos($e, 'pendiente') !== false) return 'info';
    if (strpos($e, 'rechaz') !== false) return 'danger';
    if (strpos($e, 'no vigente') !== false) return 'secondary';
    return 'secondary';
}

// ============================================================
// 🔧 CONSULTA CORREGIDA: Obtener datos del docente
// ============================================================
// Ahora se usa JOIN entre usuarios y docentes a través de id_num_tarjeta
$sql_docente = "SELECT d.*, a.nombre as area_academica 
                FROM usuarios u
                INNER JOIN docentes d ON u.id_num_tarjeta = d.id_num_tarjeta
                LEFT JOIN areas_academicas a ON d.id_area_academica = a.id_area_academica
                WHERE u.id_usuario = ?";
$stmt_docente = $pdo->prepare($sql_docente);
$stmt_docente->execute([$_SESSION['usuario_id']]);
$docente = $stmt_docente->fetch(PDO::FETCH_ASSOC);

// ============================================================
// 🔧 VALIDACIÓN CORREGIDA: Evitar bucle de redirección
// ============================================================
if (!$docente) {
    // Verificar si el usuario existe pero no tiene docente asociado
    $sql_check_user = "SELECT id_usuario, usuario, id_num_tarjeta FROM usuarios WHERE id_usuario = ?";
    $stmt_check = $pdo->prepare($sql_check_user);
    $stmt_check->execute([$_SESSION['usuario_id']]);
    $usuario = $stmt_check->fetch(PDO::FETCH_ASSOC);
    
    if (!$usuario) {
        die("<div style='max-width:600px;margin:50px auto;padding:20px;border-radius:12px;background:#fef2f2;border-left:4px solid #dc2626;font-family:sans-serif;'>
                <h2 style='color:#991b1b;margin-bottom:16px;'>❌ Error de autenticación</h2>
                <p style='color:#7f1d1d;'>No se encontró el usuario con ID: <strong>" . e($_SESSION['usuario_id']) . "</strong></p>
                <p style='color:#7f1d1d;'>Por favor, contacta al administrador del sistema.</p>
                <hr style='margin:16px 0;border-color:#fecaca;'>
                <a href='../logout.php' style='display:inline-block;padding:10px 20px;background:#dc2626;color:white;text-decoration:none;border-radius:6px;'>🔓 Cerrar sesión</a>
              </div>");
        exit();
    }
    
    // El usuario existe pero no tiene id_num_tarjeta asociado o no hay docente
    $mensaje_error = "No se encontró un docente asociado a este usuario.<br>";
    $mensaje_error .= "<strong>Usuario:</strong> " . e($usuario['usuario']) . "<br>";
    $mensaje_error .= "<strong>ID de tarjeta asociado:</strong> " . (empty($usuario['id_num_tarjeta']) ? '<span style="color:#dc2626;">No asignado</span>' : e($usuario['id_num_tarjeta'])) . "<br>";
    
    if (!empty($usuario['id_num_tarjeta'])) {
        $sql_check_docente = "SELECT COUNT(*) FROM docentes WHERE id_num_tarjeta = ?";
        $stmt_doc = $pdo->prepare($sql_check_docente);
        $stmt_doc->execute([$usuario['id_num_tarjeta']]);
        $docente_exists = $stmt_doc->fetchColumn();
        
        if (!$docente_exists) {
            $mensaje_error .= "<strong>⚠️ Problema detectado:</strong> El ID de tarjeta <strong>" . e($usuario['id_num_tarjeta']) . "</strong> existe en la tabla usuarios pero NO existe en la tabla docentes.<br>";
            $mensaje_error .= "Esto indica una inconsistencia en los datos. Por favor, contacta al administrador para corregir esta relación.";
        }
    } else {
        $mensaje_error .= "<strong>⚠️ Problema detectado:</strong> El usuario no tiene un ID de tarjeta asignado en la tabla usuarios.<br>";
        $mensaje_error .= "Esto impide vincularlo con un docente. Por favor, contacta al administrador para asignar un ID de tarjeta válido.";
    }
    
    die("<div style='max-width:600px;margin:50px auto;padding:20px;border-radius:12px;background:#fef2f2;border-left:4px solid #dc2626;font-family:sans-serif;'>
            <h2 style='color:#991b1b;margin-bottom:16px;'><i class='fas fa-database'></i> Error de integridad de datos</h2>
            <p style='color:#7f1d1d;margin-bottom:12px;'>No se pudo cargar la información del docente debido a una inconsistencia en la base de datos.</p>
            <div style='background:#fff;padding:12px;border-radius:8px;margin:12px 0;font-family:monospace;font-size:13px;border:1px solid #fecaca;'>
                $mensaje_error
            </div>
            <hr style='margin:16px 0;border-color:#fecaca;'>
            <a href='../logout.php' style='display:inline-block;padding:10px 20px;background:#dc2626;color:white;text-decoration:none;border-radius:6px;'>
                <i class='fas fa-sign-out-alt'></i> Cerrar sesión
            </a>
          </div>");
    exit();
}

$estado_perfil = getEstadoPerfilDocente($docente['id_num_tarjeta'] ?? '', $pdo);

$upload_dir_abs = dirname(__DIR__) . '/uploads/perfiles/';
$upload_dir_url = '../uploads/perfiles/';
$foto_nombre = $_SESSION['foto_perfil_nombre'] ?? '';
$foto_url = '';
if ($foto_nombre && file_exists($upload_dir_abs . $foto_nombre)) {
    $foto_url = $upload_dir_url . $foto_nombre;
}

$filtro_estado = $_GET['estado'] ?? '';
$filtro_tipo   = $_GET['tipo'] ?? '';

$sql = "SELECT pc.*, c.descripcion, c.fecha_inicio, c.fecha_fin, 
               ecd.nombre as estado_nombre, ecd.id_estado_convocatoria_docente,
               t.nombre as tipo_convocatoria, t.id_tipo_convocatoria,
               ec.nombre as estatus_convocatoria
        FROM participacion_convocatoria pc
        LEFT JOIN convocatorias c ON pc.id_convocatoria = c.id_convocatoria
        LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
        LEFT JOIN tipos_convocatorias t ON c.id_tipo_convocatoria = t.id_tipo_convocatoria
        LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
        WHERE pc.id_num_tarjeta = ?";

$params = [$docente['id_num_tarjeta'] ?? ''];
$conditions = [];

if (!empty($filtro_estado)) {
    $conditions[] = "ecd.id_estado_convocatoria_docente = ?";
    $params[] = $filtro_estado;
}
if (!empty($filtro_tipo)) {
    $conditions[] = "t.id_tipo_convocatoria = ?";
    $params[] = $filtro_tipo;
}
if (!empty($conditions)) {
    $sql .= " AND " . implode(" AND ", $conditions);
}
$sql .= " ORDER BY pc.fecha_registro DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$postulaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sql_estados = "SELECT * FROM estado_convocatoria_docente ORDER BY nombre";
$estados = $pdo->query($sql_estados)->fetchAll(PDO::FETCH_ASSOC);

$sql_tipos = "SELECT * FROM tipos_convocatorias ORDER BY nombre";
$tipos = $pdo->query($sql_tipos)->fetchAll(PDO::FETCH_ASSOC);

$sql_stats = "SELECT COUNT(*) as total,
              SUM(CASE WHEN ecd.nombre = 'Aceptada' THEN 1 ELSE 0 END) as aceptadas,
              SUM(CASE WHEN ecd.nombre = 'Rechazada' THEN 1 ELSE 0 END) as rechazadas,
              SUM(CASE WHEN ecd.nombre IN ('En revisión', 'En apelación') THEN 1 ELSE 0 END) as pendientes
              FROM participacion_convocatoria pc
              LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
              WHERE pc.id_num_tarjeta = ?";
$stmt_stats = $pdo->prepare($sql_stats);
$stmt_stats->execute([$docente['id_num_tarjeta'] ?? '']);
$estadisticas = $stmt_stats->fetch(PDO::FETCH_ASSOC);

$total     = intval($estadisticas['total'] ?? 0);
$aceptadas = intval($estadisticas['aceptadas'] ?? 0);
$rechazadas= intval($estadisticas['rechazadas'] ?? 0);
$pendientes= intval($estadisticas['pendientes'] ?? 0);
$pct_acept = $total > 0 ? round(($aceptadas / $total) * 100) : 0;
$pct_rech  = $total > 0 ? round(($rechazadas / $total) * 100) : 0;
$pct_pend  = $total > 0 ? round(($pendientes / $total) * 100) : 0;

$user_info = [
    'usuario'         => $_SESSION['usuario'] ?? 'Docente',
    'nombre_completo' => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '') . ' ' . ($docente['ap_materno'] ?? '')),
    'nombre_corto'    => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '')),
    'area_academica'  => $docente['area_academica'] ?? 'Sin área',
    'id_num_tarjeta'  => $docente['id_num_tarjeta'] ?? '',
    'correo'          => $docente['correo'] ?? '',
    'telefono'        => $docente['telefono'] ?? '',
    'iniciales'       => strtoupper(substr($docente['nombre'] ?? 'D', 0, 1) . substr($docente['ap_paterno'] ?? 'O', 0, 1))
];
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Postulaciones — ProDep</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;1,9..40,300&family=Sora:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* ── TOKENS ──────────────────────────────────────────── */
    :root {
        --blue-950: #0c1a3a; --blue-900: #0f2452; --blue-800: #163380;
        --blue-700: #1d44b8; --blue-600: #2563eb; --blue-500: #3b82f6;
        --blue-400: #60a5fa; --blue-300: #93c5fd;
        --teal: #0ea5e9; --emerald: #10b981; --amber: #f59e0b;
        --violet: #7c3aed; --rose: #f43f5e;
        --bg-canvas:      #f0f4fc;
        --surface:        #ffffff;
        --surface-2:      #f8faff;
        --border:         rgba(37,99,235,0.12);
        --border-med:     rgba(37,99,235,0.22);
        --text-primary:   #0f172a;
        --text-body:      #334155;
        --text-muted:     #64748b;
        --text-faint:     #94a3b8;
        --sidebar-bg:     var(--blue-900);
        --sidebar-text:   rgba(255,255,255,0.75);
        --sidebar-active: rgba(255,255,255,0.12);
        --shadow-sm:      0 1px 4px rgba(15,36,92,.06), 0 4px 16px rgba(15,36,92,.06);
        --shadow-md:      0 2px 8px rgba(15,36,92,.08), 0 8px 32px rgba(15,36,92,.08);
        --shadow-card:    0 0 0 1px var(--border), var(--shadow-sm);
        --radius:         14px;
        --radius-sm:      8px;
    }
    [data-theme="dark"] {
        --bg-canvas:      #080f1f;
        --surface:        #111f3c;
        --surface-2:      #162347;
        --border:         rgba(96,165,250,0.12);
        --border-med:     rgba(96,165,250,0.22);
        --text-primary:   #e8f0fe;
        --text-body:      #b8cef0;
        --text-muted:     #7b9cc4;
        --text-faint:     #4a6fa5;
        --sidebar-bg:     #07101f;
        --sidebar-text:   rgba(255,255,255,0.65);
        --sidebar-active: rgba(96,165,250,0.14);
        --shadow-sm:      0 1px 4px rgba(0,0,0,.3), 0 4px 16px rgba(0,0,0,.25);
        --shadow-md:      0 2px 8px rgba(0,0,0,.35), 0 8px 32px rgba(0,0,0,.3);
        --shadow-card:    0 0 0 1px var(--border), var(--shadow-sm);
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
        content: ''; position: fixed; inset: 0;
        background-image: radial-gradient(circle, var(--border-med) 1px, transparent 1px);
        background-size: 28px 28px;
        pointer-events: none; z-index: 0; opacity: .5;
    }
    body::after {
        content: ''; position: fixed; inset: 0;
        background:
            radial-gradient(ellipse 60% 40% at 80% 0%, rgba(37,99,235,.07) 0%, transparent 60%),
            radial-gradient(ellipse 50% 50% at 0% 100%, rgba(14,165,233,.05) 0%, transparent 55%);
        pointer-events: none; z-index: 0;
    }
    .layout { display: flex; width: 100%; position: relative; z-index: 1; }

    /* ── SIDEBAR ─────────────────────────────────────────── */
    .sidebar {
        width: 280px; flex-shrink: 0;
        background: var(--sidebar-bg);
        min-height: 100vh; display: flex; flex-direction: column;
        position: sticky; top: 0; height: 100vh;
        overflow-y: auto; transition: background .3s;
    }
    .sidebar::-webkit-scrollbar { width: 4px; }
    .sidebar::-webkit-scrollbar-track { background: transparent; }
    .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.15); border-radius: 4px; }

    .sidebar-logo { padding: 28px 24px 20px; border-bottom: 1px solid rgba(255,255,255,.07); }
    .logo-mark { display: flex; align-items: center; gap: 12px; }
    .logo-icon {
        width: 38px; height: 38px; background: var(--blue-600);
        border-radius: 10px; display: flex; align-items: center; justify-content: center;
        font-size: 1.1rem; color: #fff; flex-shrink: 0;
        box-shadow: 0 4px 14px rgba(37,99,235,.45);
    }
    .logo-text { font-family: 'Sora',sans-serif; font-weight: 700; font-size: 1.1rem; color: #fff; letter-spacing: .03em; }
    .logo-sub { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: 1px; letter-spacing: .04em; text-transform: uppercase; }

    /* ── PROFILE CARD ─────────────────────────────────────── */
    .profile-card {
        margin: 20px 16px;
        background: rgba(255,255,255,.05);
        border-radius: var(--radius);
        padding: 20px 16px 16px;
        text-align: center;
        border: 1px solid rgba(255,255,255,.08);
        transition: transform .3s, box-shadow .3s;
    }
    .profile-card:hover { transform: translateY(-3px); box-shadow: 0 10px 25px rgba(0,0,0,.2); }

    .profile-avatar {
        width: 90px; height: 90px;
        margin: 0 auto 14px;
        border-radius: 50%;
        overflow: hidden;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 16px rgba(37,99,235,.35);
        transition: transform .3s, box-shadow .3s;
        cursor: pointer;
        position: relative;
    }
    .profile-avatar:hover { transform: scale(1.04); box-shadow: 0 8px 24px rgba(37,99,235,.45); }
    .profile-avatar img {
        width: 100%; height: 100%;
        object-fit: cover; object-position: center;
        border-radius: 50%;
    }
    .avatar-initials { font-size: 1.9rem; font-weight: 700; color: #fff; letter-spacing: .03em; }

    /* Overlay hover de ver foto */
    .avatar-overlay {
        position: absolute; inset: 0; border-radius: 50%;
        background: rgba(0,0,0,.5);
        display: flex; flex-direction: column; align-items: center; justify-content: center;
        gap: 3px; color: #fff; font-size: .6rem; font-weight: 600;
        letter-spacing: .04em; text-transform: uppercase;
        opacity: 0; transition: opacity .25s;
    }
    .avatar-overlay i { font-size: 1rem; }
    .profile-avatar:hover .avatar-overlay { opacity: 1; }

    .profile-name { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: #fff; margin-bottom: 4px; }
    .profile-area { font-size: .7rem; color: rgba(255,255,255,.55); margin-bottom: 10px; }
    .profile-badges { display: flex; flex-wrap: wrap; justify-content: center; gap: 5px; }
    .profile-badge {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 11px; border-radius: 20px; font-size: .68rem; font-weight: 600;
    }

    /* ── NAV ──────────────────────────────────────────────── */
    .sidebar-nav { flex: 1; padding: 8px 12px; display: flex; flex-direction: column; gap: 2px; }
    .nav-section-label {
        font-size: .65rem; font-weight: 600; letter-spacing: .1em;
        text-transform: uppercase; color: rgba(255,255,255,.25); padding: 10px 12px 6px;
    }
    .nav-item {
        display: flex; align-items: center; gap: 11px;
        padding: 10px 13px; border-radius: var(--radius-sm);
        color: var(--sidebar-text); text-decoration: none;
        font-size: .88rem; font-weight: 500;
        transition: background .18s, color .18s, transform .18s; position: relative;
    }
    .nav-item i { width: 20px; text-align: center; font-size: .9rem; opacity: .75; }
    .nav-item:hover, .nav-item.active { background: var(--sidebar-active); color: #fff; transform: translateX(4px); }
    .nav-item:hover i, .nav-item.active i { opacity: 1; }
    .nav-item.active::before {
        content: ''; position: absolute; left: 0; top: 25%; bottom: 25%;
        width: 3px; background: var(--blue-400); border-radius: 0 3px 3px 0;
    }
    .sidebar-footer { padding: 16px 12px; border-top: 1px solid rgba(255,255,255,.07); }
    .logout-btn {
        display: flex; align-items: center; gap: 10px; padding: 10px 13px;
        border-radius: var(--radius-sm); color: rgba(255,100,100,.7);
        text-decoration: none; font-size: .88rem; font-weight: 500;
        transition: background .18s, color .18s, transform .18s;
    }
    .logout-btn:hover { background: rgba(244,63,94,.1); color: #fca5a5; transform: translateX(4px); }

    /* ── MAIN ─────────────────────────────────────────────── */
    .main-content {
        flex: 1; min-width: 0;
        padding: 28px 32px 48px;
        display: flex; flex-direction: column; gap: 24px;
    }

    /* ── TOPBAR ───────────────────────────────────────────── */
    .topbar { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .topbar-title h1 {
        font-family: 'Sora',sans-serif; font-size: 1.5rem; font-weight: 700;
        color: var(--text-primary); letter-spacing: -.02em; line-height: 1.2;
    }
    .topbar-title p { font-size: .85rem; color: var(--text-muted); margin-top: 3px; }
    .topbar-actions { display: flex; align-items: center; gap: 10px; }
    .dark-toggle {
        width: 40px; height: 40px; border-radius: var(--radius-sm);
        background: var(--surface); border: 1px solid var(--border);
        color: var(--text-muted); cursor: pointer;
        display: flex; align-items: center; justify-content: center;
        font-size: .95rem; transition: all .2s; box-shadow: var(--shadow-sm);
    }
    .dark-toggle:hover { background: var(--blue-600); border-color: var(--blue-600); color: #fff; }
    .date-chip {
        display: flex; align-items: center; gap: 7px; padding: 8px 14px;
        background: var(--surface); border: 1px solid var(--border);
        border-radius: var(--radius-sm); font-size: .82rem; color: var(--text-muted); box-shadow: var(--shadow-sm);
    }
    .date-chip i { color: var(--blue-500); }

    /* ── STATS GRID ───────────────────────────────────────── */
    .stats-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 16px; }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 22px 20px 18px;
        border: 1px solid var(--border);
        transition: all .35s cubic-bezier(0.22,1,0.36,1);
        animation: fadeInUp .5s both;
        position: relative;
        overflow: hidden;
    }

    /* Decorative background circle */
    .stat-card::before {
        content: '';
        position: absolute;
        top: -18px; right: -18px;
        width: 85px; height: 85px;
        border-radius: 50%;
        opacity: .07;
        transition: opacity .35s, transform .35s;
    }
    .stat-card:nth-child(1)::before { background: var(--blue-500); }
    .stat-card:nth-child(2)::before { background: var(--emerald); }
    .stat-card:nth-child(3)::before { background: var(--rose); }
    .stat-card:nth-child(4)::before { background: var(--amber); }

    /* Top accent bar */
    .stat-card::after {
        content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 3px;
        transform: scaleX(0); transform-origin: left; transition: transform .3s;
    }
    .stat-card:nth-child(1)::after { background: linear-gradient(90deg, var(--blue-500), var(--blue-400)); }
    .stat-card:nth-child(2)::after { background: linear-gradient(90deg, var(--emerald), #34d399); }
    .stat-card:nth-child(3)::after { background: linear-gradient(90deg, var(--rose), #fb7185); }
    .stat-card:nth-child(4)::after { background: linear-gradient(90deg, var(--amber), #fbbf24); }

    .stat-card:hover { transform: translateY(-6px); box-shadow: var(--shadow-md); }
    .stat-card:hover::after { transform: scaleX(1); }
    .stat-card:hover::before { opacity: .14; transform: scale(1.2); }

    .stat-card:nth-child(1) { animation-delay: .05s; }
    .stat-card:nth-child(2) { animation-delay: .10s; }
    .stat-card:nth-child(3) { animation-delay: .15s; }
    .stat-card:nth-child(4) { animation-delay: .20s; }

    .stat-card-top {
        display: flex; align-items: flex-start; justify-content: space-between;
        margin-bottom: 14px;
    }
    .stat-icon {
        width: 44px; height: 44px; border-radius: var(--radius-sm);
        display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .stat-trend {
        display: inline-flex; align-items: center; gap: 3px;
        font-size: .67rem; font-weight: 700; padding: 3px 8px;
        border-radius: 20px; letter-spacing: .02em; white-space: nowrap;
    }
    .stat-trend.blue   { background: rgba(59,130,246,.1);  color: var(--blue-500); }
    .stat-trend.green  { background: rgba(16,185,129,.12); color: var(--emerald); }
    .stat-trend.red    { background: rgba(244,63,94,.1);   color: var(--rose); }
    .stat-trend.amber  { background: rgba(245,158,11,.1);  color: var(--amber); }

    .stat-number {
        font-family: 'Sora',sans-serif;
        font-size: 2rem; font-weight: 700;
        color: var(--text-primary); line-height: 1;
        margin-bottom: 3px; letter-spacing: -.02em;
    }
    .stat-label {
        font-size: .68rem; font-weight: 600; text-transform: uppercase;
        letter-spacing: .07em; color: var(--text-muted);
    }
    .stat-divider { height: 1px; background: var(--border); margin: 10px 0; }
    .stat-sublabel {
        font-size: .7rem; color: var(--text-faint);
        display: flex; align-items: center; gap: 5px;
    }
    .stat-sublabel i { font-size: .65rem; }
    .stat-mini-bar {
        height: 4px; background: var(--border-med);
        border-radius: 2px; margin-top: 10px; overflow: hidden;
    }
    .stat-mini-fill { height: 100%; border-radius: 2px; transition: width .7s ease; }

    /* ── CARD ─────────────────────────────────────────────── */
    .card {
        background: var(--surface); border-radius: var(--radius);
        border: 1px solid var(--border); box-shadow: var(--shadow-card);
        overflow: hidden; transition: all .3s ease;
        animation: fadeInUp .5s .1s both;
    }
    .card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
    .card-header {
        padding: 15px 20px; border-bottom: 1px solid var(--border);
        display: flex; align-items: center; justify-content: space-between;
        background: var(--surface-2); flex-wrap: wrap; gap: 10px;
    }
    .card-header-left { display: flex; align-items: center; gap: 10px; }
    .card-header-icon {
        width: 34px; height: 34px; border-radius: var(--radius-sm);
        background: rgba(37,99,235,.1); display: flex; align-items: center;
        justify-content: center; color: var(--blue-500); font-size: .88rem;
    }
    .card-title { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: var(--text-primary); }
    .card-subtitle { font-size: .72rem; color: var(--text-muted); margin-top: 1px; }
    .card-body { padding: 18px 20px; }

    /* ── FILTER FORM ──────────────────────────────────────── */
    .filter-form {
        display: grid; grid-template-columns: 1fr 1fr auto;
        gap: 16px; align-items: end;
    }
    .filter-group { display: flex; flex-direction: column; gap: 6px; }
    .filter-group label { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .07em; color: var(--text-muted); }
    .form-select {
        padding: 10px 12px; border: 1px solid var(--border); border-radius: var(--radius-sm);
        background: var(--surface); color: var(--text-body); font-size: .85rem;
        transition: all .2s; width: 100%; cursor: pointer;
    }
    .form-select:focus { outline: none; border-color: var(--blue-500); box-shadow: 0 0 0 3px rgba(59,130,246,.1); }
    .filter-actions { display: flex; gap: 10px; }

    /* ── BUTTONS ──────────────────────────────────────────── */
    .btn-primary-custom {
        background: var(--blue-500); border: none; padding: 10px 20px; border-radius: var(--radius-sm);
        font-size: .8rem; font-weight: 600; color: white; cursor: pointer; transition: all .2s;
        display: inline-flex; align-items: center; gap: 8px; text-decoration: none;
    }
    .btn-primary-custom:hover { background: var(--blue-600); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37,99,235,.3); color: #fff; }

    .btn-outline-custom {
        background: transparent; border: 1px solid var(--border); padding: 10px 20px;
        border-radius: var(--radius-sm); font-size: .8rem; font-weight: 500;
        color: var(--text-body); text-decoration: none; display: inline-flex;
        align-items: center; gap: 8px; transition: all .2s; cursor: pointer;
    }
    .btn-outline-custom:hover { background: var(--surface-2); border-color: var(--border-med); transform: translateY(-2px); }

    /* Botón pequeño discreto verde */
    .btn-sm-emerald {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 6px 14px; border-radius: 20px;
        background: rgba(16,185,129,.1);
        border: 1px solid rgba(16,185,129,.25);
        color: var(--emerald);
        font-size: .76rem; font-weight: 600;
        text-decoration: none; cursor: pointer;
        transition: all .22s;
        letter-spacing: .01em;
    }
    .btn-sm-emerald:hover {
        background: var(--emerald);
        border-color: var(--emerald);
        color: #fff;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(16,185,129,.28);
    }
    .btn-sm-emerald i { font-size: .72rem; }

    /* ── TABLE ────────────────────────────────────────────── */
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    thead th {
        padding: 12px 14px; font-size: .68rem; font-weight: 600;
        text-transform: uppercase; letter-spacing: .07em;
        color: var(--text-faint); border-bottom: 1px solid var(--border); text-align: left;
    }
    tbody td {
        padding: 12px 14px; font-size: .8rem; color: var(--text-body);
        border-bottom: 1px solid var(--border); vertical-align: middle;
    }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr { transition: background .15s; cursor: pointer; }
    tbody tr:hover { background: var(--surface-2); }

    /* ── BADGES ───────────────────────────────────────────── */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px; font-size: .68rem; font-weight: 600;
    }
    .badge-success   { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-warning   { background: rgba(245,158,11,.12); color: var(--amber);   border: 1px solid rgba(245,158,11,.2); }
    .badge-info      { background: rgba(14,165,233,.12); color: var(--teal);    border: 1px solid rgba(14,165,233,.2); }
    .badge-danger    { background: rgba(244,63,94,.12);  color: var(--rose);    border: 1px solid rgba(244,63,94,.2); }
    .badge-secondary { background: rgba(100,116,139,.12);color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-primary   { background: rgba(59,130,246,.12); color: var(--blue-500);border: 1px solid rgba(59,130,246,.2); }

    /* ── ACTION BTN inline table ──────────────────────────── */
    .btn-eye {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 5px 11px; border-radius: var(--radius-sm);
        background: rgba(14,165,233,.1); border: 1px solid rgba(14,165,233,.22);
        color: var(--teal); font-size: .74rem; font-weight: 600;
        cursor: pointer; transition: all .2s;
    }
    .btn-eye:hover { background: var(--teal); color: #fff; border-color: var(--teal); transform: translateY(-1px); }

    /* ── MODAL DETALLE POSTULACIÓN ────────────────────────── */
    .modal-overlay {
        position: fixed; top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center;
        z-index: 1000; animation: fadeIn 0.2s ease;
    }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    .modal-container {
        background: var(--surface); border-radius: var(--radius);
        width: 90%; max-width: 700px; max-height: 90vh; overflow-y: auto;
        box-shadow: var(--shadow-md); animation: modalIn 0.3s ease;
    }
    @keyframes modalIn { from { transform: scale(0.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    .modal-header {
        padding: 18px 24px; border-bottom: 1px solid var(--border);
        display: flex; justify-content: space-between; align-items: center;
    }
    .modal-header h3 { font-family: 'Sora',sans-serif; font-size: 1rem; color: var(--text-primary); }
    .modal-close {
        background: none; border: none; font-size: 1.2rem; cursor: pointer; color: var(--text-muted);
        width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
        transition: background .2s, color .2s;
    }
    .modal-close:hover { background: rgba(244,63,94,.1); color: var(--rose); }
    .modal-body { padding: 24px; }
    .modal-footer { padding: 16px 24px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px; }
    .info-grid-modal { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 20px; }

    /* ── PHOTO MODAL ──────────────────────────────────────── */
    .photo-modal-overlay {
        position: fixed; inset: 0; z-index: 2000;
        background: rgba(0,0,0,.78);
        display: flex; align-items: center; justify-content: center;
        opacity: 0; visibility: hidden;
        transition: opacity .3s, visibility .3s;
        backdrop-filter: blur(8px);
    }
    .photo-modal-overlay.open { opacity: 1; visibility: visible; }
    .photo-modal-box {
        position: relative; max-width: 400px; width: 90%;
        background: var(--surface); border-radius: 20px;
        overflow: hidden; box-shadow: 0 24px 80px rgba(0,0,0,.5);
        transform: scale(.88); transition: transform .3s cubic-bezier(0.22,1,0.36,1);
    }
    .photo-modal-overlay.open .photo-modal-box { transform: scale(1); }
    .photo-modal-header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 14px 18px; border-bottom: 1px solid var(--border);
    }
    .photo-modal-header span {
        font-family: 'Sora',sans-serif; font-size: .88rem; font-weight: 600; color: var(--text-primary);
    }
    .photo-modal-close {
        width: 32px; height: 32px; border-radius: 50%;
        background: var(--surface-2); border: 1px solid var(--border);
        color: var(--text-muted); cursor: pointer;
        display: flex; align-items: center; justify-content: center;
        font-size: .85rem; transition: all .2s;
    }
    .photo-modal-close:hover { background: rgba(244,63,94,.1); color: var(--rose); border-color: var(--rose); }
    .photo-modal-body {
        display: flex; flex-direction: column; align-items: center;
        padding: 28px 24px 20px; gap: 14px;
    }
    .photo-modal-img-wrap {
        width: 180px; height: 180px; border-radius: 50%;
        overflow: hidden; box-shadow: 0 8px 32px rgba(37,99,235,.25);
        border: 4px solid var(--blue-500);
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex; align-items: center; justify-content: center;
    }
    .photo-modal-img-wrap img { width: 100%; height: 100%; object-fit: cover; }
    .photo-modal-initials-lg { font-size: 3.5rem; font-weight: 700; color: #fff; }
    .photo-modal-name {
        font-family: 'Sora',sans-serif; font-size: .95rem; font-weight: 600;
        color: var(--text-primary); text-align: center;
    }
    .photo-modal-sub { font-size: .75rem; color: var(--text-muted); text-align: center; }
    .photo-modal-actions {
        display: flex; gap: 10px; justify-content: center;
        padding: 0 24px 20px; flex-wrap: wrap;
    }

    /* ── EMPTY STATE ──────────────────────────────────────── */
    .empty-state { text-align: center; padding: 48px 24px; color: var(--text-faint); }
    .empty-state i { font-size: 3rem; margin-bottom: 16px; opacity: .4; display: block; }
    .empty-state h4 { font-family: 'Sora',sans-serif; font-size: 1rem; color: var(--text-muted); margin-bottom: 6px; }
    .empty-state p { font-size: .82rem; margin-bottom: 16px; }

    /* ── FOOTER ───────────────────────────────────────────── */
    .page-footer {
        margin-top: auto; padding-top: 8px;
        display: flex; align-items: center; justify-content: space-between;
        font-size: .78rem; color: var(--text-faint);
    }
    .footer-dot { display: inline-block; width: 5px; height: 5px; border-radius: 50%; background: var(--emerald); margin-right: 6px; animation: blink 2s ease-in-out infinite; }

    /* ── ANIMATIONS ───────────────────────────────────────── */
    @keyframes fadeInUp { from { opacity:0; transform: translateY(24px); } to { opacity:1; transform: translateY(0); } }
    @keyframes blink    { 0%,100% { opacity:1; } 50% { opacity:.3; } }
    @keyframes spin     { to { transform: rotate(360deg); } }

    /* ── SPINNER ──────────────────────────────────────────── */
    .spinner {
        width: 40px; height: 40px;
        border: 3px solid var(--border-med); border-top-color: var(--blue-500);
        border-radius: 50%; animation: spin 0.8s linear infinite;
        margin: 0 auto 16px;
    }

    /* ── RESPONSIVE ───────────────────────────────────────── */
    @media (max-width: 1000px) { .stats-grid { grid-template-columns: repeat(2,1fr); } .filter-form { grid-template-columns: 1fr; } .filter-actions { justify-content: flex-start; } }
    @media (max-width: 900px)  { .sidebar { width: 240px; } .main-content { padding: 20px; } }
    @media (max-width: 768px)  {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .stats-grid { grid-template-columns: 1fr 1fr; }
        .topbar { flex-direction: column; align-items: flex-start; }
        .info-grid-modal { grid-template-columns: 1fr; }
    }
    </style>
</head>
<body>
<div class="layout">

    <!-- ═══════════════ SIDEBAR ═══════════════ -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <div class="logo-mark">
                <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
                <div>
                    <div class="logo-text">PRODEP</div>
                    <div class="logo-sub">Panel del Docente</div>
                </div>
            </div>
        </div>

        <div class="profile-card">
            <!-- Avatar — clic abre modal de foto -->
            <div class="profile-avatar" id="avatarContainer" onclick="openPhotoModal()" title="Ver foto de perfil">
                <?php if ($foto_url): ?>
                    <img src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <div class="avatar-initials"><?= e($user_info['iniciales']) ?></div>
                <?php endif; ?>
                <div class="avatar-overlay">
                    <i class="fas fa-eye"></i>
                    <span>Ver foto</span>
                </div>
            </div>
            <div class="profile-name"><?= e($user_info['nombre_corto']) ?></div>
            <div class="profile-area"><?= e($user_info['area_academica']) ?></div>
            <div class="profile-badges">
                <span class="profile-badge badge badge-<?= getEstadoPerfilColor($estado_perfil) ?>">
                    <i class="fas fa-flag"></i> <?= e($estado_perfil) ?>
                </span>
                <span class="profile-badge badge badge-success">
                    <i class="fas fa-check-circle"></i> Puede postular
                </span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Menú principal</div>
            <a href="index.php"             class="nav-item"><i class="fas fa-chart-pie"></i>  Dashboard</a>
            <a href="postular.php"          class="nav-item"><i class="fas fa-paper-plane"></i> Postularme</a>
            <a href="mis_postulaciones.php" class="nav-item active"><i class="fas fa-list-check"></i> Mis Postulaciones</a>
            <a href="mi_perfil.php"         class="nav-item"><i class="fas fa-user"></i>       Mi Perfil</a>
            <a href="convocatorias.php"     class="nav-item"><i class="fas fa-bullhorn"></i>   Convocatorias</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn"><i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <!-- ═══════════════ MAIN ═══════════════ -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Mis Postulaciones</h1>
                <p>Historial y estado de tus postulaciones</p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip"><i class="fas fa-calendar-days"></i> <?= date('d M Y') ?></div>
                <button class="dark-toggle" id="darkToggle"><i class="fas fa-moon" id="darkIcon"></i></button>
            </div>
        </div>

        <!-- ── Stats ── -->
        <div class="stats-grid">

            <!-- Total -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(59,130,246,.1);color:var(--blue-500);">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <span class="stat-trend blue"><i class="fas fa-layer-group"></i> Total</span>
                </div>
                <div class="stat-number"><?= $total ?></div>
                <div class="stat-label">Postulaciones</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $total > 0 ? 100 : 0 ?>%;background:var(--blue-500);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-history"></i> Historial completo
                </div>
            </div>

            <!-- Aceptadas -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(16,185,129,.1);color:var(--emerald);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <?php if ($pct_acept > 0): ?>
                    <span class="stat-trend green"><i class="fas fa-arrow-up"></i> <?= $pct_acept ?>%</span>
                    <?php else: ?>
                    <span class="stat-trend green"><i class="fas fa-minus"></i> 0%</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $aceptadas ?></div>
                <div class="stat-label">Aceptadas</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $pct_acept ?>%;background:var(--emerald);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-chart-pie"></i> <?= $pct_acept ?>% de éxito
                </div>
            </div>

            <!-- Rechazadas -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(244,63,94,.1);color:var(--rose);">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <?php if ($pct_rech > 0): ?>
                    <span class="stat-trend red"><i class="fas fa-arrow-down"></i> <?= $pct_rech ?>%</span>
                    <?php else: ?>
                    <span class="stat-trend red"><i class="fas fa-minus"></i> 0%</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $rechazadas ?></div>
                <div class="stat-label">Rechazadas</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $pct_rech ?>%;background:var(--rose);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-circle-xmark"></i> <?= $pct_rech ?>% del total
                </div>
            </div>

            <!-- Pendientes -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(245,158,11,.1);color:var(--amber);">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                    <?php if ($pendientes > 0): ?>
                    <span class="stat-trend amber"><i class="fas fa-spinner"></i> En curso</span>
                    <?php else: ?>
                    <span class="stat-trend amber"><i class="fas fa-check"></i> Al día</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $pendientes ?></div>
                <div class="stat-label">Pendientes</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $pct_pend ?>%;background:var(--amber);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-clock"></i> Esperando resolución
                </div>
            </div>

        </div>

        <!-- Filtros -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-filter"></i></div>
                    <div>
                        <div class="card-title">Filtrar Postulaciones</div>
                        <div class="card-subtitle">Busca por estado o tipo de convocatoria</div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <form method="GET" action="" class="filter-form">
                    <div class="filter-group">
                        <label><i class="fas fa-flag-checkered"></i> Estado de Postulación</label>
                        <select name="estado" class="form-select">
                            <option value="">Todos los estados</option>
                            <?php foreach ($estados as $estado): ?>
                            <option value="<?= $estado['id_estado_convocatoria_docente'] ?>"
                                <?= ($filtro_estado == $estado['id_estado_convocatoria_docente']) ? 'selected' : '' ?>>
                                <?= e($estado['nombre'] ?? '') ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-tag"></i> Tipo de Convocatoria</label>
                        <select name="tipo" class="form-select">
                            <option value="">Todos los tipos</option>
                            <?php foreach ($tipos as $tipo): ?>
                            <option value="<?= $tipo['id_tipo_convocatoria'] ?>"
                                <?= ($filtro_tipo == $tipo['id_tipo_convocatoria']) ? 'selected' : '' ?>>
                                <?= e($tipo['nombre'] ?? '') ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn-primary-custom"><i class="fas fa-search"></i> Filtrar</button>
                        <a href="mis_postulaciones.php" class="btn-outline-custom"><i class="fas fa-times"></i> Limpiar</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Lista de Postulaciones -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-list"></i></div>
                    <div>
                        <div class="card-title">Historial de Postulaciones</div>
                        <div class="card-subtitle"><?= count($postulaciones) ?> registro(s) encontrado(s)</div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <?php if (!empty($postulaciones)): ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Convocatoria</th>
                                <th>Tipo</th>
                                <th>Fecha Postulación</th>
                                <th>Estado Convocatoria</th>
                                <th>Estado Postulación</th>
                                <th style="text-align:center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($postulaciones as $postulacion):
                                $color_clase   = getColorEstadoPostulacion($postulacion['estado_nombre'] ?? '');
                                $estatus_color = getEstatusConvocatoriaColor($postulacion['estatus_convocatoria'] ?? '');
                            ?>
                            <tr onclick="window.location.href='ver_postulacion.php?id=<?= $postulacion['id_participacion'] ?>'">
                                <td>
                                    <strong><?= e(substr($postulacion['descripcion'] ?? '', 0, 50)) ?><?= strlen($postulacion['descripcion'] ?? '') > 50 ? '…' : '' ?></strong><br>
                                    <small style="color:var(--text-muted);">
                                        <i class="fas fa-calendar"></i>
                                        <?= date('d/m/Y', strtotime($postulacion['fecha_inicio'] ?? 'now')) ?> — <?= date('d/m/Y', strtotime($postulacion['fecha_fin'] ?? 'now')) ?>
                                    </small>
                                </td>
                                <td><span class="badge badge-secondary"><?= e($postulacion['tipo_convocatoria'] ?? 'General') ?></span></td>
                                <td>
                                    <?= date('d/m/Y', strtotime($postulacion['fecha_registro'] ?? 'now')) ?><br>
                                    <small style="color:var(--text-muted);"><?= date('H:i', strtotime($postulacion['fecha_registro'] ?? 'now')) ?></small>
                                </td>
                                <td><span class="badge <?= $estatus_color ?>"><?= e($postulacion['estatus_convocatoria'] ?? '') ?></span></td>
                                <td><span class="badge <?= $color_clase ?>"><?= e($postulacion['estado_nombre'] ?? 'Pendiente') ?></span></td>
                                <td style="text-align:center;">
                                    <button class="btn-eye" onclick="event.stopPropagation(); mostrarDetalle(<?= $postulacion['id_participacion'] ?>);">
                                        <i class="fas fa-eye"></i> Ver
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h4>No hay postulaciones registradas</h4>
                    <p>Aún no te has postulado a ninguna convocatoria.</p>
                    <a href="postular.php" class="btn-sm-emerald">
                        <i class="fas fa-paper-plane"></i> Ir a postularme
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span><span class="footer-dot"></span> ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?></span>
            <span>ID: <?= e($user_info['id_num_tarjeta']) ?> | Rol: Docente</span>
        </footer>

    </main>
</div>

<!-- ═══════════ MODAL FOTO DE PERFIL ═══════════ -->
<div class="photo-modal-overlay" id="photoModal" onclick="closePhotoModalOnOverlay(event)">
    <div class="photo-modal-box" id="photoModalBox">
        <div class="photo-modal-header">
            <span><i class="fas fa-user-circle" style="margin-right:7px;color:var(--blue-500);"></i>Foto de perfil</span>
            <button class="photo-modal-close" onclick="closePhotoModal()"><i class="fas fa-times"></i></button>
        </div>
        <div class="photo-modal-body">
            <div class="photo-modal-img-wrap">
                <?php if ($foto_url): ?>
                    <img src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <div class="photo-modal-initials-lg"><?= e($user_info['iniciales']) ?></div>
                <?php endif; ?>
            </div>
            <div class="photo-modal-name"><?= e($user_info['nombre_completo']) ?></div>
            <div class="photo-modal-sub"><?= e($user_info['area_academica']) ?></div>
        </div>
        <div class="photo-modal-actions">
            <a href="mi_perfil.php" class="btn-primary-custom" style="font-size:.78rem;padding:8px 14px;">
                <i class="fas fa-user-edit"></i> Editar perfil
            </a>
            <button class="btn-outline-custom" onclick="closePhotoModal();" style="font-size:.78rem;padding:8px 14px;">
                Cerrar
            </button>
        </div>
    </div>
</div>

<!-- ═══════════ MODAL DETALLE POSTULACIÓN ═══════════ -->
<div id="detalleModal" class="modal-overlay" style="display:none;">
    <div class="modal-container">
        <div class="modal-header">
            <h3><i class="fas fa-info-circle"></i> Detalle de Postulación</h3>
            <button class="modal-close" onclick="cerrarModal()">&times;</button>
        </div>
        <div class="modal-body" id="modalBody">
            <div style="text-align:center;padding:20px;">
                <div class="spinner"></div>
                <p>Cargando detalles…</p>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-outline-custom" onclick="cerrarModal()">Cerrar</button>
        </div>
    </div>
</div>

<script>
/* ── DARK MODE ── */
const html = document.documentElement;
const btn  = document.getElementById('darkToggle');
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
    if (theme === 'dark') { icon.classList.replace('fa-moon','fa-sun');  btn.title = 'Modo claro'; }
    else                  { icon.classList.replace('fa-sun','fa-moon');   btn.title = 'Modo oscuro'; }
}

/* ── PHOTO MODAL ── */
function openPhotoModal() {
    document.getElementById('photoModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closePhotoModal() {
    document.getElementById('photoModal').classList.remove('open');
    document.body.style.overflow = '';
}
function closePhotoModalOnOverlay(e) {
    if (e.target === document.getElementById('photoModal')) closePhotoModal();
}

/* ── MODAL DETALLE POSTULACIÓN ── */
const modal     = document.getElementById('detalleModal');
const modalBody = document.getElementById('modalBody');

function mostrarDetalle(id) {
    modal.style.display = 'flex';
    modalBody.innerHTML = '<div style="text-align:center;padding:20px;"><div class="spinner"></div><p>Cargando detalles…</p></div>';

    fetch(`ajax_postulacion.php?id=${id}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                modalBody.innerHTML = `
                    <div class="info-grid-modal">
                        <div><strong>Convocatoria:</strong><br>${escapeHtml(data.descripcion)}</div>
                        <div><strong>Tipo:</strong><br><span class="badge badge-secondary">${escapeHtml(data.tipo_convocatoria)}</span></div>
                        <div><strong>Fecha postulación:</strong><br>${data.fecha_registro}</div>
                        <div><strong>Estado:</strong><br><span class="badge ${getBadgeClass(data.estado_postulacion)}">${escapeHtml(data.estado_postulacion)}</span></div>
                        <div><strong>Estado convocatoria:</strong><br><span class="badge ${getEstatusClass(data.estatus_convocatoria)}">${escapeHtml(data.estatus_convocatoria)}</span></div>
                        <div><strong>Fechas:</strong><br>${data.fecha_inicio} — ${data.fecha_fin}</div>
                    </div>`;
            } else {
                modalBody.innerHTML = `<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p>${escapeHtml(data.message)}</p></div>`;
            }
        })
        .catch(() => {
            modalBody.innerHTML = `<div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Error al cargar los detalles.</p></div>`;
        });
}

function cerrarModal() { modal.style.display = 'none'; }

function escapeHtml(text) {
    if (!text) return '';
    return text.replace(/[&<>]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[m]));
}
function getBadgeClass(e) {
    e = e.toLowerCase();
    if (e.includes('acept'))   return 'badge-success';
    if (e.includes('rechaz'))  return 'badge-danger';
    if (e.includes('revisión') || e.includes('revision')) return 'badge-warning';
    if (e.includes('apel'))    return 'badge-info';
    return 'badge-secondary';
}
function getEstatusClass(e) {
    e = e.toLowerCase();
    if (e === 'activa')     return 'badge-success';
    if (e === 'cerrada')    return 'badge-secondary';
    if (e === 'finalizada') return 'badge-info';
    if (e === 'cancelada')  return 'badge-danger';
    return 'badge-secondary';
}

/* Cerrar con Escape o clic fuera */
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        cerrarModal();
        closePhotoModal();
    }
});
modal.addEventListener('click', e => { if (e.target === modal) cerrarModal(); });

/* Animar mini barras al cargar */
window.addEventListener('load', () => {
    document.querySelectorAll('.stat-mini-fill').forEach(bar => {
        const w = bar.style.width;
        bar.style.width = '0';
        setTimeout(() => bar.style.width = w, 300);
    });
});
</script>
</body>
</html>
