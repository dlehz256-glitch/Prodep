<?php
// docente/convocatorias.php - Convocatorias (Light Tech / Minimalist)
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

function getConvocatoriasActivas($pdo, $id_num_tarjeta) {
    $sql = "SELECT c.*, tc.nombre as tipo_convocatoria, ec.nombre as estatus,
            (SELECT COUNT(*) FROM participacion_convocatoria 
             WHERE id_convocatoria = c.id_convocatoria AND id_num_tarjeta = ?) as ya_postulado
            FROM convocatorias c
            LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
            LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
            WHERE c.id_estatus_convocatoria IN (201, 204)
            ORDER BY c.id_estatus_convocatoria DESC, c.fecha_inicio ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    return $stmt->fetchAll();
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

function getDiasColor($dias) {
    if ($dias <= 3) return 'danger';
    if ($dias <= 7) return 'warning';
    return 'success';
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
$convocatorias = getConvocatoriasActivas($pdo, $docente['id_num_tarjeta'] ?? '');

$upload_dir_abs = dirname(__DIR__) . '/uploads/perfiles/';
$upload_dir_url = '../uploads/perfiles/';
$foto_nombre = $_SESSION['foto_perfil_nombre'] ?? '';
$foto_url = '';
if ($foto_nombre && file_exists($upload_dir_abs . $foto_nombre)) {
    $foto_url = $upload_dir_url . $foto_nombre;
}

$activas    = array_filter($convocatorias, fn($c) => $c['id_estatus_convocatoria'] == 201);
$publicadas = array_filter($convocatorias, fn($c) => $c['id_estatus_convocatoria'] == 204);
$total      = count($convocatorias);
$n_activas  = count($activas);
$n_pub      = count($publicadas);

$pct_activas = $total > 0 ? round(($n_activas / $total) * 100) : 0;
$pct_pub     = $total > 0 ? round(($n_pub    / $total) * 100) : 0;

$user_info = [
    'usuario'         => $_SESSION['usuario'] ?? 'Docente',
    'nombre_completo' => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '') . ' ' . ($docente['ap_materno'] ?? '')),
    'nombre_corto'    => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '')),
    'area_academica'  => $docente['area_academica'] ?? 'Sin área',
    'id_num_tarjeta'  => $docente['id_num_tarjeta'] ?? '',
    'iniciales'       => strtoupper(substr($docente['nombre'] ?? 'D', 0, 1) . substr($docente['ap_paterno'] ?? 'O', 0, 1))
];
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
        --blue-950: #0c1a3a; --blue-900: #0f2452; --blue-800: #163380;
        --blue-700: #1d44b8; --blue-600: #2563eb; --blue-500: #3b82f6;
        --blue-400: #60a5fa; --blue-300: #93c5fd;
        --teal: #0ea5e9; --emerald: #10b981; --amber: #f59e0b;
        --violet: #7c3aed; --rose: #f43f5e;
        --bg-canvas:     #f0f4fc;
        --surface:       #ffffff;
        --surface-2:     #f8faff;
        --border:        rgba(37,99,235,0.12);
        --border-med:    rgba(37,99,235,0.22);
        --text-primary:  #0f172a;
        --text-body:     #334155;
        --text-muted:    #64748b;
        --text-faint:    #94a3b8;
        --sidebar-bg:    var(--blue-900);
        --sidebar-text:  rgba(255,255,255,0.75);
        --sidebar-active:rgba(255,255,255,0.12);
        --shadow-sm:     0 1px 4px rgba(15,36,92,.06), 0 4px 16px rgba(15,36,92,.06);
        --shadow-md:     0 2px 8px rgba(15,36,92,.08), 0 8px 32px rgba(15,36,92,.08);
        --shadow-card:   0 0 0 1px var(--border), var(--shadow-sm);
        --radius:        14px;
        --radius-sm:     8px;
    }
    [data-theme="dark"] {
        --bg-canvas:     #080f1f;
        --surface:       #111f3c;
        --surface-2:     #162347;
        --border:        rgba(96,165,250,0.12);
        --border-med:    rgba(96,165,250,0.22);
        --text-primary:  #e8f0fe;
        --text-body:     #b8cef0;
        --text-muted:    #7b9cc4;
        --text-faint:    #4a6fa5;
        --sidebar-bg:    #07101f;
        --sidebar-text:  rgba(255,255,255,0.65);
        --sidebar-active:rgba(96,165,250,0.14);
        --shadow-sm:     0 1px 4px rgba(0,0,0,.3), 0 4px 16px rgba(0,0,0,.25);
        --shadow-md:     0 2px 8px rgba(0,0,0,.35), 0 8px 32px rgba(0,0,0,.3);
        --shadow-card:   0 0 0 1px var(--border), var(--shadow-sm);
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'DM Sans', sans-serif;
        background: var(--bg-canvas);
        color: var(--text-body);
        min-height: 100vh; display: flex;
        transition: background .3s, color .3s; line-height: 1.6;
    }
    body::before {
        content: ''; position: fixed; inset: 0;
        background-image: radial-gradient(circle, var(--border-med) 1px, transparent 1px);
        background-size: 28px 28px; pointer-events: none; z-index: 0; opacity: .5;
    }
    body::after {
        content: ''; position: fixed; inset: 0;
        background:
            radial-gradient(ellipse 60% 40% at 80% 0%, rgba(37,99,235,.07) 0%, transparent 60%),
            radial-gradient(ellipse 50% 50% at 0% 100%, rgba(14,165,233,.05) 0%, transparent 55%);
        pointer-events: none; z-index: 0;
    }
    .layout { display: flex; width: 100%; position: relative; z-index: 1; }

    /* ── SIDEBAR ──────────────────────────────────────────── */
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
    .logo-sub  { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: 1px; letter-spacing: .04em; text-transform: uppercase; }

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
        border-radius: 50%; overflow: hidden;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 16px rgba(37,99,235,.35);
        transition: transform .3s, box-shadow .3s;
        cursor: pointer; position: relative;
    }
    .profile-avatar:hover { transform: scale(1.04); box-shadow: 0 8px 24px rgba(37,99,235,.45); }
    .profile-avatar img { width: 100%; height: 100%; object-fit: cover; object-position: center; border-radius: 50%; }
    .avatar-initials { font-size: 1.9rem; font-weight: 700; color: #fff; letter-spacing: .03em; }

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

    .profile-name   { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: #fff; margin-bottom: 4px; }
    .profile-area   { font-size: .7rem; color: rgba(255,255,255,.55); margin-bottom: 10px; }
    .profile-badges { display: flex; flex-wrap: wrap; justify-content: center; gap: 5px; }
    .profile-badge  { display: inline-flex; align-items: center; gap: 5px; padding: 4px 11px; border-radius: 20px; font-size: .68rem; font-weight: 600; }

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
    .main-content { flex: 1; min-width: 0; padding: 28px 32px 48px; display: flex; flex-direction: column; gap: 24px; }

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
    .stats-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 16px; }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 22px 20px 18px;
        border: 1px solid var(--border);
        transition: all .35s cubic-bezier(0.22,1,0.36,1);
        animation: fadeInUp .5s both;
        position: relative; overflow: hidden;
    }

    /* Decorative circle */
    .stat-card::before {
        content: '';
        position: absolute; top: -18px; right: -18px;
        width: 88px; height: 88px; border-radius: 50%;
        opacity: .07; transition: opacity .35s, transform .35s;
    }
    .stat-card:nth-child(1)::before { background: var(--emerald); }
    .stat-card:nth-child(2)::before { background: var(--teal); }
    .stat-card:nth-child(3)::before { background: var(--blue-500); }

    /* Top accent bar */
    .stat-card::after {
        content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 3px;
        transform: scaleX(0); transform-origin: left; transition: transform .3s;
    }
    .stat-card:nth-child(1)::after { background: linear-gradient(90deg, var(--emerald), #34d399); }
    .stat-card:nth-child(2)::after { background: linear-gradient(90deg, var(--teal), #38bdf8); }
    .stat-card:nth-child(3)::after { background: linear-gradient(90deg, var(--blue-500), var(--blue-400)); }

    .stat-card:hover { transform: translateY(-6px); box-shadow: var(--shadow-md); }
    .stat-card:hover::after { transform: scaleX(1); }
    .stat-card:hover::before { opacity: .14; transform: scale(1.2); }

    .stat-card:nth-child(1) { animation-delay: .05s; }
    .stat-card:nth-child(2) { animation-delay: .10s; }
    .stat-card:nth-child(3) { animation-delay: .15s; }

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
    .stat-trend.green { background: rgba(16,185,129,.12); color: var(--emerald); }
    .stat-trend.teal  { background: rgba(14,165,233,.12); color: var(--teal); }
    .stat-trend.blue  { background: rgba(59,130,246,.12); color: var(--blue-500); }
    .stat-trend.flat  { background: rgba(100,116,139,.1); color: var(--text-muted); }

    .stat-number {
        font-family: 'Sora',sans-serif; font-size: 2rem; font-weight: 700;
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

    /* ── CONV CARDS GRID ──────────────────────────────────── */
    .convocatorias-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
        gap: 24px;
    }
    .conv-card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        overflow: hidden;
        transition: all .3s ease;
        animation: fadeInUp .5s both;
    }
    .conv-card:hover { transform: translateY(-6px); box-shadow: var(--shadow-md); }

    .conv-card-header {
        padding: 14px 18px;
        background: linear-gradient(135deg, var(--blue-700), var(--blue-600));
        color: white;
    }
    .conv-card-header .badge {
        background: rgba(255,255,255,.2); color: white; border: none;
    }
    .conv-card-body { padding: 18px; }
    .conv-card-body h6 {
        font-size: .9rem; font-weight: 600;
        color: var(--text-primary); margin-bottom: 12px; line-height: 1.4;
    }
    .conv-meta {
        font-size: .75rem; color: var(--text-muted);
        margin-bottom: 10px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    }
    .conv-meta i { width: 14px; color: var(--blue-400); }
    .conv-actions {
        display: flex; justify-content: space-between; align-items: center;
        margin-top: 16px; gap: 10px;
    }

    /* ── BUTTONS ──────────────────────────────────────────── */
    .btn-primary-custom {
        background: var(--blue-500); border: none; padding: 8px 16px;
        border-radius: var(--radius-sm); font-size: .75rem; font-weight: 600;
        color: white; cursor: pointer; transition: all .2s;
        display: inline-flex; align-items: center; gap: 6px; text-decoration: none;
    }
    .btn-primary-custom:hover { background: var(--blue-600); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37,99,235,.3); color: #fff; }

    .btn-success-custom {
        background: var(--emerald); border: none; padding: 8px 16px;
        border-radius: var(--radius-sm); font-size: .75rem; font-weight: 600;
        color: white; cursor: pointer; transition: all .2s;
        display: inline-flex; align-items: center; gap: 6px; text-decoration: none;
    }
    .btn-success-custom:hover { background: #0d9488; transform: translateY(-2px); color: #fff; }

    .btn-outline-custom {
        background: transparent; border: 1px solid var(--border); padding: 8px 16px;
        border-radius: var(--radius-sm); font-size: .75rem; font-weight: 500;
        color: var(--text-body); text-decoration: none;
        display: inline-flex; align-items: center; gap: 6px; transition: all .2s;
    }
    .btn-outline-custom:hover { background: var(--surface-2); border-color: var(--border-med); transform: translateY(-2px); }

    /* ── BADGES ───────────────────────────────────────────── */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px; font-size: .68rem; font-weight: 600;
    }
    .badge-success   { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-info      { background: rgba(14,165,233,.12); color: var(--teal);    border: 1px solid rgba(14,165,233,.2); }
    .badge-secondary { background: rgba(100,116,139,.12);color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-warning   { background: rgba(245,158,11,.12); color: var(--amber);   border: 1px solid rgba(245,158,11,.2); }
    .badge-danger    { background: rgba(244,63,94,.12);  color: var(--rose);    border: 1px solid rgba(244,63,94,.2); }

    /* ── EMPTY STATE ──────────────────────────────────────── */
    .empty-state { text-align: center; padding: 60px 24px; color: var(--text-faint); }
    .empty-state i { font-size: 3.5rem; margin-bottom: 20px; opacity: .4; display: block; }
    .empty-state h3 { font-size: 1.1rem; margin-bottom: 8px; font-weight: 600; color: var(--text-muted); }
    .empty-state p  { font-size: .84rem; }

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
        padding: 28px 24px 20px; gap: 12px;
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
    .photo-modal-name { font-family: 'Sora',sans-serif; font-size: .95rem; font-weight: 600; color: var(--text-primary); text-align: center; }
    .photo-modal-sub  { font-size: .75rem; color: var(--text-muted); text-align: center; }
    .photo-modal-actions {
        display: flex; gap: 10px; justify-content: center;
        padding: 0 24px 20px; flex-wrap: wrap;
    }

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

    /* ── RESPONSIVE ───────────────────────────────────────── */
    @media (max-width: 900px)  { .sidebar { width: 240px; } .main-content { padding: 20px; } .stats-grid { grid-template-columns: 1fr 1fr; } }
    @media (max-width: 768px)  {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .stats-grid { grid-template-columns: 1fr; }
        .convocatorias-grid { grid-template-columns: 1fr; }
        .topbar { flex-direction: column; align-items: flex-start; }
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
            <!-- Avatar — clic abre modal, NO redirige al perfil -->
            <div class="profile-avatar" onclick="openPhotoModal()" title="Ver foto de perfil">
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
            <a href="mis_postulaciones.php" class="nav-item"><i class="fas fa-list-check"></i> Mis Postulaciones</a>
            <a href="mi_perfil.php"         class="nav-item"><i class="fas fa-user"></i>       Mi Perfil</a>
            <a href="convocatorias.php"     class="nav-item active"><i class="fas fa-bullhorn"></i> Convocatorias</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn"><i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <!-- ═══════════════ MAIN ═══════════════ -->
    <main class="main-content">

        <!-- Topbar — sin botón "Volver" -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Convocatorias</h1>
                <p>Explora todas las convocatorias disponibles</p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip"><i class="fas fa-calendar-days"></i> <?= date('d M Y') ?></div>
                <button class="dark-toggle" id="darkToggle"><i class="fas fa-moon" id="darkIcon"></i></button>
            </div>
        </div>

        <!-- ── Stats ── -->
        <div class="stats-grid">

            <!-- Convocatorias Activas -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(16,185,129,.1);color:var(--emerald);">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <?php if ($n_activas > 0): ?>
                    <span class="stat-trend green"><i class="fas fa-circle" style="font-size:.4rem;"></i> En curso</span>
                    <?php else: ?>
                    <span class="stat-trend flat"><i class="fas fa-minus"></i> Ninguna</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $n_activas ?></div>
                <div class="stat-label">Convocatorias Activas</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $pct_activas ?>%;background:var(--emerald);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-paper-plane"></i>
                    <?= $pct_activas ?>% del total disponible
                </div>
            </div>

            <!-- Convocatorias Publicadas -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(14,165,233,.1);color:var(--teal);">
                        <i class="fas fa-clock"></i>
                    </div>
                    <?php if ($n_pub > 0): ?>
                    <span class="stat-trend teal"><i class="fas fa-hourglass-half"></i> Próximas</span>
                    <?php else: ?>
                    <span class="stat-trend flat"><i class="fas fa-minus"></i> Ninguna</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $n_pub ?></div>
                <div class="stat-label">Convocatorias Publicadas</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $pct_pub ?>%;background:var(--teal);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-bell"></i>
                    Próximamente disponibles
                </div>
            </div>

            <!-- Total Convocatorias -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(59,130,246,.1);color:var(--blue-500);">
                        <i class="fas fa-bullhorn"></i>
                    </div>
                    <span class="stat-trend blue"><i class="fas fa-layer-group"></i> General</span>
                </div>
                <div class="stat-number"><?= $total ?></div>
                <div class="stat-label">Total Convocatorias</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $total > 0 ? 100 : 0 ?>%;background:var(--blue-500);"></div>
                </div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-calendar-alt"></i>
                    <?= $n_activas ?> activa<?= $n_activas !== 1 ? 's' : '' ?> + <?= $n_pub ?> publicada<?= $n_pub !== 1 ? 's' : '' ?>
                </div>
            </div>

        </div>

        <!-- Lista de Convocatorias -->
        <?php if (!empty($convocatorias)): ?>
        <div class="convocatorias-grid">
            <?php foreach ($convocatorias as $conv):
                $es_activa    = ($conv['id_estatus_convocatoria'] == 201);
                $es_publicada = ($conv['id_estatus_convocatoria'] == 204);
                $ya_postulado = isset($conv['ya_postulado']) && $conv['ya_postulado'] > 0;
                $dias_restantes = floor((strtotime($conv['fecha_fin']) - time()) / 86400);
                $dias_color = getDiasColor($dias_restantes);
            ?>
            <div class="conv-card">
                <div class="conv-card-header">
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <span class="badge"><?= e($conv['tipo_convocatoria'] ?? 'General') ?></span>
                        <span class="badge <?= $es_activa ? 'badge-success' : 'badge-info' ?>">
                            <?= e($conv['estatus'] ?? ($es_activa ? 'Activa' : 'Publicada')) ?>
                        </span>
                    </div>
                </div>
                <div class="conv-card-body">
                    <h6><?= e(substr($conv['descripcion'] ?? '', 0, 80)) ?><?= strlen($conv['descripcion'] ?? '') > 80 ? '…' : '' ?></h6>
                    <div class="conv-meta">
                        <i class="fas fa-calendar"></i>
                        <span><?= date('d/m/Y', strtotime($conv['fecha_inicio'])) ?> — <?= date('d/m/Y', strtotime($conv['fecha_fin'])) ?></span>
                    </div>
                    <div class="conv-meta">
                        <i class="fas fa-clock" style="color:var(--<?= $dias_color ?>);"></i>
                        <span style="color:var(--<?= $dias_color ?>);">
                            <?= $dias_restantes > 0 ? "$dias_restantes días restantes" : "Último día" ?>
                        </span>
                    </div>
                    <div class="conv-actions">
                        <?php if ($ya_postulado): ?>
                            <span class="badge badge-secondary"><i class="fas fa-check"></i> Ya postulado</span>
                        <?php elseif ($es_activa): ?>
                            <a href="postular.php?id=<?= $conv['id_convocatoria'] ?>" class="btn-success-custom">
                                <i class="fas fa-paper-plane"></i> Postularme
                            </a>
                        <?php elseif ($es_publicada): ?>
                            <span class="badge badge-info"><i class="fas fa-clock"></i> Próximamente</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">No disponible</span>
                        <?php endif; ?>
                        <a href="postular.php?id=<?= $conv['id_convocatoria'] ?>" class="btn-outline-custom">
                            <i class="fas fa-eye"></i> Ver
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div style="background:var(--surface);border-radius:var(--radius);border:1px solid var(--border);">
            <div class="empty-state">
                <i class="fas fa-bullhorn"></i>
                <h3>No hay convocatorias disponibles</h3>
                <p>Actualmente no hay convocatorias publicadas ni activas.</p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Footer -->
        <footer class="page-footer">
            <span><span class="footer-dot"></span> ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?></span>
            <span>ID: <?= e($user_info['id_num_tarjeta']) ?> | Rol: Docente</span>
        </footer>

    </main>
</div>

<!-- ═══════════ MODAL FOTO DE PERFIL ═══════════ -->
<div class="photo-modal-overlay" id="photoModal" onclick="closePhotoModalOnOverlay(event)">
    <div class="photo-modal-box">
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
function applyTheme(t) {
    html.setAttribute('data-theme', t);
    if (t === 'dark') { icon.classList.replace('fa-moon','fa-sun');  btn.title = 'Modo claro'; }
    else              { icon.classList.replace('fa-sun','fa-moon');   btn.title = 'Modo oscuro'; }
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
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closePhotoModal();
});

/* ── ANIMAR MINI BARRAS ── */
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
