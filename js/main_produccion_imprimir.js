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
    $("#NumeroCorrelativo").val("");
    BuscarProduccionPorFecha();
  });

  // Al cambiar la fecha, limpiar tabla previa para evitar confusión visual
  $("#FechaProduccion").on("change", function () {
    $("#listadoOk").empty();
    $("#ProduccionTabla").hide();
  });

  // Imprimir por número correlativo, rango o lista al presionar Enter
  $("#NumeroCorrelativo").on("keyup", function (e) {
    var keycode = e.keyCode || e.which;
    if (keycode === 13) {
      var codigo_produccion = $.trim($("#NumeroCorrelativo").val());
      var fecha = $("#FechaProduccion").val();
      var varenviar = "/acomtus/php_libs/reportes/Produccion/TiqueteTodos.php?codigo_produccion=" + encodeURIComponent(codigo_produccion) + "&fecha=" + encodeURIComponent(fecha);
      AbrirVentana(varenviar);
    }
  });

  // Imprimir toda la producción de la fecha seleccionada
  $("#goImprimirProduccionCompleta").on("click", function () {
    $("#NumeroCorrelativo").val("");
    var codigo_produccion = $("#NumeroCorrelativo").val();
    var fecha = $("#FechaProduccion").val();
    var varenviar = "/acomtus/php_libs/reportes/Produccion/TiqueteTodos.php?codigo_produccion=" + encodeURIComponent(codigo_produccion) + "&fecha=" + encodeURIComponent(fecha);
    AbrirVentana(varenviar);
  });

  // Reporte de producción completa
  $("#goImprmirProduccion").on("click", function () {
    var fecha = $("#FechaProduccion").val();
    var varenviar = "/acomtus/php_libs/reportes/Produccion/Completa.php?fecha=" + encodeURIComponent(fecha);
    AbrirVentana(varenviar);
  });

  // Imprimir registro individual desde la tabla
  $("body").on("click", "#TablaProduccion a", function (e) {
    e.preventDefault();
    var codigo_produccion = $(this).attr("href");
    var accionAsignacion = $(this).attr("data-accion");

    if (accionAsignacion === "ProduccionImprimir") {
      var fecha = $("#FechaProduccion").val();
      var imprimir = "todos";
      var varenviar = "/acomtus/php_libs/reportes/Produccion/TiqueteTodos.php?codigo_produccion=" + encodeURIComponent(codigo_produccion) + "&fecha=" + encodeURIComponent(fecha) + "&imprimir=" + encodeURIComponent(imprimir);
      AbrirVentana(varenviar);
    }
  });
});

// Inicio del Ajax. Buscar producción por fecha.
function BuscarProduccionPorFecha() {
  var fecha = $("#FechaProduccion").val();
  var $btnBuscar = $("#goBuscarProduccion");
  var $tbody = $("#listadoOk");

  $("#NumeroCorrelativo").val("");

  if (!fecha) {
    if (typeof toastr !== "undefined") {
      toastr["warning"]("Seleccione una fecha válida.", "Sistema");
    }
    $("#FechaProduccion").focus();
    return;
  }

  $.ajax({
    beforeSend: function () {
      $btnBuscar.prop("disabled", true).html('<i class="fas fa-spinner fa-spin"></i>');
      $tbody.html('<tr><td colspan="8" class="text-center text-muted py-2">Buscando registros...</td></tr>');
    },
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/ProduccionImprimir.php",
    data: {
      accion_buscar: "BuscarProduccionPorRuta",
      fecha: fecha
    },
    success: function (response) {
      $tbody.empty();

      if (response && response.respuesta == true) {
        if (typeof toastr !== "undefined") {
          toastr["success"](response.mensaje, "Sistema");
        }
        $tbody.append(response.contenido);
        $("label[for='LblProduccionesTotal']").text("Total Produccion: " + response.totalProduccion);
        $("#ProduccionTabla").slideDown(150);
        $("#FechaProduccion").focus().select();
      } else {
        $("label[for='LblProduccionesTotal']").text("Total Produccion: 0");
        $("#ProduccionTabla").hide();
        if (typeof toastr !== "undefined") {
          var msg = (response && response.mensaje) ? response.mensaje : "No se encontraron producciones para la fecha seleccionada.";
          toastr["info"](msg, "Sistema");
        }
      }
    },
    error: function () {
      $tbody.empty();
      $("#ProduccionTabla").hide();
      if (typeof toastr !== "undefined") {
        toastr["error"]("Error al consultar la producción.", "Sistema");
      }
    },
    complete: function () {
      $btnBuscar.prop("disabled", false).html('<i class="fal fa-file-search"></i>');
    }
  });
}

// Abre otra pestaña
function AbrirVentana(url) {
  window.open(url, "_blank");
  return false;
}

// Búsqueda global si se usa DataTable sobre #TablaProduccion
function filterGlobal() {
  if ($.fn.DataTable && $.fn.DataTable.isDataTable("#TablaProduccion")) {
    $("#TablaProduccion").DataTable().search($("#global_filter").val()).draw();
  }
}