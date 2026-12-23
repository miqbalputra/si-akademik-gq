<?php

namespace App\Services;

use setasign\Fpdi\Fpdi;

final class TasmiCertificateBatch extends Fpdi
{
    // FPDF rounds page dimensions to two decimals. The original Word page
    // crosses a pixel boundary at 300 dpi, so retain its full MediaBox.
    protected function _put($s, $newLine = true)
    {
        if ($s === '/MediaBox [0 0 595.32 841.92]') {
            $s = '/MediaBox [0 0 595.32001 841.92004]';
        }

        parent::_put($s, $newLine);
    }
}
