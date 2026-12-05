<?php
clearstatcache();
header("Content-Type: application/json; charset=UTF-8");

$path_root = trim($_SERVER['DOCUMENT_ROOT']);
include($path_root . "/acomtus/includes/mainFunctions_conexion.php");
include($path_root . "/acomtus/includes/funciones.php");

$respuestaOK = false;
$mensajeError = "No se puede ejecutar la aplicación.";
$contenidoOK = "";
$totalProduccionOK = 0;
$codigo_produccion = 0;
$CantidadtiqueteOK = 0;
$ProduccionTotalIngresoOk = 0.0;
$totalIngresoOK = 0.0;
$cantidadTiquetePantalla = 0.0;
$cantidadTiqueteEntregadosGlobal = 0.0;
$ProduccionDesdeHasta = array();
$arreglo = array();
$datos = array();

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
            case 'BuscarProduccionPorRuta':
                $fecha_raw = isset($_POST["fecha"]) ? trim((string)$_POST["fecha"]) : '';
                $timestamp = ($fecha_raw !== '') ? strtotime($fecha_raw) : false;

                if ($timestamp === false) {
                    $mensajeError = "Fecha no válida.";
                    break;
                }

                $fecha_sql = date('Y-m-d', $timestamp);
                $fecha_ = cambiaf_a_normal($fecha_sql);

                // 1. Rutas
                $stmt_rutas = $dblink->prepare(
                    "SELECT id_ruta, codigo, descripcion
                     FROM catalogo_ruta
                     ORDER BY codigo"
                );
                $stmt_rutas->execute();
                $rutas = $stmt_rutas->fetchAll(PDO::FETCH_ASSOC);

                // 2. Colores y precios públicos distintos en inventario
                $stmt_colores = $dblink->prepare(
                    "SELECT DISTINCT cat_tc.id_ AS id_tiquete_color,
                                    TRIM(cat_tc.descripcion) AS tiquete_color,
                                    it.precio_publico
                     FROM catalogo_tiquete_color cat_tc
                     INNER JOIN inventario_tiquete it ON cat_tc.id_ = it.codigo_tiquete_color
                     ORDER BY it.precio_publico"
                );
                $stmt_colores->execute();
                $colores_precio = $stmt_colores->fetchAll(PDO::FETCH_ASSOC);

                // 3. Una sola consulta de producción para la fecha indicada
                $stmt_prod = $dblink->prepare(
                    "SELECT id_, total_ingreso, codigo_ruta, codigo_tiquete_color
                     FROM produccion
                     WHERE fecha = :fecha
                     ORDER BY codigo_ruta, id_ ASC"
                );
                $stmt_prod->execute([':fecha' => $fecha_sql]);
                $producciones_fecha = $stmt_prod->fetchAll(PDO::FETCH_ASSOC);

                $mapa_prod = array();
                $ids_del_dia = array();
                foreach ($producciones_fecha as $prod) {
                    $clave = trim((string)$prod['codigo_ruta']) . "|" . trim((string)$prod['codigo_tiquete_color']);
                    $id_p = (int)$prod['id_'];
                    $mapa_prod[$clave][] = array(
                        'id_' => $id_p,
                        'total_ingreso' => (float)$prod['total_ingreso']
                    );
                    $ids_del_dia[] = $id_p;
                }

                // 4. Una sola consulta de asignaciones para todos los IDs de producción del día
                $asignaciones_por_prod = array();
                if (!empty($ids_del_dia)) {
                    $ids_unicos = array_values(array_unique($ids_del_dia));
                    $placeholders = implode(',', array_fill(0, count($ids_unicos), '?'));

                    $stmt_asig = $dblink->prepare(
                        "SELECT codigo_produccion, codigo_estatus, cantidad, tiquete_desde, tiquete_hasta, tiquete_cola
                         FROM produccion_asignado
                         WHERE fecha = ? AND codigo_produccion IN ({$placeholders})
                         ORDER BY id_"
                    );
                    $params_asig = array_merge([$fecha_sql], $ids_unicos);
                    $stmt_asig->execute($params_asig);

                    while ($asig = $stmt_asig->fetch(PDO::FETCH_ASSOC)) {
                        $cod_p = (int)$asig['codigo_produccion'];
                        $asignaciones_por_prod[$cod_p][] = $asig;
                    }
                }

                $estilo_l = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: left; vertical-align: middle;"';
                $estilo_c = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: center; vertical-align: middle;"';
                $estilo_r = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: right; vertical-align: middle;"';
                $estilo_r_green = 'style="padding: 4px 8px; font-size: 0.95rem; color: #155724; font-weight: 700; text-align: right; vertical-align: middle;"';

                foreach ($rutas as $ruta) {
                    $id_ruta = trim((string)$ruta['id_ruta']);
                    $desc_ruta = htmlspecialchars(trim((string)$ruta['descripcion']), ENT_QUOTES, 'UTF-8');

                    foreach ($colores_precio as $cp) {
                        $id_color = trim((string)$cp['id_tiquete_color']);
                        $clave = $id_ruta . "|" . $id_color;

                        if (!empty($mapa_prod[$clave])) {
                            $grupo_prod = $mapa_prod[$clave];
                            $ids_grupo = array();
                            $ingreso_grupo = 0.0;

                            foreach ($grupo_prod as $item_p) {
                                $ids_grupo[] = $item_p['id_'];
                                $ingreso_grupo += $item_p['total_ingreso'];
                            }

                            $ProduccionDesdeHasta = $ids_grupo;
                            $precio_pub = (float)$cp['precio_publico'];
                            $cantidad_tiquete_grupo = ($precio_pub > 0) ? round($ingreso_grupo / $precio_pub, 2) : 0.0;
                            $cantidadTiquetePantalla += $cantidad_tiquete_grupo;

                            $cantidad_controles_grupo = count($ids_grupo);
                            $totalProduccionOK += $cantidad_controles_grupo;
                            $ProduccionTotalIngresoOk = round($ProduccionTotalIngresoOk + $ingreso_grupo, 2);

                            $devolucion_grupo = 0.0;
                            $entregados_grupo = 0.0;

                            foreach ($ids_grupo as $id_p_actual) {
                                $cola_prod = 0.0;
                                $filas_asig = $asignaciones_por_prod[$id_p_actual] ?? array();

                                foreach ($filas_asig as $row_a) {
                                    $est = trim((string)$row_a['codigo_estatus']);
                                    $cant_a = (float)$row_a['cantidad'];
                                    $t_hasta = (float)$row_a['tiquete_hasta'];
                                    $t_cola = (float)$row_a['tiquete_cola'];

                                    if ($est === '05' && $t_cola > 0) {
                                        $ctd_cola = ($t_hasta - $t_cola) + 1;
                                        $cola_prod = $ctd_cola;
                                        $devolucion_grupo += $ctd_cola;
                                    }

                                    if ($est === '04') {
                                        $devolucion_grupo += $cant_a;
                                    }

                                    $entregados_grupo += $cant_a;
                                }

                                $entregados_grupo += $cola_prod;
                            }

                            $cantidadTiqueteEntregadosGlobal += $entregados_grupo;

                            $separado_por_comas = implode(",", $ids_grupo);
                            $href_attr = htmlspecialchars($separado_por_comas, ENT_QUOTES, 'UTF-8');
                            $title_attr = htmlspecialchars($separado_por_comas, ENT_QUOTES, 'UTF-8');
                            $fecha_txt = htmlspecialchars((string)$fecha_, ENT_QUOTES, 'UTF-8');
                            $color_txt = htmlspecialchars(trim((string)$cp['tiquete_color']), ENT_QUOTES, 'UTF-8');
                            $precio_txt = htmlspecialchars(number_format($precio_pub, 2), ENT_QUOTES, 'UTF-8');
                            $ingreso_txt = htmlspecialchars(number_format($ingreso_grupo, 2), ENT_QUOTES, 'UTF-8');

                            $contenidoOK .= "<tr>
                                <td {$estilo_c}><a data-accion=\"ProduccionImprimir\" data-toggle=\"tooltip\" data-placement=\"left\" title=\"Ver detalle ({$title_attr})\" href=\"{$href_attr}\"><i class=\"fad fa-search fa-lg\"></i></a></td>
                                <td {$estilo_l}>{$fecha_txt}</td>
                                <td {$estilo_l}>{$desc_ruta}</td>
                                <td {$estilo_r}><button type=\"button\" class=\"btn btn-info btn-sm\" data-toggle=\"tooltip\" data-placement=\"left\" title=\"{$title_attr}\">#</button></td>
                                <td {$estilo_c}>{$cantidad_controles_grupo}</td>
                                <td {$estilo_c}>" . number_format($entregados_grupo, 0) . "</td>
                                <td {$estilo_c}>" . number_format($devolucion_grupo, 0) . "</td>
                                <td {$estilo_c}>" . number_format($cantidad_tiquete_grupo, 0) . "</td>
                                <td {$estilo_c}>$ {$precio_txt}</td>
                                <td {$estilo_r_green}>$ {$ingreso_txt}</td>
                            </tr>";
                        }
                    }
                }

                $respuestaOK = true;
                $mensajeError = ($totalProduccionOK > 0)
                    ? "Producción encontrada."
                    : "No se encontraron registros para la fecha seleccionada.";
                break;

            case 'BuscarProduccionPorId':
                $codigo_produccion_raw = isset($_POST['codigo_produccion']) ? trim((string)$_POST['codigo_produccion']) : '';
                $partes_id = array_filter(array_map('trim', explode(",", $codigo_produccion_raw)), function ($v) {
                    return $v !== '' && ctype_digit($v);
                });

                if (empty($partes_id)) {
                    $mensajeError = "No hay códigos de producción válidos para consultar.";
                    break;
                }

                $ids_num = array_values(array_map('intval', $partes_id));
                $placeholders = implode(',', array_fill(0, count($ids_num), '?'));

                $sql_id = "SELECT p.id_ AS id_produccion, p.fecha, p.codigo_inventario_tiquete, p.id_, p.total_ingreso,
                    p.codigo_jornada, p.codigo_personal, p.codigo_transporte_colectivo,
                    cat_ts.descripcion AS nombre_serie,
                    btrim(cat_j.descripcion || CAST(': ' AS VARCHAR) || cat_j.hora_desde || CAST(' - ' AS VARCHAR) || cat_j.hora_hasta) AS descripcion_jornada,
                    cat_r.descripcion AS descripcion_ruta,
                    btrim(per.nombres || CAST(' ' AS VARCHAR) || per.apellidos) AS nombre_motorista,
                    tc.numero_equipo, tc.numero_placa,
                    cat_estatus.descripcion AS descripcion_estatus
                    FROM produccion p
                    INNER JOIN personal per ON per.codigo = p.codigo_personal
                    INNER JOIN inventario_tiquete it ON it.id_ = p.codigo_inventario_tiquete
                    INNER JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
                    INNER JOIN catalogo_jornada cat_j ON cat_j.id_ = p.codigo_jornada
                    INNER JOIN catalogo_ruta cat_r ON cat_r.id_ruta = p.codigo_ruta
                    INNER JOIN transporte_colectivo tc ON tc.id_ = p.codigo_transporte_colectivo
                    INNER JOIN catalogo_estatus cat_estatus ON cat_estatus.codigo = p.codigo_estatus
                    WHERE p.id_ IN ({$placeholders})
                    ORDER BY p.id_";

                $stmt_id = $dblink->prepare($sql_id);
                $stmt_id->execute($ids_num);

                $estilo_l = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: left; vertical-align: middle;"';
                $estilo_c = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: center; vertical-align: middle;"';
                $estilo_r_green = 'style="padding: 4px 8px; font-size: 0.95rem; color: #155724; font-weight: 700; text-align: right; vertical-align: middle;"';

                while ($listado = $stmt_id->fetch(PDO::FETCH_ASSOC)) {
                    $cod_prod = (int)$listado['id_'];
                    $desc_ruta = htmlspecialchars(trim((string)$listado['descripcion_ruta']), ENT_QUOTES, 'UTF-8');
                    $equipo_placa = htmlspecialchars(trim((string)$listado['numero_equipo']) . " | " . trim((string)$listado['numero_placa']), ENT_QUOTES, 'UTF-8');
                    $motorista = htmlspecialchars(trim((string)$listado['codigo_personal']) . " | " . trim((string)$listado['nombre_motorista']), ENT_QUOTES, 'UTF-8');
                    $ingreso_item = (float)$listado['total_ingreso'];

                    $totalIngresoOK += $ingreso_item;

                    $contenidoOK .= "<tr>
                        <td {$estilo_c}><a data-accion=\"ProduccionVerAsignacion\" data-toggle=\"tooltip\" data-placement=\"left\" title=\"Ver asignaciones\" href=\"{$cod_prod}\"><i class=\"fad fa-search fa-lg\"></i></a></td>
                        <td {$estilo_l}>{$cod_prod}</td>
                        <td {$estilo_l}>{$desc_ruta}</td>
                        <td {$estilo_c}>{$equipo_placa}</td>
                        <td {$estilo_l}>{$motorista}</td>
                        <td {$estilo_r_green}>$ " . htmlspecialchars(number_format($ingreso_item, 2), ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>";
                }

                $respuestaOK = true;
                $mensajeError = "Producción | Detalle encontrada.";
                break;

            case 'BuscarProduccionPorIdTabla':
                $codigo_produccion = isset($_POST['codigo_produccion']) ? (int)trim((string)$_POST['codigo_produccion']) : 0;
                if ($codigo_produccion <= 0) {
                    $mensajeError = "Código de producción no válido.";
                    break;
                }
                $respuestaOK = true;
                $mensajeError = "Producción encontrada.";
                ListadoAsignado();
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

if ($accion === "BuscarTodos" || $accion === "") {
    echo json_encode($arreglo, JSON_UNESCAPED_UNICODE);
} elseif (
    $accion === "BuscarCodigo" ||
    $accion === "BuscarPersonalMotorista" ||
    $accion === "EditarRegistro"
) {
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
} else {
    $porcentajeVenta = ($cantidadTiqueteEntregadosGlobal > 0)
        ? min(100, round(($cantidadTiquetePantalla / $cantidadTiqueteEntregadosGlobal) * 100, 1))
        : 0;

    $salidaJson = array(
        "respuesta" => $respuestaOK,
        "mensaje" => $mensajeError,
        "contenido" => $contenidoOK,
        "totalProduccion" => $totalProduccionOK,
        "cantidadTiquete" => $CantidadtiqueteOK,
        "totalIngreso" => number_format($totalIngresoOK, 2),
        "totalProduccionIngreso" => number_format($ProduccionTotalIngresoOk, 2),
        "cantidadTiquetePantalla" => number_format($cantidadTiquetePantalla, 0),
        "cantidadTiqueteEntregados" => number_format($cantidadTiqueteEntregadosGlobal, 0),
        "porcentajeVenta" => $porcentajeVenta,
        "produccionDesdeHasta" => $ProduccionDesdeHasta
    );
    echo json_encode($salidaJson, JSON_UNESCAPED_UNICODE);
}

function ListadoAsignado()
{
    global $dblink, $contenidoOK, $codigo_produccion, $totalIngresoOK, $respuestaOK, $mensajeError, $CantidadtiqueteOK;

    $query_c = "SELECT p.id_ AS id_produccion, p.fecha, p.codigo_inventario_tiquete,
        cat_ts.descripcion AS nombre_serie,
        pa.id_ AS id_produccion_asignado, pa.tiquete_desde, pa.tiquete_hasta, pa.total, pa.procesado,
        pa.cantidad, pa.codigo_estatus, pa.tiquete_cola,
        btrim(cat_j.descripcion || CAST(': ' AS VARCHAR) || cat_j.hora_desde || CAST(' - ' AS VARCHAR) || cat_j.hora_hasta) AS descripcion_jornada,
        cat_r.descripcion AS descripcion_ruta,
        it.precio_publico,
        cat_e.descripcion AS descripcion_estatus
        FROM produccion p
        INNER JOIN produccion_asignado pa ON pa.codigo_produccion = p.id_
        INNER JOIN inventario_tiquete it ON it.id_ = p.codigo_inventario_tiquete
        INNER JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
        INNER JOIN catalogo_jornada cat_j ON cat_j.id_ = p.codigo_jornada
        INNER JOIN catalogo_ruta cat_r ON cat_r.id_ruta = p.codigo_ruta
        INNER JOIN catalogo_estatus cat_e ON cat_e.codigo = pa.codigo_estatus
        WHERE pa.codigo_produccion = :codigo
        ORDER BY pa.id_, p.codigo_inventario_tiquete";

    $stmt_asig = $dblink->prepare($query_c);
    $stmt_asig->execute([':codigo' => (int)$codigo_produccion]);

    $estilo_l = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: left; vertical-align: middle;"';
    $estilo_c = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: center; vertical-align: middle;"';
    $estilo_r = 'style="padding: 4px 8px; font-size: 0.95rem; color: #004085; text-align: right; vertical-align: middle;"';
    $estilo_cola = 'style="padding: 4px 8px; font-size: 0.95rem; color: #155724; text-align: right; font-weight: bold; vertical-align: middle;"';

    while ($listado = $stmt_asig->fetch(PDO::FETCH_ASSOC)) {
        $id_pro_a = trim((string)$listado['id_produccion_asignado']);
        $pa_codigo_produccion = trim((string)$listado['id_produccion']);
        $nombre_serie = htmlspecialchars(trim((string)$listado['nombre_serie']), ENT_QUOTES, 'UTF-8');
        $tiquete_cola = htmlspecialchars(trim((string)$listado['tiquete_cola']), ENT_QUOTES, 'UTF-8');
        $tiquete_desde = htmlspecialchars(trim((string)$listado['tiquete_desde']), ENT_QUOTES, 'UTF-8');
        $tiquete_hasta = htmlspecialchars(trim((string)$listado['tiquete_hasta']), ENT_QUOTES, 'UTF-8');
        $total_val = (float)$listado['total'];
        $cantidad_val = (float)$listado['cantidad'];
        $fecha_val = trim((string)$listado['fecha']);
        $precio_val = trim((string)$listado['precio_publico']);
        $procesado = trim((string)$listado['procesado']);
        $codigo_estatus = trim((string)$listado['codigo_estatus']);
        $descripcion_estatus = htmlspecialchars(trim((string)$listado['descripcion_estatus']), ENT_QUOTES, 'UTF-8');

        $todos = htmlspecialchars(
            $id_pro_a . "#" . $pa_codigo_produccion . "#" . $tiquete_desde . "#" . $tiquete_hasta . "#" . $fecha_val . "#" . $precio_val . "#" . $cantidad_val . "#" . $total_val . "#" . $tiquete_cola,
            ENT_QUOTES,
            'UTF-8'
        );

        $estilo_est = $estilo_r;
        if ($codigo_estatus === "04") {
            $estilo_est = 'class="text-danger font-weight-bold" style="padding: 4px 8px; font-size: 0.95rem; text-align: right; vertical-align: middle;"';
        } elseif ($codigo_estatus === "05") {
            $estilo_est = 'class="text-primary font-weight-bold" style="padding: 4px 8px; font-size: 0.95rem; text-align: right; vertical-align: middle;"';
        }

        if ($procesado === '1') {
            $contenidoOK .= "<tr>
                <td {$estilo_c}>{$pa_codigo_produccion}-{$id_pro_a}</td>
                <td {$estilo_est}>{$descripcion_estatus}</td>
                <td {$estilo_l}></td>
                <td {$estilo_c}>{$nombre_serie}</td>
                <td {$estilo_cola}>{$tiquete_cola}</td>
                <td {$estilo_r}>{$tiquete_desde}</td>
                <td {$estilo_r}>{$tiquete_hasta}</td>
                <td {$estilo_r}>$ " . htmlspecialchars(number_format($total_val, 2), ENT_QUOTES, 'UTF-8') . "</td>
            </tr>";

            if ($codigo_estatus === '05') {
                $totalIngresoOK += $total_val;
                $CantidadtiqueteOK += $cantidad_val;
            }
            $respuestaOK = true;
            $mensajeError = "Cálculo realizado.";
        } else {
            $contenidoOK .= "<tr>
                <td {$estilo_l}><a data-accion=\"EditarAsignacion\" data-toggle=\"tooltip\" data-placement=\"left\" title=\"Modificar\" href=\"{$todos}\">Editar</a></td>
                <td {$estilo_l}><input type=\"hidden\" value=\"{$todos}\" name=\"CalcularA\"></td>
                <td style=\"padding: 4px 8px; vertical-align: middle;\"><input type=\"checkbox\" checked data-toggle=\"tooltip\" data-placement=\"left\" title=\"Entregado\"></td>
                <td {$estilo_c}>{$nombre_serie}</td>
                <td {$estilo_cola}>{$tiquete_cola}</td>
                <td {$estilo_r}>{$tiquete_desde}</td>
                <td {$estilo_r}>{$tiquete_hasta}</td>
                <td {$estilo_r}>$ " . htmlspecialchars(number_format($total_val, 2), ENT_QUOTES, 'UTF-8') . "</td>
            </tr>";

            $totalIngresoOK += $total_val;
            $CantidadtiqueteOK += $cantidad_val;
            $respuestaOK = true;
            $mensajeError = "Producción encontrada.";
        }
    }
}
