<?php
// admin/lineas_investigacion.php - Líneas de Investigación (Light Tech / Minimalist)
session_start();

// Verificar autenticación y rol de administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['id_rol']) || $_SESSION['id_rol'] != 1) {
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

// Directorio para fotos de perfil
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

// ==============================================
// PROCESAMIENTO DEL FORMULARIO DE CREACIÓN
// ==============================================
$mensaje_form = '';
$tipo_mensaje_form = '';
$mostrar_formulario = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_linea'])) {
    $id_linea = trim($_POST['id_linea_investigacion'] ?? '');
    $nombre = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    
    // Validaciones básicas
    if (empty($id_linea)) {
        $mensaje_form = "❌ La clave de la línea de investigación es requerida.";
        $tipo_mensaje_form = 'danger';
        $mostrar_formulario = true;
    } elseif (empty($nombre)) {
        $mensaje_form = "❌ El nombre de la línea de investigación es requerido.";
        $tipo_mensaje_form = 'danger';
        $mostrar_formulario = true;
    } else {
        try {
            // Verificar si la clave ya existe
            $check = $pdo->prepare("SELECT COUNT(*) FROM linea_investigacion WHERE id_linea_investigacion = ?");
            $check->execute([$id_linea]);
            if ($check->fetchColumn() > 0) {
                $mensaje_form = "❌ La clave '$id_linea' ya está registrada. Por favor, usa una clave diferente.";
                $tipo_mensaje_form = 'danger';
                $mostrar_formulario = true;
            } else {
                // Insertar nueva línea de investigación
                $sql_insert = "INSERT INTO linea_investigacion (id_linea_investigacion, nombre, descripcion) VALUES (?, ?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);
                $stmt_insert->execute([$id_linea, $nombre, $descripcion]);
                
                $_SESSION['mensaje'] = "✅ Línea de investigación creada correctamente.";
                $_SESSION['tipo_mensaje'] = 'success';
                header("Location: lineas_investigacion.php");
                exit();
            }
        } catch (PDOException $e) {
            $mensaje_form = "❌ Error al crear la línea: " . $e->getMessage();
            $tipo_mensaje_form = 'danger';
            $mostrar_formulario = true;
        }
    }
}

// Verificar si se solicitó mostrar el formulario
if (isset($_GET['agregar']) && $_GET['agregar'] == 1) {
    $mostrar_formulario = true;
}

// Manejo de búsqueda
$buscar = isset($_GET['buscar']) ? trim($_GET['buscar']) : '';

// Procesar eliminación (ahora con id_linea_investigacion VARCHAR)
if (isset($_GET['eliminar']) && !empty($_GET['eliminar'])) {
    $id_eliminar = trim($_GET['eliminar']);
    
    // Verificar si tiene cuerpos académicos asociados
    $check = $pdo->prepare("SELECT COUNT(*) FROM cuerpos_academicos WHERE id_linea_investigacion = ?");
    $check->execute([$id_eliminar]);
    $asociados = $check->fetchColumn();
    
    if ($asociados == 0) {
        $del = $pdo->prepare("DELETE FROM linea_investigacion WHERE id_linea_investigacion = ?");
        $del->execute([$id_eliminar]);
        $_SESSION['mensaje'] = "Línea de investigación eliminada correctamente.";
        $_SESSION['tipo_mensaje'] = 'success';
    } else {
        $_SESSION['mensaje'] = "No se puede eliminar porque tiene $asociados cuerpo(s) académico(s) asociado(s).";
        $_SESSION['tipo_mensaje'] = 'danger';
    }
    header("Location: lineas_investigacion.php");
    exit();
}

// Consulta para obtener líneas de investigación
$sql = "
    SELECT
        li.id_linea_investigacion,
        li.nombre,
        li.descripcion,
        COUNT(ca.id_cuerpo) AS total_cuerpos
    FROM linea_investigacion li
    LEFT JOIN cuerpos_academicos ca
        ON ca.id_linea_investigacion = li.id_linea_investigacion
    WHERE 1 = 1
";

$params = [];
if ($buscar !== '') {
    $sql .= " AND (li.nombre LIKE :buscar OR li.descripcion LIKE :buscar OR li.id_linea_investigacion LIKE :buscar)";
    $params[':buscar'] = '%' . $buscar . '%';
}

$sql .= " GROUP BY li.id_linea_investigacion, li.nombre, li.descripcion
          ORDER BY li.nombre ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener mensajes de sesión
$mensaje = '';
$tipo_mensaje = 'success';
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $tipo_mensaje = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Datos del usuario para sidebar
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Admin',
    'nombre_completo' => $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador',
    'rol_nombre' => $_SESSION['nombre_rol'] ?? 'Admin',
    'iniciales' => strtoupper(substr($_SESSION['usuario'] ?? 'A', 0, 1))
];

function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Líneas de Investigación — ProDep</title>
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
        overflow-y: auto;
        transition: background .3s;
    }

    .sidebar::-webkit-scrollbar { width: 4px; }
    .sidebar::-webkit-scrollbar-track { background: transparent; }
    .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.15); border-radius: 4px; }

    .sidebar::after {
        content: '';
        position: absolute;
        top: 0; right: 0; bottom: 0;
        width: 1px;
        background: linear-gradient(180deg, transparent, rgba(96,165,250,.25) 30%, rgba(96,165,250,.25) 70%, transparent);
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

    /* Admin Card */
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

    .admin-avatar {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        object-fit: cover;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        transition: transform .2s;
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

    /* Nav */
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

    /* Main Content */
    .main-content {
        flex: 1;
        min-width: 0;
        padding: 28px 32px 48px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    /* Topbar */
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
        transform: rotate(15deg);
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

    /* Botón volver discreto */
    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: var(--radius-sm);
        font-size: .75rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        transition: all .2s ease;
        background: transparent;
        border: 1px solid transparent;
    }

    .back-link:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
        color: var(--blue-500);
        transform: translateX(-2px);
    }

    /* Card Panel */
    .card-panel {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: all .3s ease;
        animation: fadeInUp 0.5s both;
    }

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(24px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .panel-header {
        padding: 20px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: var(--surface-2);
        flex-wrap: wrap;
        gap: 16px;
    }

    .panel-header h4 {
        font-family: 'Sora', sans-serif;
        font-size: 1rem;
        font-weight: 600;
        color: var(--text-primary);
        margin: 0;
    }

    /* Botón Agregar */
    .btn-agregar {
        background: var(--emerald);
        border: none;
        padding: 8px 18px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
        box-shadow: 0 2px 8px rgba(16,185,129,.2);
    }

    .btn-agregar:hover {
        background: #0d9488;
        transform: translateY(-1px);
        color: white;
    }

    /* Botón Cancelar */
    .btn-cancelar {
        background: var(--surface);
        border: 1px solid var(--border);
        padding: 8px 18px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
    }

    .btn-cancelar:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
        transform: translateY(-1px);
    }

    /* Formulario de creación */
    .form-container {
        padding: 24px;
        border-bottom: 1px solid var(--border);
        background: var(--surface-2);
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

    textarea.form-control {
        resize: vertical;
        min-height: 100px;
    }

    .form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 20px;
        padding-top: 16px;
        border-top: 1px solid var(--border);
    }

    .btn-save {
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
    }

    .btn-save:hover {
        background: var(--blue-600);
        transform: translateY(-1px);
    }

    /* Search Box */
    .search-wrapper {
        padding: 16px 24px;
        border-bottom: 1px solid var(--border);
        position: relative;
    }

    .search-wrapper i {
        position: absolute;
        left: 35px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted);
        font-size: .85rem;
    }

    .search-wrapper input {
        width: 100%;
        padding: 10px 12px 10px 38px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
    }

    .search-wrapper input:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    /* Tabla */
    .table-wrapper {
        overflow-x: auto;
        padding: 0;
    }

    .table-clean {
        width: 100%;
        border-collapse: collapse;
    }

    .table-clean thead th {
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

    .table-clean thead th:last-child {
        text-align: center;
    }

    .table-clean tbody td {
        padding: 14px 20px;
        font-size: .85rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }

    .table-clean tbody tr:last-child td { border-bottom: none; }
    .table-clean tbody tr { transition: background .15s; }
    .table-clean tbody tr:hover { background: var(--surface-2); }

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

    .badge-cuerpos {
        background: rgba(16,185,129,.12);
        color: var(--emerald);
        border: 1px solid rgba(16,185,129,.2);
    }

    .desc-cell {
        max-width: 320px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        display: block;
        color: var(--text-muted);
        font-size: .8rem;
    }

    /* Action Buttons */
    .action-buttons {
        display: flex;
        gap: 8px;
        justify-content: center;
    }

    .btn-action {
        width: 32px;
        height: 32px;
        border-radius: var(--radius-sm);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition: all .2s;
        font-size: .8rem;
        border: none;
        cursor: pointer;
        background: transparent;
        color: var(--text-muted);
    }

    .btn-action:hover {
        background: rgba(59,130,246,.1);
        color: var(--blue-500);
        transform: translateY(-2px);
    }

    .btn-action.btn-delete:hover {
        background: rgba(244,63,94,.1);
        color: var(--rose);
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 48px 24px;
        color: var(--text-faint);
    }

    .empty-state i {
        font-size: 2.5rem;
        margin-bottom: 12px;
        opacity: .4;
    }

    .empty-state .btn-clear {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 16px;
        padding: 6px 14px;
        border-radius: var(--radius-sm);
        font-size: .75rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        background: var(--surface-2);
        border: 1px solid var(--border);
        transition: all .2s;
    }

    .empty-state .btn-clear:hover {
        background: var(--surface);
        border-color: var(--blue-500);
        color: var(--blue-500);
    }

    /* Alert Fixed */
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
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: .84rem;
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

    /* Modal */
    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 1000;
        opacity: 0;
        visibility: hidden;
        transition: all .3s;
    }

    .modal-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .modal-container {
        background: var(--surface);
        border-radius: var(--radius);
        width: 90%;
        max-width: 450px;
        box-shadow: var(--shadow-md);
        animation: modalIn .3s ease;
    }

    @keyframes modalIn {
        from { transform: scale(0.95); opacity: 0; }
        to { transform: scale(1); opacity: 1; }
    }

    .modal-header {
        padding: 18px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-header h3 {
        font-family: 'Sora', sans-serif;
        font-size: 1rem;
        color: var(--text-primary);
    }

    .modal-close {
        background: none;
        border: none;
        font-size: 1.2rem;
        cursor: pointer;
        color: var(--text-muted);
    }

    .modal-body {
        padding: 24px;
    }

    .modal-footer {
        padding: 16px 24px;
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: flex-end;
        gap: 12px;
    }

    .btn-secondary-custom {
        background: var(--surface);
        border: 1px solid var(--border);
        padding: 8px 16px;
        border-radius: var(--radius-sm);
        font-size: .75rem;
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

    .btn-danger-custom {
        background: var(--rose);
        border: none;
        padding: 8px 16px;
        border-radius: var(--radius-sm);
        font-size: .75rem;
        font-weight: 600;
        color: white;
        cursor: pointer;
        transition: all .2s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .btn-danger-custom:hover {
        background: #e11d48;
        transform: translateY(-1px);
    }

    /* Responsive */
    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
        .desc-cell { max-width: 200px; }
        .form-grid { grid-template-columns: 1fr; }
        .form-group.full-width { grid-column: span 1; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .panel-header { flex-direction: column; align-items: stretch; }
        .btn-agregar { justify-content: center; }
        .table-wrapper { font-size: .8rem; }
        .table-clean td, .table-clean th { padding: 10px 12px; }
        .action-buttons { justify-content: center; }
        .topbar { flex-direction: column; align-items: flex-start; }
        .desc-cell { max-width: 150px; }
        .form-container { padding: 16px; }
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
                    <div class="logo-sub">Administración</div>
                </div>
            </div>
        </div>

        <div class="admin-card">
            <div class="admin-avatar-wrap">
                <?php if ($foto_url): ?>
                    <img class="admin-avatar" src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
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
                <?php endif; ?>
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
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="docentes.php" class="nav-item">
                <i class="fas fa-chalkboard-teacher"></i> Docentes
            </a>
            <a href="areas.php" class="nav-item">
                <i class="fas fa-book-open"></i> Áreas Académicas
            </a>
            <a href="convocatorias.php" class="nav-item">
                <i class="fas fa-bullhorn"></i> Convocatorias
            </a>
            <a href="cuerpos_academicos.php" class="nav-item">
                <i class="fas fa-people-arrows"></i> Cuerpos Académicos
            </a>
            <a href="lineas_investigacion.php" class="nav-item active">
                <i class="fas fa-diagram-project"></i> Líneas de Investigación
            </a>
            <!-- ===== NUEVO ÍTEM AÑADIDO: CONFIGURACIÓN ===== -->
            <a href="configuracion.php" class="nav-item">
                <i class="fas fa-sliders-h"></i> Configuración
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Líneas de Investigación</h1>
                <p>Gestión de las líneas de investigación registradas en el sistema</p>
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

        <!-- Mensajes flotantes -->
        <?php if ($mensaje): ?>
        <div class="alert-fixed alert-<?= $tipo_mensaje ?>" id="alertMessage">
            <i class="fas fa-<?= $tipo_mensaje === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= e($mensaje) ?>
        </div>
        <?php endif; ?>

        <?php if ($mensaje_form): ?>
        <div class="alert-fixed alert-<?= $tipo_mensaje_form ?>" id="alertMessageForm">
            <i class="fas fa-<?= $tipo_mensaje_form === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= e($mensaje_form) ?>
        </div>
        <?php endif; ?>

        <!-- Card Principal -->
        <div class="card-panel">
            <div class="panel-header">
                <h4><i class="fas fa-diagram-project"></i> Listado de Líneas de Investigación</h4>
                <a href="?agregar=1" class="btn-agregar" id="btnMostrarFormulario">
                    <i class="fas fa-plus-circle"></i> Agregar línea de investigación
                </a>
            </div>

            <!-- Formulario de creación (visible si se solicita) -->
            <?php if ($mostrar_formulario): ?>
            <div class="form-container" id="formularioContainer">
                <form method="POST" action="">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="required">Clave de la línea de investigación</label>
                            <input type="text" name="id_linea_investigacion" class="form-control" 
                                   placeholder="Ej: LI-001, INF-01, SOC-001" required>
                            <small class="form-text">Identificador único (máximo 20 caracteres)</small>
                        </div>
                        <div class="form-group">
                            <label class="required">Nombre</label>
                            <input type="text" name="nombre" class="form-control" 
                                   placeholder="Ej: Inteligencia Artificial" required>
                        </div>
                        <div class="form-group full-width">
                            <label>Descripción <span style="font-weight: normal;">(opcional)</span></label>
                            <textarea name="descripcion" class="form-control" rows="3" 
                                      placeholder="Describe brevemente el enfoque de esta línea de investigación..."></textarea>
                        </div>
                    </div>
                    <div class="form-actions">
                        <a href="lineas_investigacion.php" class="btn-cancelar">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                        <button type="submit" name="crear_linea" class="btn-save">
                            <i class="fas fa-save"></i> Guardar línea
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Buscador con placeholder en minúsculas -->
            <div class="search-wrapper">
                <i class="fas fa-search"></i>
                <form method="GET" action="" id="searchForm">
                    <input type="text" name="buscar" placeholder="Buscar por clave, nombre o descripción..." 
                           value="<?= e($buscar) ?>" autocomplete="off">
                </form>
            </div>

            <?php if (count($lineas) > 0): ?>
            <div class="table-wrapper">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>Clave</th>
                            <th>Nombre</th>
                            <th>Descripción</th>
                            <th>Cuerpos Académicos</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lineas as $li): ?>
                        <tr>
                            <td><span class="reg-num"><?= e($li['id_linea_investigacion']) ?></span></td
                            <td><strong><?= e($li['nombre']) ?></strong></td
                            <td>
                                <?php if (!empty($li['descripcion'])): ?>
                                    <span class="desc-cell" title="<?= e($li['descripcion']) ?>">
                                        <?= e($li['descripcion']) ?>
                                    </span>
                                <?php else: ?>
                                    <em class="text-muted">Sin descripción</em>
                                <?php endif; ?>
                             </td
                            <td>
                                <span class="badge badge-cuerpos">
                                    <i class="fas fa-users"></i> <?= (int)$li['total_cuerpos'] ?>
                                </span>
                             </td
                            <td class="action-buttons">
                                <a href="ver_linea.php?id=<?= e($li['id_linea_investigacion']) ?>" class="btn-action" title="Ver detalle">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <button type="button" class="btn-action btn-delete" title="Eliminar" 
                                        onclick="openModal('<?= e($li['id_linea_investigacion']) ?>', '<?= e(addslashes($li['nombre'])) ?>')">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                             </td
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-diagram-project"></i>
                <?php if ($buscar !== ''): ?>
                    <p>No se encontraron líneas para "<strong><?= e($buscar) ?></strong>".</p>
                    <a href="lineas_investigacion.php" class="btn-clear">
                        <i class="fas fa-times"></i> Limpiar búsqueda
                    </a>
                <?php else: ?>
                    <p>Aún no hay líneas de investigación registradas.</p>
                    <p class="text-muted" style="font-size:.75rem;">Utiliza el botón "Agregar línea de investigación" para comenzar.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Footer con botón volver discreto -->
        <footer class="page-footer">
            <span>
                <span class="footer-dot"></span>
                ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?>
            </span>
            <a href="dashboard.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Volver al Dashboard
            </a>
        </footer>

    </main>
</div>

<!-- Modal de Confirmación de Eliminación -->
<div id="deleteModal" class="modal-overlay">
    <div class="modal-container">
        <div class="modal-header">
            <h3><i class="fas fa-exclamation-triangle"></i> Confirmar eliminación</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <p>¿Estás seguro de que deseas eliminar la línea de investigación <strong id="nombreLineaEliminar"></strong>?</p>
            <p class="text-muted" style="font-size: .75rem; margin-top: 8px;">Esta acción no se puede deshacer.</p>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary-custom" onclick="closeModal()">Cancelar</button>
            <a href="#" id="confirmDeleteBtn" class="btn-danger-custom"><i class="fas fa-trash-alt"></i> Sí, eliminar</a>
        </div>
    </div>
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
    const alertMsgForm = document.getElementById('alertMessageForm');
    if (alertMsgForm) {
        setTimeout(() => {
            alertMsgForm.style.transition = 'opacity .4s';
            alertMsgForm.style.opacity = '0';
            setTimeout(() => alertMsgForm.remove(), 400);
        }, 4000);
    }

    // Búsqueda con debounce
    let timeout;
    const searchInput = document.querySelector('input[name="buscar"]');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(timeout);
            timeout = setTimeout(() => {
                this.closest('form').submit();
            }, 400);
        });
    }

    // Modal de eliminación (para VARCHAR ID)
    const modal = document.getElementById('deleteModal');
    const nombreLineaSpan = document.getElementById('nombreLineaEliminar');
    const confirmBtn = document.getElementById('confirmDeleteBtn');

    function openModal(id, nombre) {
        nombreLineaSpan.textContent = '"' + nombre + '"';
        confirmBtn.href = 'lineas_investigacion.php?eliminar=' + encodeURIComponent(id);
        modal.classList.add('active');
    }

    function closeModal() {
        modal.classList.remove('active');
    }

    // Cerrar modal con Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal.classList.contains('active')) {
            closeModal();
        }
    });

    // Cerrar modal al hacer clic fuera
    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            closeModal();
        }
    });

    // Scroll al formulario si está visible
    <?php if ($mostrar_formulario): ?>
    document.addEventListener('DOMContentLoaded', function() {
        const formContainer = document.getElementById('formularioContainer');
        if (formContainer) {
            formContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
    <?php endif; ?>
</script>
</body>
</html>
