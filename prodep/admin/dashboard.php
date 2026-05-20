
<?php
// admin/dashboard.php - VERSIÓN FINAL
session_start();

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SESSION['id_rol'] != 1) {
    header("Location: ../index.php");
    exit();
}

try {
    $pdo = new PDO("mysql:host=localhost;dbname=prodep_bd;charset=utf8mb4", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

$stats = [];

$stmt = $pdo->query("SELECT COUNT(*) FROM docentes");
$stats['total_docentes'] = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT a.nombre, COUNT(d.id_num_tarjeta) as cantidad
    FROM areas_academicas a
    LEFT JOIN docentes d ON a.id_area_academica = d.id_area_academica
    GROUP BY a.id_area_academica
    ORDER BY cantidad DESC
");
$stats['docentes_por_area'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("
    SELECT r.nombre, COUNT(u.id_usuario) as cantidad
    FROM usuarios u
    JOIN roles r ON u.id_rol = r.id_rol
    GROUP BY u.id_rol
    ORDER BY r.id_rol
");
$stats['usuarios_por_rol'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT COUNT(*) FROM areas_academicas");
$stats['total_areas'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM usuarios");
$stats['total_usuarios'] = $stmt->fetchColumn();

$areas = $pdo->query("SELECT id_area_academica, nombre FROM areas_academicas ORDER BY nombre")->fetchAll();

$initial = strtoupper(substr($_SESSION['usuario'] ?? 'A', 0, 1));
$username = htmlspecialchars($_SESSION['usuario'] ?? 'Admin');
$fullname = htmlspecialchars($_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador');
$rol_name = htmlspecialchars($_SESSION['nombre_rol'] ?? 'Admin');
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — ProDep</title>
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

    /* Línea de acento lateral */
    .sidebar::after {
        content: '';
        position: absolute;
        top: 0; right: 0; bottom: 0;
        width: 1px;
        background: linear-gradient(180deg, transparent, rgba(96,165,250,.25) 30%, rgba(96,165,250,.25) 70%, transparent);
    }

    /* Reflejo sutil en sidebar */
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

    /* ── ADMIN CARD (sidebar, solo una vez) ────────────────── */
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

    /* Brillo decorativo en admin card */
    .admin-card::before {
        content: '';
        position: absolute;
        top: -20px; right: -20px;
        width: 80px; height: 80px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(96,165,250,.2), transparent 70%);
        pointer-events: none;
    }

    /* Ilustración SVG del admin */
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

    /* Pastilla de acento en ítem activo */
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

    /* ── MAIN ─────────────────────────────────────────────── */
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

    /* Botón modo oscuro */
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

    /* ── STAT CARDS ───────────────────────────────────────── */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
    }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 22px;
        box-shadow: var(--shadow-card);
        border: 1px solid var(--border);
        position: relative;
        overflow: hidden;
        transition: transform .2s, box-shadow .2s;
        animation: cardIn .5s cubic-bezier(.22,1,.36,1) both;
    }

    .stat-card:nth-child(1) { animation-delay: .05s; }
    .stat-card:nth-child(2) { animation-delay: .10s; }
    .stat-card:nth-child(3) { animation-delay: .15s; }
    .stat-card:nth-child(4) { animation-delay: .20s; }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: var(--shadow-md);
    }

    /* Franja de color superior */
    .stat-card::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        border-radius: var(--radius) var(--radius) 0 0;
    }

    /* Blob decorativo de fondo */
    .stat-card::after {
        content: '';
        position: absolute;
        bottom: -20px; right: -20px;
        width: 90px; height: 90px;
        border-radius: 50%;
        opacity: .06;
    }

    .stat-card.blue::before   { background: var(--blue-500); }
    .stat-card.blue::after    { background: var(--blue-500); }
    .stat-card.teal::before   { background: var(--teal); }
    .stat-card.teal::after    { background: var(--teal); }
    .stat-card.amber::before  { background: var(--amber); }
    .stat-card.amber::after   { background: var(--amber); }
    .stat-card.violet::before { background: var(--violet); }
    .stat-card.violet::after  { background: var(--violet); }

    .stat-icon {
        width: 40px;
        height: 40px;
        border-radius: var(--radius-sm);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        margin-bottom: 14px;
    }

    .stat-card.blue  .stat-icon { background: rgba(59,130,246,.12); color: var(--blue-500); }
    .stat-card.teal  .stat-icon { background: rgba(14,165,233,.12);  color: var(--teal); }
    .stat-card.amber .stat-icon { background: rgba(245,158,11,.12);  color: var(--amber); }
    .stat-card.violet .stat-icon { background: rgba(124,58,237,.12); color: var(--violet); }

    .stat-label {
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-bottom: 6px;
    }

    .stat-number {
        font-family: 'Sora', sans-serif;
        font-size: 2.1rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1;
        margin-bottom: 6px;
        letter-spacing: -.03em;
    }

    .stat-sub {
        font-size: .78rem;
        color: var(--text-faint);
    }

    .stat-action {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 12px;
        font-size: .78rem;
        font-weight: 600;
        text-decoration: none;
        color: var(--blue-500);
        transition: gap .2s, color .2s;
    }

    .stat-action:hover { gap: 8px; color: var(--blue-600); }

    /* ── TABLES SECTION ───────────────────────────────────── */
    .tables-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }

    .card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: background .3s;
        animation: cardIn .5s .25s cubic-bezier(.22,1,.36,1) both;
    }

    .card-header {
        padding: 18px 22px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        gap: 10px;
        background: var(--surface-2);
    }

    .card-header-icon {
        width: 32px;
        height: 32px;
        border-radius: var(--radius-sm);
        background: rgba(37,99,235,.1);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--blue-500);
        font-size: .85rem;
    }

    .card-title {
        font-family: 'Sora', sans-serif;
        font-size: .92rem;
        font-weight: 600;
        color: var(--text-primary);
    }

    .card-body { padding: 8px 0; }

    table { width: 100%; border-collapse: collapse; }

    thead th {
        padding: 10px 22px;
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-faint);
        border-bottom: 1px solid var(--border);
        text-align: left;
    }

    thead th:last-child { text-align: right; }

    tbody td {
        padding: 11px 22px;
        font-size: .88rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
    }

    tbody tr:last-child td { border-bottom: none; }

    tbody tr { transition: background .15s; }
    tbody tr:hover { background: var(--surface-2); }

    .count-badge {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        float: right;
        min-width: 28px;
        height: 22px;
        padding: 0 8px;
        background: var(--blue-50);
        border-radius: 20px;
        font-size: .78rem;
        font-weight: 700;
        color: var(--blue-700);
        border: 1px solid var(--blue-100);
    }

    [data-theme="dark"] .count-badge {
        background: rgba(37,99,235,.15);
        color: var(--blue-300);
        border-color: rgba(37,99,235,.25);
    }

    .empty-state {
        padding: 32px;
        text-align: center;
        color: var(--text-faint);
        font-size: .88rem;
    }

    .empty-state i { font-size: 1.8rem; margin-bottom: 8px; display: block; opacity: .4; }

    /* ── QUICK ACTIONS ────────────────────────────────────── */
    .actions-card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        animation: cardIn .5s .32s cubic-bezier(.22,1,.36,1) both;
    }

    .actions-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 0;
    }

    .action-btn {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 26px 16px;
        text-decoration: none;
        color: var(--text-body);
        border-right: 1px solid var(--border);
        transition: background .2s, color .2s, transform .2s;
        position: relative;
        overflow: hidden;
    }

    .action-btn:last-child { border-right: none; }

    .action-btn::before {
        content: '';
        position: absolute;
        bottom: 0; left: 0; right: 0;
        height: 2px;
        transform: scaleX(0);
        transition: transform .25s;
    }

    .action-btn:hover { background: var(--surface-2); transform: none; }
    .action-btn:hover::before { transform: scaleX(1); }

    .action-btn.green  ::before { background: var(--emerald); }
    .action-btn.teal   ::before { background: var(--teal); }
    .action-btn.blue   ::before { background: var(--blue-500); }
    .action-btn.red    ::before { background: var(--rose); }

    .action-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        transition: transform .2s, box-shadow .2s;
    }

    .action-btn:hover .action-icon {
        transform: translateY(-3px);
    }

    .action-btn.green .action-icon { background: rgba(16,185,129,.12); color: var(--emerald); }
    .action-btn.teal  .action-icon { background: rgba(14,165,233,.12);  color: var(--teal); }
    .action-btn.blue  .action-icon { background: rgba(37,99,235,.12);   color: var(--blue-600); }
    .action-btn.red   .action-icon { background: rgba(244,63,94,.10);   color: var(--rose); }

    .action-label {
        font-size: .8rem;
        font-weight: 600;
        color: var(--text-body);
        letter-spacing: .01em;
    }

    /* ── FOOTER ───────────────────────────────────────────── */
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
        50%      { opacity: .3; }
    }

    /* ── RESPONSIVE ───────────────────────────────────────── */
    @media (max-width: 1200px) {
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
    }

    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
        .tables-row { grid-template-columns: 1fr; }
        .actions-grid { grid-template-columns: repeat(2, 1fr); }
        .action-btn:nth-child(2) { border-right: none; }
        .action-btn:nth-child(3) { border-top: 1px solid var(--border); }
    }

    @media (max-width: 700px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .stats-grid { grid-template-columns: 1fr; }
        .main-content { padding: 16px; }
    }
    </style>
</head>
<body>
<div class="layout">

    <!-- ═══════════════ SIDEBAR ═══════════════ -->
    <aside class="sidebar">
        <!-- Logo -->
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

        <!-- Perfil admin (una sola vez, con ilustración) -->
        <div class="admin-card">
            <div class="admin-avatar-wrap">
                <!-- SVG ilustración estilo "flat tech admin" -->
                <svg class="admin-avatar-svg" viewBox="0 0 46 46" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <!-- Fondo circular -->
                    <circle cx="23" cy="23" r="23" fill="#1d44b8"/>
                    <!-- Brillo superior -->
                    <circle cx="23" cy="23" r="23" fill="url(#avatarGrad)" opacity=".5"/>
                    <!-- Cuerpo / torso -->
                    <rect x="14" y="30" width="18" height="10" rx="5" fill="#3b82f6"/>
                    <!-- Cuello -->
                    <rect x="20" y="26" width="6" height="5" rx="2" fill="#fbbf24"/>
                    <!-- Cabeza -->
                    <ellipse cx="23" cy="21" rx="7" ry="8" fill="#fbbf24"/>
                    <!-- Ojos -->
                    <circle cx="20.5" cy="20" r="1.2" fill="#1e293b"/>
                    <circle cx="25.5" cy="20" r="1.2" fill="#1e293b"/>
                    <!-- Sonrisa -->
                    <path d="M20.5 23.5 Q23 25.5 25.5 23.5" stroke="#1e293b" stroke-width="1" stroke-linecap="round" fill="none"/>
                    <!-- Cabello -->
                    <path d="M16.5 19 Q17 13 23 13 Q29 13 29.5 19 Q28 15 23 15.5 Q18 15 16.5 19Z" fill="#1e293b"/>
                    <!-- Insignia de admin en camiseta -->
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
                <div class="admin-name"><?= $username ?></div>
                <div class="admin-role-badge">
                    <i class="fas fa-shield-halved" style="font-size:.6rem;"></i>
                    <?= $rol_name ?>
                </div>
            </div>
        </div>

        <!-- Navegación -->
        <nav class="sidebar-nav">
            <div class="nav-section-label">Menú principal</div>

            <a href="dashboard.php" class="nav-item active">
                <i class="fas fa-chart-pie"></i>
                Dashboard
            </a>
            <a href="docentes.php" class="nav-item">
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
                <h1>Panel de Administración</h1>
                <p>Bienvenido de vuelta, <strong><?= $fullname ?></strong></p>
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

        <!-- KPI Cards -->
        <div class="stats-grid">
            <div class="stat-card blue">
                <div class="stat-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                <div class="stat-label">Total Docentes</div>
                <div class="stat-number"><?= $stats['total_docentes'] ?></div>
                <div class="stat-sub">Docentes registrados</div>
                <a href="docentes.php" class="stat-action">
                    Gestionar <i class="fas fa-arrow-right" style="font-size:.7rem;"></i>
                </a>
            </div>

            <div class="stat-card teal">
                <div class="stat-icon"><i class="fas fa-book-open"></i></div>
                <div class="stat-label">Áreas Académicas</div>
                <div class="stat-number"><?= $stats['total_areas'] ?></div>
                <div class="stat-sub">Áreas registradas</div>
                <a href="areas.php" class="stat-action">
                    Ver áreas <i class="fas fa-arrow-right" style="font-size:.7rem;"></i>
                </a>
            </div>

            <div class="stat-card amber">
                <div class="stat-icon"><i class="fas fa-users"></i></div>
                <div class="stat-label">Total Usuarios</div>
                <div class="stat-number"><?= $stats['total_usuarios'] ?></div>
                <div class="stat-sub">Usuarios del sistema</div>
            </div>

            <div class="stat-card violet">
                <div class="stat-icon"><i class="fas fa-user-shield"></i></div>
                <div class="stat-label">Tu Rol</div>
                <div class="stat-number" style="font-size:1.3rem; padding-top:.4rem; letter-spacing:-.01em;"><?= $rol_name ?></div>
                <div class="stat-sub">Privilegios de administrador</div>
            </div>
        </div>

        <!-- Tablas -->
        <div class="tables-row">
            <!-- Docentes por área -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-chart-bar"></i></div>
                    <span class="card-title">Docentes por Área</span>
                </div>
                <div class="card-body">
                    <?php if (!empty($stats['docentes_por_area'])): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Área</th>
                                <th style="text-align:right;">Docentes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['docentes_por_area'] as $area): ?>
                            <tr>
                                <td><?= htmlspecialchars($area['nombre']) ?></td>
                                <td>
                                    <span class="count-badge"><?= $area['cantidad'] ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        No hay datos disponibles
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Usuarios por rol -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-users-gear"></i></div>
                    <span class="card-title">Usuarios por Rol</span>
                </div>
                <div class="card-body">
                    <?php if (!empty($stats['usuarios_por_rol'])): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Rol</th>
                                <th style="text-align:right;">Usuarios</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['usuarios_por_rol'] as $rol): ?>
                            <tr>
                                <td><?= htmlspecialchars($rol['nombre']) ?></td>
                                <td>
                                    <span class="count-badge"><?= $rol['cantidad'] ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        No hay datos disponibles
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Acciones rápidas -->
        <div class="actions-card">
            <div class="card-header">
                <div class="card-header-icon"><i class="fas fa-bolt"></i></div>
                <span class="card-title">Acciones Rápidas</span>
            </div>
            <div class="actions-grid">
                <a href="crear_docente.php" class="action-btn green">
                    <div class="action-icon"><i class="fas fa-user-plus"></i></div>
                    <span class="action-label">Nuevo Docente</span>
                </a>
                <a href="areas.php" class="action-btn teal">
                    <div class="action-icon"><i class="fas fa-plus-circle"></i></div>
                    <span class="action-label">Nueva Área</span>
                </a>
                <a href="docentes.php" class="action-btn blue">
                    <div class="action-icon"><i class="fas fa-list-ul"></i></div>
                    <span class="action-label">Ver Docentes</span>
                </a>
                <a href="../logout.php" class="action-btn red">
                    <div class="action-icon"><i class="fas fa-arrow-right-from-bracket"></i></div>
                    <span class="action-label">Cerrar Sesión</span>
                </a>
            </div>
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span>
                <span class="footer-dot"></span>
                ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?>
            </span>
            <span>Acceso: <?= $rol_name ?></span>
        </footer>

    </main><!-- /main -->
</div><!-- /layout -->

<script>
    /* ── DARK MODE ─────────────────────────────────────── */
    const html   = document.documentElement;
    const btn    = document.getElementById('darkToggle');
    const icon   = document.getElementById('darkIcon');

    // Recordar preferencia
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
</script>
</body>
</html>