<?php

namespace App\Services\Quotes;

use App\Models\Quote;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The quote as a PDF, in the language of the request. mPDF joins Arabic letters and lays the page out from
 * right to left, which DomPDF cannot do. Only the characters used are embedded, so a file stays small.
 */
class QuotePdf
{
    public function render(Quote $quote): string
    {
        $quote->loadMissing(['items', 'company', 'deal.contact', 'creator:id,name,email']);

        $mpdf = new Mpdf([
            'format' => 'A4',
            'margin_left' => 16,
            'margin_right' => 16,
            'margin_top' => 16,
            'margin_bottom' => 22,
            'margin_footer' => 10,
            'tempDir' => storage_path('framework/cache'), // mPDF adds its own "mpdf" folder and caches the parsed fonts there
            'fontDir' => [resource_path('fonts/pdf'), base_path('vendor/mpdf/mpdf/ttfonts')],
            'fontdata' => [
                // useOTL switches on the font's own rules for joining Arabic letters.
                'crmdocument' => ['R' => 'CrmDocument-Regular.ttf', 'B' => 'CrmDocument-Bold.ttf', 'useOTL' => 0xFF],
            ] + (new FontVariables)->getDefaults()['fontdata'],
            'default_font' => 'crmdocument', // Arabic and Latin in one file, see resources/fonts/pdf/FONTLOG.txt
            // Anything rarer (Greek, Cyrillic…) comes from a font that ships with mPDF.
            'useSubstitutions' => true,
            'backupSubsFont' => ['dejavusanscondensed'],
        ]);
        $mpdf->SetDirectionality(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
        $mpdf->showWatermarkText = true; // the view sets the text, and only for drafts
        $mpdf->WriteHTML(view('pdf.quote', ['quote' => $quote])->render());

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
