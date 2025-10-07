<?php
// usuario_crear.php
if (session_status() === PHP_SESSION_NONE) session_start();
include("../code_back/conexion.php");

// Solo administrador (rol = 1)
if (!isset($_SESSION['rol']) || $_SESSION['rol'] != 1) {
    if (!headers_sent()) {
        header("Location: ../code_front/menu_admin.php");
        exit;
    } else {
        echo "<script>alert('Acceso denegado. Solo el administrador puede acceder a esta vista.'); window.location='../menu_admin.php';</script>";
        exit;
    }
}

// Obtener roles
$sql_rol = "SELECT id_rol, nombre_rol FROM rol ORDER BY nombre_rol";
$arreglo_rol = mysqli_query($cn, $sql_rol);

// Obtener juzgados
$sql_juzgado = "SELECT id_juzgado, nombre_juzgado FROM juzgado ORDER BY nombre_juzgado";
$arreglo_juzgado = mysqli_query($cn, $sql_juzgado);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Crear Usuario</title>
  <link rel="stylesheet" href="../css/crear_usuario.css">
  <style>
    .form-row { display:flex; gap:8px; align-items:center; margin-bottom:10px; }
    .form-row.column { flex-direction:column; align-items:flex-start; }
    .juzgados-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:8px; width:100%; margin-top:8px; }
    .juzgado-item { display:flex; align-items:center; gap:8px; border:1px solid #eee; padding:6px 8px; border-radius:6px; background:#fff; }
    .muted { color:#666; font-size:0.9em; }
  </style>
</head>
<body>
<div class="main-container" style="max-width:900px; margin:30px auto;">
  <h1>Crear nuevo usuario</h1>

  <form action="../code_back/back_crear_usuario.php" method="post" autocomplete="off">
    <!-- DNI y Nombre -->
    <div class="form-row">
      <input type="text" name="documento" placeholder="DNI" maxlength="12" required style="width:160px;">
      <input type="text" name="txt_nombre" placeholder="Nombres" required style="flex:1;">
    </div>

    <!-- Apellidos -->
    <div class="form-row">
      <input type="text" name="txt_apellidos" placeholder="Apellidos" required style="flex:1;">
    </div>

    <!-- Correo y Teléfono -->
    <div class="form-row">
      <input type="email" name="txt_email" placeholder="Correo electrónico" style="flex:1;">
      <input type="tel" name="txt_telefono" placeholder="Teléfono" style="width:180px;">
    </div>

    <!-- Rol -->
    <div class="form-row">
      <select name="cbo_rol" required style="width:260px;">
        <option value="" disabled selected>Seleccione un rol</option>
        <?php while ($r = mysqli_fetch_assoc($arreglo_rol)) { ?>
          <option value="<?php echo htmlspecialchars($r['id_rol'], ENT_QUOTES); ?>"><?php echo htmlspecialchars($r['nombre_rol'], ENT_QUOTES); ?></option>
        <?php } ?>
      </select>
    </div>

    <!-- Juzgados (checkboxes para multi-asignación) -->
    <div class="form-row column">
      <label><strong>Asignar juzgados (opcional)</strong></label>
      <div class="juzgados-grid">
        <?php
        if ($arreglo_juzgado) {
          mysqli_data_seek($arreglo_juzgado, 0);
          while ($j = mysqli_fetch_assoc($arreglo_juzgado)) {
            $jid = (int)$j['id_juzgado'];
            $label = htmlspecialchars($j['nombre_juzgado'], ENT_QUOTES);
            echo '<label class="juzgado-item"><input type="checkbox" name="cbo_juzgados[]" value="'. $jid .'"> <span>'.$label.'</span></label>';
          }
        }
        ?>
      </div>
      <small class="muted">Marca los juzgados que este usuario gestionará. Puedes dejar todo vacío si no corresponde.</small>
    </div>

    <!-- Contraseña -->
    <div class="form-row">
      <input type="password" name="txt_password" placeholder="Contraseña (si no se ingresa, será el DNI)" style="flex:1;">
    </div>

    <!-- Botón -->
    <div class="form-row">
      <input type="submit" value="Crear Usuario">
    </div>
  </form>
</div>
</body>
</html>
