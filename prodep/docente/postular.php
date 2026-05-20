<?php
// docente/postular.php - Postular a Convocatorias (Light Tech / Minimalist)
session_start();

// Verificar sesión y rol docente
if (!isset($_SESSION['usuario_id']) || $_SESSION['id_rol'] != 2) {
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

// Función para obtener estado del perfil Prodep del docente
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

// Función para obtener convocatorias activas
function getConvocatoriasActivas($pdo, $id_num_tarjeta) {
    $sql = "SELECT c.*, tc.nombre as tipo_convocatoria, ec.nombre as estatus,
            (SELECT COUNT(*) FROM participacion_convocatoria 
             WHERE id_convocatoria = c.id_convocatoria AND id_num_tarjeta = ?) as ya_postulado
            FROM convocatorias c
            LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
            LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
            WHERE c.id_estatus_convocatoria = 201
            ORDER BY c.fecha_inicio ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    return $stmt->fetchAll();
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
                <p style='color:#7f1d1d;'>No se encontró el usuario con ID: <strong>" . htmlspecialchars($_SESSION['usuario_id']) . "</strong></p>
                <p style='color:#7f1d1d;'>Por favor, contacta al administrador del sistema.</p>
                <hr style='margin:16px 0;border-color:#fecaca;'>
                <a href='../logout.php' style='display:inline-block;padding:10px 20px;background:#dc2626;color:white;text-decoration:none;border-radius:6px;'>🔓 Cerrar sesión</a>
              </div>");
        exit();
    }
    
    // El usuario existe pero no tiene id_num_tarjeta asociado o no hay docente
    $mensaje_error = "No se encontró un docente asociado a este usuario.<br>";
    $mensaje_error .= "<strong>Usuario:</strong> " . htmlspecialchars($usuario['usuario']) . "<br>";
    $mensaje_error .= "<strong>ID de tarjeta asociado:</strong> " . (empty($usuario['id_num_tarjeta']) ? '<span style="color:#dc2626;">No asignado</span>' : htmlspecialchars($usuario['id_num_tarjeta'])) . "<br>";
    
    if (!empty($usuario['id_num_tarjeta'])) {
        $sql_check_docente = "SELECT COUNT(*) FROM docentes WHERE id_num_tarjeta = ?";
        $stmt_doc = $pdo->prepare($sql_check_docente);
        $stmt_doc->execute([$usuario['id_num_tarjeta']]);
        $docente_exists = $stmt_doc->fetchColumn();
        
        if (!$docente_exists) {
            $mensaje_error .= "<strong>⚠️ Problema detectado:</strong> El ID de tarjeta <strong>" . htmlspecialchars($usuario['id_num_tarjeta']) . "</strong> existe en la tabla usuarios pero NO existe en la tabla docentes.<br>";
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

// Obtener datos adicionales
$estado_perfil = getEstadoPerfilDocente($docente['id_num_tarjeta'] ?? '', $pdo);
$puede_postular = true;
$razon_restriccion = '';

// Solo advertencia informativa, no bloqueo
$mensaje_advertencia = '';
if ($estado_perfil != 'Vigente') {
    $mensaje_advertencia = "Tu perfil Prodep está en estado: <strong>$estado_perfil</strong>. Aunque puedes postularte, los estados no vigentes podrían afectar tu evaluación.";
}

// Obtener convocatorias activas
$convocatorias_activas = getConvocatoriasActivas($pdo, $docente['id_num_tarjeta'] ?? '');

// Directorio de uploads para foto de perfil
$upload_dir_abs = dirname(__DIR__) . '/uploads/perfiles/';
$upload_dir_url = '../uploads/perfiles/';
$foto_nombre = $_SESSION['foto_perfil_nombre'] ?? '';
$foto_url = '';
if ($foto_nombre && file_exists($upload_dir_abs . $foto_nombre)) {
    $foto_url = $upload_dir_url . $foto_nombre;
}

// Procesar postulación
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['postular'])) {
    $id_convocatoria = $_POST['id_convocatoria'] ?? '';
    
    if (empty($id_convocatoria)) {
        $error = "Debes seleccionar una convocatoria.";
    } else {
        // Verificar si ya está postulado
        $sql_check = "SELECT COUNT(*) as cuenta FROM participacion_convocatoria 
                     WHERE id_num_tarjeta = ? AND id_convocatoria = ?";
        $stmt_check = $pdo->prepare($sql_check);
        $stmt_check->execute([$docente['id_num_tarjeta'] ?? '', $id_convocatoria]);
        $check = $stmt_check->fetch(PDO::FETCH_ASSOC);
        
        if ($check['cuenta'] > 0) {
            $error = "Ya te has postulado a esta convocatoria.";
        } else {
            // Verificar si la convocatoria sigue activa
            $sql_conv = "SELECT fecha_inicio, fecha_fin, id_estatus_convocatoria 
                        FROM convocatorias 
                        WHERE id_convocatoria = ?";
            $stmt_conv = $pdo->prepare($sql_conv);
            $stmt_conv->execute([$id_convocatoria]);
            $convocatoria = $stmt_conv->fetch(PDO::FETCH_ASSOC);
            
            if (!$convocatoria) {
                $error = "La convocatoria seleccionada no existe.";
            } elseif ($convocatoria['id_estatus_convocatoria'] != 201) {
                $error = "La convocatoria seleccionada ya no está disponible.";
            } else {
                $hoy = date('Y-m-d');
                if ($hoy < $convocatoria['fecha_inicio']) {
                    $error = "La convocatoria aún no ha iniciado.";
                } elseif ($hoy > $convocatoria['fecha_fin']) {
                    $error = "La convocatoria ha finalizado.";
                } else {
                    try {
                        $pdo->beginTransaction();
                        $sql_insert = "INSERT INTO participacion_convocatoria 
                                     (id_num_tarjeta, id_convocatoria, id_estado_convocatoria_docente, fecha_registro) 
                                     VALUES (?, ?, 1, NOW())";
                        $stmt_insert = $pdo->prepare($sql_insert);
                        $stmt_insert->execute([$docente['id_num_tarjeta'] ?? '', $id_convocatoria]);
                        $pdo->commit();
                        $mensaje = "¡Postulación realizada con éxito! Tu solicitud está en revisión.";
                        // Actualizar lista de convocatorias
                        $convocatorias_activas = getConvocatoriasActivas($pdo, $docente['id_num_tarjeta'] ?? '');
                    } catch (PDOException $e) {
                        $pdo->rollBack();
                        $error = "Error al realizar la postulación: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

// Detalle de convocatoria específica
$convocatoria_detalle = null;
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $sql_detalle = "SELECT c.*, t.nombre as tipo_convocatoria, ec.nombre as estatus
                    FROM convocatorias c
                    LEFT JOIN tipos_convocatorias t ON c.id_tipo_convocatoria = t.id_tipo_convocatoria
                    LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
                    WHERE c.id_convocatoria = ? AND c.id_estatus_convocatoria = 201";
    $stmt_detalle = $pdo->prepare($sql_detalle);
    $stmt_detalle->execute([$_GET['id']]);
    $convocatoria_detalle = $stmt_detalle->fetch(PDO::FETCH_ASSOC);
}

// Preparar datos del usuario
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Docente',
    'nombre_completo' => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '') . ' ' . ($docente['ap_materno'] ?? '')),
    'nombre_corto' => trim(($docente['nombre'] ?? '') . ' ' . ($docente['ap_paterno'] ?? '')),
    'area_academica' => $docente['area_academica'] ?? 'Sin área',
    'id_num_tarjeta' => $docente['id_num_tarjeta'] ?? '',
    'correo' => $docente['correo'] ?? '',
    'telefono' => $docente['telefono'] ?? '',
    'iniciales' => strtoupper(substr($docente['nombre'] ?? 'D', 0, 1) . substr($docente['ap_paterno'] ?? 'O', 0, 1))
];

// Función para escapar datos
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

// Función para obtener color del estado del perfil
function getEstadoPerfilColor($estado) {
    $e = strtolower($estado ?? '');
    if (strpos($e, 'vigente') !== false) return 'success';
    if (strpos($e, 'evalu') !== false) return 'warning';
    if (strpos($e, 'pendiente') !== false) return 'info';
    if (strpos($e, 'rechaz') !== false) return 'danger';
    if (strpos($e, 'no vigente') !== false) return 'secondary';
    return 'secondary';
}

// Función para obtener color de días restantes
function getDiasColor($dias) {
    if ($dias <= 3) return 'danger';
    if ($dias <= 7) return 'warning';
    return 'success';
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Postularme — ProDep</title>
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

    /* Warning Banner */
    .warning-banner {
        background: linear-gradient(135deg, rgba(245,158,11,.08), rgba(245,158,11,.02));
        border-left: 4px solid var(--amber);
        border-radius: var(--radius); padding: 14px 20px;
        display: flex; align-items: center; gap: 12px;
        animation: fadeInUp .5s both;
    }
    .warning-banner i { font-size: 1.4rem; color: var(--amber); }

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

    /* Info Grid */
    .info-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
    .info-item { display: flex; flex-direction: column; gap: 4px; }
    .info-label { font-size: .65rem; font-weight: 600; text-transform: uppercase; letter-spacing: .07em; color: var(--text-muted); }
    .info-value { font-size: .85rem; font-weight: 600; color: var(--text-primary); }

    /* Convocatorias Grid */
    .convocatorias-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 20px;
        margin-top: 8px;
    }
    .conv-card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        overflow: hidden;
        transition: all .3s ease;
        animation: fadeInUp .5s both;
    }
    .conv-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-md);
    }
    .conv-card-header {
        background: linear-gradient(135deg, var(--blue-700), var(--blue-600));
        padding: 14px 18px;
        color: white;
    }
    .conv-card-header .badge {
        background: rgba(255,255,255,0.2);
        color: white;
    }
    .conv-card-body { padding: 18px; }
    .conv-card-body h6 {
        font-size: .9rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 12px;
        line-height: 1.4;
    }
    .conv-meta {
        font-size: .75rem;
        color: var(--text-muted);
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .conv-meta i { width: 14px; color: var(--blue-400); }

    /* Buttons */
    .btn-primary-custom, .btn-success-custom {
        padding: 8px 16px; border-radius: var(--radius-sm);
        font-size: .75rem; font-weight: 600; text-decoration: none;
        display: inline-flex; align-items: center; gap: 6px;
        border: none; cursor: pointer; transition: all .2s;
    }
    .btn-primary-custom { background: var(--blue-500); color: #fff; }
    .btn-primary-custom:hover { background: var(--blue-600); transform: translateY(-2px); }
    .btn-success-custom { background: var(--emerald); color: #fff; }
    .btn-success-custom:hover { background: #0d9488; transform: translateY(-2px); }
    .btn-outline-custom {
        background: transparent;
        border: 1px solid var(--border);
        padding: 6px 12px;
        border-radius: var(--radius-sm);
        font-size: .7rem;
        color: var(--text-muted);
        text-decoration: none;
        transition: all .2s;
    }
    .btn-outline-custom:hover { background: var(--surface-2); border-color: var(--border-med); }

    /* Badges */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px; font-size: .68rem; font-weight: 600;
    }
    .badge-success { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-warning { background: rgba(245,158,11,.12); color: var(--amber); border: 1px solid rgba(245,158,11,.2); }
    .badge-info { background: rgba(14,165,233,.12); color: var(--teal); border: 1px solid rgba(14,165,233,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }

    /* Modal de Foto de Perfil */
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
        max-width: 420px; width: 90%;
        background: var(--surface);
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 24px 80px rgba(0,0,0,.5);
        transform: scale(.88);
        transition: transform .3s cubic-bezier(0.22,1,0.36,1);
    }
    .photo-modal-overlay.open .photo-modal-box { transform: scale(1); }

    .photo-modal-header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 14px 18px;
        border-bottom: 1px solid var(--border);
    }
    .photo-modal-header span {
        font-family: 'Sora',sans-serif; font-size: .88rem; font-weight: 600;
        color: var(--text-primary);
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
        padding: 24px;
        gap: 16px;
    }
    .photo-modal-img-wrap {
        width: 200px; height: 200px;
        border-radius: 50%;
        overflow: hidden;
        box-shadow: 0 8px 32px rgba(37,99,235,.25);
        border: 4px solid var(--blue-500);
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        display: flex; align-items: center; justify-content: center;
    }
    .photo-modal-img-wrap img { width: 100%; height: 100%; object-fit: cover; }
    .photo-modal-initials-lg {
        font-size: 4rem; font-weight: 700; color: #fff; letter-spacing: .03em;
    }
    .photo-modal-name {
        font-family: 'Sora',sans-serif; font-size: 1rem; font-weight: 600;
        color: var(--text-primary); text-align: center;
    }
    .photo-modal-actions {
        display: flex; gap: 10px; flex-wrap: wrap; justify-content: center;
        padding: 0 24px 20px;
    }

    /* Modal de confirmación de postulación */
    .modal-overlay {
        position: fixed; top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center;
        z-index: 1000; animation: fadeIn 0.2s ease;
    }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    .modal-container {
        background: var(--surface); border-radius: var(--radius);
        width: 90%; max-width: 650px; max-height: 90vh; overflow-y: auto;
        box-shadow: var(--shadow-md); animation: modalIn 0.3s ease;
    }
    @keyframes modalIn { from { transform: scale(0.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    .modal-header {
        padding: 18px 24px; border-bottom: 1px solid var(--border);
        display: flex; justify-content: space-between; align-items: center;
    }
    .modal-header h3 { font-family: 'Sora',sans-serif; font-size: 1rem; color: var(--text-primary); }
    .modal-close { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: var(--text-muted); }
    .modal-body { padding: 24px; }
    .modal-footer { padding: 16px 24px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px; }

    /* Checkbox */
    .checkbox-wrapper { display: flex; align-items: center; gap: 10px; margin: 20px 0; }
    .checkbox-wrapper input { width: 18px; height: 18px; cursor: pointer; }
    .checkbox-wrapper label { font-size: .85rem; color: var(--text-body); cursor: pointer; }

    /* Alert Fixed */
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

    /* Empty State */
    .empty-state {
        text-align: center; padding: 48px 24px;
        color: var(--text-faint);
    }
    .empty-state i { font-size: 3rem; margin-bottom: 16px; opacity: .4; }

    /* Responsive */
    @media (max-width: 1000px) { .info-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 900px) { .sidebar { width: 240px; } .main-content { padding: 20px; } }
    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .info-grid { grid-template-columns: 1fr; }
        .convocatorias-grid { grid-template-columns: 1fr; }
        .topbar { flex-direction: column; align-items: flex-start; }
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
            <!-- Avatar: al hacer clic abre modal con la foto -->
            <div class="profile-avatar" id="avatarContainer" onclick="openPhotoModal()">
                <?php if ($foto_url): ?>
                    <img id="avatarImg" src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <div class="avatar-initials" id="avatarInitials"><?= e($user_info['iniciales']) ?></div>
                <?php endif; ?>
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
            <a href="index.php" class="nav-item"><i class="fas fa-chart-pie"></i> Dashboard</a>
            <a href="postular.php" class="nav-item active"><i class="fas fa-paper-plane"></i> Postularme</a>
            <a href="mis_postulaciones.php" class="nav-item"><i class="fas fa-list-check"></i> Mis Postulaciones</a>
            <a href="mi_perfil.php" class="nav-item"><i class="fas fa-user"></i> Mi Perfil</a>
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
                <h1>Postularme a Convocatorias</h1>
                <p>Selecciona una convocatoria activa para postularte</p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip"><i class="fas fa-calendar-days"></i> <?= date('d M Y') ?></div>
                <button class="dark-toggle" id="darkToggle"><i class="fas fa-moon" id="darkIcon"></i></button>
            </div>
        </div>

        <!-- Mensajes -->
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

        <!-- Solo advertencia cuando el estado NO es Vigente -->
        <?php if ($mensaje_advertencia): ?>
        <div class="warning-banner">
            <i class="fas fa-exclamation-triangle"></i>
            <div><strong>Aviso</strong><p><?= $mensaje_advertencia ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Información del Docente -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-user-check"></i></div>
                    <div>
                        <div class="card-title">Datos del Postulante</div>
                        <div class="card-subtitle">Información para la postulación</div>
                    </div>
                </div>
                <a href="mi_perfil.php" class="btn-outline-custom"><i class="fas fa-edit"></i> Ver mi perfil</a>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <div class="info-item"><span class="info-label">Nombre completo</span><span class="info-value"><?= e($user_info['nombre_completo']) ?></span></div>
                    <div class="info-item"><span class="info-label">ID de tarjeta</span><span class="info-value"><?= e($user_info['id_num_tarjeta']) ?></span></div>
                    <div class="info-item"><span class="info-label">Área académica</span><span class="info-value"><?= e($user_info['area_academica']) ?></span></div>
                    <div class="info-item"><span class="info-label">Estado Prodep</span><span class="info-value"><span class="badge badge-<?= getEstadoPerfilColor($estado_perfil) ?>"><?= e($estado_perfil) ?></span></span></div>
                </div>
            </div>
        </div>

        <!-- Lista de Convocatorias Activas -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-bullhorn"></i></div>
                    <div>
                        <div class="card-title">Convocatorias Disponibles</div>
                        <div class="card-subtitle"><?= count($convocatorias_activas) ?> convocatorias activas</div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($convocatorias_activas)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h4>No hay convocatorias activas</h4>
                    <p>Actualmente no hay convocatorias disponibles para postulación.</p>
                </div>
                <?php else: ?>
                <div class="convocatorias-grid">
                    <?php foreach ($convocatorias_activas as $conv): 
                        $dias_restantes = floor((strtotime($conv['fecha_fin'] ?? 'now') - time()) / (60 * 60 * 24));
                        $dias_color = getDiasColor($dias_restantes);
                        $ya_postulado = isset($conv['ya_postulado']) && $conv['ya_postulado'] > 0;
                    ?>
                    <div class="conv-card">
                        <div class="conv-card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge"><?= e($conv['tipo_convocatoria'] ?? 'General') ?></span>
                                <?php if ($ya_postulado): ?>
                                    <span class="badge" style="background: rgba(255,255,255,0.2);"><i class="fas fa-check"></i> Postulado</span>
                                <?php else: ?>
                                    <span class="badge" style="background: rgba(255,255,255,0.2);"><i class="fas fa-bolt"></i> Disponible</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="conv-card-body">
                            <h6><?= e(substr($conv['descripcion'] ?? '', 0, 70)) ?><?= strlen($conv['descripcion'] ?? '') > 70 ? '...' : '' ?></h6>
                            <div class="conv-meta"><i class="fas fa-calendar"></i> <?= date('d/m/Y', strtotime($conv['fecha_inicio'])) ?> — <?= date('d/m/Y', strtotime($conv['fecha_fin'])) ?></div>
                            <div class="conv-meta">
                                <i class="fas fa-clock text-<?= $dias_color ?>"></i>
                                <span class="text-<?= $dias_color ?>"><?= ($dias_restantes > 0) ? "$dias_restantes días restantes" : "Último día" ?></span>
                            </div>
                            <?php if ($ya_postulado): ?>
                                <div class="text-center mt-3"><span class="badge badge-secondary"><i class="fas fa-check"></i> Ya te has postulado</span></div>
                            <?php else: ?>
                                <div class="mt-3">
                                    <a href="postular.php?id=<?= $conv['id_convocatoria'] ?>" class="btn-success-custom w-100 justify-content-center"><i class="fas fa-paper-plane"></i> Postularme</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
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

<!-- Modal de Foto de Perfil (con botones Editar perfil y Cerrar) -->
<div class="photo-modal-overlay" id="photoModal" onclick="closePhotoModalOnOverlay(event)">
    <div class="photo-modal-box" id="photoModalBox">
        <div class="photo-modal-header">
            <span><i class="fas fa-user-circle" style="margin-right:7px;color:var(--blue-500);"></i>Foto de perfil</span>
            <button class="photo-modal-close" onclick="closePhotoModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="photo-modal-body">
            <div class="photo-modal-img-wrap" id="photoModalImgWrap">
                <?php if ($foto_url): ?>
                    <img src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <div class="photo-modal-initials-lg"><?= e($user_info['iniciales']) ?></div>
                <?php endif; ?>
            </div>
            <div class="photo-modal-name"><?= e($user_info['nombre_completo']) ?></div>
        </div>
        <div class="photo-modal-actions">
            <a href="mi_perfil.php" class="btn-primary-custom" style="font-size:.78rem;padding:8px 14px;text-decoration:none;">
                <i class="fas fa-edit"></i> Editar perfil
            </a>
            <button class="btn-outline-custom" onclick="closePhotoModal();" style="font-size:.78rem;padding:8px 14px;">
                Cerrar
            </button>
        </div>
    </div>
</div>

<!-- Modal de confirmación de postulación -->
<?php if ($convocatoria_detalle && $puede_postular): ?>
<div class="modal-overlay" id="postularModal">
    <div class="modal-container">
        <div class="modal-header">
            <h3><i class="fas fa-paper-plane"></i> Confirmar Postulación</h3>
            <a href="postular.php" class="modal-close">&times;</a>
        </div>
        <form method="POST" action="">
            <div class="modal-body">
                <input type="hidden" name="id_convocatoria" value="<?= $convocatoria_detalle['id_convocatoria'] ?? '' ?>">
                
                <div class="alert-info" style="background: rgba(14,165,233,.08); border: 1px solid rgba(14,165,233,.2); border-radius: var(--radius-sm); padding: 16px; margin-bottom: 20px;">
                    <h6 style="margin-bottom: 12px;"><i class="fas fa-info-circle"></i> Detalles de la convocatoria</h6>
                    <p><strong>Tipo:</strong> <?= e($convocatoria_detalle['tipo_convocatoria'] ?? '') ?></p>
                    <p><strong>Fechas:</strong> <?= date('d/m/Y', strtotime($convocatoria_detalle['fecha_inicio'] ?? '')) ?> — <?= date('d/m/Y', strtotime($convocatoria_detalle['fecha_fin'] ?? '')) ?></p>
                    <p><strong>Descripción:</strong> <?= e(substr($convocatoria_detalle['descripcion'] ?? '', 0, 150)) ?>...</p>
                </div>

                <div class="alert-warning" style="background: rgba(245,158,11,.08); border: 1px solid rgba(245,158,11,.2); border-radius: var(--radius-sm); padding: 12px; margin-bottom: 20px;">
                    <i class="fas fa-info-circle"></i> Tu estado Prodep: <strong><?= e($estado_perfil) ?></strong> — Esto es solo informativo.
                </div>

                <div class="checkbox-wrapper">
                    <input type="checkbox" id="confirmarPostulacion" required>
                    <label for="confirmarPostulacion">Confirmo que deseo postularme a esta convocatoria.</label>
                </div>
            </div>
            <div class="modal-footer">
                <a href="postular.php" class="btn-outline-custom">Cancelar</a>
                <button type="submit" name="postular" class="btn-success-custom" id="submitBtn" disabled><i class="fas fa-paper-plane"></i> Confirmar Postulación</button>
            </div>
        </form>
    </div>
</div>
<script>
    // Habilitar botón solo si se marca el checkbox
    const checkbox = document.getElementById('confirmarPostulacion');
    const submitBtn = document.getElementById('submitBtn');
    if (checkbox && submitBtn) {
        checkbox.addEventListener('change', function() {
            submitBtn.disabled = !this.checked;
        });
    }
    // Cerrar modal con Escape
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            window.location.href = 'postular.php';
        }
    });
</script>
<?php endif; ?>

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
            alertMsg.style.transition = 'opacity .4s';
            alertMsg.style.opacity = '0';
            setTimeout(() => alertMsg.remove(), 400);
        }, 4000);
    }

    /* ── MODAL DE FOTO DE PERFIL ── */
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
</script>
</body>
</html>
