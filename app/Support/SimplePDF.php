<?php

namespace App\Support;

use Illuminate\Http\Response;

// Generador de PDF básico sin librerías externas.
// Tamaño CARTA (612 x 792 pt). El texto largo se divide en varias líneas y las tablas se ajustan
// automáticamente al ancho de la hoja, por lo que nada se sale de la página.
class SimplePDF
{
    private const ANCHO  = 612;
    private const ALTO   = 792;
    private const MARGEN = 50;
    private const CHARS_TABLA = 92; // Courier 9 pt = 5.4 pt por letra -> 92 letras = 497 pt (cabe en 512 pt)

    private $paginas = [];
    private $paginaActual = [];
    private $y = 0;

    private function escapar($texto)
    {
        $convertido = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $texto);
        if ($convertido === false) $convertido = $texto;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $convertido);
    }

    // Divide un texto en líneas de máximo $max letras sin cortar palabras (salvo palabras larguísimas)
    private function envolver(string $texto, int $max): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($texto === '') return [''];

        $lineas = [];
        $actual = '';
        foreach (explode(' ', $texto) as $palabra) {
            while (mb_strlen($palabra) > $max) {
                if ($actual !== '') { $lineas[] = $actual; $actual = ''; }
                $lineas[] = mb_substr($palabra, 0, $max);
                $palabra = mb_substr($palabra, $max);
            }
            if ($palabra === '') continue;
            $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            if (mb_strlen($prueba) <= $max) {
                $actual = $prueba;
            } else {
                $lineas[] = $actual;
                $actual = $palabra;
            }
        }
        if ($actual !== '') $lineas[] = $actual;
        return $lineas;
    }

    private function agregarLinea($texto, $tamano = 11, $fuente = 'F2')
    {
        $avance = $tamano + 3;
        if (!empty($this->paginaActual) && ($this->y - $avance) < (self::MARGEN + 5)) {
            $this->nuevaPagina();
        }
        $primera = empty($this->paginaActual);
        $this->y = $primera ? (self::ALTO - self::MARGEN) : ($this->y - $avance);
        $this->paginaActual[] = [$this->escapar($texto), $tamano, $fuente, $primera ? 0 : $avance];
    }

    private function nuevaPagina()
    {
        $this->paginas[] = $this->paginaActual;
        $this->paginaActual = [];
    }

    public function titulo($texto)
    {
        foreach ($this->envolver((string) $texto, 48) as $l) {
            $this->agregarLinea($l, 16, 'F1');
        }
        $this->agregarLinea('', 6, 'F2');
    }

    public function subtitulo($texto)
    {
        foreach ($this->envolver((string) $texto, 92) as $l) {
            $this->agregarLinea($l, 10, 'F2');
        }
        $this->agregarLinea('', 6, 'F2');
    }

    // Reduce proporcionalmente las columnas si no caben en el ancho de la hoja
    private function ajustar(array $anchos): array
    {
        $n = count($anchos);
        $disponible = self::CHARS_TABLA - 2 * $n;
        $suma = array_sum($anchos);
        if ($suma <= $disponible) return $anchos;

        $factor = $disponible / $suma;
        return array_map(fn ($a) => max(4, (int) floor($a * $factor)), $anchos);
    }

    private function rellenar(string $texto, int $ancho): string
    {
        return $texto . str_repeat(' ', max(0, $ancho - mb_strlen($texto)));
    }

    private function emitirFila(array $columnas, array $anchos, string $fuente)
    {
        $celdas = [];
        $alto = 1;
        foreach ($columnas as $i => $col) {
            $celdas[$i] = $this->envolver((string) $col, $anchos[$i]);
            $alto = max($alto, count($celdas[$i]));
        }
        for ($k = 0; $k < $alto; $k++) {
            $linea = '';
            foreach ($celdas as $i => $lineas) {
                $linea .= $this->rellenar($lineas[$k] ?? '', $anchos[$i] + 2);
            }
            $this->agregarLinea(rtrim($linea), 9, $fuente);
        }
    }

    public function encabezadoTabla($columnas, $anchos)
    {
        $anchos = $this->ajustar($anchos);
        $this->emitirFila($columnas, $anchos, 'F3');
        $this->agregarLinea(str_repeat('-', min(array_sum($anchos) + 2 * count($anchos) - 2, self::CHARS_TABLA)), 9, 'F4');
    }

    public function filaTabla($columnas, $anchos)
    {
        $this->emitirFila($columnas, $this->ajustar($anchos), 'F4');
    }

        // Recuadro informativo (borde en caracteres; ocupa exactamente el ancho útil de la hoja)
    public function caja(string $titulo, array $parrafos, int $ancho = 88)
    {
        $borde = '+' . str_repeat('-', $ancho + 2) . '+';
        $this->agregarLinea($borde, 9, 'F4');
        $this->agregarLinea('| ' . $this->rellenar($titulo, $ancho) . ' |', 9, 'F3');
        $this->agregarLinea($borde, 9, 'F4');
        foreach ($parrafos as $parrafo) {
            foreach ($this->envolver($parrafo, $ancho) as $linea) {
                $this->agregarLinea('| ' . $this->rellenar($linea, $ancho) . ' |', 9, 'F4');
            }
        }
        $this->agregarLinea($borde, 9, 'F4');
    }

    public function espacio()
    {
        $this->agregarLinea('', 8, 'F2');
    }

    // Devuelve la respuesta HTTP de descarga
    public function descargar($nombreArchivo): Response
    {
        if (!empty($this->paginaActual)) $this->nuevaPagina();
        if (empty($this->paginas)) $this->nuevaPagina();

        $objetos = [];
        $objetos[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        $numPaginas = count($this->paginas);
        $kids = [];
        $numObjActual = 7;
        $paginaObjNums = [];
        $contenidoObjNums = [];

        for ($i = 0; $i < $numPaginas; $i++) {
            $paginaObjNums[$i] = $numObjActual;
            $contenidoObjNums[$i] = $numObjActual + 1;
            $kids[] = $numObjActual . " 0 R";
            $numObjActual += 2;
        }

        $objetos[2] = "<< /Type /Pages /Kids [" . implode(" ", $kids) . "] /Count $numPaginas >>";
        $objetos[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objetos[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objetos[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>";
        $objetos[6] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>";

        foreach ($this->paginas as $i => $lineas) {
            $stream = "BT\n";
            $primera = true;
            foreach ($lineas as $l) {
                list($texto, $tamano, $fuente, $avance) = $l;
                $stream .= "/$fuente $tamano Tf\n";
                if ($primera) {
                    $stream .= self::MARGEN . " " . (self::ALTO - self::MARGEN) . " Td\n";
                    $primera = false;
                } else {
                    $stream .= "0 -$avance Td\n";
                }
                $stream .= "($texto) Tj\n";
            }
            $stream .= "ET";
            $stream .= "\nBT\n/F2 8 Tf\n270 30 Td\n(Pagina " . ($i + 1) . " de " . $numPaginas . ") Tj\nET";

            $objetos[$paginaObjNums[$i]] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 " . self::ANCHO . " " . self::ALTO . "] "
                . "/Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R /F4 6 0 R >> >> "
                . "/Contents " . $contenidoObjNums[$i] . " 0 R >>";

            $objetos[$contenidoObjNums[$i]] = "<< /Length " . strlen($stream) . " >>\nstream\n$stream\nendstream";
        }

        ksort($objetos);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objetos as $num => $contenido) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "$num 0 obj\n$contenido\nendobj\n";
        }

        $xrefStart = strlen($pdf);
        $totalObjs = max(array_keys($objetos)) + 1;
        $pdf .= "xref\n0 $totalObjs\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $off = $offsets[$i] ?? 0;
            $pdf .= str_pad($off, 10, "0", STR_PAD_LEFT) . " 00000 n \n";
        }
        $pdf .= "trailer\n<< /Size $totalObjs /Root 1 0 R >>\nstartxref\n$xrefStart\n%%EOF";

        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $nombreArchivo . '"',
            'Content-Length'      => strlen($pdf),
        ]);
    }
}
