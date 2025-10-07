<?php
// lista_beneficiarios_live.php
// Lista de beneficiarios con filtro en vivo (client-side)
// Requiere: ../code_back/conexion.php, SweetAlert2 en ../js/sweetalert2.all.min.js

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include("../code_back/conexion.php");

// Permisos: solo roles 1,2,6 pueden ver
if (!isset($_SESSION['rol']) || !in_array($_SESSION['rol'], [1,2,6])) {
    if (!headers_sent()) {
        header("Location: ../code_front/menu_admin.php");
    } else {
        echo "<script>
            alert('Acceso denegado. Solo administradores pueden ver esta página.');
            window.location='../code_front/menu_admin.php';
        </script>";
    }
    exit;
}

// Obtener beneficiarios (sin filtros server-side; el filtrado será client-side)
$sql_beneficiarios = "SELECT 
                        p.documento,
                        p.nombre_persona,
                        p.apellido_persona,
                        p.correo_persona,
                        p.telefono_persona,
                        d.tipo_documento
                      FROM beneficiario b
                      INNER JOIN persona p ON b.documento = p.documento
                      INNER JOIN documento d ON p.id_documento = d.id_documento
                      ORDER BY p.apellido_persona, p.nombre_persona";
$r_beneficiarios = mysqli_query($cn, $sql_beneficiarios);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Lista de Beneficiarios</title>
  <link rel="stylesheet" href="../css/crear_usuario.css">
  <script src="../js/sweetalert2.all.min.js"></script>
  <style>
    /* Paleta centralizada (ajústala aquí si querés cambiar colores) */
    :root{
      --primary: #337ab7;    /* azul */
      --success: #25D366;    /* verde (whatsapp) */
      --danger:  #d9534f;    /* rojo */
      --secondary: #6c757d;  /* gris */
      --accent: #840000;     /* rojo oscuro */
      --alt-row: #f8e1e1;    /* fila alterna clara */
      --header-bg: #840000;  /* header fondo */
      --text: #000000ff;
      --text2:rgba(255, 255, 255, 1)f;
      --muted: #555;
      --table-border: #e6e6e6;
    }

    .main-container { max-width: 1300px; margin: 18px auto; padding: 10px; color:var(--text); }
    h1 { margin-top: 0; color:var(--accent); }

    /* filtros */
    .filters { display:flex; gap:8px; align-items:center; margin-bottom:12px; flex-wrap:wrap; }
    .filters select, .filters input {
      padding:6px 8px; border-radius:6px; border:1px solid var(--table-border);
      background: #fff; color:var(--text);
    }
    .filters button {
      padding:6px 10px; border-radius:6px; color:#fff; border:none; cursor:pointer;
      box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }
    .filters button#limpiarBtn { background: var(--secondary); }
    .filters button#exportCsvBtn { background: var(--primary); margin-left:6px; }

    /* tabla */
    table { width:100%; border-collapse:collapse; margin-top:6px; }
    th, td { padding:8px; border:1px solid var(--table-border); text-align:center; vertical-align:middle; }
    thead th { background:var(--header-bg); color:var(--text2); font-weight:600; }
    tbody tr:nth-child(even) td { background: #fff; }
    tbody tr:nth-child(odd) td  { background: #fff; } /* keep white by default */
    tbody tr.highlight td { background: var(--alt-row); }

    /* icons */
    img.icon { width:24px; height:24px; vertical-align:middle; filter: none; }

    /* modal */
    .modal {
      position: fixed;
      z-index: 9999;
      left: 0; top: 0;
      width: 100%; height: 100%;
      background-color: rgba(0,0,0,0.45);
      display: none; justify-content: center; align-items: center;
    }
    .modal-contenido {
      background-color: #fff;
      padding: 20px;
      border-radius: 8px;
      width: 80%;
      max-height: 85%;
      overflow-y: auto;
      position: relative;
      box-shadow: 0 6px 24px rgba(0,0,0,0.15);
      border-top: 5px solid var(--primary);
    }
    .cerrar {
      position: absolute;
      top: 10px; right: 20px;
      font-size: 28px; font-weight: bold; cursor: pointer; color:var(--muted);
    }

    /* responsive */
    @media (max-width:800px) {
      .modal-contenido { width: 95%; }
      .filters { flex-direction: column; align-items:flex-start; gap:6px; }
    }

    /* estilos accesibles de botones pequeños dentro de la tabla */
    a.icon-btn { display:inline-flex; align-items:center; justify-content:center; width:36px; height:36px; border-radius:6px; text-decoration:none; }
    a.icon-btn:hover { background: rgba(51,122,183,0.06); }
  </style>
</head>
<body>

<div class="main-container">

  <h1>Beneficiarios Registrados</h1>

  <!-- FILTROS (live) -->
  <form id="form-filtros" class="filters" onsubmit="return false;" aria-label="Filtros de beneficiarios">
    <label><strong>Buscar por:</strong></label>
    <select name="filtroTipo" id="filtroTipo" aria-label="Tipo de filtro">
      <option value="dni">DNI</option>
      <option value="nombre">Nombre</option>
    </select>

    <input
      type="text"
      name="filtroTexto"
      id="filtroTexto"
      placeholder="Ingresa DNI o parte del nombre..."
      autocomplete="off"
      style="min-width:260px;"
      aria-label="Texto de búsqueda"
    >

    <button type="button" id="limpiarBtn">Limpiar</button>
    <!--
    <button type="button" id="exportCsvBtn" title="Exportar visibles a CSV">Exportar CSV</button>
    -->
  </form>

  <table id="tabla-beneficiarios" border="1" cellpadding="10" cellspacing="0" style="text-align: center;">
    <thead>
      <tr>
        <th>Tipo Doc</th>
        <th>Documento</th>
        <th>Nombres</th>
        <th>Apellidos</th>
        <th>Teléfono</th>
        <th colspan="3">Opciones</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($r_beneficiarios && mysqli_num_rows($r_beneficiarios) > 0): ?>
        <?php while ($b = mysqli_fetch_assoc($r_beneficiarios)): ?>
          <tr>
            <td><?= htmlspecialchars($b["tipo_documento"]) ?></td>
            <td><?= htmlspecialchars($b["documento"]) ?></td>
            <td><?= htmlspecialchars($b["nombre_persona"]) ?></td>
            <td><?= htmlspecialchars($b["apellido_persona"]) ?></td>
            <td><?= htmlspecialchars($b["telefono_persona"]) ?></td>
            <td>
              <a href="#" class="icon-btn" title="Editar" onclick="abrirModal('beneficiario_editar.php?documento=<?= urlencode($b['documento']) ?>')">
                <img src="../img/editar1.png" alt="Editar" class="icon">
              </a>
            </td>
            <?php if (isset($_SESSION['rol']) && $_SESSION['rol'] == 1): ?>
              <td>
                <a href="#" class="icon-btn" title="Eliminar" onclick="confirmarEliminacion('<?= htmlspecialchars($b['documento'], ENT_QUOTES) ?>')">
                  <img src="../img/delete1.png" alt="Eliminar" class="icon">
                </a>
              </td>
            <?php else: ?>
              <td></td>
            <?php endif; ?>
            <td>
              <a href="#" class="icon-btn" title="Ver más" onclick="abrirModal('beneficiario_ver.php?documento=<?= urlencode($b['documento']) ?>')">
                <img src="../img/eye1.png" alt="Ver más" class="icon">
              </a>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr id="row-empty-server">
          <td colspan="8">No hay beneficiarios registrados.</td>
        </tr>
      <?php endif; ?>
      <!-- fila para "no resultados" creada por JS -->
    </tbody>
  </table>

</div>

<!-- Modal -->
<div id="miModal" class="modal" role="dialog" aria-modal="true" aria-hidden="true">
  <div class="modal-contenido" role="document">
    <span class="cerrar" onclick="cerrarModal()" aria-label="Cerrar">&times;</span>
    <div id="contenidoModal"></div>
  </div>
</div>

<script>
/* ================== Funciones básicas (abrir modal, eliminar) ================ */
function confirmarEliminacion(documento) {
  Swal.fire({
    title: '¿Estás seguro?',
    text: "Esta acción eliminará al beneficiario.",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Sí, eliminar',
    cancelButtonText: 'Cancelar'
  }).then((result) => {
    if (result.isConfirmed) {
      // redirigir al backend que elimina
      window.location.href = `../code_back/back_beneficiario_eliminar.php?documento=${encodeURIComponent(documento)}`;
    }
  });
}

function abrirModal(ruta) {
  fetch(ruta, { credentials: 'same-origin' })
    .then(res => {
      if (!res.ok) throw new Error('Error cargando contenido');
      return res.text();
    })
    .then(html => {
      document.getElementById('contenidoModal').innerHTML = html;
      const modal = document.getElementById('miModal');
      modal.style.display = 'flex';
      modal.setAttribute('aria-hidden', 'false');
      // focus management
      const focusable = modal.querySelector('button, [href], input, select, textarea') || modal.querySelector('.cerrar');
      if (focusable) focusable.focus();
    })
    .catch(err => {
      console.error(err);
      Swal.fire('Error', 'No se pudo cargar el contenido.', 'error');
    });
}
function cerrarModal() {
  const modal = document.getElementById('miModal');
  modal.style.display = 'none';
  modal.setAttribute('aria-hidden', 'true');
  document.getElementById('contenidoModal').innerHTML = '';
}

/* ================== FILTRO EN VIVO (client-side) ================== */
// debounce helper
function debounce(fn, ms = 200) {
  let t;
  return (...args) => {
    clearTimeout(t);
    t = setTimeout(() => fn.apply(this, args), ms);
  };
}

// normalize: quitar tildes y espacios extra y pasar a minusculas
function normalizeText(s) {
  if (!s) return '';
  return s.toString()
          .normalize('NFD')
          .replace(/[\u0300-\u036f]/g, '') // quitar diacríticos
          .replace(/\s+/g, ' ')
          .trim()
          .toLowerCase();
}

const filtroTipoEl = document.getElementById('filtroTipo');
const filtroTextoEl = document.getElementById('filtroTexto');
const limpiarBtn = document.getElementById('limpiarBtn');
const tabla = document.getElementById('tabla-beneficiarios');
const tbody = tabla.querySelector('tbody');

// Crear fila "no resultados" al final del tbody si no existe
const noResultsRowId = 'no-results-row';
function ensureNoResultsRowExists() {
  if (document.getElementById(noResultsRowId)) return;
  const tr = document.createElement('tr');
  tr.id = noResultsRowId;
  const td = document.createElement('td');
  td.colSpan = tabla.querySelectorAll('thead th').length;
  td.style.textAlign = 'center';
  td.style.fontStyle = 'italic';
  td.textContent = 'No se encontraron beneficiarios con esos criterios.';
  tr.appendChild(td);
  tr.style.display = 'none';
  tbody.appendChild(tr);
}
ensureNoResultsRowExists();

// Aplicar filtro en vivo: usa celdas (índices fijos)
function aplicarFiltroEnVivo() {
  const tipo = filtroTipoEl.value; // 'dni' | 'nombre'
  const qRaw = filtroTextoEl.value;
  const q = normalizeText(qRaw);

  // Si el servidor no devolvió filas, salimos
  const serverEmpty = document.getElementById('row-empty-server');
  if (serverEmpty) {
    // si hay texto, mostrar "no resultados", si no, mantener "no hay beneficiarios"
    if (q.length > 0) {
      serverEmpty.style.display = 'none';
      document.getElementById(noResultsRowId).style.display = '';
    } else {
      serverEmpty.style.display = '';
      document.getElementById(noResultsRowId).style.display = 'none';
    }
    return;
  }

  let visibleCount = 0;
  Array.from(tbody.querySelectorAll('tr')).forEach(tr => {
    if (tr.id === noResultsRowId) return;
    const tds = tr.querySelectorAll('td');
    if (!tds || tds.length === 0) return;

    // índices asumidos: 0 TipoDoc, 1 Documento, 2 Nombres, 3 Apellidos, 4 Teléfono, ...
    const doc = normalizeText(tds[1]?.innerText || '');
    const nombre = normalizeText((tds[2]?.innerText || '') + ' ' + (tds[3]?.innerText || ''));

    let mostrar = true;
    if (q.length > 0) {
      if (tipo === 'dni') {
        mostrar = doc.includes(q);
      } else {
        mostrar = nombre.includes(q);
      }
    } else {
      mostrar = true;
    }

    tr.style.display = mostrar ? '' : 'none';
    if (mostrar) visibleCount++;
  });

  // mostrar/ocultar fila "no results"
  const noRow = document.getElementById(noResultsRowId);
  if (visibleCount === 0) {
    noRow.style.display = '';
  } else {
    noRow.style.display = 'none';
  }
}

// listeners
const debouncedAplicar = debounce(aplicarFiltroEnVivo, 170);
filtroTextoEl.addEventListener('input', debouncedAplicar);
filtroTipoEl.addEventListener('change', aplicarFiltroEnVivo);
limpiarBtn.addEventListener('click', () => {
  filtroTextoEl.value = '';
  filtroTipoEl.value = 'dni';
  aplicarFiltroEnVivo();
  filtroTextoEl.focus();
});
filtroTextoEl.addEventListener('keydown', function(e){
  if (e.key === 'Enter') {
    e.preventDefault();
    aplicarFiltroEnVivo();
  }
});
document.addEventListener('DOMContentLoaded', aplicarFiltroEnVivo);

/* ================== Exportar visibles a CSV (opcional) ================== */
document.getElementById('exportCsvBtn').addEventListener('click', function() {
  const rows = [];
  const headers = Array.from(tabla.querySelectorAll('thead th')).map(h => h.innerText.trim());
  rows.push(headers.join(','));
  Array.from(tbody.querySelectorAll('tr')).forEach(tr => {
    if (tr.id === noResultsRowId) return;
    if (tr.style.display === 'none') return;
    const cols = Array.from(tr.querySelectorAll('td')).map(td => '"' + td.innerText.replace(/"/g,'""').trim() + '"');
    rows.push(cols.join(','));
  });
  const csv = rows.join('\r\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = 'beneficiarios_export.csv';
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
});
</script>

<!-- Mostrar alert de sesión si aplica -->
<?php if (isset($_SESSION['swal'])): ?>
<script>
  Swal.fire({
    title: <?= json_encode($_SESSION['swal']['title']) ?>,
    text: <?= json_encode($_SESSION['swal']['text']) ?>,
    icon: <?= json_encode($_SESSION['swal']['icon']) ?>,
    confirmButtonText: 'OK'
  });
</script>
<?php unset($_SESSION['swal']); endif; ?>

</body>
</html>