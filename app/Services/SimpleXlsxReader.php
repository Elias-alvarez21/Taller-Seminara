<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class SimpleXlsxReader
{
    /**
     * @return array{0: array<int, string>, 1: iterable<int, array<int, mixed>>}
     */
    public function read(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException('El archivo XLSX no existe: ' . $path);
        }

        $zip = new ZipArchive();
        $opened = $zip->open($path);
        $tempCopy = null;
        if ($opened !== true) {
            // Some Windows processes keep a shared/read lock that breaks ZipArchive::open; copy to temp for read-only import.
            $tempCopy = $this->copyToTemp($path);
            $opened = $zip->open($tempCopy);
        }
        if ($opened !== true) {
            if ($tempCopy !== null && is_file($tempCopy)) {
                @unlink($tempCopy);
            }
            throw new RuntimeException('No se pudo abrir el archivo XLSX (codigo ' . $opened . '): ' . $path);
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetName = $this->resolveSheetName($zip);
            $sheetXml = $zip->getFromName($sheetName);
            if ($sheetXml === false) {
                throw new RuntimeException('No se encontro la hoja principal en el XLSX.');
            }

            $reader = $this->readRows($sheetXml, $sharedStrings);
            if (!$reader->valid()) {
                throw new RuntimeException('El XLSX no tiene fila de encabezados.');
            }

            $header = $reader->current();
            if (!is_array($header)) {
                throw new RuntimeException('El XLSX no tiene fila de encabezados.');
            }

            $headers = array();
            foreach ($header as $value) {
                $headers[] = trim((string) $value);
            }
            $reader->next();

            $rows = (function () use ($reader): \Generator {
                while ($reader->valid()) {
                    yield $reader->current();
                    $reader->next();
                }
            })();

            return array($headers, $rows);
        } finally {
            $zip->close();
            if ($tempCopy !== null && is_file($tempCopy)) {
                @unlink($tempCopy);
            }
        }
    }

    private function copyToTemp(string $path): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'lcp_xlsx_');
        if ($temp === false) {
            throw new RuntimeException('No se pudo crear archivo temporal para leer el XLSX.');
        }
        $tempXlsx = $temp . '.xlsx';
        @unlink($temp);
        if (!@copy($path, $tempXlsx)) {
            throw new RuntimeException('No se pudo copiar el XLSX a un temporal para lectura: ' . $path);
        }
        return $tempXlsx;
    }

    private function resolveSheetName(ZipArchive $zip): string
    {
        $preferred = 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($preferred) !== false) {
            return $preferred;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1) {
                return $name;
            }
        }

        throw new RuntimeException('No se encontraron hojas en el XLSX.');
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false || $xml === '') {
            return array();
        }

        $sx = $this->loadXml($xml, 'sharedStrings.xml');
        $sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $items = $sx->xpath('//m:si');
        $result = array();
        if (!is_array($items)) {
            return $result;
        }

        foreach ($items as $si) {
            $si->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $texts = $si->xpath('.//m:t');
            $value = '';
            if (is_array($texts)) {
                foreach ($texts as $text) {
                    $value .= (string) $text;
                }
            }
            $result[] = $value;
        }

        return $result;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return \Generator<int, array<int, mixed>>
     */
    private function readRows(string $sheetXml, array $sharedStrings): \Generator
    {
        $sx = $this->loadXml($sheetXml, 'sheet xml');
        $sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = $sx->xpath('//m:sheetData/m:row');
        if (!is_array($rows)) {
            return;
        }

        foreach ($rows as $row) {
            $row->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $cells = $row->xpath('./m:c');
            $values = array();
            $maxIndex = -1;
            if (is_array($cells)) {
                foreach ($cells as $cell) {
                    $ref = (string) $cell['r'];
                    $index = $this->columnIndexFromRef($ref);
                    $values[$index] = $this->readCellValue($cell, $sharedStrings);
                    if ($index > $maxIndex) {
                        $maxIndex = $index;
                    }
                }
            }

            if ($maxIndex < 0) {
                yield array();
                continue;
            }

            $rowValues = array();
            for ($i = 0; $i <= $maxIndex; $i++) {
                $rowValues[] = array_key_exists($i, $values) ? $values[$i] : null;
            }
            yield $rowValues;
        }
    }

    /**
     * @param array<int, string> $sharedStrings
     */
    private function readCellValue(\SimpleXMLElement $cell, array $sharedStrings): mixed
    {
        $type = (string) $cell['t'];
        if ($type === 'inlineStr') {
            $cell->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $texts = $cell->xpath('.//m:t');
            $value = '';
            if (is_array($texts)) {
                foreach ($texts as $text) {
                    $value .= (string) $text;
                }
            }
            return $value;
        }

        $value = isset($cell->v) ? (string) $cell->v : null;
        if ($value === null) {
            return null;
        }

        if ($type === 's') {
            $index = (int) $value;
            return array_key_exists($index, $sharedStrings) ? $sharedStrings[$index] : '';
        }

        if ($type === 'b') {
            return $value === '1';
        }

        if ($type === 'n' || $type === '') {
            if (preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
                if (strpos($value, '.') !== false) {
                    return (float) $value;
                }
                return (int) $value;
            }
            return $value;
        }

        return $value;
    }

    private function columnIndexFromRef(string $ref): int
    {
        if (preg_match('/([A-Z]+)/', strtoupper($ref), $matches) !== 1) {
            return 0;
        }
        $letters = $matches[1];
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }
        return $index - 1;
    }

    private function loadXml(string $xml, string $label): \SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $sx = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($sx === false) {
            throw new RuntimeException('No se pudo leer XML interno del XLSX: ' . $label);
        }
        return $sx;
    }
}
