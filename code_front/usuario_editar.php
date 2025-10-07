<?php
// usuario_editar.php (checkboxes para juzgados)
// Requiere: ../code_back/conexion.php

if (session_status() === PHP_SESSION_NONE) session_start();
include("../code_back/conexion.php");

if (!isset($_GET["documento"])) {
    echo "DNI no proporcionado.";
    exit;
}

$dni = $_GET["documento"];

function table_has_column($cn, $table, $column) {
    $table_esc = mysqli_real_escape_string($cn, $table);
    $col_esc = mysqli_real_escape_string($cn, $column);
    $q = "SHOW COLUMNS FROM `{$table_esc}` LIKE '{$col_esc}'";
    $res = mysqli_query($cn, $q);
    if (!$res) return false;
    $has = mysqli_num_rows($res) > 0;
    mysqli_free_result($res);
    return $has;
}

$has_id_juzgado = table_has_column($cn, 'usuario', 'id_juzgado');

$select_cols = "p.documento, p.nombre_persona, p.apellido_persona, p.correo_persona, p.telefono_persona, u.id_rol";
if ($has_id_juzgado) $select_cols .= ", u.id_juzgado";

$sql = "SELECT {$select_cols} 
        FROM persona p
        JOIN usuario u ON p.documento = u.codigo_usu
        WHERE p.documento = ?";
$stmt = mysqli_prepare($cn, $sql);
if (!$stmt) {
    echo "Error en la consulta (prepare): " . htmlspecialchars(mysqli_error($cn));
    exit;
}
mysqli_stmt_bind_param($stmt, "s", $dni);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$usuario = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$usuario) {
    echo "Usuario no encontrado.";
    exit;
}

// roles
$sql_roles = "SELECT id_rol, nombre_rol FROM rol ORDER BY nombre_rol";
$r_roles = mysqli_query($cn, $sql_roles);

// juzgados completos
$sql_juzgados = "SELECT id_juzgado, nombre_juzgado FROM juzgado ORDER BY nombre_juzgado";
$r_juzgados = mysqli_query($cn, $sql_juzgados);

// asociaciones actuales
$assoc = [];
if ($stmt2 = mysqli_prepare($cn, "SELECT id_juzgado FROM usuario_juzgado WHERE codigo_usu = ?")) {
    mysqli_stmt_bind_param($stmt2, "s", $dni);
    mysqli_stmt_execute($stmt2);
    $res2 = mysqli_stmt_get_result($stmt2);
    while ($r = mysqli_fetch_assoc($res2)) {
        $assoc[] = (int)$r['id_juzgado'];
    }
    mysqli_stmt_close($stmt2);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Editar Usuario</title>
  <link rel="stylesheet" href="../css/crear_usuario.css">
  <style>
    .form-row { display:flex; gap:8px; align-items:center; margin-bottom:10px; }
    .form-row.column { flex-direction:column; align-items:flex-start; }
    label.small { font-size:0.9em; color:#666; margin-bottom:6px; display:block; }
    .muted { color:#666; font-size:0.9em; }
    .juzgados-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:8px; width:100%; }
    .juzgado-item { display:flex; align-items:center; gap:8px; border:1px solid #eee; padding:6px 8px; border-radius:6px; background:#fff; }
    .juzgado-item input[type="checkbox"] { transform:scale(1.05); }
  </style>
</head>
<body>

<div class="main-container" style="max-width:900px; margin:30px auto;">
  <h1>Editar usuario</h1>

  <form action="../code_back/back_editar_usuario.php" method="post">
    <input type="hidden" name="documento" value="<?php echo htmlspecialchars($usuario['documento'], ENT_QUOTES); ?>">

    <div class="form-row">
      <input type="text" value="<?php echo htmlspecialchars($usuario['documento'], ENT_QUOTES); ?>" disabled style="width:180px;">
      <input type="text" name="txt_nombre" value="<?php echo htmlspecialchars($usuario['nombre_persona'], ENT_QUOTES); ?>" placeholder="Nombres" required style="flex:1;">
    </div>

    <div class="form-row">
      <input type="text" name="txt_apellidos" value="<?php echo htmlspecialchars($usuario['apellido_persona'], ENT_QUOTES); ?>" placeholder="Apellidos" required style="flex:1;">
    </div>

    <div class="form-row">
      <input type="email" name="txt_email" value="<?php echo htmlspecialchars($usuario['correo_persona'] ?? '', ENT_QUOTES); ?>" placeholder="Correo" style="flex:1;">
      <input type="tel" name="txt_telefono" value="<?php echo htmlspecialchars($usuario['telefono_persona'] ?? '', ENT_QUOTES); ?>" placeholder="Teléfono" style="width:180px;">
    </div>

    <div class="form-row">
      <select name="cbo_rol" required style="width:260px;">
        <option value="" disabled>Seleccione un rol</option>
        <?php
        if ($r_roles) {
            while ($rol = mysqli_fetch_assoc($r_roles)) {
                $sel = ((int)$rol["id_rol"] === (int)$usuario["id_rol"]) ? 'selected' : '';
                echo '<option value="'.htmlspecialchars($rol["id_rol"], ENT_QUOTES).'" '.$sel.'>'.htmlspecialchars($rol["nombre_rol"], ENT_QUOTES).'</option>';
            }
        }
        ?>
      </select>

      <?php if ($has_id_juzgado): ?>
        <div style="margin-left:12px;">
          <small class="muted">id_juzgado (columna usuario): <strong><?php echo isset($usuario['id_juzgado']) ? intval($usuario['id_juzgado']) : 'NULL'; ?></strong></small>
        </div>
      <?php endif; ?>
    </div>

    <div class="form-row column">
      <label class="small"><strong>Juzgados asociados</strong></label>
      <div class="juzgados-grid" role="group" aria-label="Juzgados asociados">
        <?php
        // Reset pointer and render checkboxes
        if ($r_juzgados) {
            mysqli_data_seek($r_juzgados, 0);
            while ($j = mysqli_fetch_assoc($r_juzgados)) {
                $jid = (int)$j['id_juzgado'];
                $isChecked = in_array($jid, $assoc) ? 'checked' : '';
                $label = htmlspecialchars($j['nombre_juzgado'], ENT_QUOTES);
                echo '<label class="juzgado-item"><input type="checkbox" name="cbo_juzgados[]" value="'. $jid . '" ' . $isChecked . '> <span>' . $label . '</span></label>';
            }
        }
        ?>
      </div>
      <small class="muted">Marque los juzgados que este usuario debe gestionar. Desmarque para quitar la asociación.</small>
    </div>

    <div class="form-row">
      <input type="password" name="txt_password" placeholder="Nueva contraseña (dejar en blanco si no se desea cambiar)" style="flex:1;">
    </div>

    <div class="form-row">
      <input type="submit" value="Guardar cambios">
    </div>
  </form>
</div>

</body>
</html>
