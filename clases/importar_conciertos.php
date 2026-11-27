<?php
if (PHP_SAPI !== "cli") {
    exit("Este script solo se ejecuta desde la terminal.");
}

$dir = is_dir(__DIR__ . "/clases") ? __DIR__ . "/clases/" : __DIR__ . "/";
require_once $dir . "conexion.php";
require_once $dir . "Concierto.php";

function buscarSala(PDO $pdo, $nombre)
{
    $q = $pdo->prepare("SELECT id_sala FROM sala WHERE LOWER(nombre) = LOWER(:n) LIMIT 1");
    $q->execute([":n" => $nombre]);
    $id = $q->fetchColumn();
    return $id ? (int) $id : null;
}

function obtenerArtista(PDO $pdo, $nombre)
{
    if (!$nombre) {
        return null;
    }
    $q = $pdo->prepare("INSERT INTO artista (nombre) VALUES (:n)
                        ON CONFLICT (nombre) DO UPDATE SET nombre = EXCLUDED.nombre
                        RETURNING id_artista");
    $q->execute([":n" => $nombre]);
    return (int) $q->fetchColumn();
}

$apikey = (require __DIR__ . "/secrets.php")["ticketmaster_key"];

$url = "https://app.ticketmaster.com/discovery/v2/events.json?" . http_build_query([
    "apikey"             => $apikey,
    "city"               => "Valencia",
    "countryCode"        => "ES",
    "classificationName" => "music",
    "sort"               => "date,asc",
    "size"               => 50,
]);

$respuesta = @file_get_contents($url);
if ($respuesta === false) {
    exit("No se pudo conectar con la API.\n");
}

$datos = json_decode($respuesta, true);
$pdo = conectar();
$guardados = 0;
$saltados = [];

foreach ($datos["_embedded"]["events"] ?? [] as $e) {
    $fecha = $e["dates"]["start"]["localDate"] ?? null;
    $salaNombre = $e["_embedded"]["venues"][0]["name"] ?? null;
    if (!$fecha || !$salaNombre) {
        continue;
    }

    $idSala = buscarSala($pdo, $salaNombre);
    if ($idSala === null) {
        $saltados[$salaNombre] = true;   // sala que no tenemos en la BD
        continue;
    }

    $artista = $e["_embedded"]["attractions"][0]["name"] ?? null;
    $idArtista = obtenerArtista($pdo, $artista);

    $c = new Concierto($e["name"], $fecha, $idSala, $idArtista, $e["url"] ?? "");
    $c->guardar($pdo);
    echo "✔ {$e['name']} | $salaNombre | $fecha\n";
    $guardados++;
}

echo "\nGuardados: $guardados\n";
if ($saltados) {
    echo "Salas no encontradas en la BD (se han ignorado):\n";
    foreach (array_keys($saltados) as $s) {
        echo "  - $s\n";
    }
}