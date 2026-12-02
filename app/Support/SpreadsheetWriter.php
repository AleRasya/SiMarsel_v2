<?php

namespace App\Support;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Writes titled sections of rows to an XLSX file, one sheet per section.
 * Rows may be any iterable, so a large section can be streamed instead of held in memory.
 */
class SpreadsheetWriter
{
    /**
     * @param  array<string, iterable<list<string|int|float|null>>>  $sections  Section title => rows.
     */
    public function xlsx(array $sections, string $path): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        foreach (array_keys($sections) as $index => $title) {
            $sheet = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($title);

            foreach ($sections[$title] as $row) {
                $writer->addRow($this->row($row));
            }
        }

        $writer->close();
    }

    /**
     * One table without a title in one sheet: the first row is the header. The rows are streamed, so a long list never
     * sits in memory as a whole.
     *
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public function table(iterable $rows, string $path, string $sheetName): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheetName);

        foreach ($rows as $row) {
            $writer->addRow($this->row($row));
        }

        $writer->close();
    }

    /**
     * OpenSpout turns a string starting with "=" into a formula, so such text is forced into a string cell.
     *
     * @param  list<string|int|float|null>  $values
     */
    private function row(array $values): Row
    {
        return new Row(array_map(
            fn (mixed $value) => is_string($value) && str_starts_with($value, '=') ? new StringCell($value) : Cell::fromValue($value),
            array_values($values),
        ));
    }
}
