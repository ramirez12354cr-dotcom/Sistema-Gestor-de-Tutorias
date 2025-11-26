<?php
require_once 'config/database.php';

echo "<h3>Diagnóstico de Docentes</h3>";

// Ver todos los docentes
$sql = "SELECT u.id_usuario, u.matricula, u.nombre, u.correo_institucional, u.contrasena, u.tipo_usuario, u.activo,
               d.id_docente, d.especialidad
        FROM usuarios u 
        LEFT JOIN docentes d ON u.id_usuario = d.id_usuario 
        WHERE u.tipo_usuario = 'docente'";
$docentes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1'>";
echo "<tr><th>ID</th><th>Matrícula</th><th>Nombre</th><th>Correo</th><th>Contraseña</th><th>Tipo</th><th>Activo</th><th>ID Docente</th></tr>";
foreach ($docentes as $docente) {
    echo "<tr>";
    echo "<td>{$docente['id_usuario']}</td>";
    echo "<td>{$docente['matricula']}</td>";
    echo "<td>{$docente['nombre']}</td>";
    echo "<td>{$docente['correo_institucional']}</td>";
    echo "<td>{$docente['contrasena']}</td>";
    echo "<td>{$docente['tipo_usuario']}</td>";
    echo "<td>{$docente['activo']}</td>";
    echo "<td>{$docente['id_docente']}</td>";
    echo "</tr>";
}
echo "</table>";

// Probar login manualmente
if (isset($_GET['test_login'])) {
    $correo = $_GET['correo'];
    $password = $_GET['password'];
    
    $sql_test = "SELECT u.*, d.id_docente 
                FROM usuarios u 
                LEFT JOIN docentes d ON u.id_usuario = d.id_usuario 
                WHERE u.correo_institucional = ? AND u.tipo_usuario = 'docente' AND u.activo = 1";
    $stmt_test = $pdo->prepare($sql_test);
    $stmt_test->execute([$correo]);
    $user_test = $stmt_test->fetch(PDO::FETCH_ASSOC);
    
    echo "<h4>Test Login para: $correo</h4>";
    echo "<pre>" . print_r($user_test, true) . "</pre>";
    
    if ($user_test) {
        if (password_verify($password, $user_test['contrasena'])) {
            echo "<p style='color: green;'>✓ Contraseña válida</p>";
        } else {
            echo "<p style='color: red;'>✗ Contraseña inválida</p>";
        }
    } else {
        echo "<p style='color: red;'>✗ Usuario no encontrado</p>";
    }
}
?>

<form method="GET">
    <h4>Probar Login</h4>
    <input type="text" name="correo" placeholder="Correo" required>
    <input type="password" name="password" placeholder="Contraseña" required>
    <input type="hidden" name="test_login" value="1">
    <button type="submit">Probar Login</button>
</form>