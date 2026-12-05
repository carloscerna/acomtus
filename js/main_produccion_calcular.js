// id de user global
var id_ = 0;
var IdProduccion = 0;
var accion_buscar = "";
var accionAsignacion = "";
var tabla = "";
var CalculoFinal = "";
var GlobalDesde = 0;
var GlobalHasta = 0;

$(function () {
  if ($.fn.tooltip) {
    $('[data-toggle="tooltip"]').tooltip();
  }


  aplicarSoloEnteros("#IdProduccion");


  // Escribir la fecha actual.
  var now = new Date();
  var day = ("0" + now.getDate()).slice(-2);
  var month = ("0" + (now.getMonth() + 1)).slice(-2);
  var today = now.getFullYear() + "-" + month + "-" + day;
  $("#FechaBuscarProduccion").val(today);

  $(document).ready(function () {
    $("#FechaBuscarProduccion").focus();

    if ($.fn.select2) {
      $("#lstPersonal").select2({ theme: "bootstrap4" });
      $("#lstBusNumero").select2({ theme: "bootstrap4" });
    }

    listar_personal();
    listar_unidad_transporte();
    listar_ruta();
  });

  // Cola parcial: limpiar no-numéricos y procesar con Enter
  $("#DesdeAsignadoPartial02").on("keyup", function (e) {
    var keycode = e.keyCode || e.which;
    this.value = (this.value + "").replace(/[^0-9]/g, "");

    if (keycode === 13) {
      var partial = $("#DesdeAsignadoPartial02").val();
      var desde_completo = String($("#DesdeAsignadoPartial01").val() || "") + String(partial);
      var hasta_asignado = $("#HastaTablaAsignado").val();

      if (partial === "00") {
        $("#DesdeAsignado").val(hasta_asignado);
        ActualizarTalonario();
      } else if (partial.length > 2 || partial.length === 1 || Number(partial) < 1) {
        if (typeof toastr !== "undefined") {
          toastr["warning"]("Ingrese 2 dígitos válidos para la cola (o 00 para hasta).", "Sistema");
        }
        $("#DesdeAsignadoPartial02").focus().select();
      } else {
        $("#DesdeAsignado").val(desde_completo);
        var desde = String($("#DesdeAsignado").val() || "").replace(/,/g, "");
        var hasta = String($("#HastaAsignado").val() || "").replace(/,/g, "");

        if (Number(desde) < GlobalDesde || Number(desde) > GlobalHasta) {
          if (typeof toastr !== "undefined") {
            toastr["error"]("Talonario fuera de rango (" + GlobalDesde + " - " + GlobalHasta + ").", "Sistema");
          }
          $("#DesdeAsignadoPartial02").focus().select();
        } else {
          ActualizarTalonario();
          $("#DesdeAsignadoPartial02").focus().select();
        }
      }
    }
  });

  // Cola directa con Enter
  $("#DesdeAsignado").on("keyup", function (e) {
    var keycode = e.keyCode || e.which;
    if (keycode === 13) {
      var desde = String($("#DesdeAsignado").val() || "").replace(/,/g, "");
      var hasta = String($("#HastaAsignado").val() || "").replace(/,/g, "");

      if (Number(desde) < GlobalDesde || Number(desde) > GlobalHasta) {
        if (typeof toastr !== "undefined") {
          toastr["error"]("Talonario fuera de rango.", "Sistema");
        }
      } else {
        ActualizarTalonario();
      }
    }
  });

  $("#HastaAsignado").blur(function () {
    $(this).css("background-color", "#FFFFCC");
  });

  // Buscar producción por fecha y N.º Control
  $("#goBuscarProduccion").on("click", function () {
    BuscarProduccionPorFecha();
  });

  $("#IdProduccion").on("keyup", function (e) {
    var keycode = e.keyCode || e.which;
    if (keycode === 13) {
      BuscarProduccionPorFecha();
    }
  });

  // Modal buscar por tiquete
  $("#goBuscarPorTiquete").on("click", function () {
    $("#BusquedaNumeroControl, #BusquedaFechaControl, #BusquedaPersonalControl, #BusquedaRutaControl, #BusquedaJornadaControl, #BusquedaUnidadPlacaControl, #BusquedaNumeroVueltasControl, #BusquedaTotalIngresoControl, #BusquedaEstatusControl, #BusquedaNumerotiquete").val("");
    $("#VentanaBuscarPorTiquete").modal("show");
    listar_serie();
  });

  $("#BusquedaNumerotiquete").on("keyup", function (e) {
    var keycode = e.keyCode || e.which;
    this.value = (this.value + "").replace(/[^0-9]/g, "");

    if (keycode === 13) {
      var numero_tiquete = $("#BusquedaNumerotiquete").val();
      var serie = $("#lstSerieBuscarTiquete").val();

      $.ajax({
        beforeSend: function () {
          $("#listadoTiqueteEnControlOk").empty();
          $("#BusquedaNumeroControl, #BusquedaFechaControl, #BusquedaPersonalControl, #BusquedaRutaControl, #BusquedaJornadaControl, #BusquedaUnidadPlacaControl, #BusquedaNumeroVueltasControl, #BusquedaTotalIngresoControl, #BusquedaEstatusControl").val("");
          actualizarBarraColecturia(40, "Buscando tiquete en controles...", "bg-info");
        },
        cache: false,
        type: "POST",
        dataType: "json",
        url: "php_libs/soporte/Produccion/ProduccionBuscar.php",
        data: {
          accion_buscar: "BuscarPorTiqueteEnControl",
          numero_tiquete: numero_tiquete,
          serie: serie
        },
        success: function (response) {
          actualizarBarraColecturia(100, "Búsqueda completada", "bg-success");
          $("#listadoTiqueteEnControlOk").append(response.contenido);
          if (typeof toastr !== "undefined") {
            toastr[response.respuesta === true ? "info" : "error"](response.mensaje, "Sistema");
          }
        },
        error: function () {
          actualizarBarraColecturia(0, "Error en búsqueda de tiquete", "bg-danger");
        }
      });
    }
  });

  $("body").on("click", "#listadoTiqueteEnControl a", function (e) {
    e.preventDefault();
    var numero_control = $(this).attr("href");
    var accionBtn = $(this).attr("data-accion");
    var numero_tiquete = $("#BusquedaNumerotiquete").val();
    var serie = $("#lstSerieBuscarTiquete").val();

    if (accionBtn === "BuscarPorTiquete") {
      $.ajax({
        cache: false,
        type: "POST",
        dataType: "json",
        url: "php_libs/soporte/Produccion/ProduccionBuscar.php",
        data: {
          accion_buscar: accionBtn,
          NumeroControl: numero_control,
          numero_tiquete: numero_tiquete,
          serie: serie
        },
        success: function (data) {
          if (data && data[0]) {
            $("#BusquedaNumeroControl").val(data[0].codigo_produccion || "");
            $("#BusquedaFechaControl").val(data[0].fecha || "");
            $("#BusquedaPersonalControl").val(data[0].nombre_personal || "");
            $("#BusquedaRutaControl").val(data[0].ruta || "");
            $("#BusquedaJornadaControl").val(data[0].jornada || "");
            $("#BusquedaUnidadPlacaControl").val(data[0].unidad || "");
            $("#BusquedaNumeroVueltasControl").val(data[0].numero_vueltas || "");
            $("#BusquedaTotalIngresoControl").val(data[0].total_ingreso || "");
            $("#BusquedaEstatusControl").val(data[0].estatus || "");
            if (typeof toastr !== "undefined") {
              toastr[data[0].respuesta === true ? "info" : "error"](data[0].mensaje, "Sistema");
            }
          }
        }
      });
    }
  });

  $("#goImprimir").on("click", function () {
    window.location.href = "ProduccionCalcularImprimir.php";
  });

  // Seleccionar talonario desde la tabla para editar cola
  $("body").on("click", "#listadoAsignacion a", function (e) {
    e.preventDefault();
    var Id_Editar_Eliminar = $(this).attr("href");
    var accionBtn = $(this).attr("data-accion");

    if (accionBtn === "EditarAsignacion") {
      $("#listadoAsignacion tbody tr").removeClass("table-active");
      $(this).closest("tr").addClass("table-active");

      var partial = String(Id_Editar_Eliminar || "").split("#");
      $("#CodigoProduccionAsignacion").val(partial[0] || "");
      $("#CodigoProduccion").val(partial[1] || "");
      $("#DesdeAsignado").val(partial[2] || "");

      var partial_desde = String(partial[2] || "");
      var partial_1 = partial_desde.substr(partial_desde.length - 2);
      var partial_2 = Math.max(0, partial_desde.length - 2);
      var partial_3 = partial_desde.substr(0, partial_2);

      $("#DesdeAsignadoPartial01").val(Number(partial_3));
      $("#DesdeAsignadoPartial02").val(Number(partial_1));
      $("#DesdeTablaAsignado").val(partial[2] || "");
      $("#HastaAsignado").val(partial[3] || "");
      $("#HastaTablaAsignado").val(partial[3] || "");
      $("#PrecioPublico").val(partial[5] || "");
      $("#CantidadTiqueteAsignado").val(partial[6] || "");

      GlobalDesde = Number(partial[2] || 0);
      GlobalHasta = Number(partial[3] || 0);

      if (typeof toastr !== "undefined") {
        toastr["success"]("Talonario listo para editar cola.", "Sistema");
      }
      $("#DesdeAsignadoPartial02").focus().select();
    }
  });

  // Solo cálculo
  $("#goCalcular").on("click", function () {
    accionAsignacion = "CalcularListadoTabla";
    CalculoFinal = "SoloCalculo";
    PreCalcular();
  });

	// Finalizar cálculo (con confirmación SweetAlert2 si está disponible)
	$("#goFinalizar").on("click", function () {
		accionAsignacion = "CalcularListadoTabla";
		CalculoFinal = "FinCalculo";

		if (typeof Swal !== "undefined") {
		Swal.fire({
			title: "¿Finalizar control de producción?",
			text: "Se cerrará el control y se actualizará el inventario de tiquetes.",
			icon: "question",
			showCancelButton: true,
			confirmButtonText: "Sí, Finalizar",
			cancelButtonText: "Cancelar",
			reverseButtons: true
		}).then(function (result) {
			if (result.isConfirmed || result.value) {
			PreCalcular();
			}
		});
		} else {
		PreCalcular();
		}
	});
});

function BuscarProduccionPorFecha() {
  var fecha = $("#FechaBuscarProduccion").val();
  var IdProduccion = $.trim($("#IdProduccion").val());
  accion_buscar = "BuscarProduccionPorFecha";

  $.ajax({
    beforeSend: function () {
      $("#listadoDevolucionIngresoOk").empty();
      actualizarBarraColecturia(30, "Buscando control de producción...", "bg-info");
    },
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/ProduccionCalcular.php",
    data: {
      accion_buscar: accion_buscar,
      fecha: fecha,
      IdProduccion: IdProduccion
    },
    success: function (data) {
      if (!data || !data[0] || data[0].respuesta == false) {
        actualizarBarraColecturia(0, "Control no encontrado", "bg-warning");
        $("#NoProduccion").show();
        $("#FieldInformacion, #FieldsetTabla, #FieldsetDevolucion").hide();
        $("#IdProduccion").focus().select();
        if (typeof toastr !== "undefined") {
          toastr["error"]((data && data[0] && data[0].mensaje) ? data[0].mensaje : "Producción no encontrada.", "Sistema");
        }
        return;
      }

      actualizarBarraColecturia(70, "Control encontrado, cargando talonarios...", "bg-info");
      $("#Jornada").html(data[0].jornada);
      $("#Ruta").html(data[0].ruta);
      $("#PrecioPublico").html("$ " + data[0].precio_publico);
      $("#CodigoInventarioTiquete").val(data[0].codigo_inventario_tiquete);
      $("#TotalVueltas").val(data[0].TotalVueltas);

      var codigo_personal = data[0].codigo_personal;
      var codigo_unidad = data[0].codigo_transporte_colectivo;

      if ($("#lstPersonal").find("option[value='" + codigo_personal + "']").length) {
        $("#lstPersonal").val(codigo_personal).trigger("change");
      }
      if ($("#lstBusNumero").find("option[value='" + codigo_unidad + "']").length) {
        $("#lstBusNumero").val(codigo_unidad).trigger("change");
      }

      $("#NoProduccion").hide();
      $("#FieldInformacion, #FieldsetTabla, #FieldsetDevolucion").show();

      listar_tabla();
      listar_ruta(data[0].codigo_ruta);
    },
    error: function () {
      actualizarBarraColecturia(0, "Error al consultar control", "bg-danger");
      if (typeof toastr !== "undefined") {
        toastr["error"]("Error de comunicación al buscar el control.", "Sistema");
      }
    }
  });
}

function ActualizarTalonario() {
  var DesdeCola = $("#DesdeAsignado").val();
  var IdProduccionAsignado = $("#CodigoProduccionAsignacion").val();
  var IdProduccion = $("#CodigoProduccion").val();
  var DesdeTabla = $("#DesdeTablaAsignado").val();
  var PrecioPublico = $("#PrecioPublico").val();
  accion_buscar = "ActualizarTalonario";

  $.ajax({
    beforeSend: function () {
      $("#listadoDevolucionIngresoOk").empty();
      actualizarBarraColecturia(55, "Actualizando cola del talonario...", "bg-info");
    },
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/ProduccionCalcular.php",
    data: {
      accion_buscar: accion_buscar,
      DesdeTabla: DesdeTabla,
      DesdeCola: DesdeCola,
      IdProduccionAsignado: IdProduccionAsignado,
      IdProduccion: IdProduccion,
      PrecioPublico: PrecioPublico
    },
    success: function (response) {
      actualizarBarraColecturia(100, "Talonario actualizado", "bg-success");
      if (response && response.respuesta == false) {
        if (typeof toastr !== "undefined") {
          toastr["error"](response.mensaje || "No se pudo actualizar la cola.", "Sistema");
        }
        $("#listadoDevolucionIngresoOk").append(response.contenido || "");
        $("#IdProduccion").focus().select();
      } else if (response && response.respuesta == true) {
        if (typeof toastr !== "undefined") {
          toastr["success"](response.mensaje || "Cola actualizada.", "Sistema");
        }
        $("#listadoDevolucionIngresoOk").append(response.contenido || "");
        $("label[for='LblIngreso']").text("Total Entregado $ " + (response.totalIngreso || "0.00"));
      }
    },
    error: function () {
      actualizarBarraColecturia(0, "Error al actualizar cola", "bg-danger");
      if (typeof toastr !== "undefined") {
        toastr["error"]("Error al guardar la cola del talonario.", "Sistema");
      }
    }
  });
}

function listar_personal(codigo_personal) {
  var miselect = $("#lstPersonal");
  miselect.find("option").remove().end().append('<option value="">Cargando...</option>').val("");

  $.post("php_libs/soporte/ProduccionCalcular.php", { accion_buscar: "BuscarPersonalMotorista" }, function (data) {
    miselect.empty();
    for (var i = 0; i < data.length; i++) {
      var selected = (codigo_personal == data[i].codigo) ? " selected" : "";
      miselect.append('<option value="' + data[i].codigo + '"' + selected + ">" + data[i].codigo + " | " + data[i].descripcion + "</option>");
    }
  }, "json");
}

function listar_unidad_transporte(codigo_transporte_colectivo) {
  var miselect = $("#lstBusNumero");
  miselect.find("option").remove().end().append('<option value="">Cargando...</option>').val("");

  $.post("php_libs/soporte/ProduccionCalcular.php", { accion_buscar: "BuscarTransporteColectivo" }, function (data) {
    miselect.empty();
    for (var i = 0; i < data.length; i++) {
      var selected = (codigo_transporte_colectivo == data[i].codigo) ? " selected" : "";
      miselect.append('<option value="' + data[i].codigo + '"' + selected + ">" + data[i].numero_equipo + " | " + data[i].descripcion + "</option>");
    }
  }, "json");
}

function listar_tabla() {
  var IdProduccion = $("#IdProduccion").val();
  accion_buscar = "BuscarProduccionPorIdTabla";

  $.ajax({
    beforeSend: function () {
      $("#listadoDevolucionIngresoOk").empty();
    },
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/ProduccionCalcular.php",
    data: {
      accion_buscar: accion_buscar,
      IdProduccion: IdProduccion
    },
    success: function (response) {
      actualizarBarraColecturia(100, "Listo para digitar o calcular", "bg-success");
      if (!response) {
        return;
      }

      if (response.respuesta == false) {
        if (typeof toastr !== "undefined") {
          toastr["error"](response.mensaje, "Sistema");
        }
        $("#listadoDevolucionIngresoOk").append(response.contenido || "");
        $("label[for='LblIngreso']").text("Efectivo a Entregar $ " + (response.totalIngreso || "0.00"));
        $("#FieldsetDevolucion").hide();
        $("#FieldsetTabla").show();
        return;
      }

      if (typeof toastr !== "undefined") {
        toastr["success"](response.mensaje, "Sistema");
      }
      $("#listadoDevolucionIngresoOk").append(response.contenido || "");

      if (response.mensaje === "Efectivo a Entregar:") {
        $("label[for='LblIngreso']").text(response.mensaje + " " + response.totalIngreso);
        $("#TotalVueltas").focus().select();
      } else {
        $("label[for='LblIngreso']").text("Total Entregado $ " + response.totalIngreso);
      }

      if (response.mensaje === "Cálculo realizado") {
        $("#NoProduccion").hide();
        $("#FieldsetTabla").show();
        $("#FieldsetDevolucion").hide();
        $("#IdProduccion").focus().select();
      } else if (response.mensaje === "Producción Encontrada") {
        $("#NoProduccion").hide();
        $("#FieldInformacion, #FieldsetTabla, #FieldsetDevolucion").show();
        $("#lstPersonal, #lstBusNumero, #goCalcular, #goFinalizar").prop("disabled", false);
        $("#TotalVueltas").focus().select();
      }
    }
  });
}

function PreCalcular() {
  var codigo_personal = $("#lstPersonal").val();
  var codigo_transporte_colectivo = $("#lstBusNumero").val();
  var CodigoInventarioTiquete = $("#CodigoInventarioTiquete").val();
  var TotalVueltas = $("#TotalVueltas").val();
  var codigo_ruta = $("#lstRuta").val();

  var calcular_chk_ = [];
  var calcular_val_ = [];
  var fila = 0;

  $("#listadoAsignacion tbody tr").each(function () {
    var $tr = $(this);
    var calcular_val = $tr.find("input[name='CalcularA']").val();
    var calcular_chk = $tr.find("input[type='checkbox']").is(":checked");
    if (typeof calcular_val !== "undefined") {
      calcular_val_[fila] = calcular_val;
      calcular_chk_[fila] = calcular_chk;
      fila++;
    }
  });

  if (fila === 0) {
    if (typeof toastr !== "undefined") {
      toastr["warning"]("No hay talonarios cargados para calcular.", "Sistema");
    }
    return;
  }

  var $btnCalc = $("#goCalcular");
  var $btnFin = $("#goFinalizar");
  var htmlCalcOriginal = $btnCalc.html();
  var htmlFinOriginal = $btnFin.html();

  $.ajax({
    beforeSend: function () {
      $("#listadoDevolucionIngresoOk").empty();
      $btnCalc.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Calculando...');
      $btnFin.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Finalizando...');
      actualizarBarraColecturia(75, CalculoFinal === "FinCalculo" ? "Finalizando control..." : "Calculando ingresos...", "bg-info");
    },
    cache: false,
    type: "POST",
    dataType: "json",
    url: "php_libs/soporte/ProduccionCalcular.php",
    data: {
      accion_buscar: accionAsignacion,
      fila: fila,
      calcular_val: calcular_val_,
      calcular_chk: calcular_chk_,
      codigo_personal: codigo_personal,
      codigo_transporte_colectivo: codigo_transporte_colectivo,
      CodigoInventarioTiquete: CodigoInventarioTiquete,
      CalculoFinal: CalculoFinal,
      TotalVueltas: TotalVueltas,
      codigo_ruta: codigo_ruta
    },
    success: function (response) {
      $btnCalc.prop("disabled", false).html(htmlCalcOriginal);
      $btnFin.prop("disabled", false).html(htmlFinOriginal);
      actualizarBarraColecturia(100, "Proceso completado", "bg-success");

      if (response && response.respuesta === true) {
        if (typeof toastr !== "undefined") {
          toastr["success"](response.mensaje || "Cálculo completado.", "Sistema");
        }
        $("#listadoDevolucionIngresoOk").append(response.contenido || "");
        $("label[for='LblIngreso']").text("Efectivo a Entregar $ " + (response.totalIngreso || "0.00"));
        $("#DesdeAsignadoPartial01, #DesdeAsignadoPartial02").val("");

        if (CalculoFinal === "FinCalculo") {
          $("#FieldInformacion, #FieldsetDevolucion, #FieldsetTabla").hide();
          $("#listadoDevolucionIngresoOk").empty();
          $("#IdProduccion").val("").focus();
        } else {
          $("#IdProduccion").focus().select();
        }
      } else if (typeof toastr !== "undefined") {
        toastr["error"]((response && response.mensaje) ? response.mensaje : "No se pudo procesar el cálculo.", "Sistema");
      }
    },
    error: function () {
      $btnCalc.prop("disabled", false).html(htmlCalcOriginal);
      $btnFin.prop("disabled", false).html(htmlFinOriginal);
      actualizarBarraColecturia(0, "Error en el cálculo", "bg-danger");
      if (typeof toastr !== "undefined") {
        toastr["error"]("No se pudo completar el cálculo.", "Sistema");
      }
    }
  });
}


function actualizarBarraColecturia(porcentaje, texto, claseColor) {
  var $barra = $("#BarraProcesoColecturia");
  var $texto = $("#EstadoProcesoColecturia");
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

function listar_ruta(codigo_ruta) {
  var miselect = $("#lstRuta");
  miselect.empty().append('<option value="">Cargando...</option>').val("");

  $.post("php_libs/soporte/Produccion/ProduccionBuscar.php", { accion_buscar: "BuscarRuta" }, function (data) {
    miselect.empty();
    if (Array.isArray(data)) {
      for (var i = 0; i < data.length; i++) {
        var selected = (String(codigo_ruta) === String(data[i].codigo)) ? " selected" : "";
        miselect.append('<option value="' + data[i].codigo + '"' + selected + ">" + data[i].descripcion + "</option>");
      }
    }
  }, "json").fail(function () {
    miselect.empty().append('<option value="">Error al cargar rutas</option>');
  });
}

function listar_serie() {
  var miselect = $("#lstSerieBuscarTiquete");
  miselect.find("option").remove().end().append('<option value="">Cargando...</option>').val("");

  $.post("php_libs/soporte/Produccion/ProduccionBuscar.php", { accion_buscar: "BuscarSerie" }, function (data) {
    miselect.empty();
    miselect.append('<option value="">Seleccionar...</option>');
    for (var i = 0; i < data.length; i++) {
      miselect.append('<option value="' + data[i].codigo + '">' + data[i].descripcion + " - " + data[i].tiquete_color + " - " + data[i].precio_publico + "</option>");
    }
  }, "json");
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

function soloEnterosPositivos(valor) {
  return String(valor || "").replace(/[^0-9]/g, "");
}

function aplicarSoloEnteros(selector) {
  var $el = $(selector);
  if (!$el.length) {
    return;
  }

  $el.on("input keyup", function () {
    var limpio = soloEnterosPositivos(this.value);
    if (this.value !== limpio) {
      this.value = limpio;
    }
  });

  $el.on("paste", function (e) {
    e.preventDefault();
    var clipboard = (e.originalEvent && e.originalEvent.clipboardData)
      ? e.originalEvent.clipboardData.getData("text")
      : "";
    var limpio = soloEnterosPositivos(clipboard);
    this.value = limpio;
    $(this).trigger("input");
  });
}

function aplicarRangoEnteros(selector, minVal, maxVal) {
  var $el = $(selector);
  if (!$el.length) {
    return;
  }

  function normalizar() {
    var limpio = soloEnterosPositivos(this.value);
    if (limpio === "") {
      if (this.value !== "") {
        this.value = "";
      }
      return;
    }

    var num = parseInt(limpio, 10);
    if (isNaN(num)) {
      this.value = "";
      return;
    }

    if (num > maxVal) {
      this.value = String(maxVal);
      if (typeof toastr !== "undefined") {
        toastr["warning"]("El valor máximo permitido es " + maxVal + ".", "Sistema");
      }
    } else if (this.value !== limpio) {
      this.value = limpio;
    }
  }

  $el.on("input keyup", normalizar);

  $el.on("paste", function (e) {
    e.preventDefault();
    var clipboard = (e.originalEvent && e.originalEvent.clipboardData)
      ? e.originalEvent.clipboardData.getData("text")
      : "";
    this.value = soloEnterosPositivos(clipboard);
    normalizar.call(this);
  });

  $el.on("blur", function () {
    if (this.value === "") {
      return;
    }
    var num = parseInt(this.value, 10);
    if (isNaN(num) || num < minVal) {
      this.value = String(minVal);
      if (typeof toastr !== "undefined") {
        toastr["warning"]("El valor mínimo permitido es " + minVal + ".", "Sistema");
      }
    } else if (num > maxVal) {
      this.value = String(maxVal);
    } else {
      this.value = String(num);
    }
  });
}


function limpiarDigitosNativo(valor) {
  return String(valor || "").replace(/\D+/g, "");
}

// Total Vueltas (#TotalVueltas): enteros de 1 a 12
$(document).on("input", "#TotalVueltas", function () {
  var limpio = limpiarDigitosNativo(this.value);
  if (limpio === "") {
    if (this.value !== "") {
      this.value = "";
    }
    return;
  }

  var numero = parseInt(limpio, 10);
  if (numero > 12) {
    this.value = "12";
    if (typeof toastr !== "undefined") {
      toastr["warning"]("El máximo permitido en Total Vueltas es 12.", "Sistema");
    }
  } else if (this.value !== limpio) {
    this.value = limpio;
  }
});

$(document).on("blur", "#TotalVueltas", function () {
  var limpio = limpiarDigitosNativo(this.value);
  if (limpio === "") {
    this.value = "";
    return;
  }
  var numero = parseInt(limpio, 10);
  if (isNaN(numero) || numero < 1) {
    this.value = "1";
  } else if (numero > 12) {
    this.value = "12";
  } else {
    this.value = String(numero);
  }
});