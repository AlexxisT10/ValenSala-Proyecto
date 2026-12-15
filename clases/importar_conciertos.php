
<?php

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/Sala.php";
require_once __DIR__ . "/concierto.php";

date_default_timezone_set("Europe/Madrid");

// --------------------------------------------------
// DESCARGAR UNA PAGINA WEB
// --------------------------------------------------

function descargarPagina($url)
{
    $opciones = [
        "http" => [
            "method" => "GET",
            "header" => "User-Agent: Mozilla/5.0 ValenSala/1.0\r\n",
            "timeout" => 25,
            "follow_location" => 1,
            "ignore_errors" => true
        ]
    ];

    $contexto = stream_context_create($opciones);
    $html = @file_get_contents($url, false, $contexto);

    if ($html === false) {
        throw new Exception("No se pudo descargar la página: " . $url);
    }

    return $html;
}


// --------------------------------------------------
// CONVERTIR FECHAS DE 16 TONELADAS
// --------------------------------------------------

function convertirFecha($texto)
{
    $meses = [
        "ENE" => 1, "FEB" => 2, "MAR" => 3,
        "ABR" => 4, "MAY" => 5, "JUN" => 6,
        "JUL" => 7, "AGO" => 8, "SEP" => 9,
        "OCT" => 10, "NOV" => 11, "DIC" => 12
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


// --------------------------------------------------
// SCRAPER DE 16 TONELADAS
// --------------------------------------------------

function extraerConciertos16Toneladas($html)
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

        if ($bloque instanceof DOMElement) {

            $links = $bloque->getElementsByTagName("a");

            foreach ($links as $link) {

                $href = trim($link->getAttribute("href"));

                if ($href === "") {
                    continue;
                }

                if (strpos($href, "http") !== 0) {
                    $href = "https://www.16toneladas.com/" . ltrim($href, "/");
                }

                $enlace = $href;
                break;
            }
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


// --------------------------------------------------
// SCRAPER DE SALA REPVBLICCA
// --------------------------------------------------

function extraerConciertosRepvblicca($html)
{
    libxml_use_internal_errors(true);

    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);

    $xpath = new DOMXPath($dom);

    // Buscamos enlaces de conciertos de la agenda.
    $enlaces = $xpath->query("//a[contains(@href, '/agenda/')]");

    $eventos = [];
    $vistos = [];

    foreach ($enlaces as $enlace) {

        $nombre = trim(preg_replace(
            '/\s+/u',
            ' ',
            $enlace->textContent
        ));

        $href = trim($enlace->getAttribute("href"));

        if ($nombre === "" || $href === "") {
            continue;
        }

        // Los enlaces + INFO no son títulos de conciertos.
        if (stripos($nombre, "+ INFO") !== false) {
            continue;
        }

        if (strtoupper($nombre) === "AGENDA") {
            continue;
        }

        // Convertimos el enlace en una URL completa.
        if (strpos($href, "http") !== 0) {
            $href = "https://republicca.com/" . ltrim($href, "/");
        }

        // Evitamos repetir un mismo enlace.
        if (isset($vistos[$href])) {
            continue;
        }

        $vistos[$href] = true;

        // Buscamos fecha y hora en el bloque del evento.
        $nodo = $enlace;
        $textoBloque = "";

        for ($i = 0; $i < 7 && $nodo !== null; $i++) {

            $textoBloque = preg_replace(
                '/\s+/u',
                ' ',
                $nodo->textContent
            );

            if (preg_match(
                '/\b\d{2}\/\d{2}\/\d{4}\b/',
                $textoBloque
            )) {
                break;
            }

            $nodo = $nodo->parentNode;
        }

        // Extraemos la fecha.
        if (!preg_match(
            '/\b(\d{2}\/\d{2}\/\d{4})\b/',
            $textoBloque,
            $coincidenciaFecha
        )) {
            continue;
        }

        $fechaTexto = $coincidenciaFecha[1];

        // Extraemos la hora si está publicada.
        $hora = "00:00";
        $horaPublicada = false;

        if (preg_match(
            '/\b([01]?\d|2[0-3]):([0-5]\d)\b/',
            $textoBloque,
            $coincidenciaHora
        )) {
            $hora = $coincidenciaHora[0];
            $horaPublicada = true;
        }

        // Convertimos fecha y hora al formato de PostgreSQL.
        $fecha = DateTime::createFromFormat(
            '!d/m/Y H:i',
            $fechaTexto . ' ' . $hora,
            new DateTimeZone("Europe/Madrid")
        );

        if (!$fecha) {
            continue;
        }

        $eventos[] = [
            "nombre" => $nombre,
            "fecha" => $fecha->format("Y-m-d H:i:s"),
            "enlace" => $href,
            "hora_publicada" => $horaPublicada
        ];
    }

    libxml_clear_errors();

    return $eventos;
}


// --------------------------------------------------
// BUSCAR O CREAR ARTISTA
// --------------------------------------------------

function obtenerArtista(PDO $pdo, $nombre)
{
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


// --------------------------------------------------
// IMPORTAR CONCIERTOS DE UNA SALA
// --------------------------------------------------

function importarSala(PDO $pdo, $sala)
{
    $nombreSala = strtolower(trim($sala->getNombre()));

    // SCRAPER DE 16 TONELADAS
    if ($nombreSala === "16 toneladas") {

        $url = "https://www.16toneladas.com/";

        $html = descargarPagina($url);

        $eventos = extraerConciertos16Toneladas($html);

    }

    // SCRAPER DE SALA REPVBLICCA
    elseif ($nombreSala === "sala repvblicca" ||
            $nombreSala === "repvblicca") {

        $url = "https://republicca.com/agenda/";

        $html = descargarPagina($url);

        $eventos = extraerConciertosRepvblicca($html);

    }
    else($nombreSala === "RotoClub" || $nombreSala === "roto")
    {
        
    }

    else {

        throw new Exception(
            "Todavía no tenemos configurado el scraper de "
            . $sala->getNombre()
        );
    }

    if (count($eventos) === 0) {
        throw new Exception(
            "No se han encontrado conciertos en la página de "
            . $sala->getNombre()
        );
    }

    $guardados = 0;
    $sinHora = 0;

    foreach ($eventos as $evento) {

        $idArtista = obtenerArtista(
            $pdo,
            $evento["nombre"]
        );

        $concierto = new Concierto(
            $evento["nombre"],
            $evento["fecha"],
            $sala->getId(),
            $idArtista,
            $evento["enlace"]
        );

        $concierto->guardar($pdo);

        $guardados++;

        if (
            isset($evento["hora_publicada"]) &&
            !$evento["hora_publicada"]
        ) {
            $sinHora++;
        }
    }

    $resultado = "Eventos procesados: " . $guardados;

    if ($sinHora > 0) {
        $resultado .= ". Eventos sin hora publicada: " . $sinHora .
            " (guardados con hora 00:00).";
    }

    return $resultado;
}


// --------------------------------------------------
// PROGRAMA PRINCIPAL
// --------------------------------------------------

$mensaje = "";
$error = "";

try {

    $pdo = conectar();

    $salas = Sala::listar($pdo);

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $idSala = filter_input(
            INPUT_POST,
            "id_sala",
            FILTER_VALIDATE_INT
        );

        if (!$idSala) {
            throw new Exception("Selecciona una sala válida.");
        }

        $salaSeleccionada = Sala::obtenerPorId(
            $pdo,
            $idSala
        );

        if (!$salaSeleccionada) {
            throw new Exception("La sala seleccionada no existe.");
        }

        $mensaje = importarSala($pdo, $salaSeleccionada);
    }

} catch (Exception $e) {

    $error = $e->getMessage();

}

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Importar conciertos - ValenSala</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f4f4;
            padding: 40px;
        }

        .contenedor {
            background: white;
            max-width: 500px;
            margin: auto;
            padding: 30px;
            border-radius: 10px;
        }

        h1 {
            text-align: center;
        }

        select, button {
            width: 100%;
            padding: 12px;
            margin-top: 15px;
            box-sizing: border-box;
        }

        button {
            background: #222;
            color: white;
            border: none;
            cursor: pointer;
        }

        .mensaje {
            background: #d4edda;
            padding: 12px;
            margin-top: 20px;
        }

        .error {
            background: #f8d7da;
            padding: 12px;
            margin-top: 20px;
        }
    </style>
</head>

<body>

<div class="contenedor">

    <h1>Importar conciertos</h1>

    <p>Selecciona la sala que quieres actualizar:</p>

    <form method="POST">

        <select name="id_sala" required>

            <option value="">Selecciona una sala</option>

            <?php foreach ($salas as $sala): ?>

                <option value="<?= htmlspecialchars($sala->getId()) ?>">
                    <?= htmlspecialchars($sala->getNombre()) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit">
            Importar conciertos
        </button>

    </form>

    <?php if ($mensaje !== ""): ?>

        <div class="mensaje">
            <?= htmlspecialchars($mensaje) ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
