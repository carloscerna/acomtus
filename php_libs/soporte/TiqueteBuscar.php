<?php
clearstatcache();
header("Content-Type: application/json; charset=UTF-8");

date_default_timezone_set('America/El_Salvador');

$respuestaOK = false;
$mensajeError = "No se puede ejecutar la aplicación.";
$contenidoOK = "";
$arreglo = array("data" => array());
$datos = array();

$path_root = trim($_SERVER['DOCUMENT_ROOT']);
include($path_root . "/acomtus/includes/mainFunctions_conexion.php");

$accion = '';
if (isset($_POST) && !empty($_POST)) {
    if (!empty($_POST['accion_buscar'])) {
        $accion = trim((string)$_POST['accion_buscar']);
    } elseif (!empty($_POST['accion'])) {
        $accion = trim((string)$_POST['accion']);
    }
}

if ($errorDbConexion == false) {
    if ($accion !== '') {
        switch ($accion) {
            case 'BuscarTodos':
                $query = "SELECT it.id_,
                                 it.codigo_serie,
                                 to_char(it.fecha, 'dd/MM/yyyy') AS fecha,
                                 it.tiraje AS tiraje_raw,
                                 it.existencia AS existencia_raw,
                                 to_char(it.tiraje, '999G999G999G999') AS tiraje,
                                 to_char(it.existencia, '999G999G999G999') AS existencia,
                                 it.codigo_estatus,
                                 btrim(it.descripcion) AS descripcion,
                                 cat_s_t.descripcion AS nombre_serie,
                                 cat_est.descripcion AS nombre_estatus,
                                 cat_t_c.descripcion AS descripcion_color
                          FROM inventario_tiquete it
                          INNER JOIN catalogo_tiquete_serie cat_s_t ON cat_s_t.id_ = it.codigo_serie
                          INNER JOIN catalogo_estatus cat_est ON cat_est.codigo = it.codigo_estatus
                          INNER JOIN catalogo_tiquete_color cat_t_c ON cat_t_c.id_ = it.codigo_tiquete_color
                          ORDER BY it.fecha DESC, it.id_ DESC";

                $stmt = $dblink->prepare($query);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $respuestaOK = true;
                $arreglo["data"] = $rows;
                $mensajeError = !empty($rows) ? "Registros encontrados." : "Sin registros.";
                break;

            case 'EliminarRegistro':
                $id_reg = isset($_POST['id_']) ? (int)$_POST['id_'] : (isset($_POST['id_user']) ? (int)$_POST['id_user'] : 0);
                if ($id_reg <= 0) {
                    $mensajeError = "ID de inventario no válido.";
                    break;
                }

                $stmt_chk = $dblink->prepare("SELECT COUNT(*) FROM produccion WHERE codigo_inventario_tiquete = :id_inv");
                $stmt_chk->execute([':id_inv' => $id_reg]);
                $en_uso = (int)$stmt_chk->fetchColumn();

                if ($en_uso > 0) {
                    $mensajeError = "No se puede eliminar: el lote tiene controles de producción asociados.";
                    break;
                }

                $stmt_del = $dblink->prepare("DELETE FROM inventario_tiquete WHERE id_ = :id_inv");
                $stmt_del->execute([':id_inv' => $id_reg]);

                if ($stmt_del->rowCount() > 0) {
                    $respuestaOK = true;
                    $mensajeError = "Registro eliminado correctamente.";
                    $contenidoOK = "Se ha eliminado el lote #" . $id_reg . ".";
                } else {
                    $mensajeError = "No se encontró el registro a eliminar.";
                }
                break;

case 'ListarSeriesActivasAuditoria':
                $query = "SELECT it.id_,
                                 it.codigo_serie,
                                 it.tiraje,
                                 it.existencia,
                                 btrim(it.descripcion) AS descripcion,
                                 cat_s_t.descripcion AS nombre_serie,
                                 cat_t_c.descripcion AS descripcion_color
                          FROM inventario_tiquete it
                          INNER JOIN catalogo_tiquete_serie cat_s_t ON cat_s_t.id_ = it.codigo_serie
                          INNER JOIN catalogo_tiquete_color cat_t_c ON cat_t_c.id_ = it.codigo_tiquete_color
                          WHERE it.codigo_estatus = '01'
                          ORDER BY cat_s_t.descripcion ASC, it.id_ DESC";

                $stmt =$dblink->prepare($query);$stmt->execute();
                $series =$stmt->fetchAll(PDO::FETCH_ASSOC);

                $respuestaOK = true;
                $mensajeError = !empty($series) ? "Series activas cargadas." : "No hay series activas.";
                $datos = array("series" => $series);
                break;

           case 'AuditarSerie':
                $id_inv = isset($_POST['id_inventario']) ? (int)$_POST['id_inventario'] : 0;
                if ($id_inv <= 0) {
                    $mensajeError = "Debe seleccionar una serie válida.";
                    break;
                }

                $stmt_inv = $dblink->prepare(
                    "SELECT it.id_,
                            it.codigo_serie,
                            it.tiraje,
                            it.existencia,
                            btrim(it.descripcion) AS descripcion,
                            cat_s_t.descripcion AS nombre_serie,
                            cat_t_c.descripcion AS descripcion_color
                     FROM inventario_tiquete it
                     INNER JOIN catalogo_tiquete_serie cat_s_t ON cat_s_t.id_ = it.codigo_serie
                     INNER JOIN catalogo_tiquete_color cat_t_c ON cat_t_c.id_ = it.codigo_tiquete_color
                     WHERE it.id_ = :id_inv AND it.codigo_estatus = '01'"
                );
                $stmt_inv->execute([':id_inv' => $id_inv]);
                $serie_info = $stmt_inv->fetch(PDO::FETCH_ASSOC);

                if (!$serie_info) {
                    $mensajeError = "La serie seleccionada no existe o no está activa.";
                    break;
                }

                $stmt_det = $dblink->prepare(
                    "SELECT pa.id_ AS id_asignado,
                            pa.codigo_produccion,
                            p.id_ AS numero_control,
                            to_char(p.fecha, 'dd/MM/yyyy') AS fecha_control,
                            pa.tiquete_desde,
                            pa.tiquete_hasta,
                            COALESCE(pa.cantidad, 0) AS asignado,
                            COALESCE(pa.codigo_estatus, '') AS estatus_asignado,
                            COALESCE(btrim(ce.descripcion), pa.codigo_estatus, '') AS nombre_estatus_asignado,
                            COALESCE(p.codigo_estatus, '') AS estatus_produccion
                     FROM produccion_asignado pa
                     INNER JOIN produccion p ON p.id_ = pa.codigo_produccion
                     LEFT JOIN catalogo_estatus ce ON ce.codigo = pa.codigo_estatus
                     WHERE pa.codigo_inventario_tiquete = :id_inv
                        OR p.codigo_inventario_tiquete = :id_inv
                     ORDER BY p.fecha ASC, p.id_ ASC, pa.id_ ASC"
                );
                $stmt_det->execute([':id_inv' => $id_inv]);
                $filas = $stmt_det->fetchAll(PDO::FETCH_ASSOC);

                $detalle = array();
                $total_vendido = 0;

                foreach ($filas as $f) {
                    $asignado = (int)$f['asignado'];
                    $estatus_asig = trim((string)$f['estatus_asignado']);
                    $devuelto_cola = 0;
                    $vendidos_talonario = 0;

                    if ($estatus_asig === '05') {
                        // Vendido
                        $vendidos_talonario = $asignado;
                        $devuelto_cola = 0;
                    } elseif ($estatus_asig === '03') {
                        // Entregado pero aún no vendido: no afecta venta ni descuenta de más
                        $vendidos_talonario = 0;
                        $devuelto_cola = 0;
                    } elseif ($estatus_asig === '04') {
                        // Devolución: si existe columna/dato de cola o devuelto, calcular aquí;
                        // mientras se define la columna exacta de cola, se asume devuelto completo salvo que indiques el campo.
                        $devuelto_cola = $asignado;
                        $vendidos_talonario = max(0, $asignado - $devuelto_cola);
                    } else {
                        $vendidos_talonario = 0;
                    }

                    $total_vendido += $vendidos_talonario;

                    $detalle[] = array(
                        "numero_control"          => $f['numero_control'],
                        "codigo_produccion"       => $f['codigo_produccion'],
                        "fecha_control"           => $f['fecha_control'],
                        "id_asignado"             => $f['id_asignado'],
                        "desde"                   => $f['tiquete_desde'],
                        "hasta"                   => $f['tiquete_hasta'],
                        "asignado"                => $asignado,
                        "devuelto_cola"           => $devuelto_cola,
                        "vendidos_talonario"      => $vendidos_talonario,
                        "estatus_asignado"        => $estatus_asig,
                        "nombre_estatus_asignado" => $f['nombre_estatus_asignado']
                    );
                }

                $tiraje = (int)$serie_info['tiraje'];
                $existencia_actual = (int)$serie_info['existencia'];
                $existencia_real = $tiraje - $total_vendido;

                $respuestaOK = true;
                $mensajeError = "Auditoría calculada.";
                $datos = array(
                    "serie"             => $serie_info,
                    "tiraje"            => $tiraje,
                    "existencia_actual" => $existencia_actual,
                    "total_vendido"     => $total_vendido,
                    "existencia_real"   => $existencia_real,
                    "detalle"           => $detalle
                );
                break;

            case 'ActualizarExistenciaReal':
                $id_inv = isset($_POST['id_inventario']) ? (int)$_POST['id_inventario'] : 0;
                if ($id_inv <= 0) {
                    $mensajeError = "ID de serie no válido.";
                    break;
                }

                try {
                    $dblink->beginTransaction();

                    $stmt_inv = $dblink->prepare(
                        "SELECT tiraje
                         FROM inventario_tiquete
                         WHERE id_ = :id_inv AND codigo_estatus = '01'
                         FOR UPDATE"
                    );
                    $stmt_inv->execute([':id_inv' => $id_inv]);
                    $inv = $stmt_inv->fetch(PDO::FETCH_ASSOC);

                    if (!$inv) {
                        throw new Exception("No se encontró la serie activa.");
                    }

                    $stmt_asig = $dblink->prepare(
                        "SELECT COALESCE(pa.cantidad, 0) AS asignado,
                                COALESCE(pa.codigo_estatus, '') AS estatus_asignado
                         FROM produccion_asignado pa
                         INNER JOIN produccion p ON p.id_ = pa.codigo_produccion
                         WHERE pa.codigo_inventario_tiquete = :id_inv
                            OR p.codigo_inventario_tiquete = :id_inv"
                    );
                    $stmt_asig->execute([':id_inv' => $id_inv]);
                    $asigs = $stmt_asig->fetchAll(PDO::FETCH_ASSOC);

                    $total_vendido = 0;
                    foreach ($asigs as $a) {
                        $est = trim((string)$a['estatus_asignado']);
                        $cant = (int)$a['asignado'];

                        if ($est === '05') {
                            $total_vendido += $cant;
                        } elseif ($est === '04') {
                            // Ajustar cuando se defina la fórmula/columna de cola
                            $total_vendido += 0;
                        }
                        // '03' (Entregado) y otros no suman como vendidos
                    }

                    $existencia_real = (int)$inv['tiraje'] - $total_vendido;

                    $stmt_upd = $dblink->prepare(
                        "UPDATE inventario_tiquete
                         SET existencia = :existencia
                         WHERE id_ = :id_inv"
                    );
                    $stmt_upd->execute([
                        ':existencia' => $existencia_real,
                        ':id_inv'     => $id_inv
                    ]);

                    $dblink->commit();

                    $respuestaOK = true;
                    $mensajeError = "Existencia real actualizada correctamente.";
                    $contenidoOK = "Nueva existencia: " . number_format($existencia_real);
                    $datos = array(
                        "total_vendido"   => $total_vendido,
                        "existencia_real" => $existencia_real
                    );
                } catch (Exception $e) {
                    if ($dblink->inTransaction()) {
                        $dblink->rollBack();
                    }
                    $mensajeError = $e->getMessage();
                }
                break;

            default:
                $mensajeError = "Esta acción no se encuentra disponible.";
                break;
        }
    } else {
        $mensajeError = "No se puede ejecutar la aplicación.";
    }
} else {
    $mensajeError = "No se puede establecer conexión con la base de datos.";
}

if ($accion === "BuscarTodos" || $accion === "BuscarTodosCodigo") {
    echo json_encode($arreglo, JSON_UNESCAPED_UNICODE);
} elseif ($accion === "BuscarCodigo" || $accion === "GenerarCodigoNuevo" || $accion === "EditarRegistro") {
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
} else {
    $salidaJson = array(
        "respuesta" => $respuestaOK,
        "mensaje"   => $mensajeError,
        "contenido" => $contenidoOK,
        "datos"     => $datos
    );
    echo json_encode($salidaJson, JSON_UNESCAPED_UNICODE);
}