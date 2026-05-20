<?php
// admin/postulantes_convocatoria.php - Postulantes a Convocatoria (Light Tech / Minimalist)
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

$id_convocatoria = $_GET['id'] ?? 0;

if (!$id_convocatoria) {
    header("Location: convocatorias.php?error=ID de convocatoria no especificado");
    exit();
}

// Obtener información de la convocatoria
$sql = "SELECT c.*, tc.nombre as tipo_nombre, ec.nombre as estatus_nombre 
        FROM convocatorias c
        LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
        LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
        WHERE c.id_convocatoria = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$id_convocatoria]);
$convocatoria = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$convocatoria) {
    header("Location: convocatorias.php?error=Convocatoria no encontrada");
    exit();
}

// Obtener estados de participación
$estados_participacion = $pdo->query("SELECT * FROM estado_convocatoria_docente ORDER BY nombre")->fetchAll();

// Procesar cambios de estado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_estado'])) {
    $id_participacion = $_POST['id_participacion'];
    $id_estado = $_POST['id_estado'];
    
    try {
        // Obtener el nombre del nuevo estado
        $sql_estado = "SELECT nombre FROM estado_convocatoria_docente WHERE id_estado_convocatoria_docente = ?";
        $stmt_estado = $pdo->prepare($sql_estado);
        $stmt_estado->execute([$id_estado]);
        $estado_nuevo = $stmt_estado->fetch(PDO::FETCH_ASSOC);
        
        // Actualizar el estado de la postulación
        $sql = "UPDATE participacion_convocatoria SET id_estado_convocatoria_docente = ? WHERE id_participacion = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id_estado, $id_participacion]);
        
        // Si el estado es "Aceptada" o "Aprobado", actualizar perfil del docente
        if ($estado_nuevo && (stripos($estado_nuevo['nombre'], 'Aceptad') !== false || stripos($estado_nuevo['nombre'], 'Aprobad') !== false)) {
            // Obtener ID del docente
            $sql_docente = "SELECT id_num_tarjeta FROM participacion_convocatoria WHERE id_participacion = ?";
            $stmt_docente = $pdo->prepare($sql_docente);
            $stmt_docente->execute([$id_participacion]);
            $docente = $stmt_docente->fetch(PDO::FETCH_ASSOC);
            
            if ($docente) {
                // Buscar el ID del estado "Vigente" en estados_perfiles
                $sql_vigente = "SELECT id_estados_perfiles FROM estados_perfiles WHERE LOWER(nombre) = 'vigente' LIMIT 1";
                $stmt_vigente = $pdo->query($sql_vigente);
                $vigente = $stmt_vigente->fetch(PDO::FETCH_ASSOC);
                
                if ($vigente) {
                    // Verificar si ya tiene un perfil deseable
                    $sql_check = "SELECT id_perfil FROM perfiles_deseables WHERE id_num_tarjeta = ?";
                    $stmt_check = $pdo->prepare($sql_check);
                    $stmt_check->execute([$docente['id_num_tarjeta']]);
                    $existe = $stmt_check->fetch(PDO::FETCH_ASSOC);
                    
                    if ($existe) {
                        // Actualizar existente
                        $sql_update = "UPDATE perfiles_deseables SET id_estados_perfiles = ?, fecha_inicio = CURDATE() WHERE id_num_tarjeta = ?";
                        $stmt_update = $pdo->prepare($sql_update);
                        $stmt_update->execute([$vigente['id_estados_perfiles'], $docente['id_num_tarjeta']]);
                    } else {
                        // Insertar nuevo perfil
                        $sql_insert = "INSERT INTO perfiles_deseables (fecha_inicio, id_num_tarjeta, id_estados_perfiles) VALUES (CURDATE(), ?, ?)";
                        $stmt_insert = $pdo->prepare($sql_insert);
                        $stmt_insert->execute([$docente['id_num_tarjeta'], $vigente['id_estados_perfiles']]);
                    }
                }
            }
        }
        
        $_SESSION['mensaje'] = "✅ Estado actualizado correctamente";
        $_SESSION['tipo_mensaje'] = 'success';
        header("Location: postulantes_convocatoria.php?id=$id_convocatoria");
        exit();
        
    } catch (PDOException $e) {
        $_SESSION['mensaje'] = "❌ Error al actualizar estado: " . $e->getMessage();
        $_SESSION['tipo_mensaje'] = 'danger';
        header("Location: postulantes_convocatoria.php?id=$id_convocatoria");
        exit();
    }
}

// Obtener postulantes
$sql = "SELECT 
            pc.id_participacion,
            pc.id_convocatoria,
            pc.id_num_tarjeta,
            pc.fecha_registro,
            pc.id_estado_convocatoria_docente,
            d.id_num_tarjeta as docente_id,
            d.nombre,
            d.ap_paterno,
            d.ap_materno,
            d.correo,
            d.telefono,
            ep.nombre as estado_perfil,
            ecd.nombre as estado_participacion,
            CONCAT(d.nombre, ' ', d.ap_paterno, ' ', d.ap_materno) as nombre_completo
        FROM participacion_convocatoria pc
        LEFT JOIN docentes d ON pc.id_num_tarjeta = d.id_num_tarjeta
        LEFT JOIN perfiles_deseables pd ON d.id_num_tarjeta = pd.id_num_tarjeta
        LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles
        LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
        WHERE pc.id_convocatoria = ?
        ORDER BY pc.fecha_registro DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$id_convocatoria]);
$postulantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contar por estado
$contador_estados = [];
foreach ($postulantes as $p) {
    $estado = $p['estado_participacion'] ?? 'Sin estado';
    if (!isset($contador_estados[$estado])) {
        $contador_estados[$estado] = 0;
    }
    $contador_estados[$estado]++;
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

// Función para obtener color del estado de postulación
function getEstadoParticipacionColor($estado) {
    $estado_lower = strtolower($estado);
    if (strpos($estado_lower, 'aprob') !== false || strpos($estado_lower, 'acept') !== false) {
        return 'success';
    } elseif (strpos($estado_lower, 'pendiente') !== false) {
        return 'warning';
    } elseif (strpos($estado_lower, 'rechaz') !== false) {
        return 'danger';
    } elseif (strpos($estado_lower, 'revisión') !== false || strpos($estado_lower, 'revision') !== false) {
        return 'info';
    }
    return 'secondary';
}

// Función para obtener color del perfil
function getPerfilColor($perfil) {
    $perfil_lower = strtolower($perfil ?? '');
    switch($perfil_lower) {
        case 'vigente': return 'success';
        case 'en evaluación': return 'warning';
        case 'pendiente de renovación': return 'info';
        case 'no vigente': return 'secondary';
        case 'rechazado': return 'danger';
        default: return 'light';
    }
}

// Obtener mensajes de sesión
$mensaje = '';
$mensaje_tipo = 'success';
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $mensaje_tipo = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Funciones de exportación
if (isset($_GET['export_excel'])) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="postulantes_convocatoria_' . $id_convocatoria . '.xls"');
    
    echo '<table border="1">';
    echo '<tr>
            <th>#</th>
            <th>Docente</th>
            <th>ID Tarjeta</th>
            <th>Correo</th>
            <th>Teléfono</th>
            <th>Perfil</th>
            <th>Fecha Postulación</th>
            <th>Estado</th>
           </tr>';
    foreach ($postulantes as $i => $p) {
        echo '<tr>';
        echo '<td>' . ($i + 1) . '</td>';
        echo '<td>' . e($p['nombre_completo'] ?? 'N/A') . '</td>';
        echo '<td>' . e($p['id_num_tarjeta'] ?? 'N/A') . '</td>';
        echo '<td>' . e($p['correo'] ?? 'N/A') . '</td>';
        echo '<td>' . e($p['telefono'] ?? 'N/A') . '</td>';
        echo '<td>' . e($p['estado_perfil'] ?? 'Sin perfil') . '</td>';
        echo '<td>' . date('d/m/Y H:i', strtotime($p['fecha_registro'])) . '</td>';
        echo '<td>' . e($p['estado_participacion'] ?? 'Sin estado') . '</td>';
        echo '</tr>';
    }
    echo '</table>';
    exit();
}

if (isset($_GET['export_word'])) {
    header('Content-Type: application/msword');
    header('Content-Disposition: attachment; filename="postulantes_convocatoria_' . $id_convocatoria . '.doc"');
    ?>
    <html>
    <head>
        <title>Postulantes Convocatoria #<?= $id_convocatoria ?></title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            h1 { color: #1a237e; }
            table { border-collapse: collapse; width: 100%; margin-top: 20px; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
            th { background-color: #1a237e; color: white; }
        </style>
    </head>
    <body>
        <h1>Postulantes - Convocatoria #<?= $id_convocatoria ?></h1>
        <p><strong>Descripción:</strong> <?= e(substr($convocatoria['descripcion'], 0, 200)) ?></p>
        <p><strong>Fechas:</strong> <?= date('d/m/Y', strtotime($convocatoria['fecha_inicio'])) ?> - <?= date('d/m/Y', strtotime($convocatoria['fecha_fin'])) ?></p>
        <p><strong>Total de postulantes:</strong> <?= count($postulantes) ?></p>
        <table>
            <tr>
                <th>#</th>
                <th>Docente</th>
                <th>ID Tarjeta</th>
                <th>Correo</th>
                <th>Teléfono</th>
                <th>Perfil</th>
                <th>Fecha Postulación</th>
                <th>Estado</th>
            </tr>
            <?php foreach ($postulantes as $i => $p): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= e($p['nombre_completo'] ?? 'N/A') ?></td>
                <td><?= e($p['id_num_tarjeta'] ?? 'N/A') ?></td>
                <td><?= e($p['correo'] ?? 'N/A') ?></td>
                <td><?= e($p['telefono'] ?? 'N/A') ?></td>
                <td><?= e($p['estado_perfil'] ?? 'Sin perfil') ?></td>
                <td><?= date('d/m/Y H:i', strtotime($p['fecha_registro'])) ?></td>
                <td><?= e($p['estado_participacion'] ?? 'Sin estado') ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <p><em>Reporte generado el <?= date('d/m/Y H:i:s') ?></em></p>
    </body>
    </html>
    <?php
    exit();
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Postulantes — ProDep</title>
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

    /* Main Content */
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

    /* Info Card - Convocatoria */
    .info-card {
        background: linear-gradient(135deg, var(--blue-800), var(--blue-700));
        border-radius: var(--radius);
        padding: 28px 32px;
        color: white;
        animation: fadeInUp 0.5s ease both;
    }

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(20px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .info-card h2 {
        font-family: 'Sora', sans-serif;
        font-size: 1.1rem;
        font-weight: 500;
        margin-bottom: 8px;
        opacity: 0.8;
    }

    .info-card .convocatoria-titulo {
        font-family: 'Sora', sans-serif;
        font-size: 1.4rem;
        font-weight: 700;
        margin: 12px 0 16px;
        line-height: 1.4;
        word-break: break-word;
    }

    .info-card .badge {
        background: rgba(255,255,255,0.2);
        color: white;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: .75rem;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .info-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        margin-top: 20px;
        padding-top: 16px;
        border-top: 1px solid rgba(255,255,255,0.15);
    }

    .info-item {
        background: rgba(255,255,255,0.1);
        border-radius: var(--radius-sm);
        padding: 10px 16px;
        font-size: .85rem;
    }

    .info-item i { margin-right: 8px; opacity: 0.8; }

    /* Stats Cards */
    .stats-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;
    }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 18px 20px;
        text-align: center;
        border: 1px solid var(--border);
        transition: all 0.3s ease;
        animation: fadeInUp 0.5s both;
        min-width: 130px;
        flex: 1;
    }

    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: var(--shadow-md);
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
        margin-top: 6px;
    }

    /* Card principal */
    .card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: background .3s;
        animation: fadeInUp 0.5s 0.1s both;
    }

    .card-header {
        padding: 16px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: var(--surface-2);
        flex-wrap: wrap;
        gap: 16px;
    }

    .card-header-left {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .card-header-icon {
        width: 40px;
        height: 40px;
        border-radius: var(--radius-sm);
        background: rgba(37,99,235,.1);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--blue-500);
        font-size: 1rem;
    }

    .card-title {
        font-family: 'Sora', sans-serif;
        font-size: 1rem;
        font-weight: 600;
        color: var(--text-primary);
    }

    .card-subtitle {
        font-size: .75rem;
        color: var(--text-muted);
        margin-top: 2px;
    }

    /* Botones de acción en header */
    .action-buttons-header {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .btn-header {
        background: var(--surface);
        border: 1px solid var(--border);
        padding: 8px 18px;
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

    .btn-header:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
        transform: translateY(-1px);
    }

    .btn-header-excel {
        background: rgba(16,185,129,.1);
        border-color: rgba(16,185,129,.3);
        color: var(--emerald);
    }

    .btn-header-excel:hover {
        background: var(--emerald);
        color: white;
    }

    .btn-header-word {
        background: rgba(37,99,235,.1);
        border-color: rgba(37,99,235,.3);
        color: var(--blue-500);
    }

    .btn-header-word:hover {
        background: var(--blue-500);
        color: white;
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
    }

    .badge-success { background: rgba(16,185,129,.12); color: var(--emerald); border: 1px solid rgba(16,185,129,.2); }
    .badge-warning { background: rgba(245,158,11,.12); color: var(--amber); border: 1px solid rgba(245,158,11,.2); }
    .badge-info { background: rgba(14,165,233,.12); color: var(--teal); border: 1px solid rgba(14,165,233,.2); }
    .badge-danger { background: rgba(244,63,94,.12); color: var(--rose); border: 1px solid rgba(244,63,94,.2); }
    .badge-secondary { background: rgba(100,116,139,.12); color: var(--text-muted); border: 1px solid rgba(100,116,139,.2); }
    .badge-primary { background: rgba(59,130,246,.12); color: var(--blue-500); border: 1px solid rgba(59,130,246,.2); }

    /* Action buttons en tabla */
    .action-buttons-table {
        display: flex;
        gap: 8px;
        justify-content: center;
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
        cursor: pointer;
        border: none;
    }

    .btn-icon-primary { background: rgba(59,130,246,.1); color: var(--blue-500); }
    .btn-icon-primary:hover { background: var(--blue-500); color: white; transform: translateY(-2px); }

    .btn-icon-info { background: rgba(14,165,233,.1); color: var(--teal); }
    .btn-icon-info:hover { background: var(--teal); color: white; transform: translateY(-2px); }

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
        max-width: 500px;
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

    .alert-info {
        background: rgba(14,165,233,.08);
        border: 1px solid rgba(14,165,233,.2);
        border-radius: var(--radius-sm);
        padding: 12px 16px;
        font-size: .75rem;
        color: var(--teal);
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin-bottom: 20px;
    }

    /* Empty state - SIN BOTÓN DE VOLVER (solo editar) */
    .empty-state {
        padding: 48px 24px;
        text-align: center;
        color: var(--text-faint);
    }
    .empty-state i { font-size: 2.5rem; margin-bottom: 12px; opacity: .4; }
    .empty-state .btn-group {
        margin-top: 20px;
        display: flex;
        gap: 12px;
        justify-content: center;
        flex-wrap: wrap;
    }

    /* Alert flotante */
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
    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
        .info-grid { flex-direction: column; gap: 10px; }
        .info-card .convocatoria-titulo { font-size: 1.1rem; }
        .stats-grid { flex-direction: column; }
        .stat-card { min-width: auto; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .card-header { flex-direction: column; align-items: stretch; }
        .action-buttons-header { justify-content: flex-start; }
        .action-buttons-table { justify-content: center; }
        tbody td, thead th { padding: 10px 12px; }
        .info-card { padding: 20px; }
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
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="convocatorias.php" class="nav-item">
                <i class="fas fa-bullhorn"></i> Convocatorias
            </a>
            <a href="estados_perfil.php" class="nav-item">
                <i class="fas fa-chart-line"></i> Estados Prodep
            </a>
            <a href="docentes.php" class="nav-item">
                <i class="fas fa-chalkboard-teacher"></i> Docentes
            </a>
            <a href="areas.php" class="nav-item">
                <i class="fas fa-book-open"></i> Áreas Académicas
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- ═══════════════ MAIN ═══════════════ -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Postulantes a Convocatoria</h1>
                <p>Gestiona los docentes postulados y sus estados</p>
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

        <!-- Información de la convocatoria (mejorada) -->
        <div class="info-card">
            <h2><i class="fas fa-bullhorn"></i> Convocatoria #<?= $convocatoria['id_convocatoria'] ?></h2>
            <div class="convocatoria-titulo">
                <?= nl2br(e($convocatoria['descripcion'])) ?>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 12px;">
                <span class="badge"><i class="fas fa-tag"></i> <?= e($convocatoria['tipo_nombre'] ?? 'Sin tipo') ?></span>
                <span class="badge"><i class="fas fa-flag-checkered"></i> Estatus: <?= e($convocatoria['estatus_nombre']) ?></span>
            </div>
            <div class="info-grid">
                <div class="info-item"><i class="fas fa-calendar-alt"></i> Inicio: <?= date('d/m/Y', strtotime($convocatoria['fecha_inicio'])) ?></div>
                <div class="info-item"><i class="fas fa-calendar-times"></i> Cierre: <?= date('d/m/Y', strtotime($convocatoria['fecha_fin'])) ?></div>
                <div class="info-item"><i class="fas fa-users"></i> Total Postulantes: <?= count($postulantes) ?></div>
            </div>
        </div>

        <!-- Estadísticas por estado -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= count($postulantes) ?></div>
                <div class="stat-label">Total Postulantes</div>
            </div>
            <?php foreach ($contador_estados as $estado => $cantidad): ?>
            <div class="stat-card">
                <div class="stat-number"><?= $cantidad ?></div>
                <div class="stat-label"><?= e($estado) ?></div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Tabla de postulantes -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-users"></i></div>
                    <div>
                        <div class="card-title">Lista de Postulantes</div>
                        <div class="card-subtitle">Docentes que se han postulado a esta convocatoria</div>
                    </div>
                </div>
                <div class="action-buttons-header">
                    <button class="btn-header" onclick="window.print()">
                        <i class="fas fa-print"></i> Imprimir
                    </button>
                    <a href="postulantes_convocatoria.php?id=<?= $id_convocatoria ?>&export_excel=1" class="btn-header btn-header-excel">
                        <i class="fas fa-file-excel"></i> Exportar a Excel
                    </a>
                    <a href="postulantes_convocatoria.php?id=<?= $id_convocatoria ?>&export_word=1" class="btn-header btn-header-word">
                        <i class="fas fa-file-word"></i> Exportar a Word
                    </a>
                    <a href="convocatorias.php" class="btn-header">
                        <i class="fas fa-arrow-left"></i> Volver
                    </a>
                </div>
            </div>

            <?php if (!empty($postulantes)): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Docente</th>
                            <th>Contacto</th>
                            <th>Perfil</th>
                            <th>Fecha Postulación</th>
                            <th>Estado</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($postulantes as $i => $postulante): 
                            $color_postulacion = getEstadoParticipacionColor($postulante['estado_participacion'] ?? '');
                            $color_perfil = getPerfilColor($postulante['estado_perfil'] ?? '');
                        ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td style="min-width: 180px;">
                                <strong><?= e($postulante['nombre_completo'] ?? 'N/A') ?></strong>
                                <div><small class="text-muted">ID: <?= e($postulante['id_num_tarjeta'] ?? 'N/A') ?></small></div>
                            </td>
                            <td style="min-width: 200px;">
                                <div><i class="fas fa-envelope" style="width: 16px;"></i> <?= e($postulante['correo'] ?? 'N/A') ?></div>
                                <div><i class="fas fa-phone"></i> <?= e($postulante['telefono'] ?? 'No registrado') ?></div>
                            </td>
                            <td><span class="badge badge-<?= $color_perfil ?>"><?= e($postulante['estado_perfil'] ?? 'Sin perfil') ?></span></td>
                            <td style="min-width: 130px;"><?= date('d/m/Y H:i', strtotime($postulante['fecha_registro'])) ?></td>
                            <td><span class="badge badge-<?= $color_postulacion ?>"><?= e($postulante['estado_participacion'] ?? 'Sin estado') ?></span></td>
                            <td class="action-buttons-table">
                                <button class="btn-icon btn-icon-primary" onclick="openModal(<?= $postulante['id_participacion'] ?>, '<?= e(addslashes($postulante['nombre_completo'])) ?>', <?= $postulante['id_estado_convocatoria_docente'] ?? 0 ?>)" title="Cambiar estado">
                                    <i class="fas fa-exchange-alt"></i>
                                </button>
                                <a href="ver_docente.php?id=<?= e($postulante['id_num_tarjeta']) ?>" class="btn-icon btn-icon-info" title="Ver perfil docente">
                                    <i class="fas fa-user"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </div>
            <?php else: ?>
            <!-- EMPTY STATE: Solo botón Editar Convocatoria, sin botón Volver adicional -->
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <p>No hay postulantes registrados</p>
                <p class="text-muted" style="font-size:.75rem;">Ningún docente se ha postulado a esta convocatoria</p>
                <div class="btn-group">
                    <a href="convocatorias.php?accion=editar&id=<?= $id_convocatoria ?>" class="btn-header">
                        <i class="fas fa-edit"></i> Editar Convocatoria
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Información adicional -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div class="card-header-icon"><i class="fas fa-info-circle"></i></div>
                    <div>
                        <div class="card-title">Información del sistema</div>
                        <div class="card-subtitle">Estados de postulación y su significado</div>
                    </div>
                </div>
            </div>
            <div style="padding: 20px 24px;">
                <div class="row" style="display: flex; flex-wrap: wrap; gap: 30px;">
                    <div style="flex: 1; min-width: 200px;">
                        <h6 style="margin-bottom: 12px;"><i class="fas fa-flag-checkered"></i> Estados de Postulación</h6>
                        <ul style="margin: 0; padding-left: 20px; color: var(--text-muted); font-size: .8rem; line-height: 1.8;">
                            <li><span class="badge badge-success">Aprobado/Aceptado</span> - Docente aceptado. <strong>Perfil se actualiza a "Vigente"</strong>.</li>
                            <li><span class="badge badge-warning">Pendiente</span> - Postulación en espera de revisión.</li>
                            <li><span class="badge badge-danger">Rechazado</span> - Postulación no aceptada.</li>
                            <li><span class="badge badge-info">En revisión</span> - Postulación siendo evaluada.</li>
                        </ul>
                    </div>
                    <div style="flex: 1; min-width: 200px;">
                        <h6 style="margin-bottom: 12px;"><i class="fas fa-tasks"></i> Acciones Disponibles</h6>
                        <ul style="margin: 0; padding-left: 20px; color: var(--text-muted); font-size: .8rem; line-height: 1.8;">
                            <li><i class="fas fa-exchange-alt text-primary"></i> Cambiar estado de postulación</li>
                            <li><i class="fas fa-user text-info"></i> Ver perfil completo del docente</li>
                            <li><i class="fas fa-sync-alt text-success"></i> <strong>Actualización automática</strong> del perfil al aceptar</li>
                            <li><i class="fas fa-file-excel text-success"></i> Exportar lista a Excel</li>
                            <li><i class="fas fa-file-word text-primary"></i> Exportar lista a Word</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span>
                <span class="footer-dot"></span>
                ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?>
            </span>
            <span>Convocatoria #<?= $convocatoria['id_convocatoria'] ?> | <?= date('d/m/Y H:i') ?></span>
        </footer>

    </main>
</div>

<!-- Modal para cambiar estado -->
<div id="estadoModal" class="modal-overlay">
    <div class="modal-container">
        <div class="modal-header">
            <h3><i class="fas fa-exchange-alt"></i> Cambiar Estado de Postulación</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <form method="POST" action="" id="formCambioEstado">
            <div class="modal-body">
                <input type="hidden" name="id_participacion" id="modal_id_participacion">
                <input type="hidden" name="cambiar_estado" value="1">
                
                <div class="alert-info">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>Si cambia a estado "Aceptada" o "Aprobado", el perfil del docente se actualizará automáticamente a "Vigente".</span>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: .7rem; font-weight: 600; margin-bottom: 6px; color: var(--text-muted);">Docente</label>
                    <p id="modal_docente_nombre" style="font-weight: 500; font-size: .9rem;"></p>
                </div>
                
                <div>
                    <label style="display: block; font-size: .7rem; font-weight: 600; margin-bottom: 6px; color: var(--text-muted);">Nuevo Estado *</label>
                    <select class="form-select" name="id_estado" id="modal_id_estado" required>
                        <option value="">Seleccionar estado</option>
                        <?php foreach ($estados_participacion as $estado): ?>
                        <option value="<?= $estado['id_estado_convocatoria_docente'] ?>"><?= e($estado['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary-custom" onclick="closeModal()">Cancelar</button>
                <button type="submit" class="btn-primary-custom">Guardar Cambios</button>
            </div>
        </form>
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

    // Auto-cerrar alerta
    const alertMsg = document.getElementById('alertMessage');
    if (alertMsg) {
        setTimeout(() => {
            alertMsg.style.opacity = '0';
            setTimeout(() => alertMsg.remove(), 300);
        }, 4000);
    }

    // Modal functions
    const modal = document.getElementById('estadoModal');
    
    function openModal(idParticipacion, nombreDocente, idEstadoActual) {
        document.getElementById('modal_id_participacion').value = idParticipacion;
        document.getElementById('modal_docente_nombre').innerHTML = '<strong>' + nombreDocente + '</strong>';
        const select = document.getElementById('modal_id_estado');
        if (select && idEstadoActual) {
            select.value = idEstadoActual;
        }
        modal.classList.add('active');
    }

    function closeModal() {
        modal.classList.remove('active');
    }

    // Cerrar modal con escape
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal.classList.contains('active')) {
            closeModal();
        }
    });

    // Validar formulario del modal
    const formCambioEstado = document.getElementById('formCambioEstado');
    if (formCambioEstado) {
        formCambioEstado.addEventListener('submit', function(e) {
            const select = document.getElementById('modal_id_estado');
            if (!select.value) {
                e.preventDefault();
                alert('Por favor selecciona un estado');
                select.focus();
            }
        });
    }
</script>
</body>
</html>
