<?php
// admin/crear_docente.php - Registrar Nuevo Docente (Light Tech / Minimalist)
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

// Función para generar nombre de usuario automáticamente
function generarNombreUsuario($nombre, $ap_paterno, $pdo) {
    $nombre_clean = strtolower(trim($nombre));
    $ap_clean = strtolower(trim($ap_paterno));
    
    $buscar = ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ', ' ', '-', '.'];
    $reemplazar = ['a', 'e', 'i', 'o', 'u', 'n', 'a', 'e', 'i', 'o', 'u', 'n', '', '', ''];
    $nombre_clean = str_replace($buscar, $reemplazar, $nombre_clean);
    $ap_clean = str_replace($buscar, $reemplazar, $ap_clean);
    
    $base_usuario = $nombre_clean . '.' . $ap_clean;
    $usuario_final = $base_usuario;
    $contador = 1;
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE usuario = ?");
    $stmt->execute([$usuario_final]);
    while ($stmt->fetchColumn() > 0) {
        $usuario_final = $base_usuario . $contador;
        $contador++;
        $stmt->execute([$usuario_final]);
    }
    
    return $usuario_final;
}

// Obtener áreas académicas
$areas = $pdo->query("SELECT id_area_academica, nombre FROM areas_academicas ORDER BY nombre")->fetchAll();

// Obtener roles disponibles (1=Admin, 2=Docente, 3=Líder, 4=Colaborador, 5=Miembro Externo)
$roles = $pdo->query("SELECT id_rol, nombre FROM roles ORDER BY id_rol")->fetchAll();

// Obtener estados de perfil
$estados_perfil = $pdo->query("SELECT id_estados_perfiles, nombre FROM estados_perfiles ORDER BY nombre")->fetchAll();

$mensaje = '';
$tipo_mensaje = '';

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo->beginTransaction();
    
    try {
        // ===== Datos del formulario =====
        $id_num_tarjeta = trim($_POST['id_num_tarjeta']);  // MANUAL
        $nombre = trim($_POST['nombre']);
        $ap_paterno = trim($_POST['ap_paterno']);
        $ap_materno = trim($_POST['ap_materno'] ?? '');
        $correo = trim($_POST['correo']);
        $telefono = trim($_POST['telefono'] ?? '');
        $id_area_academica = (int)$_POST['id_area_academica'];
        $clave_plaza = trim($_POST['clave_plaza'] ?? '');
        $contrasena = trim($_POST['contrasena']);
        $id_rol = (int)$_POST['id_rol'];
        $id_estado_perfil = (int)$_POST['id_estado_perfil'];
        
        // ===== VALIDACIONES =====
        if (empty($id_num_tarjeta)) {
            throw new Exception("Debes ingresar un número de tarjeta/ID");
        }
        
        if (empty($id_area_academica) || $id_area_academica <= 0) {
            throw new Exception("Debes seleccionar un área académica");
        }
        
        if ($id_rol <= 0) {
            throw new Exception("Debes seleccionar un rol para el usuario");
        }
        
        // Verificar si número de tarjeta ya existe
        $stmt = $pdo->prepare("SELECT id_num_tarjeta FROM docentes WHERE id_num_tarjeta = ?");
        $stmt->execute([$id_num_tarjeta]);
        if ($stmt->fetch()) {
            throw new Exception("El número de tarjeta ya está registrado");
        }
        
        if ($id_estado_perfil <= 0) {
            throw new Exception("Debes seleccionar un estado inicial para el perfil Prodep");
        }
        
        // ===== 1. GENERAR NOMBRE DE USUARIO AUTOMÁTICAMENTE =====
        $usuario_automatico = generarNombreUsuario($nombre, $ap_paterno, $pdo);
        
        // ============================================================
        // 🔧 ORDEN CORREGIDO: Primero DOCENTE, luego USUARIO
        // ============================================================
        
        // ===== 2. CREAR DOCENTE PRIMERO (para que exista el id_num_tarjeta) =====
        $sql_docente = "INSERT INTO docentes 
            (id_num_tarjeta, nombre, ap_paterno, ap_materno, correo, telefono, 
             id_area_academica, clave_plaza, fecha_registro) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE())";
        
        $stmt = $pdo->prepare($sql_docente);
        $stmt->execute([
            $id_num_tarjeta, $nombre, $ap_paterno, $ap_materno, 
            $correo, $telefono, $id_area_academica, $clave_plaza
        ]);
        
        // ===== 3. CREAR USUARIO (ahora el id_num_tarjeta ya existe en docentes) =====
        $sql_usuario = "INSERT INTO usuarios (usuario, contrasena, id_rol, id_num_tarjeta) VALUES (?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql_usuario);
        $stmt->execute([$usuario_automatico, $contrasena, $id_rol, $id_num_tarjeta]);
        $id_usuario = $pdo->lastInsertId();
        
        // ===== 4. CREAR PERFIL PRODEP =====
        $sql_perfil = "INSERT INTO perfiles_deseables 
            (fecha_inicio, id_num_tarjeta, id_estados_perfiles) 
            VALUES (CURDATE(), ?, ?)";
        
        $stmt = $pdo->prepare($sql_perfil);
        $stmt->execute([$id_num_tarjeta, $id_estado_perfil]);
        
        $pdo->commit();
        
        // Obtener nombre del rol para el mensaje
        $nombre_rol = '';
        foreach ($roles as $rol) {
            if ($rol['id_rol'] == $id_rol) {
                $nombre_rol = $rol['nombre'];
                break;
            }
        }
        
        $_SESSION['mensaje'] = "✅ Docente creado exitosamente. Usuario: {$usuario_automatico} | Rol: {$nombre_rol} | ID Tarjeta: {$id_num_tarjeta}";
        $_SESSION['tipo_mensaje'] = 'success';
        header("Location: docentes.php");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $mensaje = '❌ Error: ' . $e->getMessage();
        $tipo_mensaje = 'danger';
    }
}

// Obtener datos del usuario para el perfil en sidebar
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Admin',
    'nombre_completo' => $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador',
    'rol_nombre' => $_SESSION['nombre_rol'] ?? 'Admin'
];

// Función para escapar datos
function e($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Docente — ProDep</title>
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

    .form-container {
        max-width: 1000px;
        margin: 0 auto;
        width: 100%;
    }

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

    .form-section {
        padding: 20px 24px;
        border-bottom: 1px solid var(--border);
    }

    .form-section:last-child {
        border-bottom: none;
    }

    .section-title {
        font-family: 'Sora', sans-serif;
        font-size: .85rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--border);
    }

    .section-title i {
        color: var(--blue-500);
        font-size: 1rem;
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

    .password-wrapper {
        position: relative;
        display: flex;
        align-items: center;
    }

    .password-wrapper .form-control {
        flex: 1;
        padding-right: 40px;
    }

    .password-toggle {
        position: absolute;
        right: 12px;
        background: none;
        border: none;
        cursor: pointer;
        color: var(--text-muted);
        font-size: 1rem;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color .2s;
    }

    .password-toggle:hover {
        color: var(--blue-500);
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

    .form-text {
        font-size: .7rem;
        color: var(--text-faint);
        margin-top: 4px;
    }

    .alert-info {
        background: rgba(14,165,233,.08);
        border: 1px solid rgba(14,165,233,.2);
        border-radius: var(--radius-sm);
        padding: 14px 16px;
        font-size: .75rem;
        color: var(--teal);
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }

    .alert-info i {
        margin-top: 2px;
    }

    .form-actions {
        padding: 20px 24px;
        background: var(--surface-2);
        display: flex;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        border-top: 1px solid var(--border);
    }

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

    .btn-outline-custom {
        background: transparent;
        border: 1px solid var(--border);
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-muted);
        cursor: pointer;
        transition: all .2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-outline-custom:hover {
        background: var(--surface-2);
        border-color: var(--blue-500);
        color: var(--blue-500);
    }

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
        .form-actions { flex-direction: column-reverse; }
        .form-actions .btn-primary-custom,
        .form-actions .btn-secondary-custom,
        .form-actions .btn-outline-custom { justify-content: center; width: 100%; }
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
            <a href="estados_perfil.php" class="nav-item">
                <i class="fas fa-chart-line"></i>
                Estados Prodep
            </a>
            <a href="docentes.php" class="nav-item active">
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
                <h1>Registrar Nuevo Usuario</h1>
                <p>Formulario unificado - Crear usuario, docente y perfil Prodep simultáneamente</p>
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
        <div class="alert-fixed alert-<?= $tipo_mensaje ?>" id="alertMessage">
            <?= e($mensaje) ?>
        </div>
        <?php endif; ?>

        <!-- Formulario -->
        <div class="form-container">
            <div class="card">
                <div class="card-header">
                    <div class="card-header-left">
                        <div class="card-header-icon"><i class="fas fa-user-plus"></i></div>
                        <div>
                            <div class="card-title">Formulario de Registro</div>
                            <div class="card-subtitle">Completa todos los campos obligatorios (*)</div>
                        </div>
                    </div>
                    <a href="docentes.php" class="btn-secondary-custom">
                        <i class="fas fa-arrow-left"></i> Volver
                    </a>
                </div>

                <form method="POST" id="formDocente">
                    <!-- Datos de Acceso (con Rol y Contraseña) -->
                    <div class="form-section">
                        <div class="section-title">
                            <i class="fas fa-key"></i>
                            Datos de Acceso
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="required">Rol del Usuario</label>
                                <select class="form-select" name="id_rol" required>
                                    <option value="">Seleccionar rol...</option>
                                    <?php foreach ($roles as $rol): ?>
                                        <option value="<?= $rol['id_rol'] ?>">
                                            <?= e($rol['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="form-text">Define los permisos y nivel de acceso</span>
                            </div>
                            <div class="form-group">
                                <label class="required">Contraseña</label>
                                <div class="password-wrapper">
                                    <input type="password" class="form-control" id="password" name="contrasena" required minlength="4">
                                    <button type="button" class="password-toggle" id="togglePassword">
                                        <i class="far fa-eye"></i>
                                    </button>
                                </div>
                                <span class="form-text">Mínimo 4 caracteres</span>
                            </div>
                            <div class="alert-info" style="grid-column: span 2;">
                                <i class="fas fa-info-circle"></i>
                                <span><strong>Nombre de usuario generado automáticamente:</strong> Se creará usando el formato <code>nombre.apellido_paterno</code> basado en los datos personales que ingreses a continuación. No es necesario escribirlo manualmente.</span>
                            </div>
                        </div>
                    </div>

                    <!-- Datos Personales -->
                    <div class="form-section">
                        <div class="section-title">
                            <i class="fas fa-user"></i>
                            Datos Personales
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="required">Número de Tarjeta/ID</label>
                                <input type="text" class="form-control" name="id_num_tarjeta" 
                                       placeholder="Ej: T0001, 12345, DOC-001" required>
                                <span class="form-text">ID único del docente (ingreso manual por el administrador)</span>
                            </div>
                            <div class="form-group">
                                <label class="required">Correo Electrónico</label>
                                <input type="email" class="form-control" name="correo" required placeholder="ejemplo@universidad.edu.mx">
                            </div>
                            <div class="form-group">
                                <label class="required">Nombre(s)</label>
                                <input type="text" class="form-control" name="nombre" required placeholder="Juan">
                                <span class="form-text">Se usará para generar el nombre de usuario</span>
                            </div>
                            <div class="form-group">
                                <label class="required">Apellido Paterno</label>
                                <input type="text" class="form-control" name="ap_paterno" required placeholder="Pérez">
                                <span class="form-text">Se usará para generar el nombre de usuario</span>
                            </div>
                            <div class="form-group">
                                <label>Apellido Materno</label>
                                <input type="text" class="form-control" name="ap_materno" placeholder="García">
                            </div>
                            <div class="form-group">
                                <label>Teléfono</label>
                                <input type="tel" class="form-control" name="telefono" placeholder="55 1234 5678">
                            </div>
                            <div class="form-group">
                                <label class="required">Área Académica</label>
                                <select class="form-select" name="id_area_academica" required>
                                    <option value="">Seleccionar área...</option>
                                    <?php foreach ($areas as $area): ?>
                                        <option value="<?= $area['id_area_academica'] ?>"><?= e($area['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <!-- NUEVO CAMPO: Clave de Plaza -->
                            <div class="form-group">
                                <label>Clave de Plaza</label>
                                <input type="text" class="form-control" name="clave_plaza" 
                                       placeholder="Ej: P001, PLAZA-001, T-2024">
                                <span class="form-text">Identificador de la plaza laboral</span>
                            </div>
                        </div>
                    </div>

                    <!-- Perfil Prodep -->
                    <div class="form-section">
                        <div class="section-title">
                            <i class="fas fa-id-card"></i>
                            Perfil Prodep Inicial
                        </div>
                        <div class="form-grid">
                            <div class="form-group full-width">
                                <label class="required">Estado Inicial del Perfil</label>
                                <select class="form-select" name="id_estado_perfil" required>
                                    <option value="">Seleccionar estado inicial...</option>
                                    <?php foreach ($estados_perfil as $estado): ?>
                                        <option value="<?= $estado['id_estados_perfiles'] ?>">
                                            <?= e($estado['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="form-text">
                                    <strong>Nota:</strong> Solo usuarios con estado <span class="badge badge-success">Vigente</span> podrán postularse a convocatorias activas.
                                </span>
                            </div>
                            <div class="full-width">
                                <div class="alert-info">
                                    <i class="fas fa-info-circle"></i>
                                    <span>El perfil Prodep se crea automáticamente con el estado seleccionado. Posteriormente podrás cambiarlo desde la gestión de usuarios.</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Botones de acción -->
                    <div class="form-actions">
                        <a href="docentes.php" class="btn-secondary-custom">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                        <div style="display: flex; gap: 12px;">
                            <button type="reset" class="btn-outline-custom">
                                <i class="fas fa-redo"></i> Limpiar
                            </button>
                            <button type="submit" class="btn-primary-custom">
                                <i class="fas fa-save"></i> Guardar Usuario
                            </button>
                        </div>
                    </div>
                </form>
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

    // Toggle password visibility
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.querySelector('i').classList.toggle('fa-eye');
            this.querySelector('i').classList.toggle('fa-eye-slash');
        });
    }
</script>
</body>
</html>
