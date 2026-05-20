<?php
// login.php - VERSIÓN PROFESIONAL v2.0
session_start();
if (isset($_SESSION['usuario_id'])) {
    if ($_SESSION['id_rol'] == 1) {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $usuario = trim($_POST['usuario']);
    $contrasena = trim($_POST['contrasena']);
    
    try {
        $conn = new PDO('mysql:host=localhost;dbname=prodep_bd;charset=utf8', 'root', '');
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $sql = "SELECT u.*, r.nombre as nombre_rol FROM usuarios u 
                INNER JOIN roles r ON u.id_rol = r.id_rol 
                WHERE u.usuario = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$usuario]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && $contrasena == $user['contrasena']) {
            $_SESSION['usuario_id'] = $user['id_usuario'];
            $_SESSION['usuario'] = $user['usuario'];
            $_SESSION['id_rol'] = $user['id_rol'];
            $_SESSION['nombre_rol'] = $user['nombre_rol'];
            
            if ($user['id_rol'] == 2) {
                $sql_docente = "SELECT CONCAT(nombre, ' ', ap_paterno) as nombre_completo 
                               FROM docentes WHERE id_usuario = ?";
                $stmt = $conn->prepare($sql_docente);
                $stmt->execute([$user['id_usuario']]);
                $docente = $stmt->fetch(PDO::FETCH_ASSOC);
                $_SESSION['nombre_completo'] = $docente ? $docente['nombre_completo'] : $user['usuario'];
            } else {
                $_SESSION['nombre_completo'] = $user['usuario'];
            }
            
            if ($user['id_rol'] == 1) {
                header('Location: admin/dashboard.php');
            } else {
                header('Location: index.php');
            }
            exit();
        } else {
            $error = "Credenciales inválidas. Por favor, verifique sus datos.";
        }
    } catch (PDOException $e) {
        $error = "Error de conexión con el servidor.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso al Sistema - ProDep</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-deep: #0f172a;
            --accent-blue: #3b82f6;
            --glass-bg: rgba(30, 41, 59, 0.7);
            --text-light: #f8fafc;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            overflow: hidden;
            position: relative;
        }

        /* Elementos decorativos de fondo para que no sea "insípido" */
        body::before {
            content: "";
            position: absolute;
            width: 300px;
            height: 300px;
            background: var(--accent-blue);
            filter: blur(150px);
            opacity: 0.15;
            top: -50px;
            right: -50px;
            z-index: 0;
        }

        .login-card {
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            padding: 50px;
            width: 100%;
            max-width: 440px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            z-index: 1;
        }

        .login-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .logo-box {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 32px;
            box-shadow: 0 10px 20px rgba(59, 130, 246, 0.3);
        }

        .login-header h1 {
            color: var(--text-light);
            font-weight: 800;
            font-size: 28px;
            letter-spacing: -1px;
            margin-bottom: 8px;
        }

        .login-header p {
            color: #94a3b8;
            font-size: 0.95rem;
        }

        .form-label {
            font-weight: 500;
            color: #cbd5e1;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }

        .input-group-custom {
            position: relative;
            margin-bottom: 25px;
        }

        .form-control {
            background: rgba(15, 23, 42, 0.6) !important;
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: white !important;
            padding: 14px 16px;
            border-radius: 14px;
            transition: 0.3s;
        }

        .form-control:focus {
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15);
            background: rgba(15, 23, 42, 0.8) !important;
        }

        .form-control::placeholder {
            color: #64748b;
        }

        .toggle-password {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #64748b;
            z-index: 10;
        }

        .toggle-password:hover { color: var(--accent-blue); }

        .btn-login {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            border: none;
            padding: 14px;
            font-weight: 700;
            border-radius: 14px;
            transition: all 0.3s;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 1px;
            margin-top: 10px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 20px -5px rgba(59, 130, 246, 0.5);
            filter: brightness(1.1);
        }

        .error-toast {
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #fca5a5;
            padding: 12px;
            border-radius: 12px;
            font-size: 0.85rem;
            margin-bottom: 25px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-header">
            <div class="logo-box">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <h1>PRODEP</h1>
            <p>Acceso Administrativo Seguro</p>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="error-toast">
                <i class="fas fa-circle-exclamation me-2"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="input-group-custom">
                <label class="form-label">Identificador de Usuario</label>
                <input type="text" name="usuario" class="form-control" placeholder="Ingresa tu usuario" required autofocus>
            </div>
            
            <div class="input-group-custom">
                <label class="form-label">Contraseña de Acceso</label>
                <div style="position: relative;">
                    <input type="password" id="contrasena" name="contrasena" class="form-control" placeholder="••••••••" required>
                    <i class="fas fa-eye toggle-password" id="eyeIcon"></i>
                </div>
            </div>
            
            <button type="submit" class="btn btn-login w-100">
                Entrar al Sistema
            </button>
        </form>
    </div>

    <script>
        const togglePassword = document.querySelector('#eyeIcon');
        const password = document.querySelector('#contrasena');

        togglePassword.addEventListener('click', function () {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>
