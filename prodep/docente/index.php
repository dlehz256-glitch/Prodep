<?php
// docente/index.php - DASHBOARD DEL DOCENTE (Light Tech / Minimalist)
session_start();

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php");
    exit();
}
if ($_SESSION['id_rol'] != 2) {
    header("Location: ../index.php");
    exit();
}

$config = [
    'host'     => 'localhost',
    'dbname'   => 'prodep_bd',
    'charset'  => 'utf8mb4',
    'username' => 'root',
    'password' => ''
];

try {
    $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false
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

function puedePostularse($id_num_tarjeta, $id_convocatoria, $pdo) {
    $sql  = "SELECT COUNT(*) FROM participacion_convocatoria WHERE id_num_tarjeta = ? AND id_convocatoria = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta, $id_convocatoria]);
    if ($stmt->fetchColumn() > 0)
        return ['puede_postular' => false, 'razon' => 'Ya te has postulado a esta convocatoria'];
    return ['puede_postular' => true, 'razon' => ''];
}

function getColorEstadoPostulacion($estado) {
    $e = strtolower($estado ?? '');
    if (strpos($e, 'acept') !== false) return 'badge-success';
    if (strpos($e, 'rechaz') !== false) return 'badge-danger';
    if (strpos($e, 'revisión') !== false || strpos($e, 'revision') !== false) return 'badge-warning';
    if (strpos($e, 'apel') !== false) return 'badge-info';
    return 'badge-secondary';
}

function getConvocatoriasActivasDocente($pdo, $id_num_tarjeta) {
    $sql = "SELECT c.*, tc.nombre as tipo_convocatoria, ec.nombre as estatus,
            (SELECT COUNT(*) FROM participacion_convocatoria 
             WHERE id_convocatoria = c.id_convocatoria AND id_num_tarjeta = ?) as ya_postulado
            FROM convocatorias c
            LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
            LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
            WHERE c.id_estatus_convocatoria IN (201, 204)
            ORDER BY c.fecha_inicio ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    return $stmt->fetchAll();
}

function getEstadoPerfilColor($estado) {
    $e = strtolower($estado ?? '');
    if (strpos($e, 'vigente') !== false) return 'success';
    if (strpos($e, 'evalu') !== false)   return 'warning';
    if (strpos($e, 'pendiente') !== false) return 'info';
    if (strpos($e, 'rechaz') !== false)  return 'danger';
    if (strpos($e, 'no vigente') !== false) return 'secondary';
    return 'secondary';
}

// ============================================================
// 🔧 CONSULTA CORREGIDA: Obtener docente a través del usuario
// ============================================================
// Antes: La tabla docentes tenía id_usuario
// Ahora: La tabla usuarios tiene id_num_tarjeta como FK hacia docentes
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
    
    // Construir mensaje de error detallado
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

$upload_dir_abs = dirname(__DIR__) . '/uploads/perfiles/';
$upload_dir_url = '../uploads/perfiles/';

if (!is_dir($upload_dir_abs)) {
    mkdir($upload_dir_abs, 0777, true);
}

$mensaje_foto      = '';
$mensaje_foto_tipo = '';

// Manejar eliminación de foto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_foto'])) {
    $foto_a_borrar = $_SESSION['foto_perfil_nombre'] ?? '';
    if ($foto_a_borrar && file_exists($upload_dir_abs . $foto_a_borrar)) {
        @unlink($upload_dir_abs . $foto_a_borrar);
    }
    unset($_SESSION['foto_perfil_nombre']);
    $mensaje_foto      = "Foto de perfil eliminada correctamente.";
    $mensaje_foto_tipo = 'success';
}

// Manejar subida de foto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['foto_perfil']) && $_FILES['foto_perfil']['error'] === UPLOAD_ERR_OK) {
    $archivo    = $_FILES['foto_perfil'];
    $extension  = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    $permitidos = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    if (!in_array($extension, $permitidos)) {
        $mensaje_foto      = "Formato no válido. Usa JPG, PNG, GIF o WEBP.";
        $mensaje_foto_tipo = 'danger';
    } elseif ($archivo['size'] > 5 * 1024 * 1024) {
        $mensaje_foto      = "La imagen no puede superar 5 MB.";
        $mensaje_foto_tipo = 'danger';
    } else {
        $foto_anterior = $_SESSION['foto_perfil_nombre'] ?? '';
        if ($foto_anterior && file_exists($upload_dir_abs . $foto_anterior)) {
            @unlink($upload_dir_abs . $foto_anterior);
        }
        $nombre_archivo = 'docente_' . preg_replace('/[^a-z0-9]/i', '', $docente['id_num_tarjeta']) . '_' . time() . '.' . $extension;
        $ruta_destino   = $upload_dir_abs . $nombre_archivo;
        if (move_uploaded_file($archivo['tmp_name'], $ruta_destino)) {
            $_SESSION['foto_perfil_nombre'] = $nombre_archivo;
            $mensaje_foto      = "Foto de perfil actualizada correctamente.";
            $mensaje_foto_tipo = 'success';
        } else {
            $mensaje_foto      = "Error al mover el archivo. Verifica permisos de la carpeta uploads/.";
            $mensaje_foto_tipo = 'danger';
        }
    }
}

$foto_nombre = $_SESSION['foto_perfil_nombre'] ?? '';
if ($foto_nombre && file_exists($upload_dir_abs . $foto_nombre)) {
    $foto_url = $upload_dir_url . $foto_nombre;
} else {
    $foto_url = '';
}

$estado_perfil = getEstadoPerfilDocente($docente['id_num_tarjeta'] ?? '', $pdo);
$convocatorias = getConvocatoriasActivasDocente($pdo, $docente['id_num_tarjeta'] ?? '');

$convocatorias_activas    = array_filter($convocatorias, fn($c) => $c['estatus'] === 'Activa'    || $c['id_estatus_convocatoria'] == 201);
$convocatorias_publicadas = array_filter($convocatorias, fn($c) => $c['estatus'] === 'Publicada' || $c['id_estatus_convocatoria'] == 204);

$sql_postulaciones = "SELECT COUNT(*) as total, 
                      SUM(CASE WHEN ecd.nombre = 'Aceptada' THEN 1 ELSE 0 END) as aceptadas,
                      SUM(CASE WHEN ecd.nombre = 'Rechazada' THEN 1 ELSE 0 END) as rechazadas,
                      SUM(CASE WHEN ecd.nombre IN ('En revisión', 'En apelación') THEN 1 ELSE 0 END) as pendientes
                      FROM participacion_convocatoria pc
                      LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
                      WHERE pc.id_num_tarjeta = ?";
$stmt_post = $pdo->prepare($sql_postulaciones);
$stmt_post->execute([$docente['id_num_tarjeta'] ?? '']);
$postulaciones = $stmt_post->fetch(PDO::FETCH_ASSOC);

$sql_ultimas = "SELECT pc.*, c.descripcion, ecd.nombre as estado_nombre, tc.nombre as tipo_convocatoria
                FROM participacion_convocatoria pc
                LEFT JOIN convocatorias c ON pc.id_convocatoria = c.id_convocatoria
                LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
                LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
                WHERE pc.id_num_tarjeta = ?
                ORDER BY pc.fecha_registro DESC LIMIT 5";
$stmt_ultimas = $pdo->prepare($sql_ultimas);
$stmt_ultimas->execute([$docente['id_num_tarjeta'] ?? '']);
$ultimas_postulaciones = $stmt_ultimas->fetchAll(PDO::FETCH_ASSOC);

$total_post    = intval($postulaciones['total'] ?? 0);
$aceptadas     = intval($postulaciones['aceptadas'] ?? 0);
$pct_aceptadas = $total_post > 0 ? round(($aceptadas / $total_post) * 100) : 0;

$user_info = [
    'usuario'         => $_SESSION['usuario'] ?? 'Docente',
    'nombre_completo' => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '') . ' ' . ($docente['ap_materno'] ?? '')),
    'rol_nombre'      => 'Docente',
    'area_academica'  => $docente['area_academica'] ?? 'Sin área',
    'id_num_tarjeta'  => $docente['id_num_tarjeta'] ?? '',
    'iniciales'       => strtoupper(substr($docente['nombre'] ?? 'D', 0, 1) . substr($docente['ap_paterno'] ?? 'O', 0, 1)),
    'nombre_corto'    => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? ''))
];
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Docente — ProDep</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;1,9..40,300&family=Sora:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* ── TOKENS ─────────────────────────────────────────── */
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
    .logo-mark    { display: flex; align-items: center; gap: 12px; }
    .logo-icon {
        width: 38px; height: 38px; background: var(--blue-600);
        border-radius: 10px; display: flex; align-items: center; justify-content: center;
        font-size: 1.1rem; color: #fff; flex-shrink: 0;
        box-shadow: 0 4px 14px rgba(37,99,235,.45);
    }
    .logo-text { font-family: 'Sora',sans-serif; font-weight: 700; font-size: 1.1rem; color: #fff; letter-spacing: .03em; }
    .logo-sub  { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: 1px; letter-spacing: .04em; text-transform: uppercase; }

    /* ── PROFILE CARD ────────────────────────────────────── */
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

    /* Avatar wrapper */
    .avatar-wrapper {
        position: relative;
        width: 90px;
        margin: 0 auto 14px;
        display: flex;
        justify-content: center;
    }
    .profile-avatar {
        position: relative;
        width: 90px; height: 90px;
        border-radius: 50%;
        cursor: pointer;
        overflow: hidden;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 16px rgba(37,99,235,.35);
        transition: transform .3s, box-shadow .3s;
    }
    .profile-avatar:hover { transform: scale(1.04); box-shadow: 0 8px 24px rgba(37,99,235,.45); }

    .profile-avatar img {
        position: absolute; inset: 0;
        width: 100%; height: 100%;
        object-fit: cover; object-position: center;
        border-radius: 50%; display: block;
    }
    .avatar-initials {
        font-size: 1.9rem; font-weight: 700; color: #fff;
        letter-spacing: .03em; user-select: none; z-index: 1;
    }

    /* Overlay hover de cambio de foto */
    .avatar-overlay {
        position: absolute; inset: 0; border-radius: 50%;
        background: rgba(0,0,0,.52);
        display: flex; flex-direction: column; align-items: center; justify-content: center;
        gap: 4px; color: #fff; font-size: .65rem; font-weight: 600;
        letter-spacing: .04em; text-transform: uppercase;
        opacity: 0; transition: opacity .25s; z-index: 2;
    }
    .avatar-overlay i { font-size: 1.1rem; }
    .profile-avatar:hover .avatar-overlay { opacity: 1; }

    /* Spinner de carga */
    .avatar-loading {
        position: absolute; inset: 0; border-radius: 50%;
        background: rgba(0,0,0,.6); display: none;
        align-items: center; justify-content: center; z-index: 3;
    }
    .avatar-loading.show { display: flex; }
    .spinner {
        width: 28px; height: 28px;
        border: 3px solid rgba(255,255,255,.3); border-top-color: #fff;
        border-radius: 50%; animation: spin .7s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ── 3 PUNTOS MENÚ ───────────────────────────────────── */
    .avatar-menu-btn {
        position: absolute;
        top: -4px; right: -4px;
        width: 26px; height: 26px;
        border-radius: 50%;
        background: rgba(255,255,255,.18);
        border: 1.5px solid rgba(255,255,255,.28);
        color: #fff;
        cursor: pointer;
        display: flex; align-items: center; justify-content: center;
        font-size: .7rem;
        transition: background .2s, transform .2s;
        z-index: 10;
        backdrop-filter: blur(6px);
    }
    .avatar-menu-btn:hover { background: rgba(255,255,255,.32); transform: scale(1.1); }

    .avatar-dropdown {
        position: absolute;
        top: 28px; right: -8px;
        background: var(--surface);
        border: 1px solid var(--border-med);
        border-radius: var(--radius-sm);
        box-shadow: var(--shadow-md);
        min-width: 170px;
        z-index: 200;
        display: none;
        overflow: hidden;
        animation: dropIn .18s ease;
    }
    .avatar-dropdown.open { display: block; }
    @keyframes dropIn { from { opacity:0; transform: translateY(-6px); } to { opacity:1; transform: translateY(0); } }

    .avatar-dropdown-item {
        display: flex; align-items: center; gap: 9px;
        padding: 10px 14px; font-size: .8rem; font-weight: 500;
        color: var(--text-body); cursor: pointer;
        transition: background .15s, color .15s;
        border: none; background: none; width: 100%; text-align: left;
        text-decoration: none;
    }
    .avatar-dropdown-item i { width: 16px; text-align: center; font-size: .82rem; }
    .avatar-dropdown-item:hover { background: var(--surface-2); color: var(--text-primary); }
    .avatar-dropdown-item.danger { color: var(--rose); }
    .avatar-dropdown-item.danger:hover { background: rgba(244,63,94,.07); color: var(--rose); }
    .avatar-dropdown-divider { height: 1px; background: var(--border); margin: 2px 0; }

    .profile-name  { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: #fff; margin-bottom: 4px; }
    .profile-area  { font-size: .7rem; color: rgba(255,255,255,.55); margin-bottom: 10px; }
    .profile-badges{ display: flex; flex-wrap: wrap; justify-content: center; gap: 5px; }
    .profile-badge {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 11px; border-radius: 20px; font-size: .68rem; font-weight: 600;
    }

    /* ── PHOTO MODAL (solo muestra la imagen, sin botones) ── */
    .photo-modal-overlay {
        position: fixed; inset: 0; z-index: 2000;
        background: rgba(0,0,0,.85);
        display: flex; align-items: center; justify-content: center;
        opacity: 0; visibility: hidden;
        transition: opacity .3s, visibility .3s;
        backdrop-filter: blur(12px);
    }
    .photo-modal-overlay.open { opacity: 1; visibility: visible; }

    .photo-modal-box {
        position: relative;
        max-width: 500px; width: 90%;
        background: transparent;
        border-radius: 24px;
        overflow: hidden;
        transform: scale(.92);
        transition: transform .3s cubic-bezier(0.22,1,0.36,1);
        cursor: pointer;
    }
    .photo-modal-overlay.open .photo-modal-box { transform: scale(1); }

    .photo-modal-img-wrap {
        width: 100%;
        aspect-ratio: 1 / 1;
        border-radius: 24px;
        overflow: hidden;
        box-shadow: 0 20px 40px rgba(0,0,0,.4);
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .photo-modal-img-wrap img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center;
        display: block;
    }
    .photo-modal-initials-lg {
        font-size: 4rem;
        font-weight: 700;
        color: #fff;
        letter-spacing: .03em;
    }

    /* ── NAV ─────────────────────────────────────────────── */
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
    .nav-item i { width: 20px; text-align: center; font-size: .9rem; opacity: .75; transition: opacity .18s; }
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
    .dark-toggle:hover { background: var(--blue-600); border-color: var(--blue-600); color: #fff; box-shadow: 0 4px 14px rgba(37,99,235,.35); }
    .date-chip {
        display: flex; align-items: center; gap: 7px; padding: 8px 14px;
        background: var(--surface); border: 1px solid var(--border);
        border-radius: var(--radius-sm); font-size: .82rem; color: var(--text-muted); box-shadow: var(--shadow-sm);
    }
    .date-chip i { color: var(--blue-500); }

    /* ── ALERT BANNER ─────────────────────────────────────── */
    .alert-banner {
        background: linear-gradient(135deg, rgba(16,185,129,.08), rgba(16,185,129,.02));
        border-left: 4px solid var(--emerald);
        border-radius: var(--radius); padding: 16px 22px;
        display: flex; align-items: center; gap: 14px;
        animation: fadeInUp .5s both;
    }
    .alert-banner i { font-size: 1.6rem; color: var(--emerald); flex-shrink: 0; }
    .alert-banner strong { color: var(--text-primary); }
    .alert-banner p { font-size: .82rem; color: var(--text-muted); margin-top: 2px; }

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

    /* Decorative circle in background */
    .stat-card::before {
        content: '';
        position: absolute;
        top: -20px; right: -20px;
        width: 90px; height: 90px;
        border-radius: 50%;
        opacity: .07;
        transition: opacity .35s, transform .35s;
    }
    .stat-card:nth-child(1)::before { background: var(--blue-500); }
    .stat-card:nth-child(2)::before { background: var(--teal); }
    .stat-card:nth-child(3)::before { background: var(--amber); }
    .stat-card:nth-child(4)::before { background: var(--emerald); }

    /* Top accent bar */
    .stat-card::after {
        content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 3px;
        transform: scaleX(0); transform-origin: left; transition: transform .3s;
    }
    .stat-card:nth-child(1)::after { background: linear-gradient(90deg, var(--blue-500), var(--blue-400)); }
    .stat-card:nth-child(2)::after { background: linear-gradient(90deg, var(--teal), #38bdf8); }
    .stat-card:nth-child(3)::after { background: linear-gradient(90deg, var(--amber), #fbbf24); }
    .stat-card:nth-child(4)::after { background: linear-gradient(90deg, var(--emerald), #34d399); }

    .stat-card:hover {
        transform: translateY(-6px);
        box-shadow: var(--shadow-md);
    }
    .stat-card:hover::after { transform: scaleX(1); }
    .stat-card:hover::before { opacity: .13; transform: scale(1.2); }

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
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
    }
    .stat-trend {
        display: inline-flex; align-items: center; gap: 3px;
        font-size: .68rem; font-weight: 700; padding: 3px 8px;
        border-radius: 20px; letter-spacing: .02em;
    }
    .stat-trend.up   { background: rgba(16,185,129,.12); color: var(--emerald); }
    .stat-trend.flat { background: rgba(100,116,139,.1);  color: var(--text-muted); }
    .stat-trend.info { background: rgba(59,130,246,.1);   color: var(--blue-500); }

    .stat-number {
        font-family: 'Sora',sans-serif;
        font-size: 1.85rem; font-weight: 700;
        color: var(--text-primary); line-height: 1;
        margin-bottom: 3px;
        letter-spacing: -.02em;
    }
    .stat-number.mono {
        font-size: 1.15rem; letter-spacing: .02em;
        font-family: 'DM Sans', monospace;
    }
    .stat-label {
        font-size: .68rem; font-weight: 600; text-transform: uppercase;
        letter-spacing: .07em; color: var(--text-muted);
    }
    .stat-sublabel {
        font-size: .7rem; color: var(--text-faint);
        margin-top: 10px; display: flex; align-items: center; gap: 5px;
    }
    .stat-sublabel i { font-size: .65rem; }

    /* Mini dots/sparkline row at bottom of card */
    .stat-dots {
        display: flex; gap: 3px; margin-top: 10px; align-items: flex-end; height: 18px;
    }
    .stat-dot {
        flex: 1; border-radius: 2px;
        opacity: .35; transition: opacity .3s;
    }
    .stat-card:hover .stat-dot { opacity: .6; }

    /* Mini progress bar in card */
    .stat-mini-bar {
        height: 4px;
        background: var(--border-med);
        border-radius: 2px;
        margin-top: 10px;
        overflow: hidden;
    }
    .stat-mini-fill {
        height: 100%; border-radius: 2px;
        transition: width .7s ease;
    }

    /* Separator line */
    .stat-divider {
        height: 1px; background: var(--border);
        margin: 10px 0;
    }

    /* ── TWO COLUMNS ──────────────────────────────────────── */
    .two-columns { display: grid; grid-template-columns: 2fr 1fr; gap: 24px; }

    /* ── CARD ─────────────────────────────────────────────── */
    .card {
        background: var(--surface); border-radius: var(--radius);
        border: 1px solid var(--border); box-shadow: var(--shadow-card);
        overflow: hidden; transition: all .3s ease; animation: fadeInUp .5s .1s both;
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
    .card-title    { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: var(--text-primary); }
    .card-subtitle { font-size: .72rem; color: var(--text-muted); margin-top: 1px; }
    .card-body     { padding: 18px 20px; }

    /* ── CONV CARD ────────────────────────────────────────── */
    .conv-card {
        background: var(--surface-2); border-radius: var(--radius-sm);
        padding: 15px; margin-bottom: 12px;
        border-left: 3px solid var(--emerald);
        transition: all .25s ease;
    }
    .conv-card:last-child { margin-bottom: 0; }
    .conv-card:hover { transform: translateX(5px); background: var(--surface); box-shadow: var(--shadow-sm); }
    .conv-card h6   { font-size: .84rem; font-weight: 600; color: var(--text-primary); margin-bottom: 7px; line-height: 1.4; }
    .conv-meta      { font-size: .72rem; color: var(--text-muted); margin-bottom: 5px; display: flex; align-items: center; gap: 6px; }

    /* ── TABLE ────────────────────────────────────────────── */
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    thead th {
        padding: 11px 14px; font-size: .68rem; font-weight: 600;
        text-transform: uppercase; letter-spacing: .07em;
        color: var(--text-faint); border-bottom: 1px solid var(--border); text-align: left;
    }
    tbody td { padding: 11px 14px; font-size: .8rem; color: var(--text-body); border-bottom: 1px solid var(--border); vertical-align: middle; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr { transition: background .15s; }
    tbody tr:hover { background: var(--surface-2); }

    /* ── BADGES ───────────────────────────────────────────── */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px; font-size: .68rem; font-weight: 600;
    }
    .badge-success   { background: rgba(16,185,129,.12);  color: var(--emerald);    border: 1px solid rgba(16,185,129,.2); }
    .badge-warning   { background: rgba(245,158,11,.12);  color: var(--amber);      border: 1px solid rgba(245,158,11,.2); }
    .badge-info      { background: rgba(14,165,233,.12);  color: var(--teal);       border: 1px solid rgba(14,165,233,.2); }
    .badge-danger    { background: rgba(244,63,94,.12);   color: var(--rose);       border: 1px solid rgba(244,63,94,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-primary   { background: rgba(59,130,246,.12);  color: var(--blue-500);   border: 1px solid rgba(59,130,246,.2); }

    /* ── BUTTONS ──────────────────────────────────────────── */
    .btn-primary-custom, .btn-success-custom, .btn-warning-custom, .btn-danger-custom, .btn-outline-custom {
        padding: 9px 16px; border-radius: var(--radius-sm);
        font-size: .8rem; font-weight: 600; text-decoration: none;
        text-align: center; display: inline-flex; align-items: center; gap: 7px;
        border: none; cursor: pointer; transition: all .2s;
    }
    .btn-primary-custom { background: var(--blue-500);  color: #fff; }
    .btn-primary-custom:hover { background: var(--blue-600); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37,99,235,.3); color: #fff; }
    .btn-success-custom { background: var(--emerald); color: #fff; }
    .btn-success-custom:hover { background: #0d9488; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(16,185,129,.3); color: #fff; }
    .btn-warning-custom { background: var(--amber);   color: #fff; }
    .btn-warning-custom:hover { background: #d97706; transform: translateY(-2px); color: #fff; }
    .btn-danger-custom  { background: var(--rose);    color: #fff; }
    .btn-danger-custom:hover  { background: #e11d48; transform: translateY(-2px); color: #fff; }
    .btn-outline-custom {
        background: transparent; color: var(--text-muted);
        border: 1px solid var(--border-med);
    }
    .btn-outline-custom:hover { background: var(--surface-2); color: var(--text-primary); }

    /* ── QUICK ACTIONS ────────────────────────────────────── */
    .quick-actions { display: flex; flex-direction: column; gap: 10px; }
    .quick-actions a, .quick-actions button { width: 100%; justify-content: center; }

    /* ── INFO LIST ────────────────────────────────────────── */
    .info-list { display: flex; flex-direction: column; gap: 12px; }
    .info-item { display: flex; align-items: flex-start; gap: 10px; }
    .info-item > i { width: 18px; color: var(--blue-400); margin-top: 3px; flex-shrink: 0; font-size: .85rem; }
    .info-label { font-size: .68rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--text-faint); }
    .info-value { font-size: .83rem; color: var(--text-body); margin-top: 1px; word-break: break-all; }

    /* ── PROGRESS ─────────────────────────────────────────── */
    .progress-item { margin-bottom: 14px; }
    .progress-item:last-child { margin-bottom: 0; }
    .progress-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; font-size: .75rem; color: var(--text-muted); }
    .progress-bar-custom { height: 5px; background: var(--border-med); border-radius: 3px; overflow: hidden; }
    .progress-fill { height: 100%; border-radius: 3px; transition: width .6s ease; }

    /* ── ALERT FIXED ──────────────────────────────────────── */
    .alert-fixed {
        position: fixed; top: 20px; right: 20px; z-index: 1050;
        max-width: 380px; padding: 13px 18px; border-radius: var(--radius);
        background: var(--surface); border-left: 3px solid;
        box-shadow: var(--shadow-md); animation: slideInRight .3s ease;
        display: flex; align-items: center; gap: 10px; font-size: .84rem;
    }
    @keyframes slideInRight { from { opacity:0; transform: translateX(40px); } to { opacity:1; transform: translateX(0); } }
    .alert-success { border-left-color: var(--emerald); color: var(--emerald); }
    .alert-danger  { border-left-color: var(--rose);    color: var(--rose); }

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
    @media (max-width: 1000px) { .stats-grid { grid-template-columns: repeat(2,1fr); } .two-columns { grid-template-columns: 1fr; } }
    @media (max-width: 900px)  { .sidebar { width: 240px; } .main-content { padding: 20px; } }
    @media (max-width: 768px)  {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .stats-grid { grid-template-columns: 1fr 1fr; }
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

        <!-- ── Perfil con foto ── -->
        <div class="profile-card">

            <!-- Formulario para subir foto -->
            <form method="POST" enctype="multipart/form-data" id="fotoForm">
                <input type="file"
                       name="foto_perfil"
                       id="fotoPerfilInput"
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       style="display:none;">
            </form>

            <!-- Formulario para eliminar foto -->
            <form method="POST" id="eliminarFotoForm" style="display:none;">
                <input type="hidden" name="eliminar_foto" value="1">
            </form>

            <!-- Wrapper del avatar con menú -->
            <div class="avatar-wrapper">

                <!-- Avatar — clic abre modal con la imagen grande -->
                <div class="profile-avatar" id="avatarContainer"
                     title="Ver foto de perfil">
                    <?php if ($foto_url): ?>
                        <img id="avatarImg"
                             src="<?= e($foto_url) ?>?v=<?= time() ?>"
                             alt="Foto de perfil">
                    <?php else: ?>
                        <span class="avatar-initials" id="avatarInitials"><?= e($user_info['iniciales']) ?></span>
                    <?php endif; ?>

                    <!-- Overlay hover -->
                    <div class="avatar-overlay">
                        <i class="fas fa-<?= $foto_url ? 'eye' : 'camera' ?>"></i>
                        <span><?= $foto_url ? 'Ver foto' : 'Subir foto' ?></span>
                    </div>

                    <!-- Spinner de carga -->
                    <div class="avatar-loading" id="avatarLoading">
                        <div class="spinner"></div>
                    </div>
                </div>

                <!-- Botón 3 puntos -->
                <button class="avatar-menu-btn" id="avatarMenuBtn" title="Opciones de foto" onclick="toggleAvatarMenu(event)">
                    <i class="fas fa-ellipsis-v"></i>
                </button>

                <!-- Dropdown -->
                <div class="avatar-dropdown" id="avatarDropdown">
                    <button class="avatar-dropdown-item" onclick="document.getElementById('fotoPerfilInput').click(); closeAvatarMenu();">
                        <i class="fas fa-camera"></i> Cambiar foto
                    </button>
                    <?php if ($foto_url): ?>
                    <div class="avatar-dropdown-divider"></div>
                    <button class="avatar-dropdown-item danger" onclick="confirmarEliminarFoto()">
                        <i class="fas fa-trash-alt"></i> Eliminar foto
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="profile-name"><?= e($user_info['nombre_corto']) ?></div>
            <div class="profile-area"><?= e($user_info['area_academica']) ?></div>
            <div class="profile-badges">
                <span class="profile-badge badge badge-<?= getEstadoPerfilColor($estado_perfil) ?>">
                    <i class="fas fa-user-check"></i> <?= e($estado_perfil) ?>
                </span>
                <span class="profile-badge badge badge-success">
                    <i class="fas fa-check-circle"></i> Puede postular
                </span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Menú principal</div>
            <a href="index.php"             class="nav-item active"><i class="fas fa-chart-pie"></i>   Dashboard</a>
            <a href="postular.php"          class="nav-item"><i class="fas fa-paper-plane"></i>        Postularme</a>
            <a href="mis_postulaciones.php" class="nav-item"><i class="fas fa-list-check"></i>         Mis Postulaciones</a>
            <a href="mi_perfil.php"         class="nav-item"><i class="fas fa-user"></i>               Mi Perfil</a>
            <a href="convocatorias.php"     class="nav-item"><i class="fas fa-bullhorn"></i>           Convocatorias</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- ═══════════════ MAIN ═══════════════ -->
    <main class="main-content">

        <!-- Notificación de foto -->
        <?php if ($mensaje_foto): ?>
        <div class="alert-fixed alert-<?= $mensaje_foto_tipo ?>" id="alertMessage">
            <i class="fas fa-<?= $mensaje_foto_tipo === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= e($mensaje_foto) ?>
        </div>
        <?php endif; ?>

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Panel del Docente</h1>
                <p>Bienvenido/a, <?= e($user_info['nombre_completo']) ?></p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip"><i class="fas fa-calendar-days"></i> <?= date('d M Y') ?></div>
                <button class="dark-toggle" id="darkToggle" title="Cambiar modo">
                    <i class="fas fa-moon" id="darkIcon"></i>
                </button>
            </div>
        </div>

        <!-- Banner -->
        <div class="alert-banner">
            <i class="fas fa-check-circle"></i>
            <div>
                <strong>¡Tu perfil está activo!</strong>
                <p>Puedes postularte a las convocatorias disponibles desde el menú lateral.</p>
            </div>
        </div>

        <!-- ── Stats ── -->
        <div class="stats-grid">

            <!-- Tarjeta 1: Número de Tarjeta -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(59,130,246,.1);color:var(--blue-500);">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <span class="stat-trend info"><i class="fas fa-shield-halved"></i> Activo</span>
                </div>
                <div class="stat-number mono"><?= e($user_info['id_num_tarjeta']) ?></div>
                <div class="stat-label">Número de Tarjeta</div>
                <div class="stat-divider"></div>
                <div class="stat-sublabel">
                    <i class="fas fa-university"></i>
                    ID institucional docente
                </div>
            </div>

            <!-- Tarjeta 2: Convocatorias Activas -->
            <?php $totalActivas = count($convocatorias_activas); ?>
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(14,165,233,.1);color:var(--teal);">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <?php if ($totalActivas > 0): ?>
                    <span class="stat-trend up"><i class="fas fa-circle" style="font-size:.45rem;"></i> En curso</span>
                    <?php else: ?>
                    <span class="stat-trend flat"><i class="fas fa-minus"></i> Sin activas</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $totalActivas ?></div>
                <div class="stat-label">Convocatorias Activas</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $totalActivas > 0 ? min(100, $totalActivas * 20) : 0 ?>%;background:var(--teal);"></div>
                </div>
                <div class="stat-sublabel">
                    <i class="fas fa-clock"></i>
                    <?= count($convocatorias_publicadas) ?> próximamente disponible<?= count($convocatorias_publicadas) !== 1 ? 's' : '' ?>
                </div>
            </div>

            <!-- Tarjeta 3: Postulaciones -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(245,158,11,.1);color:var(--amber);">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <?php if (($postulaciones['pendientes'] ?? 0) > 0): ?>
                    <span class="stat-trend flat"><i class="fas fa-hourglass-half"></i> <?= $postulaciones['pendientes'] ?> pendiente<?= $postulaciones['pendientes'] > 1 ? 's' : '' ?></span>
                    <?php else: ?>
                    <span class="stat-trend up"><i class="fas fa-check"></i> Al día</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $total_post ?></div>
                <div class="stat-label">Postulaciones</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $total_post > 0 ? 100 : 0 ?>%;background:var(--amber);"></div>
                </div>
                <div class="stat-sublabel">
                    <i class="fas fa-circle-xmark" style="color:var(--rose);"></i>
                    <?= $postulaciones['rechazadas'] ?? 0 ?> rechazada<?= ($postulaciones['rechazadas'] ?? 0) !== 1 ? 's' : '' ?>
                </div>
            </div>

            <!-- Tarjeta 4: Aceptadas -->
            <div class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon" style="background:rgba(16,185,129,.1);color:var(--emerald);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <?php if ($pct_aceptadas > 0): ?>
                    <span class="stat-trend up"><i class="fas fa-arrow-up"></i> <?= $pct_aceptadas ?>%</span>
                    <?php else: ?>
                    <span class="stat-trend flat"><i class="fas fa-minus"></i> 0%</span>
                    <?php endif; ?>
                </div>
                <div class="stat-number"><?= $aceptadas ?></div>
                <div class="stat-label">Aceptadas</div>
                <div class="stat-mini-bar">
                    <div class="stat-mini-fill" style="width:<?= $pct_aceptadas ?>%;background:var(--emerald);"></div>
                </div>
                <div class="stat-sublabel">
                    <i class="fas fa-chart-pie"></i>
                    <?= $pct_aceptadas ?>% de tus postulaciones
                </div>
            </div>

        </div>

        <!-- Contenido principal: 2 columnas -->
        <div class="two-columns">

            <!-- ── Columna izquierda ── -->
            <div style="display:flex; flex-direction:column; gap:20px;">

                <!-- Convocatorias Activas -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-bullhorn"></i></div>
                            <div>
                                <div class="card-title">Convocatorias Activas</div>
                                <div class="card-subtitle">Disponibles para postulación</div>
                            </div>
                        </div>
                        <?php if (count($convocatorias_activas) > 0): ?>
                        <a href="postular.php" class="btn-primary-custom" style="padding:6px 12px;font-size:.75rem;">
                            Ver todas <i class="fas fa-arrow-right"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($convocatorias_activas)):
                            $limite = min(3, count($convocatorias_activas));
                            $keys   = array_keys($convocatorias_activas);
                            for ($i = 0; $i < $limite; $i++):
                                $conv = $convocatorias_activas[$keys[$i]];
                                $pp   = puedePostularse($user_info['id_num_tarjeta'], $conv['id_convocatoria'], $pdo);
                        ?>
                        <div class="conv-card">
                            <h6><?= e(substr($conv['descripcion'] ?? '', 0, 70)) ?>…</h6>
                            <div class="conv-meta">
                                <i class="fas fa-tag"></i> <?= e($conv['tipo_convocatoria'] ?? 'General') ?>
                                <span class="badge badge-success" style="margin-left:6px;"><?= e($conv['estatus']) ?></span>
                            </div>
                            <div class="conv-meta">
                                <i class="fas fa-calendar"></i>
                                <?= date('d/m/Y', strtotime($conv['fecha_inicio'])) ?> — <?= date('d/m/Y', strtotime($conv['fecha_fin'])) ?>
                            </div>
                            <?php if (!empty($conv['ya_postulado'])): ?>
                                <span class="badge badge-secondary"><i class="fas fa-check"></i> Ya postulado</span>
                            <?php elseif ($pp['puede_postular']): ?>
                                <a href="postular.php?id=<?= $conv['id_convocatoria'] ?>" class="btn-success-custom" style="padding:5px 12px;font-size:.72rem;margin-top:8px;">
                                    <i class="fas fa-paper-plane"></i> Postularme
                                </a>
                            <?php else: ?>
                                <span class="badge badge-danger" title="<?= e($pp['razon']) ?>">No disponible</span>
                            <?php endif; ?>
                        </div>
                        <?php endfor; ?>
                        <?php if (count($convocatorias_activas) > 3): ?>
                        <div style="text-align:center;margin-top:12px;">
                            <a href="postular.php" class="btn-primary-custom" style="padding:6px 12px;font-size:.75rem;">
                                Ver <?= count($convocatorias_activas) - 3 ?> más
                            </a>
                        </div>
                        <?php endif; ?>
                        <?php else: ?>
                        <div style="text-align:center;padding:28px 0;color:var(--text-faint);">
                            <i class="fas fa-inbox fa-2x" style="opacity:.35;display:block;margin-bottom:10px;"></i>
                            <p style="font-size:.82rem;">No hay convocatorias activas en este momento.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Convocatorias Publicadas -->
                <?php if (!empty($convocatorias_publicadas)): ?>
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-clock"></i></div>
                            <div>
                                <div class="card-title">Convocatorias Publicadas</div>
                                <div class="card-subtitle">Próximamente disponibles</div>
                            </div>
                        </div>
                        <span class="badge badge-info"><?= count($convocatorias_publicadas) ?> próximamente</span>
                    </div>
                    <div class="card-body">
                        <?php
                        $limite_pub = min(2, count($convocatorias_publicadas));
                        $keys_pub   = array_keys($convocatorias_publicadas);
                        for ($i = 0; $i < $limite_pub; $i++):
                            $conv = $convocatorias_publicadas[$keys_pub[$i]];
                        ?>
                        <div class="conv-card" style="border-left-color:var(--teal);">
                            <h6><?= e(substr($conv['descripcion'] ?? '', 0, 70)) ?>…</h6>
                            <div class="conv-meta">
                                <i class="fas fa-tag"></i> <?= e($conv['tipo_convocatoria'] ?? 'General') ?>
                                <span class="badge badge-info" style="margin-left:6px;"><?= e($conv['estatus']) ?></span>
                            </div>
                            <div class="conv-meta">
                                <i class="fas fa-calendar"></i>
                                <?= date('d/m/Y', strtotime($conv['fecha_inicio'])) ?> — <?= date('d/m/Y', strtotime($conv['fecha_fin'])) ?>
                            </div>
                            <span class="badge badge-info"><i class="fas fa-clock"></i> Próximamente</span>
                        </div>
                        <?php endfor; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Últimas Postulaciones -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-history"></i></div>
                            <div>
                                <div class="card-title">Últimas Postulaciones</div>
                                <div class="card-subtitle">Historial reciente</div>
                            </div>
                        </div>
                        <?php if (!empty($ultimas_postulaciones)): ?>
                        <a href="mis_postulaciones.php" class="btn-primary-custom" style="padding:6px 12px;font-size:.75rem;">
                            Ver todas <i class="fas fa-arrow-right"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($ultimas_postulaciones)): ?>
                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr><th>Convocatoria</th><th>Fecha</th><th>Estado</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ultimas_postulaciones as $post): ?>
                                    <tr>
                                        <td><?= e(substr($post['descripcion'] ?? '', 0, 45)) ?>…</td>
                                        <td><?= date('d/m/Y', strtotime($post['fecha_registro'])) ?></td>
                                        <td><span class="badge <?= getColorEstadoPostulacion($post['estado_nombre']) ?>"><?= e($post['estado_nombre'] ?? 'Pendiente') ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div style="text-align:center;padding:24px 0;color:var(--text-faint);">
                            <i class="fas fa-inbox fa-2x" style="opacity:.35;display:block;margin-bottom:10px;"></i>
                            <p style="font-size:.82rem;">No tienes postulaciones registradas.</p>
                            <a href="postular.php" class="btn-success-custom" style="margin-top:10px;padding:7px 14px;font-size:.75rem;">
                                <i class="fas fa-paper-plane"></i> Postularme ahora
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div><!-- /columna izquierda -->

            <!-- ── Columna derecha ── -->
            <div style="display:flex; flex-direction:column; gap:20px;">

                <!-- Mi Información -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-user-circle"></i></div>
                            <div>
                                <div class="card-title">Mi Información</div>
                                <div class="card-subtitle">Datos personales</div>
                            </div>
                        </div>
                        <a href="mi_perfil.php" class="btn-primary-custom" style="padding:6px 12px;font-size:.75rem;">
                            Editar <i class="fas fa-edit"></i>
                        </a>
                    </div>
                    <div class="card-body">
                        <div class="info-list">
                            <div class="info-item"><i class="fas fa-user"></i><div><div class="info-label">Nombre completo</div><div class="info-value"><?= e($user_info['nombre_completo']) ?></div></div></div>
                            <div class="info-item"><i class="fas fa-envelope"></i><div><div class="info-label">Correo</div><div class="info-value"><?= e($docente['correo'] ?? 'No registrado') ?></div></div></div>
                            <div class="info-item"><i class="fas fa-phone"></i><div><div class="info-label">Teléfono</div><div class="info-value"><?= e($docente['telefono'] ?? 'No registrado') ?></div></div></div>
                            <div class="info-item"><i class="fas fa-book"></i><div><div class="info-label">Área académica</div><div class="info-value"><?= e($user_info['area_academica']) ?></div></div></div>
                            <div class="info-item"><i class="fas fa-id-card"></i><div><div class="info-label">ID de tarjeta</div><div class="info-value"><?= e($user_info['id_num_tarjeta']) ?></div></div></div>
                        </div>
                    </div>
                </div>

                <!-- Acciones Rápidas -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-bolt"></i></div>
                            <div>
                                <div class="card-title">Acciones Rápidas</div>
                                <div class="card-subtitle">Accesos directos</div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="quick-actions">
                            <?php if (!empty($convocatorias_activas)): ?>
                            <a href="postular.php"          class="btn-success-custom"><i class="fas fa-paper-plane"></i>  Postularme a convocatoria</a>
                            <?php endif; ?>
                            <a href="mis_postulaciones.php" class="btn-primary-custom"><i class="fas fa-list-check"></i>   Ver mis postulaciones</a>
                            <a href="convocatorias.php"     class="btn-warning-custom"><i class="fas fa-bullhorn"></i>     Ver convocatorias</a>
                            <a href="../logout.php"         class="btn-danger-custom"><i class="fas fa-sign-out-alt"></i>  Cerrar sesión</a>
                        </div>
                    </div>
                </div>

                <!-- Resumen -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-left">
                            <div class="card-header-icon"><i class="fas fa-chart-bar"></i></div>
                            <div>
                                <div class="card-title">Resumen</div>
                                <div class="card-subtitle">Estadísticas rápidas</div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="progress-item">
                            <div class="progress-row"><span>Activas</span><span class="badge badge-success"><?= count($convocatorias_activas) ?></span></div>
                            <div class="progress-bar-custom"><div class="progress-fill" style="width:<?= count($convocatorias_activas) > 0 ? 100 : 0 ?>%;background:var(--emerald);"></div></div>
                        </div>
                        <div class="progress-item">
                            <div class="progress-row"><span>Publicadas</span><span class="badge badge-info"><?= count($convocatorias_publicadas) ?></span></div>
                            <div class="progress-bar-custom"><div class="progress-fill" style="width:<?= count($convocatorias_publicadas) > 0 ? 100 : 0 ?>%;background:var(--teal);"></div></div>
                        </div>
                        <div class="progress-item">
                            <div class="progress-row"><span>Tus postulaciones</span><span class="badge badge-primary"><?= $total_post ?></span></div>
                            <div class="progress-bar-custom"><div class="progress-fill" style="width:<?= $total_post > 0 ? 100 : 0 ?>%;background:var(--blue-500);"></div></div>
                        </div>
                        <div style="text-align:center;margin-top:14px;padding-top:12px;border-top:1px solid var(--border);">
                            <small style="color:var(--text-faint);">
                                <i class="fas fa-info-circle"></i>
                                Total: <strong><?= count($convocatorias_activas) + count($convocatorias_publicadas) ?></strong> convocatorias disponibles
                            </small>
                        </div>
                    </div>
                </div>

            </div><!-- /columna derecha -->
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span><span class="footer-dot"></span> ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?></span>
            <span>ID: <?= e($user_info['id_num_tarjeta']) ?> | Rol: Docente</span>
        </footer>

    </main>
</div>

<!-- ═══════════ MODAL FOTO (SOLO MUESTRA LA IMAGEN, SIN BOTONES) ═══════════ -->
<div class="photo-modal-overlay" id="photoModal" onclick="closePhotoModalOnOverlay(event)">
    <div class="photo-modal-box" id="photoModalBox" onclick="closePhotoModal()">
        <div class="photo-modal-img-wrap" id="photoModalImgWrap">
            <?php if ($foto_url): ?>
                <img src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
            <?php else: ?>
                <div class="photo-modal-initials-lg"><?= e($user_info['iniciales']) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
/* ── DARK MODE ── */
const html  = document.documentElement;
const btnDk = document.getElementById('darkToggle');
const icon  = document.getElementById('darkIcon');
const saved = localStorage.getItem('prodep-theme');
if (saved) applyTheme(saved);
btnDk.addEventListener('click', () => {
    const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    applyTheme(next);
    localStorage.setItem('prodep-theme', next);
});
function applyTheme(t) {
    html.setAttribute('data-theme', t);
    if (t === 'dark') { icon.classList.replace('fa-moon','fa-sun');  btnDk.title = 'Modo claro'; }
    else              { icon.classList.replace('fa-sun','fa-moon');   btnDk.title = 'Modo oscuro'; }
}

/* ── AUTO-CERRAR ALERTA ── */
const alertMsg = document.getElementById('alertMessage');
if (alertMsg) {
    setTimeout(() => {
        alertMsg.style.transition = 'opacity .4s';
        alertMsg.style.opacity    = '0';
        setTimeout(() => alertMsg.remove(), 400);
    }, 4000);
}

/* ── AVATAR: CLICK ABRE MODAL (SOLO MUESTRA LA IMAGEN GRANDE) ── */
const avatarContainer = document.getElementById('avatarContainer');
avatarContainer.addEventListener('click', function(e) {
    const hasPhoto = !!document.getElementById('avatarImg');
    if (hasPhoto) {
        openPhotoModal();
    } else {
        document.getElementById('fotoPerfilInput').click();
    }
});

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
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closePhotoModal();
});

/* ── 3 PUNTOS MENÚ ── */
function toggleAvatarMenu(e) {
    e.stopPropagation();
    document.getElementById('avatarDropdown').classList.toggle('open');
}
function closeAvatarMenu() {
    document.getElementById('avatarDropdown').classList.remove('open');
}
document.addEventListener('click', function() {
    closeAvatarMenu();
});

/* ── ELIMINAR FOTO ── */
function confirmarEliminarFoto() {
    if (confirm('¿Estás seguro de que deseas eliminar tu foto de perfil?')) {
        document.getElementById('eliminarFotoForm').submit();
    }
}

/* ── SUBIDA DE FOTO CON PREVIEW INMEDIATO ── */
const inputFoto  = document.getElementById('fotoPerfilInput');
const loadingDiv = document.getElementById('avatarLoading');

inputFoto.addEventListener('change', function () {
    if (!this.files || !this.files[0]) return;
    const file = this.files[0];
    const allowed = ['image/jpeg','image/png','image/gif','image/webp'];
    if (!allowed.includes(file.type)) {
        showToast('Formato no válido. Usa JPG, PNG, GIF o WEBP.', 'danger');
        this.value = ''; return;
    }
    if (file.size > 5 * 1024 * 1024) {
        showToast('La imagen no puede superar 5 MB.', 'danger');
        this.value = ''; return;
    }

    const reader = new FileReader();
    reader.onload = function (ev) {
        const initials = avatarContainer.querySelector('.avatar-initials');
        if (initials) initials.remove();

        let img = avatarContainer.querySelector('#avatarImg');
        if (!img) {
            img = document.createElement('img');
            img.id = 'avatarImg';
            avatarContainer.insertBefore(img, avatarContainer.firstChild);
        }
        img.src = ev.target.result;

        /* Actualizar modal también */
        const modalWrap = document.getElementById('photoModalImgWrap');
        const modalInit = modalWrap.querySelector('.photo-modal-initials-lg');
        if (modalInit) modalInit.remove();
        let modalImg = modalWrap.querySelector('img');
        if (!modalImg) {
            modalImg = document.createElement('img');
            modalWrap.appendChild(modalImg);
        }
        modalImg.src = ev.target.result;

        loadingDiv.classList.add('show');
        document.getElementById('fotoForm').submit();
    };
    reader.readAsDataURL(file);
});

/* Toast genérico */
function showToast(msg, tipo) {
    const old = document.getElementById('alertMessage');
    if (old) old.remove();
    const div = document.createElement('div');
    div.id        = 'alertMessage';
    div.className = `alert-fixed alert-${tipo}`;
    div.innerHTML = `<i class="fas fa-${tipo === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${msg}`;
    document.body.appendChild(div);
    setTimeout(() => {
        div.style.transition = 'opacity .4s';
        div.style.opacity    = '0';
        setTimeout(() => div.remove(), 400);
    }, 4000);
}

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
