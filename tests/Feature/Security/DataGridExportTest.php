<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Webkul\Admin\DataGrids\Contact\PersonDataGrid;

uses(DatabaseTransactions::class);

it('preserves spreadsheet text and numeric cells in the exported file', function (string $format) {
    $grid = app(PersonDataGrid::class);
    $values = ['=1+1', '+Office', '-Office', '@Office', "\tOffice", "\rOffice", '  =1+1', 'North', -12];
    $query = DB::table('users')->where('id', getDefaultAdmin()->id)->orderBy('id');

    foreach ($values as $i => $value) {
        $index = 'field_'.$i;
        $grid->addColumn(['index' => $index, 'label' => $index, 'type' => 'string', 'exportable' => true]);
        $query->selectRaw((is_int($value) ? 'CAST(? AS SIGNED)' : '?').' AS '.$index, [$value]);
    }

    $grid->setQueryBuilder($query);
    $grid->setExportFile($format);
    $file = $grid->downloadExportFile()->getFile()->getPathname();

    // PhpSpreadsheet normalizes carriage returns in text cells when it binds them.
    $expectedValues = array_map(fn ($value) => is_string($value) ? str_replace("\r", "\n", $value) : $value, $values);

    try {
        if ($format === 'csv') {
            $stream = fopen($file, 'rb');
            fgetcsv($stream, escape: '');
            $row = fgetcsv($stream, escape: '');
            fclose($stream);
            expect($row)->toBe([...array_map(fn ($value) => "'".$value, array_slice($expectedValues, 0, 7)), 'North', '-12']);

            return;
        }

        $sheet = IOFactory::load($file)->getActiveSheet();
        foreach ($expectedValues as $i => $value) {
            $cell = $sheet->getCell([$i + 1, 2]);
            expect($cell->getValue())->toEqual($value)
                ->and($cell->getDataType())->toBe(is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
    } finally {
        unlink($file);
    }
})->with(['csv', 'xls', 'xlsx']);
