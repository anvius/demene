<?php

namespace App;

use DateTimeImmutable;
use DateTimeZone;

class Domain
{
    public function __construct(
        public readonly string $dominio,
        public readonly string $keyword,
        public readonly string $extension,
        public readonly bool $isSpanish,
        public readonly int $precio,
        public readonly ?string $moneda,
        public readonly string $plataforma,
        public readonly DateTimeImmutable $fecha,
        public readonly string $cadenaOriginal,
        public readonly int $longitud,
        public readonly bool $esIdn,
        public readonly bool $tieneNumeros,
        public readonly bool $tieneGuiones
    ) {}

    /**
     * Convierte el objeto a un array simple para la salida CSV.
     */
    public function toCsvArray(): array
    {
        return [
            $this->dominio,
            $this->keyword,
            $this->extension,
            $this->precio,
            $this->moneda ?? 'N/A',
            $this->fecha->getTimestamp(),
            str_replace(',', ';', $this->plataforma),
            $this->isSpanish ? 1 : 0,
            $this->longitud,
            $this->esIdn ? 1 : 0,
            $this->tieneNumeros ? 1 : 0,
            $this->tieneGuiones ? 1 : 0,
        ];
    }
    
    /**
     * Convierte el objeto a un array asociativo para guardarlo en el estado JSON.
     */
    public function toStateArray(): array
    {
        $vars = get_object_vars($this);
        // Sobreescribimos la fecha para guardarla como un simple timestamp.
        $vars['fecha'] = $this->fecha->getTimestamp();
        return $vars;
    }

    /**
     * Crea un objeto Domain desde un array asociativo (leído del estado JSON).
     */
    public static function fromStateArray(array $data): self
    {
        return new self(
            dominio: $data['dominio'],
            keyword: $data['keyword'],
            extension: $data['extension'],
            isSpanish: $data['isSpanish'],
            precio: $data['precio'],
            moneda: $data['moneda'],
            plataforma: $data['plataforma'],
            // Leemos el timestamp (int) y creamos el objeto DateTimeImmutable.
            fecha: (new DateTimeImmutable())->setTimestamp($data['fecha']),
            cadenaOriginal: $data['cadenaOriginal'],
            longitud: $data['longitud'],
            esIdn: $data['esIdn'],
            tieneNumeros: $data['tieneNumeros'],
            tieneGuiones: $data['tieneGuiones']
        );
    }
}
