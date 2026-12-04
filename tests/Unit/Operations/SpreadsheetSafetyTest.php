<?php

namespace Tests\Unit\Operations;

use App\Services\LayananLaporanPenjualan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpreadsheetSafetyTest extends TestCase
{
    #[DataProvider('cells')]
    public function test_export_cells_preserve_text_without_executable_formulas(mixed $input, string $expected): void
    {
        $this->assertSame($expected, LayananLaporanPenjualan::sanitizeSpreadsheetCell($input));
    }

    public static function cells(): array
    {
        return [
            'null' => [null, ''],
            'empty' => ['', ''],
            'unicode delimiters quotes and newline' => ["Kue; \"cokelat\"\n日本", "Kue; \"cokelat\"\n日本"],
            'number' => [12000, '12000'],
            'equals' => ['=SUM(A1)', "'=SUM(A1)"],
            'plus after whitespace' => ['  +CMD()', "'  +CMD()"],
            'negative formula' => ['-1+2', "'-1+2"],
            'at formula' => ['@SUM(A1)', "'@SUM(A1)"],
            'tab prefix' => ["\ttext", "'\ttext"],
            'carriage return prefix' => ["\rtext", "'\rtext"],
            'newline hidden formula' => ["\n =1", "'\n =1"],
        ];
    }
}
