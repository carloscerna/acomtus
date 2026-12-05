// id de user global
var id_ = 0;
var NIE = 0;
var tabla = "";

$(function () {
  if ($.fn.tooltip) {
    $('[data-toggle="tooltip"]').tooltip();
  }

  // Escribir la fecha actual.
  var now = new Date();
  var day = ("0" + now.getDate()).slice(-2);
  var month = ("0" + (now.getMonth() + 1)).slice(-2);
  var today = now.getFullYear() + "-" + month + "-" + day;
  $("#FechaProduccion").val(today);

  // Buscar producción por fecha
  $("#goBuscarProduccion").on("click", function () {
    BuscarProduccionPorFecha();
  });

  // Reimprimir N.º Control al presionar Enter
  $("#NumeroCorrelativo").on("keyup", function (e) {
    var keycode = e.keyCode || e.which;
    if (keycode === 13) {
      var codigo_produccion = $.trim($("#NumeroCorrelativo").val());
      var fecha = $("#FechaProduccion").val();
      var reimprimir = true;
      var varenviar = "/acomtus/php_libs/reportes/Produccion/TiqueteTodos.php?codigo_produccion=" + encodeURIComponent(codigo_produccion) + "&fecha=" + encodeURIComponent(fecha) + "&reimprimir=" + encodeURIComponent(reimprimir);
      if (typeof toastr !== "undefined") {
        toastr["info"]("Abriendo reimpresión de control...", "Sistema");
      }
      AbrirVentana(varenviar);
    }
  });

  // Imprimir toda la producción de la fecha
  $("#goImprimirProduccionCompleta").on("click", function () {
    var codigo_produccion = $.trim($("#NumeroCorrelativo").val());
    var fecha = $("#FechaProduccion").val();
    var imprimir = "todos";
    var varenviar = "/acomtus/php_libs/reportes/Produccion/TiqueteTodos.php?codigo_produccion=" + encodeURIComponent(codigo_produccion) + "&fecha=" + encodeURIComponent(fecha) + "&imprimir=" + encodeURIComponent(imprimir);
    if (typeof toastr !== "undefined") {
      toastr["info"]("Generando reporte de producción...", "Sistema");
    }
    AbrirVentana(varenviar);
  });

  // Ver asignaciones desde #listadoDetalle
  $("body").on("click", "#listadoDetalle a", function (e) {
    e.preventDefault();
    var codigo_produccion = $(this).attr("href");
    var accionAsignacion = $(this).attr("data-accion");

    if (accionAsignacion === "ProduccionVerAsignacion") {
      $("#FieldsetTabla").slideDown(150);
      actualizarBarraProgreso(65, "Cargando talonarios y series...");

      $.ajax({
        beforeSend: function () {
          $("#listadoDevolucionIngresoOk").html('<tr><td colspan="8" class="text-center text-muted py-2">Consultando asignación...</td></tr>');
        },
        cache: false,
        type: "POST",
        dataType: "json",
        url: "php_libs/soporte/ProduccionCalcularImprimir.php",
        data: {
          accion_buscar: "BuscarProduccionPorIdTabla",
          codigo_produccion: codigo_produccion
        },
        success: function (response) {
          $("#listadoDevolucionIngresoOk").empty();
          actualizarBarraProgreso(100, "Asignación cargada");

          if (response && response.respuesta == true) {
            if (typeof toastr !== "undefined") {
              toastr["info"](response.mensaje, "Sistema");
            }
            $("#listadoDevolucionIngresoOk").append(response.contenido);
            $("label[for='LblListadoTotalIngreso']").text("Total  $ " + response.totalIngreso);
          } else if (typeof toastr !== "undefined") {
            toastr["warning"]((response && response.mensaje) ? response.mensaje : "Sin asignaciones.", "Sistema");
          }
        },
        error: function () {
          $("#listadoDevolucionIngresoOk").empty();
          actualizarBarraProgreso(0, "Error al consultar asignación");
          if (typeof toastr !== "undefined") {
            toastr["error"]("No se pudo cargar la asignación.", "Sistema");
          }
        }
      });
    }
  });

  // Ver detalle desde #listado
  $("body").on("click", "#listado a", function (e) {
    e.preventDefault();
    var codigo_produccion = $(this).attr("href");
    var accionAsignacion = $(this).attr("data-accion");

    if (accionAsignacion === "ProduccionImprimir") {
      $("#field_produccion_detalle").slideDown(150);
      actualizarBarraProgreso(50, "Cargando detalle de controles...");

      $.ajax({
        beforeSend: function () {
          $("#listadoDetalleOk").html('<tr><td colspan="6" class="text-center text-muted py-2">Consultando detalle...</td></tr>');
        },
        cache: false,
        type: "POST",
        dataType: "json",
        url: "php_libs/soporte/ProduccionCalcularImprimir.php",
        data: {
          accion_buscar: "BuscarProduccionPorId",
          codigo_produccion: codigo_produccion
        },
        success: function (response) {
          $("#listadoDetalleOk").empty();
          actualizarBarraProgreso(100, "Detalle cargado");

          if (response && response.respuesta == true) {
            if (typeof toastr !== "undefined") {
              toastr["info"](response.mensaje, "Sistema");
            }
            $("#listadoDetalleOk").append(response.contenido);
            $("label[for='LblDetalleTotalIngreso']").text("Total  $ " + response.totalIngreso);
          } else if (typeof toastr !== "undefined") {
            toastr["warning"]((response && response.mensaje) ? response.mensaje : "Sin detalle encontrado.", "Sistema");
          }
        },
        error: function () {
          $("#listadoDetalleOk").empty();
          actualizarBarraProgreso(0, "Error al consultar detalle");
          if (typeof toastr !== "undefined") {
            toastr["error"]("No se pudo cargar el detalle.", "Sistema");
          }
        }
      });
    }
  });
});

function BuscarProduccionPorFecha() {
  var fecha = $("#FechaProduccion").val();
  var $btn = $("#goBuscarProduccion");

  if (!fecha) {
    if (typeof toastr !== "undefined") {
      toastr["warning"]("Seleccione una fecha.", "Sistema");
    }
    return;
  }

  $.ajax({
    beforeSend: function () {
      $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin"></i>');
      $("#listadoOk").html('<tr><td colspan="10" class="text-center text-muted py-2">Buscando producción...</td></tr>');
      actualizarBarraProgreso(35, "Consultando producción por ruta...");
    },
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/ProduccionCalcularImprimir.php",
    data: {
      accion_buscar: "BuscarProduccionPorRuta",
      fecha: fecha
    },
    success: function (response) {
      $("#listadoOk").empty();
      actualizarBarraProgreso(100, "Consulta completada");

      if (response && response.respuesta == true) {
        if (typeof toastr !== "undefined") {
          toastr["success"](response.mensaje, "Sistema");
        }
        $("#listadoOk").append(response.contenido);
        $("#field_produccion_detalle").hide();
        $("#FieldsetTabla").hide();
        $("#listadoDetalleOk").empty();
        $("#listadoDevolucionIngresoOk").empty();

        $("label[for='LblProduccionesTotal']").text("Total Produccion: " + response.totalProduccion);
        $("label[for='LblProduccionesTotalIngreso']").text("Total Ingreso Produccion $ " + response.totalProduccionIngreso);
        $("label[for='LblTotalTiquetes']").text("# Tiquetes Vendidos: " + response.cantidadTiquetePantalla);

        var pct = parseFloat(response.porcentajeVenta || 0);
        $("#BarraVentaTiquetes")
          .css("width", pct + "%")
          .attr("aria-valuenow", pct)
          .text(pct + "% vendido (" + response.cantidadTiquetePantalla + " / " + (response.cantidadTiqueteEntregados || 0) + ")");

        $("#FechaProduccion").focus().select();
      } else if (typeof toastr !== "undefined") {
        toastr["info"]((response && response.mensaje) ? response.mensaje : "No hay producción.", "Sistema");
      }
    },
    error: function () {
      $("#listadoOk").empty();
      actualizarBarraProgreso(0, "Error en consulta");
      if (typeof toastr !== "undefined") {
        toastr["error"]("Error al consultar la producción.", "Sistema");
      }
    },
    complete: function () {
      $btn.prop("disabled", false).html('<i class="fa fa-search"></i>');
    }
  });
}

function actualizarBarraProgreso(porcentaje, textoEstado) {
  var $barra = $("#BarraProcesoAjax");
  var $texto = $("#TextoEstadoProceso");
  if ($barra.length) {
    $barra.css("width", porcentaje + "%").attr("aria-valuenow", porcentaje);
  }
  if ($texto.length && textoEstado) {
    $texto.text(textoEstado);
  }
}

function AbrirVentana(url) {
  window.open(url, "_blank");
  return false;
}

function filterGlobal() {
  if ($.fn.DataTable && $.fn.DataTable.isDataTable("#listado")) {
    $("#listado").DataTable().search($("#global_filter").val()).draw();
  }
}

function configureLoadingScreen(screen) {
  $(document)
    .ajaxStart(function () {
      screen.fadeIn();
    })
    .ajaxStop(function () {
      screen.fadeOut();
    });
}