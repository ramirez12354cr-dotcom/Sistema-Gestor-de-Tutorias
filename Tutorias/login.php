<?php
session_start();
require_once 'config/database.php';

$tipo = $_GET['tipo'] ?? 'alumno';

// Definir colores en escala de azules para cada rol
$colores = [
    'alumno' => '#1e3c72',      // Azul marino oscuro
    'docente' => '#2c5aa0',     // Azul medio
    'coordinador' => '#4a7fd4'  // Azul claro
];

$color_actual = $colores[$tipo];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $usuario = trim($_POST['usuario']);
    $password = trim($_POST['password']);
    $tipo = $_POST['tipo'];

    // DEBUG: Mostrar lo que se está recibiendo
    error_log("Tipo: $tipo, Usuario: $usuario, Password: $password");

    try {
        // Determinar la consulta según el tipo de usuario
        switch($tipo) {
            case 'alumno':
                $sql = "SELECT u.*, a.id_alumno 
                       FROM usuarios u 
                       LEFT JOIN alumnos a ON u.id_usuario = a.id_usuario 
                       WHERE u.matricula = ? AND u.tipo_usuario = 'alumno' AND u.activo = 1";
                break;
            case 'docente':
                $sql = "SELECT u.*, d.id_docente 
                       FROM usuarios u 
                       LEFT JOIN docentes d ON u.id_usuario = d.id_usuario 
                       WHERE u.correo_institucional = ? AND u.tipo_usuario = 'docente' AND u.activo = 1";
                break;
            case 'coordinador':
                $sql = "SELECT u.* 
                       FROM usuarios u 
                       WHERE u.correo_institucional = ? AND u.tipo_usuario = 'coordinadora' AND u.activo = 1";
                break;
            default:
                $error = "Tipo de usuario no válido";
                break;
        }

        if (!isset($error)) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$usuario]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // DEBUG: Mostrar lo que se encontró en la BD
            error_log("Usuario encontrado: " . print_r($user, true));

            if ($user) {
                // Verificar contraseña (TEXTO PLANO para testing)
                // Cambia esto por password_verify cuando las contraseñas estén hasheadas
                if ($password === $user['contrasena'] || password_verify($password, $user['contrasena'])) {
                    // Crear sesión
                    $_SESSION['user_id'] = $user['id_usuario'];
                    $_SESSION['user_type'] = $user['tipo_usuario'];
                    $_SESSION['user_name'] = $user['nombre'];
                    $_SESSION['user_email'] = $user['correo_institucional'];
                    
                    if (isset($user['id_alumno'])) $_SESSION['alumno_id'] = $user['id_alumno'];
                    if (isset($user['id_docente'])) $_SESSION['docente_id'] = $user['id_docente'];

                    // DEBUG: Sesión creada
                    error_log("Sesión creada para: " . $user['nombre']);

                    // Redirigir al dashboard correspondiente
                    switch($tipo) {
                        case 'alumno':
                            header("Location: dashboard_alumno.php");
                            break;
                        case 'docente':
                            header("Location: dashboard_docente.php");
                            break;
                        case 'coordinador':
                            header("Location: dashboard_coordinador.php");
                            break;
                    }
                    exit();
                } else {
                    $error = "Contraseña incorrecta";
                    error_log("Contraseña incorrecta para usuario: $usuario");
                    error_log("Contraseña ingresada: $password");
                    error_log("Contraseña en BD: " . $user['contrasena']);
                }
            } else {
                $error = "Usuario no encontrado";
                error_log("Usuario no encontrado: $usuario");
                error_log("Consulta ejecutada: $sql");
            }
        }

    } catch (PDOException $e) {
        $error = "Error en el sistema: " . $e->getMessage();
        error_log("Error PDO: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Login <?php echo ucfirst($tipo); ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --azul-alumno: #1e3c72;
      --azul-docente: #2c5aa0;
      --azul-coordinador: #4a7fd4;
    }

    body {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
    }

    .logo-top-left {
      position: absolute;
      top: 20px;
      left: 20px;
      z-index: 1000;
    }

    .logo-top-right {
      position: absolute;
      top: 20px;
      right: 20px;
      z-index: 1000;
    }

    .logo-bottom-left {
      position: absolute;
      bottom: 20px;
      left: 20px;
      z-index: 1000;
    }

    .logo-bottom-right {
      position: absolute;
      bottom: 20px;
      right: 20px;
      z-index: 1000;
    }

    .logo-tecnm {
      height: 100px;
      width: auto;
      transition: transform 0.3s ease;
      filter: drop-shadow(0 4px 8px rgba(0,0,0,0.3));
    }

    .logo-equip {
      height: 60px;
      width: auto;
      transition: transform 0.3s ease;
      opacity: 0.6;
    }

    .logo-tecnm:hover, .logo-equip:hover {
      transform: scale(1.05);
    }

    .login-container {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
      border-radius: 20px;
      box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
      overflow: hidden;
      width: 100%;
      max-width: 420px;
      transition: all 0.3s ease;
    }

    .login-container:hover {
      transform: translateY(-5px);
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
    }

    .login-header {
      background: linear-gradient(135deg, <?php echo $color_actual; ?> 0%, #667eea 100%);
      color: white;
      padding: 30px 20px;
      text-align: center;
      position: relative;
      overflow: hidden;
    }

    .login-header::before {
      content: '';
      position: absolute;
      top: -50%;
      left: -50%;
      width: 200%;
      height: 200%;
      background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
      transform: rotate(30deg);
    }

    .login-icon {
      font-size: 3rem;
      margin-bottom: 15px;
      display: block;
    }

    .login-title {
      font-weight: 600;
      margin-bottom: 5px;
      font-size: 1.5rem;
    }

    .login-subtitle {
      opacity: 0.9;
      font-size: 0.9rem;
    }

    .login-body {
      padding: 30px;
    }

    .form-control {
      border: 2px solid #e9ecef;
      border-radius: 10px;
      padding: 12px 15px;
      transition: all 0.3s ease;
      background: #f8f9fa;
    }

    .form-control:focus {
      border-color: <?php echo $color_actual; ?>;
      box-shadow: 0 0 0 0.2rem rgba(30, 60, 114, 0.1);
      background: white;
    }

    .form-label {
      font-weight: 600;
      color: #495057;
      margin-bottom: 8px;
    }

    .btn-login {
      background: linear-gradient(135deg, <?php echo $color_actual; ?> 0%, #667eea 100%);
      border: none;
      border-radius: 10px;
      padding: 12px;
      font-weight: 600;
      font-size: 1.1rem;
      transition: all 0.3s ease;
      color: white;
    }

    .btn-login:hover {
      transform: translateY(-2px);
      box-shadow: 0 5px 15px rgba(30, 60, 114, 0.4);
      color: white;
    }

    .back-link {
      color: <?php echo $color_actual; ?>;
      text-decoration: none;
      font-weight: 500;
      transition: all 0.3s ease;
    }

    .back-link:hover {
      color: #667eea;
      text-decoration: underline;
    }

    .role-badge {
      display: inline-block;
      background: <?php echo $color_actual; ?>;
      color: white;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 500;
      margin-top: 5px;
    }

    .input-group-icon {
      position: relative;
    }

    .input-group-icon .form-control {
      padding-left: 45px;
    }

    .input-group-icon i {
      position: absolute;
      left: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: <?php echo $color_actual; ?>;
      z-index: 10;
    }

    .alert {
      border-radius: 10px;
      border: none;
      padding: 15px;
      margin-bottom: 20px;
    }

    .alert-danger {
      background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
      color: white;
    }
  </style>
</head>
<body>

  <!-- Logo TecNM en esquina superior izquierda -->
  <div class="logo-top-left">
    <img src="assets/images/tecnm.png" alt="TecNM" class="logo-tecnm">
  </div>

  <!-- Logo Equip en esquina superior derecha -->
  <div class="logo-top-right">
    <img src="assets/images/logoequip.png" alt="Equipo" class="logo-equip">
  </div>


  <div class="login-container">
    <div class="login-header">
      <i class="login-icon <?php 
        echo $tipo == 'alumno' ? 'fas fa-user-graduate' : 
             ($tipo == 'docente' ? 'fas fa-chalkboard-teacher' : 'fas fa-user-tie'); 
      ?>"></i>
      <h3 class="login-title">Inicio de Sesión</h3>
      <p class="login-subtitle">Sistema de Gestión Académica</p>
      <span class="role-badge"><?php echo ucfirst($tipo); ?></span>
    </div>
    
    <div class="login-body">
      <?php if (isset($error)): ?>
        <div class="alert alert-danger d-flex align-items-center">
          <i class="fas fa-exclamation-triangle me-2"></i>
          <?php echo $error; ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="">
        <?php if ($tipo == 'alumno'): ?>
          <div class="mb-4">
            <label class="form-label">Matrícula</label>
            <div class="input-group-icon">
              <i class="fas fa-id-card"></i>
              <input type="text" class="form-control" name="usuario" 
                     value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>" 
                     placeholder="Ingresa tu matrícula" required>
            </div>
          </div>
        <?php else: ?>
          <div class="mb-4">
            <label class="form-label">Correo Institucional</label>
            <div class="input-group-icon">
              <i class="fas fa-envelope"></i>
              <input type="text" class="form-control" name="usuario" 
                     value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>" 
                     placeholder="usuario@tecnm.edu.mx" required>
            </div>
          </div>
        <?php endif; ?>

        <div class="mb-4">
          <label class="form-label">Contraseña</label>
          <div class="input-group-icon">
            <i class="fas fa-lock"></i>
            <input type="password" class="form-control" name="password" 
                   placeholder="Ingresa tu contraseña" required>
          </div>
        </div>

        <input type="hidden" name="tipo" value="<?php echo $tipo; ?>">

        <div class="d-grid mb-3">
          <button type="submit" class="btn btn-login">
            <i class="fas fa-sign-in-alt me-2"></i>Entrar al Sistema
          </button>
        </div>
      </form>

      <div class="text-center">
        <a href="welcome.php" class="back-link">
          <i class="fas fa-arrow-left me-1"></i>Volver al inicio
        </a>
      </div>
    </div>
  </div>

</body>
</html>