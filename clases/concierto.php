<?php
class Concierto
{
    private $nombre;
    private $fecha;
    private $idSala;
    private $idArtista;
    private $enlace;

    public function __construct($nombre, $fecha, $idSala, $idArtista = null, $enlace = "")
    {
        $this->nombre = $nombre;
        $this->fecha = $fecha;
        $this->idSala = (int) $idSala;
        $this->idArtista = $idArtista;
        $this->enlace = $enlace;
    }

    public function guardar(PDO $pdo)
    {
        if (trim($this->nombre) === "" || trim($this->fecha) === "" || $this->idSala <= 0) {
            throw new InvalidArgumentException("Nombre, fecha y sala son obligatorios.");
        }

        $sql = "INSERT INTO concierto (nombre, fecha, enlace, id_artista, id_sala)
                VALUES (:nombre, :fecha, :enlace, :artista, :sala)
                ON CONFLICT (nombre, id_sala, fecha) DO NOTHING";
        $pdo->prepare($sql)->execute([
            ":nombre"  => $this->nombre,
            ":fecha"   => $this->fecha,
            ":enlace"  => $this->enlace,
            ":artista" => $this->idArtista,
            ":sala"    => $this->idSala
        ]);
    }

    public static function listarProximos(PDO $pdo)
    {
        return $pdo->query("SELECT c.nombre, c.fecha, c.enlace,
                                   s.nombre AS sala_nombre, a.nombre AS artista
                            FROM concierto c
                            JOIN sala s ON s.id_sala = c.id_sala
                            LEFT JOIN artista a ON a.id_artista = c.id_artista
                            WHERE c.fecha >= CURRENT_DATE
                            ORDER BY c.fecha ASC")->fetchAll(PDO::FETCH_ASSOC);
    }
}