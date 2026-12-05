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
$arreglo = array();
$datos = array();

function obtenerEstiloColorTiquete(string $nombreColor): string
{
    $normalizado = mb_strtolower(trim($nombreColor), 'UTF-8');

    $paleta = array(
        'amarillo' => 'background-color: #fff3cd; color: #212529; font-weight: 700; border-radius: 4px;',
        'rosado'   => 'background-color: #f8d7da; color: #212529; font-weight: 700; border-radius: 4px;',
        'blanco'   => 'background-color: #ffffff; color: #212529; font-weight: 700; border: 1px solid #ced4da; border-radius: 4px;',
        'verde'    => 'background-color: #d4edda; color: #155724; font-weight: 700; border-radius: 4px;',
        'azul'     => 'background-color: #cce5ff; color: #004085; font-weight: 700; border-radius: 4px;',
    );

    return $paleta[$normalizado] ?? 'background-color: #e9ecef; color: #212529; font-weight: 600; border-radius: 4px;';
}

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

                // 1. Rutas activas
                $stmt_rutas = $dblink->prepare(
                    "SELECT id_ruta, codigo, descripcion
                     FROM catalogo_ruta
                     WHERE codigo_estatus = '01'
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

                // 3. Una sola consulta de producción con serie asociada
                $stmt_prod = $dblink->prepare(
                    "SELECT pro.id_,
                            pro.total_ingreso,
                            pro.codigo_ruta,
                            pro.codigo_tiquete_color,
                            COALESCE(
                                STRING_AGG(DISTINCT TRIM(cat_ts.descripcion), ', ' ORDER BY TRIM(cat_ts.descripcion)),
                                TRIM(cat_ts_directa.descripcion),
                                ''
                            ) AS series
                     FROM produccion pro
                     LEFT JOIN produccion_asignado pa ON pa.codigo_produccion = pro.id_
                     LEFT JOIN inventario_tiquete it ON it.id_ = COALESCE(pa.codigo_inventario_tiquete, pro.codigo_inventario_tiquete)
                     LEFT JOIN catalogo_tiquete_serie cat_ts ON cat_ts.id_ = it.codigo_serie
                     LEFT JOIN inventario_tiquete it_dir ON it_dir.id_ = pro.codigo_inventario_tiquete
                     LEFT JOIN catalogo_tiquete_serie cat_ts_directa ON cat_ts_directa.id_ = it_dir.codigo_serie
                     WHERE pro.fecha = :fecha
                     GROUP BY pro.id_, pro.total_ingreso, pro.codigo_ruta, pro.codigo_tiquete_color, cat_ts_directa.descripcion
                     ORDER BY pro.codigo_ruta, pro.id_ ASC"
                );
                $stmt_prod->execute([':fecha' => $fecha_sql]);
                $producciones_fecha = $stmt_prod->fetchAll(PDO::FETCH_ASSOC);

                // Agrupar IDs y series por clave exacta "id_ruta|id_tiquete_color"
                $mapa_produccion = array();
                foreach ($producciones_fecha as $prod) {
                    $clave = trim((string)$prod['codigo_ruta']) . "|" . trim((string)$prod['codigo_tiquete_color']);

                    if (!isset($mapa_produccion[$clave])) {
                        $mapa_produccion[$clave] = array(
                            'ids' => array(),
                            'series' => array()
                        );
                    }

                    $mapa_produccion[$clave]['ids'][] = $prod['id_'];

                    $serie_val = trim((string)$prod['series']);
                    if ($serie_val !== '') {
                        foreach (explode(',', $serie_val) as $s_item) {
                            $s_limpia = trim($s_item);
                            if ($s_limpia !== '' && !in_array($s_limpia, $mapa_produccion[$clave]['series'], true)) {
                                $mapa_produccion[$clave]['series'][] = $s_limpia;
                            }
                        }
                    }
                }

                $estilo_l = 'style="padding: 4px 8px; font-size: 1rem; color: black; text-align: left; vertical-align: middle;"';
                $estilo_c = 'style="padding: 4px 8px; font-size: 1rem; color: black; text-align: center; vertical-align: middle;"';
                $estilo_r = 'style="padding: 4px 8px; font-size: 1.1rem; color: black; text-align: right; vertical-align: middle;"';

                foreach ($rutas as $ruta) {
                    $id_ruta = trim((string)$ruta['id_ruta']);
                    $desc_ruta = htmlspecialchars(trim((string)$ruta['descripcion']), ENT_QUOTES, 'UTF-8');

                    foreach ($colores_precio as $cp) {
                        $id_color = trim((string)$cp['id_tiquete_color']);
                        $clave = $id_ruta . "|" . $id_color;

                        if (!empty($mapa_produccion[$clave]['ids'])) {
                            $ids_grupo = $mapa_produccion[$clave]['ids'];
                            $series_texto = !empty($mapa_produccion[$clave]['series'])
                                ? implode(", ", $mapa_produccion[$clave]['series'])
                                : "";

                            $cantidad_grupo = count($ids_grupo);
                            $totalProduccionOK += $cantidad_grupo;
                            $separado_por_comas = implode(",", $ids_grupo);

                            $href_attr = htmlspecialchars($separado_por_comas, ENT_QUOTES, 'UTF-8');
                            $title_attr = htmlspecialchars($separado_por_comas, ENT_QUOTES, 'UTF-8');
                            $fecha_txt = htmlspecialchars((string)$fecha_, ENT_QUOTES, 'UTF-8');
                            $serie_txt = htmlspecialchars($series_texto, ENT_QUOTES, 'UTF-8');
                            $color_raw = trim((string)$cp['tiquete_color']);
                            $color_txt = htmlspecialchars($color_raw, ENT_QUOTES, 'UTF-8');
                            $estilo_color_badge = obtenerEstiloColorTiquete($color_raw);
                            $precio_txt = htmlspecialchars(number_format((float)$cp['precio_publico'], 2), ENT_QUOTES, 'UTF-8');

                            $contenidoOK .= "<tr>
                                <td {$estilo_c}><a data-accion=\"ProduccionImprimir\" data-toggle=\"tooltip\" data-placement=\"left\" title=\"Imprimir controles ({$title_attr})\" href=\"{$href_attr}\" style=\"color: black;\"><span class=\"fal fa-print\"></span></a></td>
                                <td {$estilo_l}>{$fecha_txt}</td>
                                <td {$estilo_l}>{$desc_ruta}</td>
                                <td {$estilo_c}>{$cantidad_grupo}</td>
                                <td {$estilo_c}><strong>{$serie_txt}</strong></td>
                                <td {$estilo_c}><span class=\"px-2 py-1 d-inline-block\" style=\"{$estilo_color_badge}\">{$color_txt}</span></td>
                                <td {$estilo_c}>$ {$precio_txt}</td>
                                <td {$estilo_r}><button type=\"button\" class=\"btn btn-info btn-sm\" data-toggle=\"tooltip\" data-placement=\"left\" title=\"{$title_attr}\">#</button></td>
                            </tr>";
                        }
                    }
                }

                $respuestaOK = true;
                $mensajeError = ($totalProduccionOK > 0)
                    ? "Producción encontrada."
                    : "No hay producción registrada en la fecha seleccionada.";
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
    $salidaJson = array(
        "respuesta" => $respuestaOK,
        "mensaje" => $mensajeError,
        "contenido" => $contenidoOK,
        "totalProduccion" => $totalProduccionOK,
        "cantidadTiquete" => $CantidadtiqueteOK
    );
    echo json_encode($salidaJson, JSON_UNESCAPED_UNICODE);
}