<?php
// reporte_deposito_modificado.php
// Versión modificada: evita que filas sin secretario se pierdan al listar (LEFT JOIN)
// y muestra quién realizó la entrega (usuario_entrega / documento_entrega)

if (session_status() === PHP_SESSION_NONE) session_start();
include("../code_back/conexion.php");

// Validar sesión básica
if (!isset($_SESSION['documento']) || !isset($_SESSION['rol'])) {
    die('Sesión no iniciada.');
}

$usuarioActual = $_SESSION['documento'];
$idRol = intval($_SESSION['rol']); // asegurar tipo entero

// Solo aplicar filtro de rol en backend (secretario solo sus depósitos)
$where = '';
if ($idRol === 3) {
    $where = "WHERE dj.documento_secretario='" . mysqli_real_escape_string($cn, $usuarioActual) . "'";
}

$sql = "
  SELECT dj.n_expediente,
         dj.n_deposito,
         dj.id_deposito,
         dj.orden_pdf,
         dj.fecha_ingreso_deposito,
         dj.fecha_notificacion_deposito,
         dj.id_estado,
         e.nombre_estado,
         CONCAT(sec.nombre_persona,' ',sec.apellido_persona) AS nombre_secretario,
         j.nombre_juzgado,
         bene.documento AS dni_beneficiario,
         CONCAT(bene.nombre_persona,' ',bene.apellido_persona) AS nombre_beneficiario,
         (
           SELECT hd2.fecha_historial_deposito
           FROM historial_deposito hd2
           WHERE hd2.id_deposito = dj.id_deposito
             AND hd2.tipo_evento = 'CAMBIO_ESTADO'
             AND hd2.estado_nuevo IN (2,7)
           ORDER BY hd2.fecha_historial_deposito DESC LIMIT 1
         ) AS fecha_atencion,
         (
           SELECT hd1.fecha_historial_deposito
           FROM historial_deposito hd1
           WHERE hd1.id_deposito = dj.id_deposito
             AND hd1.tipo_evento = 'CAMBIO_ESTADO'
             AND hd1.estado_nuevo = 1
           ORDER BY hd1.fecha_historial_deposito ASC LIMIT 1
         ) AS fecha_finalizacion,
         (
           SELECT hd3.documento_usuario
           FROM historial_deposito hd3
           WHERE hd3.id_deposito = dj.id_deposito
             AND hd3.tipo_evento = 'CAMBIO_ESTADO'
             AND hd3.estado_nuevo = 1
           ORDER BY hd3.fecha_historial_deposito ASC
           LIMIT 1
         ) AS documento_entrega,
         (
           SELECT CONCAT(p.nombre_persona, ' ', p.apellido_persona)
           FROM historial_deposito hd4
           LEFT JOIN persona p ON p.documento = hd4.documento_usuario
           WHERE hd4.id_deposito = dj.id_deposito
             AND hd4.tipo_evento = 'CAMBIO_ESTADO'
             AND hd4.estado_nuevo = 1
           ORDER BY hd4.fecha_historial_deposito ASC
           LIMIT 1
         ) AS usuario_entrega
  FROM deposito_judicial dj
  JOIN estado e ON dj.id_estado = e.id_estado
  LEFT JOIN persona sec ON sec.documento = dj.documento_secretario
  JOIN expediente ex ON ex.n_expediente = dj.n_expediente
  JOIN juzgado j ON ex.id_juzgado = j.id_juzgado
  LEFT JOIN persona bene ON bene.documento = ex.documento_beneficiario
  $where
  ORDER BY
    CASE
      WHEN dj.id_estado IN (3,5) THEN 0
      WHEN dj.id_estado = 2 THEN 1
      ELSE 2
    END,
    dj.fecha_ingreso_deposito ASC
";

$resultado = mysqli_query($cn, $sql) or die("SQL error: " . mysqli_error($cn));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Reporte de los certificados de Depósitos Judiciales</title>
  <link rel="stylesheet" href="../css/crear_usuario.css">
  <link rel="stylesheet" href="../css/deposito_ventana.css">
  <link rel="stylesheet" href="../css/menu_admin.css">
  <link rel="stylesheet" href="../css/css_admin/all.min.css">
  <script src="../js/sweetalert2.all.min.js"></script>
  <style>
    .filtro-group { margin-bottom: 15px; display: flex; gap: 10px; align-items: center; }
    .rango-fechas { display: none; }
  </style>

<script src="../js/jspdf/jspdf.umd.min.js"></script>
<script src="../js/jspdf/jspdf.plugin.autotable.min.js"></script>

</head>
<body>
  <div class="main-container">
    <h1>Reporte de los certificados de Depósitos Judiciales</h1>
    <div class="filtro-group">
      <label for="filtroEstado"><strong>Estado:</strong></label>
      <select id="filtroEstado">
        <option value="entregados">Entregados</option>
        <option value="todos">Todos</option>
        <option value="pendientes">Pendientes de atención</option>
        <option value="porentregar">Por entregar</option>
      </select>

    <?php if (in_array($idRol, [1, 2])): ?>
      <label for="filtroTipo"><strong>Filtrar por:</strong></label>
      <select id="filtroTipo">
        <option value="juzgado">Juzgado</option>
        <option value="secretario">Secretario</option>
      </select>
      <input type="text" id="filtroTexto" placeholder="Escribe para filtrar..." autocomplete="off">
    <?php endif; ?>

      <label><input type="checkbox" id="filtrar_fecha"> Rango fechas (por fecha de finalización)</label>

       <button onclick="exportarPDF()">Exportar PDF</button>
    </div>

    <div class="rango-fechas filtro-group">
      <label>Desde: <input type="date" id="filtroInicio"></label>
      <label>Hasta: <input type="date" id="filtroFin"></label>
    </div>
    <table id="tabla-depositos" border="1" cellpadding="10" cellspacing="0" style="width:100%; text-align:center;">
      <thead>
        <tr>
          <th>Expediente</th>
          <th>Depósito</th>
          <th>Juzgado</th>
          <?php if (in_array($idRol, [1, 2])): ?>
            <th>Secretario</th>
          <?php endif; ?>
          <th>Beneficiario</th>
          <th>Envío</th>
          <th>Atención</th>
          <th>Estado</th>
          <th>Finalización</th>
        </tr>
      </thead>
      <tbody>
        <?php while ($d = mysqli_fetch_assoc($resultado)): $est = (int)$d['id_estado']; 
          // preparar valor ISO-DB para fecha_finalizacion (puede ser NULL)
          $fecha_final_iso = $d['fecha_finalizacion'] ? date('Y-m-d H:i:s', strtotime($d['fecha_finalizacion'])) : '';
        ?>
        <tr
          data-estado="<?= $est ?>"
          data-juzgado="<?= htmlspecialchars(strtolower($d['nombre_juzgado'])) ?>"
          data-secretario="<?= htmlspecialchars(strtolower($d['nombre_secretario'])) ?>"
          data-dni="<?= htmlspecialchars($d['dni_beneficiario']) ?>"
          data-nombre="<?= htmlspecialchars(strtolower($d['nombre_beneficiario'])) ?>"
          data-fecha-finalizacion="<?= htmlspecialchars($fecha_final_iso) ?>"
        >
          <td><?= htmlspecialchars($d['n_expediente']) ?></td>
          <td><?= htmlspecialchars($d['n_deposito']) ?></td>
          <td><?= htmlspecialchars($d['nombre_juzgado']) ?></td>
          <?php if (in_array($idRol, [1, 2])): ?>
            <td><?= htmlspecialchars($d['nombre_secretario']) ?></td>
          <?php endif; ?>
          <td><?= $d['dni_beneficiario']
            ? htmlspecialchars($d['dni_beneficiario'].' – '.$d['nombre_beneficiario'])
            : '<i>Sin beneficiario</i>' ?></td>
          <td><?= $d['fecha_notificacion_deposito']
            ? date('d/m/Y H:i', strtotime($d['fecha_notificacion_deposito']))
            : '--' ?></td>
          <td><?= $d['fecha_atencion']
            ? date('d/m/Y H:i', strtotime($d['fecha_atencion']))
            : '--' ?></td>
          <td>
            <?php
              // Igual que en el primer archivo: si estado = 1 mostrar "ENTREGADO - NombreUsuario" si existe
              if ($est === 1) {
                $entregadorNombre = trim((string)($d['usuario_entrega'] ?? ''));
                $entregadorDoc = trim((string)($d['documento_entrega'] ?? ''));
                if ($entregadorNombre !== '') {
                  echo "ENTREGADO - " . htmlspecialchars($entregadorNombre);
                } elseif ($entregadorDoc !== '') {
                  echo "ENTREGADO - " . htmlspecialchars($entregadorDoc);
                } else {
                  echo htmlspecialchars($d['nombre_estado']);
                }
              } else {
                echo htmlspecialchars($d['nombre_estado']);
              }
            ?>
          </td>
          <td><?= $est === 1 && $d['fecha_finalizacion']
            ? date('d/m/Y H:i', strtotime($d['fecha_finalizacion']))
            : '--' ?></td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>

<script>
  function aplicarFiltros() {
  const estado = document.getElementById('filtroEstado').value;
  const tipo = document.getElementById('filtroTipo')?.value;
  const texto = document.getElementById('filtroTexto')?.value.toLowerCase();
  const usarFechas = document.getElementById('filtrar_fecha').checked;
  const inicio = document.getElementById('filtroInicio').value;
  const fin = document.getElementById('filtroFin').value;

  document.querySelector('.rango-fechas').style.display = usarFechas ? 'flex' : 'none';

  document.querySelectorAll('#tabla-depositos tbody tr').forEach(tr => {
    let visible = true;
    const est = parseInt(tr.dataset.estado, 10);

    // Filtro por estado
    if (estado === 'pendientes' && ![3,5,6,8,9].includes(est)) visible = false;
    if (estado === 'porentregar' && ![2,7].includes(est)) visible = false;
    if (estado === 'entregados' && est !== 1) visible = false;

    // Filtro por texto (juzgado o secretario)
    if (visible && texto && tipo) {
      const campo = tipo === 'juzgado' ? 'juzgado' : 'secretario';
      const valor = tr.dataset[campo] || '';
      if (!valor.includes(texto)) visible = false;
    }

    // Filtro por fechas: ahora USAMOS fecha_finalizacion (data-fecha-finalizacion)
    if (visible && usarFechas && inicio && fin) {
      const fechaFinalIso = tr.dataset.fechaFinalizacion || ''; // formato: "YYYY-MM-DD HH:MM:SS" o ''
      if (!fechaFinalIso) {
        // si no hay fecha de finalización, excluimos la fila del rango
        visible = false;
      } else {
        // convertir a formato ISO con T para que Date la parsee bien
        const dateEnvio = new Date(fechaFinalIso.replace(' ', 'T'));
        const di = new Date(inicio + 'T00:00:00');
        const df = new Date(fin + 'T23:59:59');
        if (isNaN(dateEnvio.getTime()) || dateEnvio < di || dateEnvio > df) visible = false;
      }
    }

    tr.style.display = visible ? '' : 'none';
  });
}

  document.querySelectorAll(
    '#filtroEstado,#filtroTipo,#filtroTexto,#filtrar_fecha,#filtroInicio,#filtroFin'
  ).forEach(el =>
    el.addEventListener(
      el.tagName === 'INPUT' && el.type === 'text' ? 'input' : 'change',
      aplicarFiltros
    )
  );

  window.addEventListener('DOMContentLoaded', aplicarFiltros);

function exportarPDF() {
  const { jsPDF } = window.jspdf;
  const doc = new jsPDF("p", "mm", "a4");

  // --- 1) construir headers y body desde la tabla ---
  const tabla = document.getElementById("tabla-depositos");
  const headers = [];
  const body = [];

  tabla.querySelectorAll("thead th").forEach((th) => {
    headers.push(th.innerText.trim());
  });

  tabla.querySelectorAll("tbody tr").forEach((tr) => {
    if (tr.style.display !== "none") {
      const row = [];
      tr.querySelectorAll("td").forEach((td) => {
        row.push(td.innerText.trim());
      });
      body.push(row);
    }
  });

  // Página 1: tabla
  doc.setFont("helvetica", "bold");
  doc.setFontSize(14);
  doc.setTextColor(132, 0, 0);
  doc.text("Reporte de Depósitos Judiciales", 14, 15);

  doc.autoTable({
    head: [headers],
    body: body,
    startY: 20,
    styles: {
      fontSize: 8,
      font: "helvetica",
      textColor: [0, 0, 0],
    },
    headStyles: {
      fillColor: [132, 0, 0],
      textColor: 255,
      fontSize: 9,
      fontStyle: "bold",
      halign: "center",
    },
    bodyStyles: {
      fillColor: [255, 255, 255],
      textColor: [33, 33, 33],
      halign: "left",
    },
    alternateRowStyles: {
      fillColor: [248, 225, 225],
    },
    tableLineColor: [92, 0, 0],
    tableLineWidth: 0.1,
  });

  // --- 2) calcular conteo de entregas por usuario y por secretario ---
  const headerTexts = Array.from(tabla.querySelectorAll("thead th")).map(h => h.innerText.trim().toLowerCase());
  const idxEstado = headerTexts.indexOf("estado");
  const idxSecretario = headerTexts.indexOf("secretario");
  const entregasCount = {};
  const entregasBySecretary = {};

  if (idxEstado !== -1) {
    tabla.querySelectorAll("tbody tr").forEach(tr => {
      if (tr.style.display === "none") return;
      const tds = tr.querySelectorAll("td");
      if (!tds || tds.length <= idxEstado) return;

      const estadoText = tds[idxEstado].innerText.trim();
      const m = estadoText.match(/^ENTREGADO\s*-\s*(.+)$/i);
      if (m && m[1]) {
        const nombreEntregador = m[1].trim();
        if (nombreEntregador.length) entregasCount[nombreEntregador] = (entregasCount[nombreEntregador] || 0) + 1;

        if (idxSecretario !== -1 && tds.length > idxSecretario) {
          let sec = tds[idxSecretario].innerText.trim();
          if (!sec) sec = 'Sin secretario';
          entregasBySecretary[sec] = (entregasBySecretary[sec] || 0) + 1;
        }
      }
    });
  }

  // --- helper: envoltura de texto para canvas (retorna array de líneas) ---
  function wrapText(ctx, text, maxWidth) {
    const words = text.split(' ');
    const lines = [];
    let cur = '';
    for (let i = 0; i < words.length; i++) {
      const test = cur ? (cur + ' ' + words[i]) : words[i];
      const w = ctx.measureText(test).width;
      if (w > maxWidth && cur) {
        lines.push(cur);
        cur = words[i];
      } else {
        cur = test;
      }
    }
    if (cur) lines.push(cur);
    return lines;
  }

  // --- función de dibujo con leyenda que no se corta ---
  function drawPieChartOnCanvas(countsObj, title) {
    const cw = 900, ch = 600;
    const canvas = document.createElement('canvas');
    canvas.width = cw; canvas.height = ch;
    const ctx = canvas.getContext('2d');

    // fondo + título
    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0,0,cw,ch);
    ctx.fillStyle = "#840000";
    ctx.font = "22px Arial";
    ctx.textAlign = "center";
    ctx.fillText(title, cw/2, 36);

    const entries = Object.entries(countsObj).sort((a,b)=> b[1]-a[1]);
    if (entries.length === 0) {
      ctx.fillStyle = "#333";
      ctx.font = "16px Arial";
      ctx.textAlign = "center";
      ctx.fillText("No hay datos para graficar.", cw/2, ch/2);
      return canvas;
    }

    const total = entries.reduce((s,[,v]) => s + v, 0);
    let startAngle = -0.5 * Math.PI;
    const palette = ["#337ab7","#25D366","#ff8c00","#9b59b6","#e74c3c","#2ecc71","#f1c40f","#1abc9c","#34495e","#d35400"];

    // parámetros del pastel (ajustables)
    const cx = cw * 0.28;
    const cy = ch * 0.48;
    const radius = Math.min(cw, ch) * 0.24;

    // área de leyenda
    const legendStartX = cx + radius + 18;
    const legendMaxWidth = cw - legendStartX - 20;
    const legendTopY = 80;
    const legendLineHeight = 18;
    const availableLegendHeight = ch - legendTopY - 40;

    ctx.font = "14px Arial";
    const legendEntries = entries.map(([name,value], i) => {
      const pct = ((value/total)*100).toFixed(1);
      const text = `${name} — ${value} (${pct}%)`;
      const lines = wrapText(ctx, text, legendMaxWidth);
      return { name, value, pct, lines, color: palette[i % palette.length] };
    });

    const totalLines = legendEntries.reduce((s, e) => s + e.lines.length, 0);
    const totalLegendHeight = totalLines * legendLineHeight;

    let columns = totalLegendHeight > availableLegendHeight ? 2 : 1;
    if (legendMaxWidth < 140) columns = 0;

    // dibujar pastel
    entries.forEach(([name, value], i) => {
      const slice = (value/total) * Math.PI * 2;
      const color = palette[i % palette.length];
      const endAngle = startAngle + slice;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.arc(cx, cy, radius, startAngle, endAngle);
      ctx.closePath();
      ctx.fillStyle = color;
      ctx.fill();
      ctx.strokeStyle = "#ffffff";
      ctx.lineWidth = 1;
      ctx.stroke();
      startAngle = endAngle;
    });

    // dibujar leyenda (1, 2 columnas o debajo)
    ctx.font = "14px Arial";
    ctx.textAlign = "left";
    ctx.fillStyle = "#222";

    if (columns === 1) {
      let y = legendTopY;
      legendEntries.forEach(entry => {
        ctx.fillStyle = entry.color;
        ctx.fillRect(legendStartX, y - 12, 16, 12);
        ctx.fillStyle = "#222";
        entry.lines.forEach((ln, idx) => {
          ctx.fillText(ln, legendStartX + 22, y + (idx * legendLineHeight));
        });
        y += entry.lines.length * legendLineHeight;
        y += 6;
      });
    } else if (columns === 2) {
      const colGap = 20;
      const colWidth = Math.floor((legendMaxWidth - colGap) / 2);
      const colX = [legendStartX, legendStartX + colWidth + colGap];
      const colBlocks = [[], []];
      const colHeights = [0,0];
      legendEntries.forEach(entry => {
        const target = colHeights[0] <= colHeights[1] ? 0 : 1;
        colBlocks[target].push(entry);
        colHeights[target] += entry.lines.length * legendLineHeight + 6;
      });
      for (let c = 0; c < 2; c++) {
        let y = legendTopY;
        ctx.textAlign = "left";
        colBlocks[c].forEach(entry => {
          ctx.fillStyle = entry.color;
          ctx.fillRect(colX[c], y - 12, 16, 12);
          ctx.fillStyle = "#222";
          entry.lines.forEach((ln, idx) => {
            ctx.fillText(ln, colX[c] + 22, y + (idx * legendLineHeight));
          });
          y += entry.lines.length * legendLineHeight;
          y += 6;
        });
      }
    } else {
      const legendBelowX = 40;
      let y = cy + radius + 30;
      ctx.textAlign = "left";
      legendEntries.forEach(entry => {
        ctx.fillStyle = entry.color;
        ctx.fillRect(legendBelowX, y - 12, 16, 12);
        ctx.fillStyle = "#222";
        entry.lines.forEach((ln, idx) => {
          ctx.fillText(ln, legendBelowX + 22, y + (idx * legendLineHeight));
        });
        y += entry.lines.length * legendLineHeight;
        y += 6;
      });
    }

    ctx.fillStyle = "#555";
    ctx.font = "12px Arial";
    ctx.textAlign = "center";
    ctx.fillText(`Total entregas: ${total}`, cw/2, ch - 16);

    return canvas;
  }

  // --- 3) página con gráfico de entregas por usuario ---
  doc.addPage();
  const canvas1 = drawPieChartOnCanvas(entregasCount, "Distribución de entregas por usuario");
  try {
    const imgData = canvas1.toDataURL("image/png");
    const imgWidthMM = 165;
    const imgHeightMM = (canvas1.height / canvas1.width) * imgWidthMM;
    doc.addImage(imgData, 'PNG', 8, 18, imgWidthMM, imgHeightMM);
  } catch (err) {
    doc.setFontSize(12);
    doc.setTextColor(0);
    doc.text("No se pudo generar el gráfico (error al renderizar canvas).", 14, 30);
  }

  // --- 4) página con gráfico de entregas por secretario ---
  doc.addPage();
  if (idxSecretario === -1) {
    doc.setFontSize(12);
    doc.setTextColor(0);
    doc.text("No existe columna 'Secretario' en este reporte. No se puede generar gráfico por secretario.", 14, 20);
  } else {
    const canvas2 = drawPieChartOnCanvas(entregasBySecretary, "Distribución de entregas por secretario");
    try {
      const imgData2 = canvas2.toDataURL("image/png");
      const imgWidthMM2 = 165;
      const imgHeightMM2 = (canvas2.height / canvas2.width) * imgWidthMM2;
      doc.addImage(imgData2, 'PNG', 8, 18, imgWidthMM2, imgHeightMM2);
    } catch (err) {
      doc.setFontSize(12);
      doc.setTextColor(0);
      doc.text("No se pudo generar el gráfico por secretario (error al renderizar canvas).", 14, 30);
    }
  }

  // --- 5) página resumen: conteo por ESTADO (respeta filtros, cuenta filas visibles) ---
  const estadoCounts = {};
  if (idxEstado !== -1) {
    tabla.querySelectorAll("tbody tr").forEach(tr => {
      if (tr.style.display === "none") return; // respeta filtros visibles
      const tds = tr.querySelectorAll("td");
      if (!tds || tds.length <= idxEstado) return;
      // obtener texto del TD y limpiar espacios
	let estadoText = (tds[idxEstado].innerText || '').trim();

	// Si ESPECÍFICAMENTE empieza por "ENTREGADO" (insensible a mayúsc./min.),
	// lo normalizamos a "ENTREGADO" (evita tomar el resto después del '-')
	if 	(/^ENTREGADO\b/i.test(estadoText)) {
  	estadoText = 'ENTREGADO';
	} else {
  	// para otros casos dejamos el texto tal cual (puedes recortarlo si quieres)
 	 estadoText = estadoText;
	}

	// normalizar a mayúsculas para el conteo
	estadoText = estadoText.toUpperCase();
      estadoCounts[estadoText] = (estadoCounts[estadoText] || 0) + 1;
    });
  }

  // convertir a array ordenada
  const estadoRows = Object.entries(estadoCounts).sort((a,b) => b[1]-a[1]).map(([k,v]) => [k, String(v)]);
  // total filas contadas
  const totalFilas = estadoRows.reduce((s,r) => s + parseInt(r[1],10), 0);

  // añadir página con tabla resumen
  doc.addPage();
  doc.setFont("helvetica", "bold");
  doc.setFontSize(13);
  doc.text("Resumen: Cantidad por Estado (filas visibles)", 14, 18);
  doc.setFont("helvetica", "normal");
  doc.setFontSize(11);
  doc.text(`Total filas contadas: ${totalFilas}`, 14, 26);

  // si no hay datos, mostrar mensaje
  if (estadoRows.length === 0) {
    doc.setFontSize(12);
    doc.setTextColor(0);
    doc.text("No hay estados para mostrar en el resumen.", 14, 40);
  } else {
    // tabla con estado | cantidad
    doc.autoTable({
      head: [['Estado','Cantidad']],
      body: estadoRows,
      startY: 34,
      styles: { fontSize: 10, halign: 'left' },
      headStyles: { fillColor: [132,0,0], textColor: 255 }
    });
  }

  // guardar
  doc.save("reporte_depositos_con_graficos_y_resumen.pdf");
}

</script>

</body>
</html>