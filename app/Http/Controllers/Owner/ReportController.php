<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Queries\BookingReport;
use App\Support\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $report = $this->report($request);

        return view('reports.index', [
            'forAdmin' => false,
            'withCustomer' => true,
            'report' => $report,
            'totals' => $report->totals(),
            'months' => $report->months(),
            'venues' => $report->venues(),
            'bookings' => $report->bookings()->paginate(20)->withQueryString(),
            'venueOptions' => $request->user()->venues()->withTrashed()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        return (new ReportExport($this->report($request)))->csv();
    }

    public function pdf(Request $request): Response
    {
        $owner = $request->user();

        return (new ReportExport($this->report($request)))->pdf('Bookings of '.($owner->ownerProfile?->business_name ?? $owner->name));
    }

    private function report(Request $request): BookingReport
    {
        return BookingReport::fromRequest($request, $request->user());
    }
}
