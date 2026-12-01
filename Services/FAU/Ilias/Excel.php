<?php

namespace FAU\Ilias;

class Excel extends \ilExcel
{
    // fau: memberExport - enable text wrapping in Excel cells
    public function setWrapText(string $coordinates): void
    {
        $this->workbook->getActiveSheet()->getStyle($coordinates)->getAlignment()->setWrapText(true);
    }
    // fau.
}
