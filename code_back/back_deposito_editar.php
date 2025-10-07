<?php
// back_deposito_editar.php (v2)
// - Acepta editar solo expediente (crear si no existe).
// - Si se envía nuevo_deposito, lo valida y lo actualiza; si no se envía, mantiene el valor actual.
// - Usa id_deposito cuando esté disponible; si no, busca por n_deposito_original.
// - Registra historial indicando sólo los cambios realizados.
// - Usa consultas preparadas y transacción.

session_start();
include("conexion.php"); // $cn debe ser instancia de mysqli (object)

header('Content-Type: application/json; charset=utf-8');

// Datos mínimos
if (!isset($_POST['nuevo_expediente'])) {
  echo json_encode(['success' => false, 'msg' => 'Faltan datos mínimos (nuevo_expediente).']);
  exit;
}

$nuevoExp = trim($_POST['nuevo_expediente']);
$nuevoDep = isset($_POST['nuevo_deposito']) ? trim($_POST['nuevo_deposito']) : null; // opcional
$idDepPost = isset($_POST['id_deposito']) ? trim($_POST['id_deposito']) : null;
$nDepositoOriginal = isset($_POST['n_deposito_original']) ? trim($_POST['n_deposito_original']) : null;

if ($nuevoExp === '') {
  echo json_encode(['success' => false, 'msg' => 'El número de expediente no puede estar vacío.']);
  exit;
}

// Validar formato nuevo_deposito si se envió
if ($nuevoDep !== null && $nuevoDep !== '') {
  if (!preg_match('/^\d{13}$/', $nuevoDep)) {
    echo json_encode(['success' => false, 'msg' => 'Número de depósito inválido. Debe tener 13 dígitos.']);
    exit;
  }
}

// Usuario desde sesión
$usuario = $_SESSION['documento'] ?? null;
if (!$usuario) {
  echo json_encode(['success' => false, 'msg' => 'Sesión no iniciada.']);
  exit;
}

if (!($cn instanceof mysqli)) {
  echo json_encode(['success' => false, 'msg' => 'Error de conexión a la base de datos.']);
  exit;
}

try {
  $cn->begin_transaction();

  // 1) Obtener depósito original (preferir id_deposito si se envió)
  if ($idDepPost && ctype_digit($idDepPost)) {
    $stmt = $cn->prepare("SELECT id_deposito, n_deposito, n_expediente FROM deposito_judicial WHERE id_deposito = ? LIMIT 1");
    $stmt->bind_param("i", $idDepPost);
  } elseif ($nDepositoOriginal) {
    $stmt = $cn->prepare("SELECT id_deposito, n_deposito, n_expediente FROM deposito_judicial WHERE n_deposito = ? LIMIT 1");
    $stmt->bind_param("s", $nDepositoOriginal);
  } else {
    echo json_encode(['success' => false, 'msg' => 'No se proporcionó identificador del depósito.']);
    exit;
  }

  if (!$stmt->execute()) {
    $cn->rollback();
    echo json_encode(['success' => false, 'msg' => 'Error al buscar depósito original.']);
    exit;
  }
  $res = $stmt->get_result();
  if (!$res || $res->num_rows === 0) {
    $cn->rollback();
    echo json_encode(['success' => false, 'msg' => 'Depósito original no encontrado.']);
    exit;
  }
  $row = $res->fetch_assoc();
  $idDep = (int)$row['id_deposito'];
  $originalDepValue = $row['n_deposito']; // puede ser '' o NULL
  $expAnterior = $row['n_expediente'];
  $stmt->close();

  // 2) Determinar cambios
  $cambios = [];
  $cambioDep = false;
  $cambioExp = false;

  // Si se envió nuevo_deposito y es distinto al actual -> validar unicidad
  if ($nuevoDep !== null && $nuevoDep !== '') {
    if ($originalDepValue !== $nuevoDep) {
      // Verificar unicidad
      $stmt = $cn->prepare("SELECT id_deposito FROM deposito_judicial WHERE n_deposito = ? LIMIT 1");
      $stmt->bind_param("s", $nuevoDep);
      $stmt->execute();
      $r = $stmt->get_result();
      if ($r && $r->num_rows > 0) {
        $other = $r->fetch_assoc();
        if ((int)$other['id_deposito'] !== $idDep) {
          $cn->rollback();
          echo json_encode(['success' => false, 'msg' => 'El número de depósito ya existe en otro registro.']);
          exit;
        }
      }
      $stmt->close();
      $cambioDep = true;
    }
  }

  // Si nuevo expediente distinto al actual -> marcar cambio
  if ($expAnterior !== $nuevoExp) {
    $cambioExp = true;
  }

  if (!$cambioDep && !$cambioExp) {
    $cn->rollback();
    echo json_encode(['success' => false, 'msg' => 'No se han hecho cambios.']);
    exit;
  }

  // 3) Si cambió expediente y no existe -> crear
  if ($cambioExp) {
    // intentar obtener id_juzgado y beneficiario del expediente anterior para heredar
    $id_juzgado = null;
    $documento_benef = null;
    $stmt = $cn->prepare("SELECT id_juzgado, documento_beneficiario FROM expediente WHERE n_expediente = ? LIMIT 1");
    $stmt->bind_param("s", $expAnterior);
    $stmt->execute();
    $r2 = $stmt->get_result();
    if ($r2 && $r2->num_rows > 0) {
      $rowE = $r2->fetch_assoc();
      $id_juzgado = $rowE['id_juzgado'];
      $documento_benef = $rowE['documento_beneficiario'];
    }
    $stmt->close();

    // Verificar si nuevo expediente ya existe
    $stmt = $cn->prepare("SELECT 1 FROM expediente WHERE n_expediente = ? LIMIT 1");
    $stmt->bind_param("s", $nuevoExp);
    $stmt->execute();
    $r3 = $stmt->get_result();
    if (!$r3 || $r3->num_rows === 0) {
      // Crear nuevo expediente. Si no tenemos id_juzgado ni beneficiario, crear sólo con n_expediente.
      if ($id_juzgado === null) {
        $stmt = $cn->prepare("INSERT INTO expediente (n_expediente) VALUES (?)");
        $stmt->bind_param("s", $nuevoExp);
      } else {
        $stmt = $cn->prepare("INSERT INTO expediente (n_expediente, id_juzgado, documento_beneficiario) VALUES (?, ?, ?)");
        $stmt->bind_param("sis", $nuevoExp, $id_juzgado, $documento_benef);
      }
      if (!$stmt->execute()) {
        $cn->rollback();
        echo json_encode(['success' => false, 'msg' => 'Error al crear el nuevo expediente.']);
        exit;
      }
      $stmt->close();
    } else {
      $stmt->close();
    }
  }

  // 4) Actualizar deposito_judicial: construir SET dinámico según cambios
  $sets = [];
  $types = "";
  $values = [];
  if ($cambioDep) {
    $sets[] = "n_deposito = ?";
    $types .= "s";
    $values[] = $nuevoDep;
  }
  if ($cambioExp) {
    $sets[] = "n_expediente = ?";
    $types .= "s";
    $values[] = $nuevoExp;
  }
  // Siempre usamos id_deposito para actualizar
  $sql = "UPDATE deposito_judicial SET " . implode(", ", $sets) . " WHERE id_deposito = ?";
  $types .= "i";
  $values[] = $idDep;

  $stmt = $cn->prepare($sql);
  // bind_param dinámico
  $bind_names[] = $types;
  for ($i=0; $i<count($values); $i++) {
    $bind_name = 'bind' . $i;
    $$bind_name = $values[$i];
    $bind_names[] = &$$bind_name;
  }
  call_user_func_array([$stmt, 'bind_param'], $bind_names);

  if (!$stmt->execute()) {
    $cn->rollback();
    echo json_encode(['success' => false, 'msg' => 'Error al actualizar el depósito.']);
    exit;
  }
  $stmt->close();

  // 5) Si el expediente anterior quedó sin depósitos asociados, eliminarlo (si cambió)
  if ($cambioExp && $expAnterior !== null && $expAnterior !== '') {
    $stmt = $cn->prepare("SELECT COUNT(*) AS cantidad FROM deposito_judicial WHERE n_expediente = ?");
    $stmt->bind_param("s", $expAnterior);
    $stmt->execute();
    $r4 = $stmt->get_result();
    $cnt = 0;
    if ($r4 && $r4->num_rows > 0) {
      $cnt = (int)$r4->fetch_assoc()['cantidad'];
    }
    $stmt->close();
    if ($cnt === 0) {
      $stmt = $cn->prepare("DELETE FROM expediente WHERE n_expediente = ?");
      $stmt->bind_param("s", $expAnterior);
      $stmt->execute();
      $stmt->close();
    }
  }

  // 6) Registrar historial con detalle de cambios
  $parts = [];
  if ($cambioDep) $parts[] = "N° Depósito: {$originalDepValue} → {$nuevoDep}";
  if ($cambioExp) $parts[] = "N° Expediente: {$expAnterior} → {$nuevoExp}";
  $comentario = "Edición realizada por el usuario.\n" . implode("\n", $parts);

  $stmt = $cn->prepare("
    INSERT INTO historial_deposito
      (n_deposito, documento_usuario, comentario_deposito, fecha_historial_deposito, tipo_evento)
    VALUES (?, ?, ?, NOW(), 'EDICION')
  ");
  // para n_deposito en historial: usar el valor actualizado si cambió, sino el original
  $nForHist = $cambioDep ? $nuevoDep : $originalDepValue;
  $stmt->bind_param("sss", $nForHist, $usuario, $comentario);
  if (!$stmt->execute()) {
    // no hacemos rollback completo por fallo al insertar historial; hacemos commit y avisamos
    $cn->commit();
    echo json_encode(['success' => true, 'msg' => 'Datos actualizados (pero no se pudo guardar el historial).']);
    exit;
  }
  $stmt->close();

  // Commit final
  $cn->commit();
  echo json_encode(['success' => true, 'msg' => 'Datos actualizados correctamente.']);
  exit;

} catch (Exception $ex) {
  if ($cn->errno) $cn->rollback();
  error_log("back_deposito_editar error: " . $ex->getMessage());
  echo json_encode(['success' => false, 'msg' => 'Error del servidor.']);
  exit;
}
