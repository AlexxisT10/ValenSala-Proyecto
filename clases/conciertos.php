<?php
session_start();
$dir = is_dir(__DIR__ . "/clases") ? __DIR__ . "/clases/" : __DIR__ . "/";
require_once $dir . "conexion.php";
require_once $dir . "Concierto.php";

$pdo = conectar();
$conciertos = Concierto::listarProximos($pdo);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Conciertos · ValenSala</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header class="header">
        <a class="logo" href="/">ValenSala</a>
        <a class="pill" href="salas.php">Ver salas</a>
    </header>

    <main class="main main--top">
        <section class="salas">
            <h1>Próximos conciertos</h1>
            <p class="lead">La música en directo que viene a Valencia.</p>

            <?php if (count($conciertos) === 0): ?>
                <p class="lead">Todavía no hay conciertos.</p>
            <?php else: ?>
                <div class="salas-grid">
                    <?php foreach ($conciertos as $c): ?>
                        <article class="sala-card">
                            <h2><?= htmlspecialchars($c["nombre"]) ?></h2>
                            <p><?= htmlspecialchars($c["sala_nombre"]) ?></p>
                            <span class="sala-aforo"><?= date("d/m/Y", strtotime($c["fecha_hora"])) ?></span>
                            <?php if (!empty($c["enlace"])): ?>
                                <a class="link" href="<?= htmlspecialchars($c["enlace"]) ?>"
                                   target="_blank" rel="noopener">Ver entradas</a>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="footer">
        <strong>ValenSala · Tu próxima noche empieza aquí.</strong>
        <nav>
            <a href="/privacidad">Privacidad</a>
            <a href="/ayuda">¿Necesitas ayuda?</a>
        </nav>
    </footer>
</body>
</html>