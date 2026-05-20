<?php
// docente/mi_perfil.php - Mi Perfil (Light Tech / Minimalist)
session_start();

// Verificar sesión y rol docente
if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SESSION['id_rol'] != 2) {
    header("Location: ../index.php");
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

// Funciones auxiliares
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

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

function puedePostularseGeneral($id_num_tarjeta, $pdo) {
    // Siempre puede postular - solo restricción informativa
    return ['puede_postular' => true, 'razon' => ''];
}

// ============================================================
// 🔧 CONSULTA CORREGIDA: Obtener datos del docente
// ============================================================
// Ahora se usa JOIN entre usuarios y docentes a través de id_num_tarjeta
$sql_docente = "SELECT d.*, a.nombre as area_academica, a.id_area_academica as area_id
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

// Obtener estado del perfil PRODEP
$estado_perfil = getEstadoPerfilDocente($docente['id_num_tarjeta'] ?? '', $pdo);

// Verificar estado de postulación
$verificar_postulacion = puedePostularseGeneral($docente['id_num_tarjeta'] ?? '', $pdo);

// Obtener todas las áreas académicas
$sql_areas = "SELECT * FROM areas_academicas ORDER BY nombre";
$areas = $pdo->query($sql_areas)->fetchAll(PDO::FETCH_ASSOC);

// Obtener historial del perfil
$sql_historial = "SELECT pd.*, ep.nombre as estado_perfil
                  FROM perfiles_deseables pd
                  LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles
                  WHERE pd.id_num_tarjeta = ?
                  ORDER BY pd.fecha_inicio DESC";
$stmt_historial = $pdo->prepare($sql_historial);
$stmt_historial->execute([$docente['id_num_tarjeta'] ?? '']);
$historial_perfil = $stmt_historial->fetchAll(PDO::FETCH_ASSOC);

// Directorio de uploads para foto de perfil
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

// Iniciales para avatar
$iniciales = strtoupper(substr($docente['nombre'] ?? 'D', 0, 1) . substr($docente['ap_paterno'] ?? 'O', 0, 1));

// Procesar actualización del perfil
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['actualizar'])) {
    $nombre = trim($_POST['nombre'] ?? '');
    $ap_paterno = trim($_POST['ap_paterno'] ?? '');
    $ap_materno = trim($_POST['ap_materno'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $id_area_academica = $_POST['id_area_academica'] ?? '';
    
    if (empty($nombre) || empty($ap_paterno) || empty($correo)) {
        $error = "Nombre, apellido paterno y correo son obligatorios.";
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = "El correo electrónico no es válido.";
    } else {
        try {
            $pdo->beginTransaction();
            
            // UPDATE en la tabla docentes usando id_num_tarjeta
            $sql_update = "UPDATE docentes SET 
                          nombre = ?, ap_paterno = ?, ap_materno = ?, 
                          correo = ?, telefono = ?, id_area_academica = ?
                          WHERE id_num_tarjeta = ?";
            
            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->execute([
                $nombre, $ap_paterno, $ap_materno,
                $correo, $telefono, $id_area_academica,
                $docente['id_num_tarjeta'] ?? ''
            ]);
            
            $_SESSION['nombre_completo'] = $nombre . ' ' . $ap_paterno;
            $pdo->commit();
            
            $_SESSION['mensaje_perfil'] = "Perfil actualizado correctamente.";
            header("Location: mi_perfil.php");
            exit();
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Error al actualizar el perfil: " . $e->getMessage();
        }
    }
}

// Procesar cambio de contraseña
$mensaje_password = '';
$error_password = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cambiar_password'])) {
    $password_actual = trim($_POST['password_actual'] ?? '');
    $password_nueva = trim($_POST['password_nueva'] ?? '');
    $password_confirmar = trim($_POST['password_confirmar'] ?? '');
    
    if (empty($password_actual) || empty($password_nueva) || empty($password_confirmar)) {
        $error_password = "Todos los campos son obligatorios.";
    } elseif ($password_nueva !== $password_confirmar) {
        $error_password = "Las contraseñas nuevas no coinciden.";
    } elseif (strlen($password_nueva) < 6) {
        $error_password = "La nueva contraseña debe tener al menos 6 caracteres.";
    } else {
        try {
            // Obtener la contraseña actual del usuario
            $sql_user = "SELECT contrasena FROM usuarios WHERE id_usuario = ?";
            $stmt_user = $pdo->prepare($sql_user);
            $stmt_user->execute([$_SESSION['usuario_id']]);
            $usuario = $stmt_user->fetch(PDO::FETCH_ASSOC);
            
            if (!$usuario) {
                $error_password = "Usuario no encontrado.";
            } elseif ($password_actual == $usuario['contrasena']) {
                // Actualizar la contraseña en la tabla usuarios
                $sql_update_pass = "UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?";
                $stmt_update_pass = $pdo->prepare($sql_update_pass);
                $stmt_update_pass->execute([$password_nueva, $_SESSION['usuario_id']]);
                $mensaje_password = "Contraseña cambiada correctamente.";
            } else {
                $error_password = "La contraseña actual es incorrecta.";
            }
        } catch (PDOException $e) {
            $error_password = "Error al cambiar la contraseña: " . $e->getMessage();
        }
    }
}

// Recargar datos después de actualización
if (isset($_SESSION['mensaje_perfil'])) {
    $mensaje = $_SESSION['mensaje_perfil'];
    unset($_SESSION['mensaje_perfil']);
    // Recargar datos del docente
    $stmt_docente->execute([$_SESSION['usuario_id']]);
    $docente = $stmt_docente->fetch(PDO::FETCH_ASSOC);
    $estado_perfil = getEstadoPerfilDocente($docente['id_num_tarjeta'] ?? '', $pdo);
}

// Función para obtener color del estado
function getEstadoPerfilColor($estado) {
    $e = strtolower($estado ?? '');
    if (strpos($e, 'vigente') !== false) return 'success';
    if (strpos($e, 'evalu') !== false) return 'warning';
    if (strpos($e, 'pendiente') !== false) return 'info';
    if (strpos($e, 'rechaz') !== false) return 'danger';
    if (strpos($e, 'no vigente') !== false) return 'secondary';
    return 'secondary';
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil — ProDep</title>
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

    /* Sidebar */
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

    /* Profile Card */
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
        position: relative;
        width: 90px; height: 90px;
        margin: 0 auto 14px;
        border-radius: 50%;
        overflow: hidden;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 16px rgba(37,99,235,.35);
        transition: transform .3s, box-shadow .3s;
        cursor: pointer;
    }
    .profile-avatar:hover { transform: scale(1.04); box-shadow: 0 8px 24px rgba(37,99,235,.45); }
    .profile-avatar img {
        width: 100%; height: 100%;
        object-fit: cover; object-position: center;
        border-radius: 50%;
    }
    .avatar-initials { font-size: 1.9rem; font-weight: 700; color: #fff; letter-spacing: .03em; }

    .profile-name { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: #fff; margin-bottom: 4px; }
    .profile-area { font-size: .7rem; color: rgba(255,255,255,.55); margin-bottom: 10px; }
    .profile-badges { display: flex; flex-wrap: wrap; justify-content: center; gap: 5px; }
    .profile-badge {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 11px; border-radius: 20px;
        font-size: .68rem; font-weight: 600;
    }

    /* Nav */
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

    /* Main Content */
    .main-content {
        flex: 1; min-width: 0;
        padding: 28px 32px 48px;
        display: flex; flex-direction: column; gap: 24px;
    }

    /* Topbar */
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
    .dark-toggle:hover { background: var(--blue-600); border-color: var(--blue-600); color: #fff; transform: rotate(15deg); }
    .date-chip {
        display: flex; align-items: center; gap: 7px; padding: 8px 14px;
        background: var(--surface); border: 1px solid var(--border);
        border-radius: var(--radius-sm); font-size: .82rem; color: var(--text-muted); box-shadow: var(--shadow-sm);
    }
    .date-chip i { color: var(--blue-500); }

    /* Cards */
    .card {
        background: var(--surface); border-radius: var(--radius);
        border: 1px solid var(--border); box-shadow: var(--shadow-card);
        overflow: hidden; transition: all .3s ease;
        animation: fadeInUp .5s .1s both;
    }
    .card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
    .card-header {
        padding: 15px 20px; border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        background: var(--surface-2);
        gap: 10px;
    }
    .card-header-icon {
        width: 34px; height: 34px; border-radius: var(--radius-sm);
        background: rgba(37,99,235,.1); display: flex; align-items: center;
        justify-content: center; color: var(--blue-500); font-size: .88rem;
    }
    .card-title { font-family: 'Sora',sans-serif; font-size: .9rem; font-weight: 600; color: var(--text-primary); }
    .card-subtitle { font-size: .72rem; color: var(--text-muted); margin-top: 1px; }
    .card-body { padding: 20px; }

    /* Formulario */
    .form-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 16px;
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
    .form-control[disabled] {
        background: var(--surface-2);
        cursor: not-allowed;
    }
    .form-text {
        font-size: .7rem;
        color: var(--text-faint);
        margin-top: 4px;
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
    }
    .badge-success { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-warning { background: rgba(245,158,11,.12); color: var(--amber); border: 1px solid rgba(245,158,11,.2); }
    .badge-info { background: rgba(14,165,233,.12); color: var(--teal); border: 1px solid rgba(14,165,233,.2); }
    .badge-danger { background: rgba(244,63,94,.12); color: var(--rose); border: 1px solid rgba(244,63,94,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-primary { background: rgba(59,130,246,.12); color: var(--blue-500); border: 1px solid rgba(59,130,246,.2); }

    /* Botones */
    .btn-primary-custom {
        background: var(--blue-500);
        border: none;
        padding: 10px 20px;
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
    .btn-primary-custom:hover { background: var(--blue-600); transform: translateY(-2px); }
    .btn-warning-custom {
        background: var(--amber);
        border: none;
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        cursor: pointer;
        transition: all .2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        width: 100%;
        justify-content: center;
    }
    .btn-warning-custom:hover { background: #d97706; transform: translateY(-2px); }
    .btn-outline-custom {
        background: transparent;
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
    }
    .btn-outline-custom:hover { background: var(--surface-2); border-color: var(--border-med); transform: translateY(-2px); }

    /* Form Actions */
    .form-actions {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        margin-top: 20px;
        padding-top: 16px;
        border-top: 1px solid var(--border);
        flex-wrap: wrap;
    }

    /* Tabla Historial */
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    thead th {
        padding: 12px 14px;
        font-size: .68rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-faint);
        border-bottom: 1px solid var(--border);
        text-align: left;
    }
    tbody td {
        padding: 12px 14px;
        font-size: .8rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover { background: var(--surface-2); }

    /* Info Box */
    .info-box {
        background: rgba(14,165,233,.08);
        border-left: 3px solid var(--teal);
        border-radius: var(--radius-sm);
        padding: 12px 16px;
        margin-top: 16px;
    }
    .info-box i { color: var(--teal); margin-right: 8px; }

    /* Alerts */
    .alert-fixed {
        position: fixed; top: 20px; right: 20px; z-index: 1050;
        max-width: 380px; padding: 13px 18px; border-radius: var(--radius);
        background: var(--surface); border-left: 3px solid;
        box-shadow: var(--shadow-md); animation: slideInRight .3s ease;
        display: flex; align-items: center; gap: 10px; font-size: .84rem;
    }
    @keyframes slideInRight { from { opacity:0; transform: translateX(40px); } to { opacity:1; transform: translateX(0); } }
    .alert-success { border-left-color: var(--emerald); color: var(--emerald); }
    .alert-danger { border-left-color: var(--rose); color: var(--rose); }

    /* Footer */
    .page-footer {
        margin-top: auto; padding-top: 8px;
        display: flex; align-items: center; justify-content: space-between;
        font-size: .78rem; color: var(--text-faint);
    }
    .footer-dot { display: inline-block; width: 5px; height: 5px; border-radius: 50%; background: var(--emerald); margin-right: 6px; animation: blink 2s ease-in-out infinite; }
    @keyframes blink { 0%,100% { opacity:1; } 50% { opacity:.3; } }
    @keyframes fadeInUp { from { opacity:0; transform: translateY(24px); } to { opacity:1; transform: translateY(0); } }

    /* Responsive */
    @media (max-width: 1000px) { .form-grid { grid-template-columns: 1fr; } .form-group.full-width { grid-column: span 1; } }
    @media (max-width: 900px) { .sidebar { width: 240px; } .main-content { padding: 20px; } }
    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .topbar { flex-direction: column; align-items: flex-start; }
        .form-actions { flex-direction: column; }
        .form-actions .btn-primary-custom, .form-actions .btn-outline-custom { justify-content: center; width: 100%; }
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
                    <div class="logo-sub">Panel del Docente</div>
                </div>
            </div>
        </div>

        <div class="profile-card">
            <div class="profile-avatar" onclick="window.location.href='mi_perfil.php'">
                <?php if ($foto_url): ?>
                    <img src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <div class="avatar-initials"><?= e($iniciales) ?></div>
                <?php endif; ?>
            </div>
            <div class="profile-name"><?= e($docente['nombre'] ?? '') ?> <?= e($docente['ap_paterno'] ?? '') ?></div>
            <div class="profile-area"><?= e($docente['area_academica'] ?? 'Sin área') ?></div>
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
            <a href="index.php" class="nav-item"><i class="fas fa-chart-pie"></i> Dashboard</a>
            <a href="postular.php" class="nav-item"><i class="fas fa-paper-plane"></i> Postularme</a>
            <a href="mis_postulaciones.php" class="nav-item"><i class="fas fa-list-check"></i> Mis Postulaciones</a>
            <a href="mi_perfil.php" class="nav-item active"><i class="fas fa-user"></i> Mi Perfil</a>
            <a href="convocatorias.php" class="nav-item"><i class="fas fa-bullhorn"></i> Convocatorias</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn"><i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Mi Perfil</h1>
                <p>Administra tu información personal y académica</p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip"><i class="fas fa-calendar-days"></i> <?= date('d M Y') ?></div>
                <button class="dark-toggle" id="darkToggle"><i class="fas fa-moon" id="darkIcon"></i></button>
            </div>
        </div>

        <!-- Mensajes flotantes -->
        <?php if ($mensaje): ?>
        <div class="alert-fixed alert-success" id="alertMessage">
            <i class="fas fa-check-circle"></i> <?= e($mensaje) ?>
        </div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert-fixed alert-danger" id="alertMessage">
            <i class="fas fa-exclamation-circle"></i> <?= e($error) ?>
        </div>
        <?php endif; ?>
        <?php if ($mensaje_password): ?>
        <div class="alert-fixed alert-success" id="alertMessagePass">
            <i class="fas fa-check-circle"></i> <?= e($mensaje_password) ?>
        </div>
        <?php endif; ?>
        <?php if ($error_password): ?>
        <div class="alert-fixed alert-danger" id="alertMessagePass">
            <i class="fas fa-exclamation-circle"></i> <?= e($error_password) ?>
        </div>
        <?php endif; ?>

        <!-- Grid de dos columnas -->
        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">
            <!-- Columna Izquierda: Información Personal -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <!-- Formulario de datos personales -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-icon"><i class="fas fa-user-edit"></i></div>
                        <div>
                            <div class="card-title">Información Personal</div>
                            <div class="card-subtitle">Actualiza tus datos personales y académicos</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="required">Nombres(s)</label>
                                    <input type="text" name="nombre" class="form-control" required value="<?= e($docente['nombre'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="required">Apellido Paterno</label>
                                    <input type="text" name="ap_paterno" class="form-control" required value="<?= e($docente['ap_paterno'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label>Apellido Materno</label>
                                    <input type="text" name="ap_materno" class="form-control" value="<?= e($docente['ap_materno'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="required">Correo Electrónico</label>
                                    <input type="email" name="correo" class="form-control" required value="<?= e($docente['correo'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label>Teléfono</label>
                                    <input type="tel" name="telefono" class="form-control" value="<?= e($docente['telefono'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label>Área Académica</label>
                                    <select name="id_area_academica" class="form-select">
                                        <option value="">-- Seleccionar área --</option>
                                        <?php foreach ($areas as $area): ?>
                                        <option value="<?= $area['id_area_academica'] ?>"
                                            <?= (($docente['id_area_academica'] ?? '') == $area['id_area_academica']) ? 'selected' : '' ?>>
                                            <?= e($area['nombre'] ?? '') ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Número de Tarjeta</label>
                                    <input type="text" class="form-control" value="<?= e($docente['id_num_tarjeta'] ?? '') ?>" disabled>
                                    <div class="form-text">Identificador único del docente</div>
                                </div>
                                <div class="form-group">
                                    <label>Estado PRODEP</label>
                                    <div>
                                        <span class="badge badge-<?= getEstadoPerfilColor($estado_perfil) ?>">
                                            <?= e($estado_perfil) ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="form-actions">
                                <a href="index.php" class="btn-outline-custom"><i class="fas fa-arrow-left"></i> Volver al Dashboard</a>
                                <button type="submit" name="actualizar" class="btn-primary-custom"><i class="fas fa-save"></i> Guardar Cambios</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Historial del Perfil -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-icon"><i class="fas fa-history"></i></div>
                        <div>
                            <div class="card-title">Historial del Perfil PRODEP</div>
                            <div class="card-subtitle">Registro de cambios de estado</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($historial_perfil)): ?>
                        <div class="table-wrapper">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Fecha de Inicio</th>
                                        <th>Estado</th>
                                        <th>Observaciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($historial_perfil as $historial): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($historial['fecha_inicio'] ?? 'now')) ?></td>
                                        <td>
                                            <span class="badge badge-<?= getEstadoPerfilColor($historial['estado_perfil'] ?? '') ?>">
                                                <?= e($historial['estado_perfil'] ?? 'Sin estado') ?>
                                            </span>
                                        </td>
                                        <td><?= e($historial['observaciones'] ?? 'Sin observaciones') ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-4" style="color: var(--text-faint);">
                            <i class="fas fa-history fa-2x mb-2" style="opacity: 0.4;"></i>
                            <p>No hay historial registrado para tu perfil.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Columna Derecha: Cambio de Contraseña e Información -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <!-- Cambio de Contraseña -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-icon"><i class="fas fa-lock"></i></div>
                        <div>
                            <div class="card-title">Cambiar Contraseña</div>
                            <div class="card-subtitle">Actualiza tu contraseña de acceso</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="" id="passwordForm">
                            <div class="form-group" style="margin-bottom: 16px;">
                                <label class="required">Contraseña Actual</label>
                                <div style="position: relative;">
                                    <input type="password" name="password_actual" class="form-control" required style="padding-right: 40px;">
                                    <button type="button" class="password-toggle" onclick="togglePassword(this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--text-muted);">
                                        <i class="far fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="form-group" style="margin-bottom: 16px;">
                                <label class="required">Nueva Contraseña</label>
                                <div style="position: relative;">
                                    <input type="password" name="password_nueva" class="form-control" required minlength="6" style="padding-right: 40px;">
                                    <button type="button" class="password-toggle" onclick="togglePassword(this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--text-muted);">
                                        <i class="far fa-eye"></i>
                                    </button>
                                </div>
                                <div class="form-text">Mínimo 6 caracteres</div>
                            </div>
                            <div class="form-group" style="margin-bottom: 24px;">
                                <label class="required">Confirmar Nueva Contraseña</label>
                                <div style="position: relative;">
                                    <input type="password" name="password_confirmar" class="form-control" required minlength="6" style="padding-right: 40px;">
                                    <button type="button" class="password-toggle" onclick="togglePassword(this)" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--text-muted);">
                                        <i class="far fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            <button type="submit" name="cambiar_password" class="btn-warning-custom">
                                <i class="fas fa-key"></i> Cambiar Contraseña
                            </button>
                        </form>
                        <div class="info-box">
                            <i class="fas fa-info-circle"></i>
                            <small>Las contraseñas se almacenan de forma segura. Cambia tu contraseña periódicamente por seguridad.</small>
                        </div>
                    </div>
                </div>

                <!-- Información Importante -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-icon"><i class="fas fa-info-circle"></i></div>
                        <div>
                            <div class="card-title">Información Importante</div>
                            <div class="card-subtitle">Recomendaciones y datos clave</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <ul style="margin: 0; padding-left: 20px; color: var(--text-muted); font-size: .75rem; line-height: 1.8;">
                            <li><i class="fas fa-check-circle text-success"></i> Tu número de tarjeta es único e identificador.</li>
                            <li><i class="fas fa-check-circle text-success"></i> El estado de tu perfil determina si puedes postularte.</li>
                            <li><i class="fas fa-check-circle text-success"></i> Los cambios en el área académica afectan las convocatorias disponibles.</li>
                            <li><i class="fas fa-check-circle text-success"></i> El correo electrónico es para comunicación oficial.</li>
                            <li><i class="fas fa-check-circle text-success"></i> Mantén tu información actualizada para recibir notificaciones.</li>
                        </ul>
                        
                        <div class="info-box" style="margin-top: 20px; background: rgba(245,158,11,.08); border-left-color: var(--amber);">
                            <i class="fas fa-tips" style="color: var(--amber);"></i>
                            <small><strong>Estado actual de tu perfil:</strong> <?= e($estado_perfil) ?> — <?= $estado_perfil == 'Vigente' ? 'Puedes postularte a convocatorias activas.' : 'Consulta con el administrador para más información.' ?></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span><span class="footer-dot"></span> ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?></span>
            <span>ID: <?= e($docente['id_num_tarjeta'] ?? '') ?> | Rol: Docente</span>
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
    const alertMsgPass = document.getElementById('alertMessagePass');
    if (alertMsgPass) {
        setTimeout(() => {
            alertMsgPass.style.transition = 'opacity .4s';
            alertMsgPass.style.opacity = '0';
            setTimeout(() => alertMsgPass.remove(), 400);
        }, 4000);
    }

    // Toggle password visibility
    function togglePassword(button) {
        const input = button.parentElement.querySelector('input');
        const icon = button.querySelector('i');
        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    // Deshabilitar envío doble del formulario
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.disabled) {
                submitBtn.disabled = true;
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...';
                setTimeout(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }, 5000);
            }
        });
    });
</script>
</body>
</html>
