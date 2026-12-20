<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Queries\BookingReport;
use App\Support\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The whole platform. Customers' names are only shown to those who may also see the bookings. */
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $report = BookingReport::fromRequest($request);

        return view('reports.index', [
            'forAdmin' => true,
            'withCustomer' => $request->user()->can('bookings.view'),
            'report' => $report,
            'totals' => $report->totals(),
            'months' => $report->months(),
            'venues' => $report->venues(),
            'bookings' => $report->bookings()->paginate(20)->withQueryString(),
            'venueOptions' => Venue::withTrashed()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        return $this->export($request)->csv();
    }

    public function pdf(Request $request): Response
    {
        return $this->export($request)->pdf('Bookings on '.config('app.name'));
    }

    private function export(Request $request): ReportExport
    {
        return new ReportExport(BookingReport::fromRequest($request), $request->user()->can('bookings.view'));
    }
}
