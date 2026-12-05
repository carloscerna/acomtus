var id_ = 0;
var accion = "noAccion";

function actualizarBarraForm(porcentaje, texto, claseColor) {
  var $barra = $("#BarraProcesoForm");
  var $texto = $("#EstadoProcesoForm");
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

$(function () {
  var now = new Date();
  var day = ("0" + now.getDate()).slice(-2);
  var month = ("0" + (now.getMonth() + 1)).slice(-2);
  var today = now.getFullYear() + "-" + month + "-" + day;

  $("#txtFecha").val(today);
  $("#year").val(now.getFullYear());

  $("#txtFecha").on("change", function () {
    var partes = String(this.value || "").split("-");
    if (partes.length === 3 && partes[0].length === 4) {
      $("#year").val(partes[0]);
    }
  });

  var accionInicial = $("#accion").val();
  if (accionInicial === "EditarRegistro") {
    id_ = $("#id_user").val();
    accion = accionInicial;
    $("label[for='txtEdicionNuevo']").text("Actualizar - Tiquete 'Serie'");
    $("label[for='iEdicionNuevo']").text("Edición");
    $("#informacion").prop("disabled", false);
    $("#lstestatus").prop("disabled", false);
    listar();
  } else if (accionInicial === "AgregarNuevo") {
    accion = accionInicial;
    $("label[for='txtEdicionNuevo']").text("Nuevo - Tiquete 'Serie'");
    $("label[for='iEdicionNuevo']").text("Agregar");
    NuevoRegistro();
  }

  $("#formUsers").validate({
    ignore: "",
    rules: {
      txtDescripcion: { required: true, minlength: 3, maxlength: 25 },
      txtTiraje: { required: true },
      txtNumeroInicio: { required: true },
      txtNumeroFin: { required: true },
      lstTiqueteSerie: { required: true },
      lstTiqueteColor: { required: true },
      lstProveedor: { required: true },
      lstestatus: { required: true }
    },
    errorElement: "em",
    errorPlacement: function (error, element) {
      error.addClass("invalid-feedback");
      if (element.prop("type") === "checkbox") {
        error.insertAfter(element.next("label"));
      } else {
        error.insertAfter(element);
      }
    },
    highlight: function (element) {
      $(element).addClass("is-invalid").removeClass("is-valid");
    },
    unhighlight: function (element) {
      $(element).addClass("is-valid").removeClass("is-invalid");
    },
    invalidHandler: function () {
      actualizarBarraForm(0, "Revise los campos obligatorios", "bg-warning");
      if (typeof toastr !== "undefined") {
        toastr.error("Faltan datos o hay campos inválidos.", "Sistema");
      }
    },
    submitHandler: function () {
      var $btn = $("#btnGuardarInventario");
      var htmlOriginal = $btn.html();
      var str = $("#formUsers").serialize();

      $.ajax({
        beforeSend: function () {
          $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Guardando...');
          actualizarBarraForm(70, "Guardando registro en inventario...", "bg-info");
        },
        cache: false,
        type: "POST",
        dataType: "json",
        url: "php_libs/soporte/NuevoEditarTiqueteSerie.php",
        data: str + "&id=" + Math.random(),
        success: function (response) {
          $btn.prop("disabled", false).html(htmlOriginal);
          if (!response || response.respuesta === false) {
            actualizarBarraForm(0, "No se pudo guardar", "bg-danger");
            if (typeof toastr !== "undefined") {
              toastr["error"]((response && response.mensaje) ? response.mensaje : "Error al guardar.", "Sistema");
            }
          } else {
            actualizarBarraForm(100, "Guardado correctamente", "bg-success");
            if (typeof toastr !== "undefined") {
              toastr["success"](response.mensaje || "Registro guardado.", "Sistema");
            }
            window.location.href = "inventario_tiquete.php";
          }
        },
        error: function () {
          $btn.prop("disabled", false).html(htmlOriginal);
          actualizarBarraForm(0, "Error de comunicación", "bg-danger");
          if (typeof toastr !== "undefined") {
            toastr["error"]("Error al comunicarse con el servidor.", "Sistema");
          }
        }
      });
    }
  });
});

function NuevoRegistro() {
  LimpiarCampos();
  PasarFoco();
}

function listar() {
  actualizarBarraForm(40, "Cargando datos del lote...", "bg-info");
  $.post("php_libs/soporte/NuevoEditarTiqueteSerie.php", { id_x: id_, accion: "BuscarPorId" }, function (data) {
    if (Array.isArray(data) && data.length > 0) {
      var item = data[0];
      $("#txtFecha").val(item.fecha);
      if (item.fecha) {
        $("#year").val(String(item.fecha).split("-")[0] || "");
      }
      $("#lstProveedor").val(item.codigo_proveedor);
      $("#lstTiqueteSerie").val(item.codigo_serie);
      $("#lstTiqueteColor").val(item.codigo_tiquete_color);
      $("#txtTiraje").val(item.tiraje);
      $("#txtNumeroInicio").val(item.numero_inicio);
      $("#txtNumeroFin").val(item.numero_fin);
      $("#txtDescripcion").val(item.descripcion);
      $("#lstestatus").val(item.codigo_estatus);
      $("#txtCosto").val(item.costo);
      $("#txtTotal").val(item.total);
      $("#txtPrecioPublico").val(item.precio_publico);
      actualizarBarraForm(100, "Datos cargados", "bg-success");
    }
  }, "json").fail(function () {
    actualizarBarraForm(0, "Error al cargar el lote", "bg-danger");
  });
}

function PasarFoco() {
  $("#txtFecha").focus();
}

function LimpiarCampos() {
  $("#txtDescripcion").val("");
  $("#txtTiraje").val("");
  $("#txtNumeroInicio").val("");
  $("#txtNumeroFin").val("");
  $("#txtCosto").val("");
  $("#txtTotal").val("");
  $("#txtPrecioPublico").val("");
}

function conMayusculas(field) {
  field.value = String(field.value || "").toUpperCase();
}

function cargarSelectCatalogo(selector, url) {
  var $select = $(selector);
  $select.empty().append('<option value="">Cargando...</option>').val("");
  $.post(url, function (data) {
    $select.empty();
    if (Array.isArray(data)) {
      for (var i = 0; i < data.length; i++) {
        $select.append('<option value="' + data[i].codigo + '">' + data[i].descripcion + "</option>");
      }
    }
  }, "json").fail(function () {
    $select.empty().append('<option value="">Error al cargar</option>');
  });
}

function listar_estatus() {
  cargarSelectCatalogo("#lstestatus", "includes/cargar_estatus.php");
}

function listar_tiquete_serie() {
  cargarSelectCatalogo("#lstTiqueteSerie", "includes/cargar_tiquete_serie.php");
}

function listar_tiquete_color() {
  cargarSelectCatalogo("#lstTiqueteColor", "includes/cargar_tiquete_color.php");
}

function listar_proveedor() {
  cargarSelectCatalogo("#lstProveedor", "includes/cargar_proveedor.php");
}