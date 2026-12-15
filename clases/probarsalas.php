
<?php

function comprobarRepvblicca()
{
    $url = "https://republicca.com/agenda/";

    $contexto = stream_context_create([
        "http" => [
            "method" => "GET",
            "header" => "User-Agent: Mozilla/5.0\r\n",
            "timeout" => 25,
            "ignore_errors" => true
        ]
    ]);

    $html = @file_get_contents($url, false, $contexto);

    if ($html === false) {
        echo "<p>Error descargando Repvblicca:</p>";
        print_r(error_get_last());
        return;
    }

    libxml_use_internal_errors(true);

    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);

    $xpath = new DOMXPath($dom);

    echo "<h2>Eventos y enlaces de Repvblicca</h2>";

    $palabras = [
        "SERKO",
        "KAOS URBANO",
        "THE ERUPTION",
        "JAVI MEDINA",
        "LA GRIPE",
        "METRIKA"
    ];

    foreach ($palabras as $palabra) {
        echo "<h3>" . htmlspecialchars($palabra) . "</h3>";

        $encontrado = false;

        foreach ($xpath->query("//a") as $enlace) {
            $texto = trim(preg_replace(
                '/\s+/u',
                ' ',
                $enlace->textContent
            ));

            if (stripos($texto, $palabra) !== false) {
                $href = $enlace->getAttribute("href");

                echo "<p><strong>Texto:</strong> " .
                     htmlspecialchars($texto) . "</p>";

                echo "<p><strong>Enlace:</strong> " .
                     htmlspecialchars($href) . "</p>";

                $padre = $enlace->parentNode;

                if ($padre) {
                    echo "<p><strong>Información cercana:</strong> " .
                         htmlspecialchars(trim(preg_replace(
                             '/\s+/u',
                             ' ',
                             $padre->textContent
                         ))) . "</p>";
                }

                $encontrado = true;
            }
        }

        if (!$encontrado) {
            echo "<p>No se encontró un enlace directo para este evento.</p>";
        }
    }

    libxml_clear_errors();
}

function comprobarMoon()
{
    $url = "https://www.entradas.com/city/valencia-375/venue/sala-moon-valencia-25422/";

    $contexto = stream_context_create([
        "http" => [
            "method" => "GET",
            "header" => "User-Agent: Mozilla/5.0\r\n",
            "timeout" => 25,
            "ignore_errors" => true
        ]
    ]);

    echo "<h2>Comprobación de Sala Moon</h2>";

    $html = @file_get_contents($url, false, $contexto);

    if ($html === false) {
        echo "<p>No se pudo descargar la página.</p>";
        echo "<pre>";
        print_r(error_get_last());
        echo "</pre>";
    } else {
        echo "<p>La página se ha descargado correctamente.</p>";
        echo "<p>Tamaño recibido: " . strlen($html) . " bytes</p>";
    }
}

comprobarRepvblicca();
comprobarMoon();

?>
