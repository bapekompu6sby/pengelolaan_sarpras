<?php
// app/Exports/RuanganMultiMonthExport.php
namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RuanganMultiMonthExport implements Export, WithMultipleSheets
{
    public function __construct(
        private Carbon $startMonth,
        private int $months = 1,
        private ?string $templatePath = null
    ) {}

    public function sheets(): array
    {
        $sheets = [];
        for ($i = 0; $i < $this->months; $i++) {
            $month = (clone $this->startMonth)->addMonths($i);
            $sheets[] = new RuanganMonthMatrixSheet($month, $this->templatePath);
        }
        return $sheets;
    }
}
