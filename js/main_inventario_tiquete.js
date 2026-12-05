var id_ = 0;
var tabla = null;

$(function () {
  if ($.fn.tooltip) {
    $('[data-toggle="tooltip"]').tooltip();
  }

  listar_inventario();

  $("#goNuevoUser").on("click", function () {
    id_ = 0;
    window.location.href = "editar_Nuevo_Inventario_Tiquete.php?id=0&accion=AgregarNuevo";
  });

  $("input.global_filter").on("keyup click", function () {
    filterGlobal();
  });

  $("#listado tbody").on("click", "a.editar", function (e) {
    e.preventDefault();
    if (!tabla) return;
    var rowData = tabla.row($(this).closest("tr")).data();
    if (!rowData || !rowData.id_) return;
    window.location.href = "editar_Nuevo_Inventario_Tiquete.php?id=" + encodeURIComponent(rowData.id_) + "&accion=EditarRegistro";
  });

  $("#listado tbody").on("click", "a.eliminar", function (e) {
    e.preventDefault();
    if (!tabla) return;
    var rowData = tabla.row($(this).closest("tr")).data();
    if (!rowData || !rowData.id_) return;

    var idEliminar = rowData.id_;
    var descEliminar = rowData.descripcion || ("ID #" + idEliminar);

    if (typeof Swal !== "undefined") {
      Swal.fire({
        title: "¿Eliminar lote de inventario?",
        text: "Se eliminará: " + descEliminar + " (ID " + idEliminar + ").",
        icon: "warning",
        showCancelButton: true,
        confirmButtonColor: "#d33",
        cancelButtonColor: "#6c757d",
        confirmButtonText: "Sí, eliminar",
        cancelButtonText: "Cancelar",
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed || result.value) {
          ejecutarEliminarInventario(idEliminar);
        }
      });
    } else if (confirm("¿Desea eliminar el registro seleccionado?")) {
      ejecutarEliminarInventario(idEliminar);
    }
  });

// Abrir modal de Auditoría de Serie y cargar solo series activas (codigo_estatus = '01')
  $("#btnAuditarSerie").on("click", function () {
    $("#selectSerieAuditoria").html('<option value="">Cargando series activas...</option>');
    $("#btnActualizarExistenciaReal").prop("disabled", true);
    limpiarModalAuditoria();

    $.ajax({
      cache: false,
      type: "POST",
      dataType: "json",
      url: "php_libs/soporte/TiqueteBuscar.php",
      data: { accion: "ListarSeriesActivasAuditoria" },
      success: function (response) {
        var html = '<option value="">Seleccione una serie activa...</option>';
        if (response && response.respuesta === true && response.datos && Array.isArray(response.datos.series)) {
          response.datos.series.forEach(function (item) {
            var label = (item.nombre_serie || "Serie") +
              " - " + (item.descripcion_color || "") +
              " (ID #" + item.id_ + " | Tiraje: " + Number(item.tiraje || 0).toLocaleString() +
              " | Exist: " + Number(item.existencia || 0).toLocaleString() + ")";
            html += '<option value="' + item.id_ + '">' + label + "</option>";
          });
        }
        $("#selectSerieAuditoria").html(html);
      },
      error: function () {
        $("#selectSerieAuditoria").html('<option value="">Error al cargar series</option>');
        if (typeof toastr !== "undefined") {
          toastr["error"]("No se pudieron cargar las series activas.", "Sistema");
        }
      }
    });
  });

  // Consultar auditoría al seleccionar una serie
  $("#selectSerieAuditoria").on("change", function () {
    var idInv = $(this).val();
    $("#btnActualizarExistenciaReal").prop("disabled", true);

    if (!idInv) {
      limpiarModalAuditoria();
      return;
    }

    actualizarBarraInventario(40, "Auditando serie contra controles y talonarios...", "bg-info");

    $.ajax({
      cache: false,
      type: "POST",
      dataType: "json",
      url: "php_libs/soporte/TiqueteBuscar.php",
      data: {
        accion: "AuditarSerie",
        id_inventario: idInv
      },
      success: function (response) {
        if (!response || response.respuesta !== true || !response.datos) {
          actualizarBarraInventario(0, "Error en auditoría", "bg-warning");
          limpiarModalAuditoria();
          if (typeof toastr !== "undefined") {
            toastr["warning"]((response && response.mensaje) ? response.mensaje : "No se pudo auditar la serie.", "Sistema");
          }
          return;
        }

        actualizarBarraInventario(100, "Auditoría completada", "bg-success");
        renderizarAuditoriaSerie(response.datos);
        $("#btnActualizarExistenciaReal").prop("disabled", false);
      },
      error: function () {
        actualizarBarraInventario(0, "Error al auditar serie", "bg-danger");
        if (typeof toastr !== "undefined") {
          toastr["error"]("Error de comunicación al auditar la serie.", "Sistema");
        }
      }
    });
  });

  // Actualizar existencia real en inventario_tiquete (tiraje - total_vendido)
  $("#btnActualizarExistenciaReal").on("click", function () {
    var idInv = $("#selectSerieAuditoria").val();
    if (!idInv) return;

    var existenciaCalc = Number($("#audExistenciaReal").data("raw") || 0);
    var tirajeRaw = Number($("#audTiraje").data("raw") || 0);
    var totalVendRaw = Number($("#audTotalVendido").data("raw") || 0);

    var confirmar = function (cb) {
      if (typeof Swal !== "undefined") {
        Swal.fire({
          title: "¿Actualizar existencia real?",
          html: "Tiraje: <b>" + tirajeRaw.toLocaleString() + "</b><br>" +
                "Total vendidos: <b>" + totalVendRaw.toLocaleString() + "</b><br>" +
                "Nueva existencia: <b>" + existenciaCalc.toLocaleString() + "</b>",
          icon: "question",
          showCancelButton: true,
          confirmButtonColor: "#28a745",
          cancelButtonColor: "#6c757d",
          confirmButtonText: "Sí, actualizar",
          cancelButtonText: "Cancelar",
          reverseButtons: true
        }).then(function (result) {
          if (result.isConfirmed || result.value) {
            cb();
          }
        });
      } else if (confirm("¿Desea actualizar la existencia real a " + existenciaCalc + "?")) {
        cb();
      }
    };

    confirmar(function () {
      $("#btnActualizarExistenciaReal").prop("disabled", true);
      actualizarBarraInventario(70, "Actualizando existencia real...", "bg-info");

      $.ajax({
        cache: false,
        type: "POST",
        dataType: "json",
        url: "php_libs/soporte/TiqueteBuscar.php",
        data: {
          accion: "ActualizarExistenciaReal",
          id_inventario: idInv
        },
        success: function (response) {
          if (response && response.respuesta === true) {
            var nuevaEx = Number((response.datos && response.datos.existencia_real) ?? existenciaCalc);
            $("#audExistenciaActual").text(nuevaEx.toLocaleString());
            $("#audExistenciaReal").text(nuevaEx.toLocaleString()).data("raw", nuevaEx);
            actualizarBarraInventario(100, "Existencia real actualizada", "bg-success");

            if (typeof toastr !== "undefined") {
              toastr["success"](response.mensaje || "Existencia actualizada.", "Sistema");
            }
            if (tabla) {
              tabla.ajax.reload(null, false);
            }
          } else {
            $("#btnActualizarExistenciaReal").prop("disabled", false);
            actualizarBarraInventario(0, "No se actualizó existencia", "bg-warning");
            if (typeof toastr !== "undefined") {
              toastr["warning"]((response && response.mensaje) ? response.mensaje : "No se pudo actualizar.", "Sistema");
            }
          }
        },
        error: function () {
          $("#btnActualizarExistenciaReal").prop("disabled", false);
          actualizarBarraInventario(0, "Error al actualizar existencia", "bg-danger");
          if (typeof toastr !== "undefined") {
            toastr["error"]("Error de comunicación al actualizar la existencia.", "Sistema");
          }
        }
      });
    });
  });


});

function actualizarBarraInventario(porcentaje, texto, claseColor) {
  var $barra = $("#BarraProcesoInventario");
  var $texto = $("#EstadoProcesoInventario");
  if ($barra.length) {
    $barra
      .removeClass("bg-info bg-success bg-warning bg-danger")
      .addClass(claseColor || "bg-info")
      .css("width", porcentaje + "%")
      .attr("aria-valuenow", porcentaje);
  }
  if ($texto.length && texto) {
    $texto.text(texto);
  }
}

function listar_inventario() {
  actualizarBarraInventario(35, "Cargando inventario de tiquetes...", "bg-info");

  tabla = jQuery("#listado").DataTable({
    lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "Todos"]],
    destroy: true,
    pageLength: 10,
    bLengthChange: false,
    searching: { regex: true },
    processing: true,
    ajax: {
      url: "php_libs/soporte/TiqueteBuscar.php",
      type: "POST",
      data: { accion_buscar: "BuscarTodos" },
      dataSrc: function (json) {
        actualizarBarraInventario(100, "Inventario cargado", "bg-success");
        return (json && Array.isArray(json.data)) ? json.data : [];
      },
      error: function () {
        actualizarBarraInventario(0, "Error al cargar inventario", "bg-danger");
        if (typeof toastr !== "undefined") {
          toastr["error"]("No se pudo consultar el inventario de tiquetes.", "Sistema");
        }
      }
    },
    columns: [
      {
        data: null,
        orderable: false,
        defaultContent:
          '<div class="dropdown">' +
            '<button type="button" class="btn btn-primary btn-sm dropdown-toggle" data-toggle="dropdown">' +
              '<i class="fas fa-wrench"></i>' +
            '</button>' +
            '<div class="dropdown-menu">' +
              '<a class="editar dropdown-item" href="#"><i class="fas fa-edit mr-1"></i> Editar</a>' +
              '<a class="eliminar dropdown-item text-danger" href="#"><i class="fas fa-trash-alt mr-1"></i> Eliminar</a>' +
            '</div>' +
          '</div>'
      },
      { data: "id_" },
      { data: "fecha" },
      { data: "descripcion" },
      { data: "nombre_serie" },
      { data: "descripcion_color" },
      { data: "tiraje", className: "text-right" },
      {
        data: "existencia",
        className: "text-right",
        render: function (data, type, row) {
          var raw = Number(row.existencia_raw);
          var tirajeRaw = Number(row.tiraje_raw);
          var textoFmt = data || "0";
          if (!isNaN(raw) && raw < 0) {
            return '<span class="font-weight-bold text-danger" title="Existencia negativa">' + textoFmt + '</span>';
          }
          if (!isNaN(raw) && !isNaN(tirajeRaw) && tirajeRaw > 0 && raw > tirajeRaw) {
            return '<span class="font-weight-bold text-warning" title="Existencia superior al tiraje">' + textoFmt + '</span>';
          }
          return '<span class="font-weight-bold text-primary">' + textoFmt + '</span>';
        }
      },
      {
        data: "codigo_estatus",
        render: function (data, type, row) {
          if (String(data) === "01") {
            return '<span class="badge badge-success">' + (row.nombre_estatus || "Activo") + "</span>";
          }
          return '<span class="badge badge-secondary">' + (row.nombre_estatus || "Inactivo") + "</span>";
        }
      }
    ],
    language: idioma_espanol
  });

  if ($("#listado_filter").length) {
    $("#listado_filter").hide();
  }
}

function ejecutarEliminarInventario(idEliminar) {
  actualizarBarraInventario(60, "Eliminando registro de inventario...", "bg-info");

  $.ajax({
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/TiqueteBuscar.php",
    data: {
      accion: "EliminarRegistro",
      id_: idEliminar
    },
    success: function (response) {
      if (response && response.respuesta === true) {
        actualizarBarraInventario(100, "Registro eliminado", "bg-success");
        if (typeof toastr !== "undefined") {
          toastr["success"](response.mensaje || "Registro eliminado.", "Sistema");
        }
        if (tabla) {
          tabla.ajax.reload(null, false);
        }
      } else {
        actualizarBarraInventario(0, "No se eliminó el registro", "bg-warning");
        if (typeof toastr !== "undefined") {
          toastr["warning"]((response && response.mensaje) ? response.mensaje : "No se pudo eliminar.", "Sistema");
        }
      }
    },
    error: function () {
      actualizarBarraInventario(0, "Error al eliminar", "bg-danger");
      if (typeof toastr !== "undefined") {
        toastr["error"]("Error de comunicación al eliminar el registro.", "Sistema");
      }
    }
  });
}

var idioma_espanol = {
  sProcessing: "Procesando...",
  sLengthMenu: "Mostrar _MENU_ registros",
  sZeroRecords: "No se encontraron resultados",
  sEmptyTable: "Ningún dato disponible en esta tabla",
  sInfo: "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
  sInfoEmpty: "Mostrando registros del 0 al 0 de un total de 0 registros",
  sInfoFiltered: "(filtrado de un total de _MAX_ registros)",
  sInfoPostFix: "",
  sSearch: "Buscar:",
  sUrl: "",
  sInfoThousands: ",",
  sLoadingRecords: "Cargando...",
  oPaginate: {
    sFirst: "Primero",
    sLast: "Último",
    sNext: "Siguiente",
    sPrevious: "Anterior"
  },
  oAria: {
    sSortAscending: ": Activar para ordenar la columna de manera ascendente",
    sSortDescending: ": Activar para ordenar la columna de manera descendente"
  }
};

function AbrirVentana(url) {
  window.open(url, "_blank");
  return false;
}

function filterGlobal() {
  if ($.fn.DataTable && $.fn.DataTable.isDataTable("#listado")) {
    $("#listado").DataTable().search($("#global_filter").val()).draw();
  }
}
function limpiarModalAuditoria() {
  $("#audTiraje").text("0").data("raw", 0);
  $("#audExistenciaActual").text("0").data("raw", 0);
  $("#audTotalVendido").text("0").data("raw", 0);
  $("#audExistenciaReal").text("0").data("raw", 0);
  $("#tablaAuditoriaSerie tbody").html(
    '<tr><td colspan="8" class="text-center text-muted">Seleccione una serie activa para ver el detalle.</td></tr>'
  );
}

function renderizarAuditoriaSerie(datos) {
  var tiraje = Number(datos.tiraje || 0);
  var exActual = Number(datos.existencia_actual || 0);
  var totalVend = Number(datos.total_vendido || 0);
  var exReal = Number(datos.existencia_real || 0);

  $("#audTiraje").text(tiraje.toLocaleString()).data("raw", tiraje);
  $("#audExistenciaActual").text(exActual.toLocaleString()).data("raw", exActual);
  $("#audTotalVendido").text(totalVend.toLocaleString()).data("raw", totalVend);
  $("#audExistenciaReal").text(exReal.toLocaleString()).data("raw", exReal);

  var detalle = Array.isArray(datos.detalle) ? datos.detalle : [];
  if (detalle.length === 0) {
    $("#tablaAuditoriaSerie tbody").html(
      '<tr><td colspan="8" class="text-center text-muted">No hay talonarios asignados en producción para esta serie.</td></tr>'
    );
    return;
  }

  // Agrupar por fecha (día por día)
  var porFecha = {};
  var ordenFechas = [];

  detalle.forEach(function (fila) {
    var fechaKey = fila.fecha_control ? String(fila.fecha_control) : "Sin fecha";
    if (!porFecha[fechaKey]) {
      porFecha[fechaKey] = {
        fecha: fechaKey,
        total_vendidos_dia: 0,
        filas: []
      };
      ordenFechas.push(fechaKey);
    }
    porFecha[fechaKey].total_vendidos_dia += Number(fila.vendidos_talonario || 0);
    porFecha[fechaKey].filas.push(fila);
  });

  var html = "";
  ordenFechas.forEach(function (fechaKey) {
    var dia = porFecha[fechaKey];

    // Encabezado del día
    html +=
      '<tr class="table-primary font-weight-bold">' +
        '<td colspan="8"><i class="fas fa-calendar-day mr-1"></i> Fecha: ' + dia.fecha + "</td>" +
      "</tr>";

dia.filas.forEach(function (f) {
      var numCtrl = String(f.numero_control || f.codigo_produccion || "S/N");
      var desde = (f.desde !== null && f.desde !== undefined && f.desde !== "") ? f.desde : "-";
      var hasta = (f.hasta !== null && f.hasta !== undefined && f.hasta !== "") ? f.hasta : "-";
      var rango = (desde !== "-" || hasta !== "-") ? (desde + " - " + hasta) : "-";

      var estCod = String(f.estatus_asignado || "").trim();
      var estTexto = f.nombre_estatus_asignado || estCod || "-";
      var badgeClass = "badge-secondary";
      if (estCod === "05") badgeClass = "badge-success";
      else if (estCod === "04") badgeClass = "badge-warning";
      else if (estCod === "03") badgeClass = "badge-info";

      html +=
        "<tr>" +
          "<td>" + dia.fecha + "</td>" +
          "<td>" + numCtrl + "</td>" +
          "<td>" + (f.id_asignado || "") + "</td>" +
          "<td>" + rango + "</td>" +
          '<td class="text-right">' + Number(f.asignado || 0).toLocaleString() + "</td>" +
          '<td class="text-right">' + Number(f.devuelto_cola || 0).toLocaleString() + "</td>" +
          '<td class="text-right font-weight-bold">' + Number(f.vendidos_talonario || 0).toLocaleString() + "</td>" +
          '<td><span class="badge ' + badgeClass + '">' + estCod + " - " + estTexto + "</span></td>" +
        "</tr>";
    });

    // Subtotal del día
    html +=
      '<tr class="table-secondary font-weight-bold">' +
        '<td colspan="6" class="text-right">Total tiquetes vendidos día (' + dia.fecha + "):</td>" +
        '<td class="text-right text-primary">' + Number(dia.total_vendidos_dia || 0).toLocaleString() + "</td>" +
        "<td></td>" +
      "</tr>";
  });

  // Total general de la serie
  html +=
    '<tr class="table-info font-weight-bold">' +
      '<td colspan="6" class="text-right">Total general tiquetes vendidos (Serie):</td>' +
      '<td class="text-right">' + totalVend.toLocaleString() + "</td>" +
      "<td></td>" +
    "</tr>";

  $("#tablaAuditoriaSerie tbody").html(html);
}