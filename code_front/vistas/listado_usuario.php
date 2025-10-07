<?php
// listado_usuarios.php (fragmento completo)
if (session_status() === PHP_SESSION_NONE) session_start();
include("../code_back/conexion.php");

// Verificar rol: solo ADMIN (1) y rol 6
if (!isset($_SESSION['rol']) || !in_array($_SESSION['rol'], [1, 6])) {
    header("Location: ../code_front/menu_admin.php");
    exit;
}

// Consulta usuarios agregando los juzgados asociados (si los hay)
$sql_usuarios = "
  SELECT 
    p.documento, 
    p.nombre_persona, 
    p.apellido_persona, 
    p.telefono_persona,
    r.nombre_rol,
    COALESCE(GROUP_CONCAT(j.nombre_juzgado SEPARATOR ' - '), 'Sin juzgado') AS juzgados_list
  FROM usuario u
  INNER JOIN persona p ON u.codigo_usu = p.documento
  INNER JOIN rol r ON u.id_rol = r.id_rol
  LEFT JOIN usuario_juzgado uj ON uj.codigo_usu = u.codigo_usu
  LEFT JOIN juzgado j ON uj.id_juzgado = j.id_juzgado
  GROUP BY p.documento, p.nombre_persona, p.apellido_persona, p.telefono_persona, r.nombre_rol
  ORDER BY p.apellido_persona, p.nombre_persona
";
$r_usuarios = mysqli_query($cn, $sql_usuarios) or die(mysqli_error($cn));
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Usuarios registrados</title>
  <link rel="stylesheet" href="../css/crear_usuario.css">
  <script src="../js/sweetalert2.all.min.js"></script>
</head>
<body>

<div class="main-container">
  <h1 style="margin-top: 40px;">Usuarios registrados</h1>

  <table border="1" cellpadding="10" cellspacing="0" style="width:100%; text-align: center;">
    <thead>
      <tr>
        <th>Documento</th>
        <th>Nombres</th>
        <th>Apellidos</th>
        <th>Teléfono</th>
        <th>Rol</th>
        <th>Juzgado</th>
        <th colspan="2">Opciones</th>
      </tr>
    </thead>
    <tbody>
      <?php while ($u = mysqli_fetch_assoc($r_usuarios)) { ?>
        <tr>
          <td><?php echo htmlspecialchars($u["documento"]); ?></td>
          <td><?php echo htmlspecialchars($u["nombre_persona"]); ?></td>
          <td><?php echo htmlspecialchars($u["apellido_persona"]); ?></td>
          <td><?php echo htmlspecialchars($u["telefono_persona"]); ?></td>
          <td><?php echo htmlspecialchars($u["nombre_rol"]); ?></td>
          <td><?php echo htmlspecialchars($u["juzgados_list"]); ?></td>
          <td>
            <a href="#" onclick="mostrarEditar('<?php echo $u['documento']; ?>')" title="Editar">
              <img src="../img/editar1.png" alt="Editar" width="24" height="24">
            </a>
          </td>
          <td>
            <a href="#" onclick="confirmarEliminacion('<?php echo $u['documento']; ?>')" title="Eliminar">
              <img src="../img/delete1.png" alt="Eliminar" width="24" height="24">
            </a>
          </td>
        </tr>
      <?php } ?>
    </tbody>
  </table>
</div>

<script>
function mostrarEditar(documento) {
  fetch("usuario_editar.php?documento=" + documento)
    .then(res => res.text())
    .then(html => {
      Swal.fire({
        html: html,
        width: 800,
        showConfirmButton: false,
        showCloseButton: true,
      });
    })
    .catch(() => {
      Swal.fire("Error", "No se pudo cargar el formulario.", "error");
    });
}

function confirmarEliminacion(documento) {
  Swal.fire({
    title: '¿Estás seguro?',
    text: "Esta acción no se puede deshacer.",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Sí, eliminar',
    cancelButtonText: 'Cancelar'
  }).then((result) => {
    if (result.isConfirmed) {
      fetch('../code_back/back_eliminar_usuario.php?documento=' + documento)
        .then(res => res.text())
        .then(() => {
          Swal.fire({
            icon: 'success',
            title: 'Eliminado',
            text: 'El usuario ha sido eliminado correctamente.'
          }).then(() => {
            location.reload();
          });
        })
        .catch(() => {
          Swal.fire("Error", "No se pudo eliminar el usuario.", "error");
        });
    }
  });
}
</script>

</body>
</html>