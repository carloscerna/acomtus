<?php
clearstatcache();
header("Content-Type: application/json; charset=UTF-8");
date_default_timezone_set('America/El_Salvador');

$respuestaOK = false;
$mensajeError = "No se puede ejecutar la aplicación.";
$contenidoOK = "";
$datos = array();

$path_root = trim($_SERVER['DOCUMENT_ROOT']);
include($path_root . "/acomtus/includes/mainFunctions_conexion.php");

function limpiarDecimal($val)
{
    $limpio = preg_replace('/[^0-9.-]/', '', (string)$val);
    return is_numeric($limpio) ? (float)$limpio : 0.0;
}

function limpiarEntero($val)
{
    $limpio = preg_replace('/[^0-9]/', '', (string)$val);
    return ($limpio !== '') ? (int)$limpio : 0;
}

$accion = '';
if (isset($_POST) && !empty($_POST)) {
    if (!empty($_POST['accion_buscar'])) {
        $accion = trim((string)$_POST['accion_buscar']);
    } elseif (!empty($_POST['accion'])) {
        $accion = trim((string)$_POST['accion']);
    }
}

if ($errorDbConexion == false && $accion !== '') {
    switch ($accion) {
        case 'BuscarPorId':
            $id_x = limpiarEntero($_POST['id_x'] ?? 0);
            if ($id_x <= 0) {
                $mensajeError = "ID de inventario inválido.";
                break;
            }

            $query = "SELECT it.id_, it.fecha, it.codigo_proveedor, it.codigo_serie,
                             it.tiraje, it.numero_inicio, it.numero_fin, it.existencia,
                             btrim(it.descripcion) AS descripcion, it.codigo_estatus,
                             it.codigo_tiquete_color, it.costo, it.total, it.precio_publico
                      FROM inventario_tiquete it
                      WHERE it.id_ = :id_inv";
            $stmt = $dblink->prepare($query);
            $stmt->execute([':id_inv' => $id_x]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($rows)) {
                $respuestaOK = true;
                $datos = $rows;
                $mensajeError = "Registro encontrado.";
            } else {
                $respuestaOK = true;
                $mensajeError = "No se encontró el registro.";
            }
            break;

        case 'AgregarNuevo':
            $fecha = trim((string)($_POST['txtFecha'] ?? ''));
            $partes_fecha = explode('-', $fecha);
            if (count($partes_fecha) !== 3 || !checkdate((int)$partes_fecha[1], (int)$partes_fecha[2], (int)$partes_fecha[0])) {
                $mensajeError = "Fecha no válida.";
                break;
            }
            $ann = (int)$partes_fecha[0];

            $codigo_proveedor = limpiarEntero($_POST['lstProveedor'] ?? 0);
            $codigo_serie = limpiarEntero($_POST['lstTiqueteSerie'] ?? 0);
            $codigo_tiquete_color = limpiarEntero($_POST['lstTiqueteColor'] ?? 0);
            $codigo_estatus = trim((string)($_POST['lstestatus'] ?? '01'));
            $descripcion = trim((string)($_POST['txtDescripcion'] ?? ''));

            $tiraje = limpiarEntero($_POST['txtTiraje'] ?? 0);
            $numero_inicio = limpiarEntero($_POST['txtNumeroInicio'] ?? 0);
            $numero_fin = limpiarEntero($_POST['txtNumeroFin'] ?? 0);

            $costo = limpiarDecimal($_POST['txtCosto'] ?? 0);
            $total = limpiarDecimal($_POST['txtTotal'] ?? 0);
            $precio_publico = limpiarDecimal($_POST['txtPrecioPublico'] ?? 0);

            if ($tiraje <= 0 || $numero_inicio <= 0 || $numero_fin <= 0 || $costo < 0 || $precio_publico < 0) {
                $mensajeError = "Tiraje, correlativos, costo y precio público deben ser válidos y no negativos.";
                break;
            }

            if ($numero_inicio > $numero_fin) {
                $mensajeError = "El correlativo Desde no puede ser mayor que Hasta.";
                break;
            }

            $rango_tiquetes = ($numero_fin - $numero_inicio) + 1;
            if ($tiraje > $rango_tiquetes) {
                $mensajeError = "El tiraje (" . $tiraje . ") no puede superar el rango de correlativos (" . $rango_tiquetes . ").";
                break;
            }

            if ($total <= 0) {
                $total = round($tiraje * $costo, 2);
            }

            $stmt_dup = $dblink->prepare(
                "SELECT COUNT(*) FROM inventario_tiquete
                 WHERE EXTRACT(YEAR FROM fecha) = :ann
                   AND codigo_serie = :serie
                   AND codigo_tiquete_color = :color"
            );
            $stmt_dup->execute([
                ':ann' => $ann,
                ':serie' => $codigo_serie,
                ':color' => $codigo_tiquete_color
            ]);

            if ((int)$stmt_dup->fetchColumn() > 0) {
                $mensajeError = "La serie y color ya fueron registrados para el año " . $ann . ".";
                break;
            }

            // Existencia inicial igual al tiraje del lote (nunca inflada ni negativa)
            $existencia_inicial = $tiraje;

            $stmt_ins = $dblink->prepare(
                "INSERT INTO inventario_tiquete (
                    fecha, codigo_proveedor, codigo_serie, tiraje, numero_inicio, numero_fin,
                    descripcion, codigo_estatus, costo, total, precio_publico, existencia, codigo_tiquete_color
                 ) VALUES (
                    :fecha, :proveedor, :serie, :tiraje, :num_ini, :num_fin,
                    :descripcion, :estatus, :costo, :total, :precio_pub, :existencia, :color
                 )"
            );
            $ok = $stmt_ins->execute([
                ':fecha' => $fecha,
                ':proveedor' => $codigo_proveedor,
                ':serie' => $codigo_serie,
                ':tiraje' => $tiraje,
                ':num_ini' => $numero_inicio,
                ':num_fin' => $numero_fin,
                ':descripcion' => $descripcion,
                ':estatus' => $codigo_estatus,
                ':costo' => $costo,
                ':total' => $total,
                ':precio_pub' => $precio_publico,
                ':existencia' => $existencia_inicial,
                ':color' => $codigo_tiquete_color
            ]);

            if ($ok) {
                $respuestaOK = true;
                $mensajeError = "Registro guardado correctamente.";
            } else {
                $mensajeError = "No se pudo guardar el registro en la base de datos.";
            }
            break;

        case 'EditarRegistro':
            $id_inv = limpiarEntero($_POST['id_user'] ?? 0);
            $descripcion = trim((string)($_POST['txtDescripcion'] ?? ''));
            $codigo_estatus = trim((string)($_POST['lstestatus'] ?? '01'));
            $costo = limpiarDecimal($_POST['txtCosto'] ?? 0);
            $total = limpiarDecimal($_POST['txtTotal'] ?? 0);
            $precio_publico = limpiarDecimal($_POST['txtPrecioPublico'] ?? 0);

            if ($id_inv <= 0 || $descripcion === '') {
                $mensajeError = "Datos insuficientes para actualizar el lote.";
                break;
            }

            $stmt_upd = $dblink->prepare(
                "UPDATE inventario_tiquete
                 SET descripcion = :descripcion,
                     costo = :costo,
                     total = :total,
                     precio_publico = :precio_pub,
                     codigo_estatus = :estatus
                 WHERE id_ = :id_inv"
            );
            $ok = $stmt_upd->execute([
                ':descripcion' => $descripcion,
                ':costo' => $costo,
                ':total' => $total,
                ':precio_pub' => $precio_publico,
                ':estatus' => $codigo_estatus,
                ':id_inv' => $id_inv
            ]);

            if ($ok) {
                $respuestaOK = true;
                $mensajeError = "Registro actualizado correctamente.";
            } else {
                $mensajeError = "No se pudo actualizar el registro en la base de datos.";
            }
            break;

        default:
            $mensajeError = "Esta acción no se encuentra disponible.";
            break;
    }
} elseif ($errorDbConexion == true) {
    $mensajeError = "No se puede establecer conexión con la base de datos.";
}

if ($accion === "BuscarPorId") {
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(array(
        "respuesta" => $respuestaOK,
        "mensaje" => $mensajeError,
        "contenido" => $contenidoOK
    ), JSON_UNESCAPED_UNICODE);
}