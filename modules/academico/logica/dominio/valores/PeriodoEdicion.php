<?php

declare(strict_types=1);

namespace FLACSO\Academico\Dominio\Valores;

use FLACSO\Academico\Logica\Excepciones\ReglaDeDominioException;

final class PeriodoEdicion {
    private $anio;

    public function __construct(int $anio) {
        if ($anio < 2000 || $anio > 2200) {
            throw new ReglaDeDominioException('El período de edición no es válido.');
        }
        $this->anio = $anio;
    }

    public function getAnio(): int { return $this->anio; }
    public function getEtiqueta(): string { return 'Edición ' . $this->anio; }
}
