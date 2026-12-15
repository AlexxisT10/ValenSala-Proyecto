
<?php

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/concierto.php";

date_default_timezone_set("Europe/Madrid");

$url = "https://www.16toneladas.com/";

/**
 * Descarga el contenido de una página web.
 */
function descargarPagina($url)
{
    $opciones = [
        "http" => [
            "method" => "GET",
            "header" => "User-Agent: Mozilla/5.0 ValenSalaStudentProject/1.0\r\n"
        ]
    ];

    $contexto = stream_context_create($opciones);

    $html = @file_get_contents($url, false, $contexto);

    if ($html === false) {
        throw new Exception("No se pudo descargar la página.");
    }

    return $html;
}

/**
 * Convierte una fecha escrita con abreviatura del mes.
 */
function convertirFecha($texto)
{
    $meses = [
        "ENE" => 1,
        "FEB" => 2,
        "MAR" => 3,
        "ABR" => 4,
        "MAY" => 5,
        "JUN" => 6,
        "JUL" => 7,
        "AGO" => 8,
        "SEP" => 9,
        "OCT" => 10,
        "NOV" => 11,
        "DIC" => 12
    ];

    if (!preg_match(
        '/\b(ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC)\s*[·.-]\s*(\d{1,2})/iu',
        $texto,
        $coincidencias
    )) {
        return null;
    }

    $mes = $meses[strtoupper($coincidencias[1])];
    $dia = (int) $coincidencias[2];

    $anio = (int) date("Y");

    if ($mes < (int) date("n")) {
        $anio++;
    }

    return sprintf(
        "%04d-%02d-%02d 00:00:00",
        $anio,
        $mes,
        $dia
    );
}

/**
 * Extrae los conciertos del HTML.
 */
function extraerConciertos($html)
{
    libxml_use_internal_errors(true);

    $dom = new DOMDocument();

    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);

    $xpath = new DOMXPath($dom);

    $titulos = $xpath->query("//h3");

    $eventos = [];

    foreach ($titulos as $titulo) {

        $nombre = trim($titulo->textContent);

        if ($nombre === "") {
            continue;
        }

        $bloque = $titulo;
        $textoBloque = "";

        for ($i = 0; $i < 5 && $bloque->parentNode; $i++) {

            $bloque = $bloque->parentNode;
            $textoBloque = $bloque->textContent;

            if (preg_match(
                '/\b(ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC)\s*[·.-]\s*\d{1,2}/iu',
                $textoBloque
            )) {
                break;
            }
        }

        $fecha = convertirFecha($textoBloque);

        if ($fecha === null) {
            continue;
        }

        $enlace = "";

        $links = $bloque instanceof DOMElement
            ? $bloque->getElementsByTagName("a")
            : [];

        foreach ($links as $link) {

            $href = trim($link->getAttribute("href"));

            if ($href === "") {
                continue;
            }

            $enlace = $href;
            break;
        }

        if ($enlace !== "" && strpos($enlace, "http") !== 0) {
            $enlace = "https://www.16toneladas.com/" . ltrim($enlace, "/");
        }

        $eventos[] = [
            "nombre" => $nombre,
            "fecha" => $fecha,
            "enlace" => $enlace
        ];
    }

    libxml_clear_errors();

    return $eventos;
}

/**
 * Busca un artista o lo crea si todavía no existe.
 */
function obtenerArtista(PDO $pdo, $nombre)
{
    $nombre = trim($nombre);

    if ($nombre === "") {
        throw new Exception("El nombre del artista no puede estar vacío.");
    }

    $consulta = $pdo->prepare(
        "SELECT id_artista
         FROM artista
         WHERE LOWER(nombre_artistico) = LOWER(:nombre)
         LIMIT 1"
    );

    $consulta->execute([
        ":nombre" => $nombre
    ]);

    $id = $consulta->fetchColumn();

    if ($id !== false) {
        return $id;
    }

    $insertar = $pdo->prepare(
        "INSERT INTO artista (nombre_artistico)
         VALUES (:nombre)
         RETURNING id_artista"
    );

    $insertar->execute([
        ":nombre" => $nombre
    ]);

    return $insertar->fetchColumn();
}

/**
 * PROCESO PRINCIPAL
 */
try {

    $pdo = conectar();

    echo "Buscando conciertos de 16 Toneladas...\n";

    $html = descargarPagina($url);

    $eventos = extraerConciertos($html);

    if (count($eventos) === 0) {
        exit("No se han encontrado conciertos. Hay que revisar los selectores HTML.\n");
    }

    // Buscar la sala en la base de datos.
    $consulta = $pdo->prepare(
        "SELECT id_sala
         FROM sala
         WHERE LOWER(nombre) = LOWER(:nombre)
         LIMIT 1"
    );

    $consulta->execute([
        ":nombre" => "16 Toneladas"
    ]);

    $idSala = $consulta->fetchColumn();

    if (!$idSala) {
        exit("La sala 16 Toneladas no existe en la tabla sala.\n");
    }

    $guardados = 0;

    foreach ($eventos as $evento) {

        // Obtener o crear el artista.
        // Provisionalmente utilizamos el nombre del concierto.
        $idArtista = obtenerArtista(
            $pdo,
            $evento["nombre"]
        );

        // Crear el concierto.
        $concierto = new Concierto(
            $evento["nombre"],
            $evento["fecha"],
            $idSala,
            $idArtista,
            $evento["enlace"]
        );

        // Guardarlo en PostgreSQL.
        $concierto->guardar($pdo);

        echo "Concierto procesado: "
            . $evento["nombre"]
            . " | "
            . $evento["fecha"]
            . "\n";

        $guardados++;
    }

    echo "\nProceso terminado.\n";
    echo "Conciertos procesados: " . $guardados . "\n";

} catch (Exception $e) {

    echo "Error: " . $e->getMessage() . "\n";

}
