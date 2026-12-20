<?php

namespace App\Support;

use App\Models\Booking;
use App\Queries\BookingReport;
use Illuminate\Http\Response;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A BookingReport as a CSV file (for Excel) or a PDF. */
class ReportExport
{
    private const PDF_ROWS = 500;

    public function __construct(private BookingReport $report, private bool $withCustomer = true) {}

    public function csv(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF"); // tells Excel that this is UTF-8, for Bangla names
            $put = fn (array $row) => fputcsv($file, array_map(self::safe(...), $row), escape: '');

            $put(['Booking', 'Event date', 'Time', 'Venue', 'Space', ...($this->withCustomer ? ['Customer'] : []), 'Guests', 'Status', 'Total (BDT)', 'Down payment (BDT)', 'Commission (BDT)', 'Owner earns (BDT)']);
            foreach ($this->report->each() as $booking) {
                /** @var Booking $booking */
                $put([
                    $booking->booking_code, $booking->booking_date->toDateString(), $booking->timeLabel(), $booking->venue->name, $booking->space->name,
                    ...($this->withCustomer ? [$booking->customer->name] : []),
                    $booking->guest_count, $booking->status->label(), $booking->total_price, $booking->down_payment_amount,
                    number_format((float) $booking->commission_due, 2, '.', ''), number_format((float) $booking->earned, 2, '.', ''),
                ]);
            }
            fclose($file);
        }, $this->name('csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(string $title): Response
    {
        $bookings = $this->report->bookings()->limit(self::PDF_ROWS + 1)->get();
        $html = view('reports.pdf', [
            'title' => $title, 'report' => $this->report, 'totals' => $this->report->totals(), 'withCustomer' => $this->withCustomer,
            'bookings' => $bookings->take(self::PDF_ROWS), 'cut' => $bookings->count() > self::PDF_ROWS,
        ])->render();

        $pdf = new Mpdf([
            'tempDir' => storage_path('framework/cache/mpdf'),
            'format' => 'A4-L',
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 16,
            // FreeSerif has ৳ and joins Bangla letters. Its bold style has neither, so bold uses the same file.
            'fontdata' => ['report' => ['R' => 'FreeSerif.ttf', 'B' => 'FreeSerif.ttf', 'useOTL' => 0xFF]],
            'default_font' => 'report', 'default_font_size' => 9,
        ]);
        $pdf->defaultfooterfontstyle = ''; // the default is bold italic, which this font doesn't have
        $pdf->defaultfooterline = 0;
        $pdf->SetTitle($title);
        $pdf->SetFooter(config('app.name').'||Page {PAGENO} of {nbpg}');
        $pdf->WriteHTML($html);

        return response($pdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->name('pdf').'"',
        ]);
    }

    private function name(string $extension): string
    {
        return "bookings-{$this->report->from->toDateString()}-to-{$this->report->to->toDateString()}.$extension";
    }

    /** Excel runs text that starts with = + - or @ as a formula, and customers choose their own names. */
    private static function safe(mixed $value): string
    {
        $value = (string) $value;

        return ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
