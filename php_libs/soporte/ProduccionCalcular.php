<?php
clearstatcache();
header("Content-Type: application/json; charset=UTF-8");

date_default_timezone_set('America/El_Salvador');
$hora_actual = date("h:i:s a");

$respuestaOK = false;
$mensajeError = "No se puede ejecutar la aplicación.";
$contenidoOK = "";
$totalIngresoOK = 0.0;
$totalIngresoOKPantalla = "0.00";
$codigo_produccion = 0;
$CantidadtiqueteOK = 0.0;
$arreglo = array();
$datos = array();

$path_root = trim($_SERVER['DOCUMENT_ROOT']);
include($path_root . "/acomtus/includes/mainFunctions_conexion.php");
include($path_root . "/acomtus/includes/funciones.php");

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
                $query = "SELECT pro.id_, pro.fecha, pro.hora, to_char(pro.fecha,'dd/mm/yyyy') AS fecha_fmt,
                    btrim(p.nombres || CAST(' ' AS VARCHAR) || p.apellidos) AS nombre_personal, p.codigo,
                    cat_t_c.numero_placa AS numero_placa,
                    cat_j.descripcion AS nombre_jornada,
                    cat_r.descripcion AS nombre_ruta
                    FROM produccion pro
                    INNER JOIN personal p ON p.codigo = pro.codigo_personal
                    INNER JOIN transporte_colectivo cat_t_c ON cat_t_c.id_ = pro.codigo_transporte_colectivo
                    INNER JOIN catalogo_jornada cat_j ON cat_j.id_ = pro.codigo_jornada
                    INNER JOIN catalogo_ruta cat_r ON cat_r.id_ruta = pro.codigo_ruta
                    ORDER BY pro.fecha ASC";
                $stmt = $dblink->prepare($query);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($rows)) {
                    $respuestaOK = true;
                    $arreglo["data"] = $rows;
                    $mensajeError = "Registros encontrados.";
                } else {
                    $respuestaOK = true;
                    $arreglo["data"] = array();
                    $mensajeError = "Sin registros.";
                }
                break;

            case 'BuscarProduccionPorFecha':
                $fecha_produccion = isset($_POST['fecha']) ? trim((string)$_POST['fecha']) : '';
                $id_produccion_raw = isset($_POST['IdProduccion']) ? trim((string)$_POST['IdProduccion']) : '';

                $timestamp = ($fecha_produccion !== '') ? strtotime($fecha_produccion) : false;
                if ($timestamp === false) {
                    $datos[] = array(
                        "respuesta" => false,
                        "mensaje" => "Fecha no válida."
                    );
                    break;
                }
                $fecha_sql = date('Y-m-d', $timestamp);

                if ($id_produccion_raw === '' || !ctype_digit($id_produccion_raw)) {
                    $datos[] = array(
                        "respuesta" => false,
                        "mensaje" => "Ingrese un N.º de Control válido."
                    );
                    break;
                }

                $query_p = "SELECT pro.id_, to_char(pro.fecha,'dd/mm/yyyy') AS fecha, pro.hora,
                    pro.codigo_inventario_tiquete, pro.numero_vueltas,
                    cat_j.id_ AS id_jornada, pro.codigo_jornada, pro.codigo_personal,
                    pro.codigo_estatus, pro.codigo_transporte_colectivo, pro.codigo_ruta,
                    cat_r.descripcion AS nombre_ruta,
                    it.precio_publico
                    FROM produccion pro
                    INNER JOIN catalogo_jornada cat_j ON cat_j.id_ = pro.codigo_jornada
                    INNER JOIN catalogo_ruta cat_r ON cat_r.id_ruta = pro.codigo_ruta
                    INNER JOIN inventario_tiquete it ON it.id_ = pro.codigo_inventario_tiquete
                    WHERE pro.fecha = :fecha AND pro.id_ = :id_prod";

                $stmt_p = $dblink->prepare($query_p);
                $stmt_p->execute([
                    ':fecha' => $fecha_sql,
                    ':id_prod' => (int)$id_produccion_raw
                ]);
                $listado_rows = $stmt_p->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($listado_rows)) {
                    foreach ($listado_rows as $listado) {
                        $datos[] = array(
                            "respuesta" => true,
                            "mensaje" => "Producción Encontrada",
                            "idproduccion" => $listado['id_'],
                            "jornada" => trim((string)$listado['id_jornada']),
                            "ruta" => trim((string)$listado['nombre_ruta']),
                            "codigo_ruta" => trim((string)$listado['codigo_ruta']),
                            "codigo_jornada" => trim((string)$listado['codigo_jornada']),
                            "codigo_estatus" => trim((string)$listado['codigo_estatus']),
                            "codigo_personal" => trim((string)$listado['codigo_personal']),
                            "codigo_transporte_colectivo" => trim((string)$listado['codigo_transporte_colectivo']),
                            "codigo_inventario_tiquete" => trim((string)$listado['codigo_inventario_tiquete']),
                            "precio_publico" => $listado['precio_publico'],
                            "TotalVueltas" => $listado['numero_vueltas']
                        );
                    }
                } else {
                    $datos[] = array(
                        "respuesta" => false,
                        "mensaje" => "Producción No Encontrada"
                    );
                }
                break;

            case 'BuscarProduccionPorId':
                $id_prod_busqueda = isset($_POST['IdProduccion']) ? (int)trim((string)$_POST['IdProduccion']) : 0;
                $query_id = "SELECT p.id_ AS id_produccion, p.fecha, p.codigo_inventario_tiquete,
                    p.codigo_personal, p.codigo_transporte_colectivo, cat_ts.descripcion AS nombre_serie,
                    pa.id_ AS id_produccion_asignado, pa.tiquete_desde, pa.tiquete_hasta, pa.total,
                    btrim(cat_j.descripcion || CAST(': ' AS VARCHAR) || cat_j.hora_desde || CAST(' - ' AS VARCHAR) || cat_j.hora_hasta) AS descripcion_jornada,
                    cat_r.descripcion AS descripcion_ruta,
                    tc.numero_placa
                    FROM produccion p
                    INNER JOIN produccion_asignado pa ON pa.codigo_produccion = p.id_
                    INNER JOIN inventario_tiquete it ON it.id_ = p.codigo_inventario_tiquete
                    INNER JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
                    INNER JOIN catalogo_jornada cat_j ON cat_j.id_ = p.codigo_jornada
                    INNER JOIN catalogo_ruta cat_r ON cat_r.id_ruta = p.codigo_ruta
                    LEFT JOIN transporte_colectivo tc ON tc.id_ = p.codigo_transporte_colectivo
                    WHERE pa.codigo_produccion = :codigo";
                $stmt_id = $dblink->prepare($query_id);
                $stmt_id->execute([':codigo' => $id_prod_busqueda]);

                while ($listado = $stmt_id->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "jornada" => $listado['descripcion_jornada'],
                        "numero_placa" => $listado['numero_placa'],
                        "ruta" => $listado['descripcion_ruta']
                    );
                }
                break;

            case 'BuscarProduccionPorIdTabla':
                $codigo_produccion = isset($_POST['IdProduccion']) ? (int)trim((string)$_POST['IdProduccion']) : 0;
                if ($codigo_produccion <= 0) {
                    $mensajeError = "Código de producción no válido.";
                    break;
                }
                $respuestaOK = true;
                $mensajeError = "Producción Encontrada";
                ListadoAsignado();
                break;

           case 'CalcularListadoTabla':
                $CantidadTiquete = 0.0;
                $TotalIngreso = 0.0;

                $fila = isset($_POST['fila']) ? (int)trim((string)$_POST['fila']) : 0;
                $calcular_chk = isset($_POST['calcular_chk']) && is_array($_POST['calcular_chk']) ? $_POST['calcular_chk'] : array();
                $calcular_val = isset($_POST['calcular_val']) && is_array($_POST['calcular_val']) ? $_POST['calcular_val'] : array();

                $codigo_personal = trim((string)($_POST["codigo_personal"] ?? ''));
                $codigo_transporte_colectivo = (int)($_POST["codigo_transporte_colectivo"] ?? 0);
                $CodigoInventarioTiqueteGeneral = (int)($_POST["CodigoInventarioTiquete"] ?? 0);
                    $numero_vueltas_raw = isset($_POST['TotalVueltas']) ? (int)preg_replace('/[^0-9]/', '', (string)$_POST['TotalVueltas']) : 0;
                        $numero_vueltas = max(1, min(12, $numero_vueltas_raw));
                $codigo_ruta = trim((string)($_POST['codigo_ruta'] ?? ''));
                $CalculoFinal = trim((string)($_POST['CalculoFinal'] ?? ''));

                $ultimo_id_produccion = 0;
                $es_fin_calculo = ($CalculoFinal === "FinCalculo");

                $stmt_upd_pa_venta = $dblink->prepare(
                    "UPDATE produccion_asignado
                     SET hora = :hora, procesado = true, codigo_estatus = '05', total = :total, cantidad = :cantidad
                     WHERE codigo_produccion = :id_prod AND fecha = :fecha AND id_ = :id_asig"
                );
                $stmt_upd_pa_dev = $dblink->prepare(
                    "UPDATE produccion_asignado
                     SET hora = :hora, procesado = true, codigo_estatus = '04', total = 0, cantidad = :cantidad
                     WHERE codigo_produccion = :id_prod AND fecha = :fecha AND id_ = :id_asig"
                );
                $stmt_inv_restar = $dblink->prepare(
                    "UPDATE inventario_tiquete
                     SET existencia = GREATEST(0, existencia - :cant)
                     WHERE id_ = :id_inv"
                );
                $stmt_inv_sumar = $dblink->prepare(
                    "UPDATE inventario_tiquete
                     SET existencia = existencia + :cant
                     WHERE id_ = :id_inv"
                );

                $stmt_pa_actual = $dblink->prepare(
                    "SELECT codigo_inventario_tiquete, codigo_estatus, procesado, cantidad
                     FROM produccion_asignado
                     WHERE id_ = :id_asig AND codigo_produccion = :id_prod"
                );

                $stmt_marcar_procesado = $dblink->prepare(
                    "UPDATE produccion_asignado
                     SET procesado = true
                     WHERE codigo_produccion = :id_prod AND fecha = :fecha AND id_ = :id_asig"
                );


                for ($i = 0; $i < $fila; $i++) {
                    if (!isset($calcular_val[$i])) {
                        continue;
                    }
                    $id_todos_ = (string)$calcular_val[$i];
                    $chk_ = isset($calcular_chk[$i]) ? (string)$calcular_chk[$i] : 'false';

                    $partial = explode("#", $id_todos_);
                    if (count($partial) < 9) {
                        continue;
                    }

                    $id_produccion_asignacion = (int)$partial[0];
                    $id_produccion = (int)$partial[1];
                    $codigo_produccion = $id_produccion;
                    $ultimo_id_produccion = $id_produccion;

                    $tiquete_desde = (float)str_replace(",", "", $partial[2]);
                    $tiquete_hasta = (float)str_replace(",", "", $partial[3]);
                    $fecha_item = trim((string)$partial[4]);
                    $precio_publico = (float)$partial[5];
                    $cantidad_asig = (float)$partial[6];
                    $total_asig = (float)$partial[7];
                    $tiquete_cola = (float)$partial[8];
                    $id_inv_fila = (isset($partial[9]) && (int)$partial[9] > 0) ? (int)$partial[9] : $CodigoInventarioTiqueteGeneral;

                   if ($chk_ === 'false') {
                        // VENDIDO
                        if ($tiquete_cola > 0) {
                            $cant_vendida = max(0.0, $tiquete_cola - $tiquete_desde);
                            $total_fila = round($cant_vendida * $precio_publico, 2);
                        } else {
                            $cant_vendida = ($cantidad_asig > 0) ? $cantidad_asig : max(0.0, ($tiquete_hasta - $tiquete_desde) + 1);
                            $total_fila = round($cant_vendida * $precio_publico, 2);
                        }

                        $CantidadTiquete += $cant_vendida;
                        $TotalIngreso += $total_fila;

                        // Consultar estado previo del talonario antes de actualizar
                        $stmt_pa_actual->execute([
                            ':id_prod' => $id_produccion,
                            ':fecha' => $fecha_item,
                            ':id_asig' => $id_produccion_asignacion
                        ]);
                        $pa_prev = $stmt_pa_actual->fetch(PDO::FETCH_ASSOC);

                        $id_inv_fila = $id_inv_fila > 0
                            ? $id_inv_fila
                            : (int)($pa_prev['codigo_inventario_tiquete'] ?? 0);

                        $est_prev = trim((string)($pa_prev['codigo_estatus'] ?? ''));
                        $ya_procesado = filter_var($pa_prev['procesado'] ?? false, FILTER_VALIDATE_BOOLEAN);

                        $stmt_upd_pa_venta->execute([
                            ':hora' => $hora_actual,
                            ':total' => $total_fila,
                            ':cantidad' => $cant_vendida,
                            ':id_prod' => $id_produccion,
                            ':fecha' => $fecha_item,
                            ':id_asig' => $id_produccion_asignacion
                        ]);

                        // Descontar de existencia SOLO al finalizar cálculo (o al pasar a '05') si aún no se había descontado
                        if ($es_fin_calculo && $id_inv_fila > 0 && $cant_vendida > 0 && !($est_prev === '05' && $ya_procesado)) {
                            $stmt_inv_restar->execute([
                                ':cant' => $cant_vendida,
                                ':id_inv' => $id_inv_fila
                            ]);
                            $stmt_marcar_procesado->execute([
                                ':id_prod' => $id_produccion,
                                ':fecha' => $fecha_item,
                                ':id_asig' => $id_produccion_asignacion
                            ]);
                        }
                    } else {
                        // DEVUELTO (estatus '04'): no se resta como vendido
                        if ($tiquete_cola > 0 && $tiquete_hasta >= $tiquete_cola) {
                            $cant_devuelta = max(0.0, $tiquete_hasta - $tiquete_cola);
                        } else {
                            $cant_devuelta = ($cantidad_asig > 0) ? $cantidad_asig : max(0.0, ($tiquete_hasta - $tiquete_desde) + 1);
                        }

                        $stmt_upd_pa_dev->execute([
                            ':hora' => $hora_actual,
                            ':cantidad' => $cant_devuelta,
                            ':id_prod' => $id_produccion,
                            ':fecha' => $fecha_item,
                            ':id_asig' => $id_produccion_asignacion
                        ]);
                    }
                }

                if ($ultimo_id_produccion > 0) {
                    $stmt_upd_p = $dblink->prepare(
                        "UPDATE produccion
                         SET codigo_personal = :personal,
                             codigo_transporte_colectivo = :unidad,
                             total_ingreso = :ingreso,
                             codigo_estatus = :estatus_prod,
                             numero_vueltas = :vueltas,
                             codigo_ruta = :ruta
                         WHERE id_ = :id_prod"
                    );
                    $stmt_upd_p->execute([
                        ':personal' => $codigo_personal,
                        ':unidad' => $codigo_transporte_colectivo,
                        ':ingreso' => round($TotalIngreso, 2),
                        ':estatus_prod' => $es_fin_calculo ? '02' : '01',
                        ':vueltas' => $numero_vueltas,
                        ':ruta' => $codigo_ruta,
                        ':id_prod' => $ultimo_id_produccion
                    ]);
                }

                $respuestaOK = true;
                $mensajeError = $es_fin_calculo
                    ? "Cálculo finalizado y guardado."
                    : "Cálculo actualizado.";
                ListadoAsignado();
                break;

            case 'ActualizarTalonario':
                $Id_ = isset($_POST['IdProduccionAsignado']) ? (int)trim((string)$_POST['IdProduccionAsignado']) : 0;
                $DesdeCola = isset($_POST['DesdeCola']) ? (int)str_replace(",", "", (string)$_POST['DesdeCola']) : 0;
                $DesdeTabla = isset($_POST['DesdeTabla']) ? (int)str_replace(",", "", (string)$_POST['DesdeTabla']) : 0;
                $codigo_produccion = isset($_POST['IdProduccion']) ? (int)trim((string)$_POST['IdProduccion']) : 0;
                $precio_publico = isset($_POST['PrecioPublico']) ? (float)$_POST['PrecioPublico'] : 0.0;

                if ($Id_ <= 0 || $codigo_produccion <= 0) {
                    $mensajeError = "Datos de talonario incompletos.";
                    break;
                }

                if ($DesdeTabla === $DesdeCola) {
                    $TotalIngresoCola = round($precio_publico * 100, 2);
                    $stmt_at = $dblink->prepare(
                        "UPDATE produccion_asignado
                         SET tiquete_cola = 0, cantidad = 100, total = :total
                         WHERE codigo_produccion = :cod_prod AND id_ = :id_asig"
                    );
                    $stmt_at->execute([
                        ':total' => $TotalIngresoCola,
                        ':cod_prod' => $codigo_produccion,
                        ':id_asig' => $Id_
                    ]);
                } else {
                    $stmt_at = $dblink->prepare(
                        "UPDATE produccion_asignado
                         SET tiquete_cola = :cola
                         WHERE codigo_produccion = :cod_prod AND id_ = :id_asig"
                    );
                    $stmt_at->execute([
                        ':cola' => $DesdeCola,
                        ':cod_prod' => $codigo_produccion,
                        ':id_asig' => $Id_
                    ]);
                }

                $respuestaOK = true;
                $mensajeError = "Cola actualizada.";
                ListadoAsignado();
                break;

            case 'BuscarPersonalMotorista':
                $stmt_per = $dblink->prepare(
                    "SELECT p.codigo, btrim(p.nombres || CAST(' ' AS VARCHAR) || p.apellidos) AS nombre_completo
                     FROM personal p
                     ORDER BY p.codigo"
                );
                $stmt_per->execute();
                while ($listado = $stmt_per->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "codigo" => $listado['codigo'],
                        "descripcion" => trim((string)$listado['nombre_completo'])
                    );
                }
                break;

            case 'BuscarJornada':
                $stmt_jor = $dblink->prepare(
                    "SELECT id_, descripcion, hora_desde, hora_hasta FROM catalogo_jornada ORDER BY id_"
                );
                $stmt_jor->execute();
                while ($listado = $stmt_jor->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "codigo" => trim((string)$listado['id_']),
                        "descripcion" => trim((string)$listado['hora_desde']) . ' ' . trim((string)$listado['hora_hasta'])
                    );
                }
                break;

            case 'BuscarTransporteColectivo':
                $stmt_tc = $dblink->prepare(
                    "SELECT tc.id_, tc.codigo_tipo_transporte, tc.numero_equipo, tc.numero_placa,
                            cat_tt.descripcion AS nombre_tipo_transporte
                     FROM transporte_colectivo tc
                     INNER JOIN catalogo_tipo_transporte cat_tt ON cat_tt.id_ = tc.codigo_tipo_transporte
                     ORDER BY tc.id_"
                );
                $stmt_tc->execute();
                while ($listado = $stmt_tc->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "codigo" => trim((string)$listado['id_']),
                        "descripcion" => trim((string)$listado['numero_placa']),
                        "numero_equipo" => trim((string)$listado['numero_equipo'])
                    );
                }
                break;

            case 'BuscarSerie':
                $stmt_ser = $dblink->prepare(
                    "SELECT it.id_, it.codigo_serie, it.precio_publico, it.existencia,
                            cat_ts.descripcion AS nombre_serie
                     FROM inventario_tiquete it
                     INNER JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
                     WHERE it.existencia > 0"
                );
                $stmt_ser->execute();
                while ($listado = $stmt_ser->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "codigo" => trim((string)$listado['id_']),
                        "descripcion" => trim((string)$listado['nombre_serie']),
                        "precio_publico" => trim((string)$listado['precio_publico']),
                        "existencia" => trim((string)$listado['existencia'])
                    );
                }
                break;

            case 'BuscarSerieId':
                $id_ser = isset($_POST['id_']) ? (int)trim((string)$_POST['id_']) : 0;
                $stmt_ser_id = $dblink->prepare(
                    "SELECT it.id_, it.codigo_serie, it.precio_publico, it.existencia,
                            cat_ts.descripcion AS nombre_serie
                     FROM inventario_tiquete it
                     INNER JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
                     WHERE it.existencia > 0 AND it.id_ = :id_ser"
                );
                $stmt_ser_id->execute([':id_ser' => $id_ser]);
                while ($listado = $stmt_ser_id->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "codigo" => trim((string)$listado['id_']),
                        "descripcion" => trim((string)$listado['nombre_serie']),
                        "precio_publico" => trim((string)$listado['precio_publico']),
                        "existencia" => trim((string)$listado['existencia'])
                    );
                }
                break;

            case 'BuscarRuta':
                $stmt_rut = $dblink->prepare("SELECT codigo, descripcion FROM catalogo_ruta ORDER BY codigo");
                $stmt_rut->execute();
                while ($listado = $stmt_rut->fetch(PDO::FETCH_ASSOC)) {
                    $datos[] = array(
                        "codigo" => trim((string)$listado['codigo']),
                        "descripcion" => trim((string)$listado['descripcion'])
                    );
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
} elseif (
    $accion === "BuscarCodigo" ||
    $accion === "BuscarPersonalMotorista" ||
    $accion === "EditarRegistro" ||
    $accion === 'BuscarJornada' ||
    $accion === 'BuscarTransporteColectivo' ||
    $accion === 'BuscarRuta' ||
    $accion === 'BuscarSerie' ||
    $accion === 'BuscarProduccionPorFecha' ||
    $accion === 'BuscarProduccionPorId' ||
    $accion === "BuscarSerieId"
) {
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
} else {
    $salidaJson = array(
        "respuesta" => $respuestaOK,
        "mensaje" => $mensajeError,
        "contenido" => $contenidoOK,
        "totalIngreso" => $totalIngresoOKPantalla,
        "cantidadTiquete" => $CantidadtiqueteOK
    );
    echo json_encode($salidaJson, JSON_UNESCAPED_UNICODE);
}

function ListadoAsignado()
{
    global $dblink, $contenidoOK, $codigo_produccion, $totalIngresoOK, $respuestaOK, $mensajeError, $CantidadtiqueteOK, $totalIngresoOKPantalla;

    $stmt_upd = $dblink->prepare(
        "UPDATE produccion_asignado pa
         SET total = pa.cantidad * it.precio_publico
         FROM inventario_tiquete it
         WHERE it.id_ = pa.codigo_inventario_tiquete AND pa.codigo_produccion = :cod_prod"
    );
    $stmt_upd->execute([':cod_prod' => (int)$codigo_produccion]);

    $query_c = "SELECT p.id_ AS id_produccion, p.fecha, pa.codigo_inventario_tiquete,
        cat_ts.descripcion AS nombre_serie,
        pa.id_ AS id_produccion_asignado, pa.tiquete_desde, pa.tiquete_hasta, pa.total, pa.procesado,
        pa.cantidad, pa.codigo_estatus, pa.tiquete_cola,
        btrim(cat_j.descripcion || CAST(': ' AS VARCHAR) || cat_j.hora_desde || CAST(' - ' AS VARCHAR) || cat_j.hora_hasta) AS descripcion_jornada,
        cat_r.descripcion AS descripcion_ruta,
        it.precio_publico,
        cat_e.descripcion AS descripcion_estatus
        FROM produccion p
        INNER JOIN produccion_asignado pa ON pa.codigo_produccion = p.id_
        INNER JOIN inventario_tiquete it ON it.id_ = pa.codigo_inventario_tiquete
        INNER JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
        INNER JOIN catalogo_jornada cat_j ON cat_j.id_ = p.codigo_jornada
        INNER JOIN catalogo_ruta cat_r ON cat_r.id_ruta = p.codigo_ruta
        INNER JOIN catalogo_estatus cat_e ON cat_e.codigo = pa.codigo_estatus
        WHERE pa.codigo_produccion = :cod_prod
        ORDER BY pa.id_, p.codigo_inventario_tiquete";

    $stmt_c = $dblink->prepare($query_c);
    $stmt_c->execute([':cod_prod' => (int)$codigo_produccion]);

    $estilo_acc  = 'style="padding: 5px 6px; font-size: 0.92rem; text-align: center; vertical-align: middle;"';
    $estilo_c    = 'style="padding: 5px 8px; font-size: 0.92rem; color: #004085; text-align: center; vertical-align: middle;"';
    $estilo_r    = 'style="padding: 5px 8px; font-size: 0.92rem; color: #004085; text-align: right; vertical-align: middle;"';
    $estilo_cola = 'style="padding: 5px 8px; font-size: 0.92rem; color: #155724; text-align: right; font-weight: 700; vertical-align: middle;"';

    while ($listado = $stmt_c->fetch(PDO::FETCH_ASSOC)) {
        $id_pro_a = trim((string)$listado['id_produccion_asignado']);
        $pa_codigo_produccion = trim((string)$listado['id_produccion']);
        $nombre_serie = htmlspecialchars(trim((string)$listado['nombre_serie']), ENT_QUOTES, 'UTF-8');
        $tiquete_cola = htmlspecialchars(trim((string)$listado['tiquete_cola']), ENT_QUOTES, 'UTF-8');
        $tiquete_desde_raw = trim((string)$listado['tiquete_desde']);
        $tiquete_hasta_raw = trim((string)$listado['tiquete_hasta']);
        $tiquete_desde = htmlspecialchars(codigos_nuevos($tiquete_desde_raw), ENT_QUOTES, 'UTF-8');
        $tiquete_hasta = htmlspecialchars(codigos_nuevos($tiquete_hasta_raw), ENT_QUOTES, 'UTF-8');
        $total_val = (float)$listado['total'];
        $cantidad_val = (float)$listado['cantidad'];
        $fecha_val = trim((string)$listado['fecha']);
        $precio_val = trim((string)$listado['precio_publico']);
        $procesado = trim((string)$listado['procesado']);
        $codigo_estatus = trim((string)$listado['codigo_estatus']);
        $descripcion_estatus = htmlspecialchars(trim((string)$listado['descripcion_estatus']), ENT_QUOTES, 'UTF-8');

        $todos = htmlspecialchars(
            $id_pro_a . "#" . $pa_codigo_produccion . "#" . $tiquete_desde_raw . "#" . $tiquete_hasta_raw . "#" . $fecha_val . "#" . $precio_val . "#" . $cantidad_val . "#" . $total_val . "#" . $tiquete_cola,
            ENT_QUOTES,
            'UTF-8'
        );

        if ($codigo_estatus === '05' || $codigo_estatus === '03') {
            $totalIngresoOK += $total_val;
            $totalIngresoOKPantalla = number_format($totalIngresoOK, 2);
            $CantidadtiqueteOK += $cantidad_val;
        }

        $clase_fila = '';
        $badge_est = '<span class="badge badge-secondary">' . $descripcion_estatus . '</span>';
        $checked_attr = '';
        if ($codigo_estatus === '04') {
            $clase_fila = ' class="table-danger"';
            $badge_est = '<span class="badge badge-danger">' . $descripcion_estatus . '</span>';
            $checked_attr = ' checked';
        } elseif ($codigo_estatus === '05') {
            $badge_est = '<span class="badge badge-primary">' . $descripcion_estatus . '</span>';
        }

        $id_chk_esc = htmlspecialchars($id_pro_a, ENT_QUOTES, 'UTF-8');
        $celda_estado = '<td style="padding: 5px 8px; vertical-align: middle;">'
            . '<div class="custom-control custom-checkbox d-inline-block">'
            . '<input type="checkbox" class="custom-control-input chk-talonario" id="chk_' . $id_chk_esc . '" value="' . $id_chk_esc . '"' . $checked_attr . '>'
            . '<label class="custom-control-label" for="chk_' . $id_chk_esc . '">' . $badge_est . '</label>'
            . '</div></td>';

        if ($procesado === '1') {
            $mensajeError = "Efectivo a Entregar:";
        }

        $cant_fmt = htmlspecialchars(number_format($cantidad_val, 0), ENT_QUOTES, 'UTF-8');
        $total_fmt = htmlspecialchars(number_format($total_val, 2), ENT_QUOTES, 'UTF-8');

        $contenidoOK .= "<tr{$clase_fila}>"
            . "<td {$estilo_acc}><a class='btn btn-outline-primary btn-sm' data-accion='EditarAsignacion' data-toggle='tooltip' data-placement='left' title='Modificar Talonario' href='{$todos}'><i class='far fa-money-check-edit-alt'></i></a><input type='hidden' value='{$todos}' name='CalcularA'></td>"
            . $celda_estado
            . "<td {$estilo_c}><strong>{$nombre_serie}</strong></td>"
            . "<td {$estilo_r}>{$tiquete_desde}</td>"
            . "<td {$estilo_r}>{$tiquete_hasta}</td>"
            . "<td {$estilo_cola}>{$tiquete_cola}</td>"
            . "<td {$estilo_r}>{$cant_fmt}</td>"
            . "<td {$estilo_r}><strong>$ {$total_fmt}</strong></td>"
            . "</tr>";
    }
}
