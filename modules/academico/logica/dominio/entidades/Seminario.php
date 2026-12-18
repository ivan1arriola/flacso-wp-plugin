<?php

declare(strict_types=1);

namespace FLACSO\Academico\Dominio\Entidades;

use FLACSO\Academico\Logica\Excepciones\ReglaDeDominioException;

final class Seminario {
    private $id;
    private $nombre;
    private $cargaHoraria;
    public function __construct(int $id, string $nombre, float $cargaHoraria) {
        $this->id = $id;
        $this->setNombre($nombre);
        $this->setCargaHoraria($cargaHoraria);
    }
    public function getId(): int { return $this->id; }
    public function getNombre(): string { return $this->nombre; }
    public function setNombre(string $nombre): void { $nombre = trim($nombre); if ($nombre === '') { throw new ReglaDeDominioException('El nombre del seminario es obligatorio.'); } $this->nombre = $nombre; }
    public function getCargaHoraria(): float { return $this->cargaHoraria; }
    public function setCargaHoraria(float $cargaHoraria): void { if ($cargaHoraria < 0) { throw new ReglaDeDominioException('La carga horaria no puede ser negativa.'); } $this->cargaHoraria = $cargaHoraria; }
}
