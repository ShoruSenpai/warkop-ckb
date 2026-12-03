<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Reports\PdfReportRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceReportController extends Controller
{
    public function overview(Request $request, AttendanceReportService $reports): JsonResponse
    {
        $filters = $this->periodFilters($request);

        return response()->json([
            'success' => true,
            'message' => 'Get Attendance Report Overview',
            'data' => $reports->overview($filters),
        ]);
    }

    public function index(Request $request, AttendanceReportService $reports): JsonResponse
    {
        $filters = $request->validate([
            ...$this->periodRules(),
            'employee_id' => ['sometimes', 'integer', 'exists:employees,id'],
            'position' => ['sometimes', 'string', 'max:50'],
            'status' => ['sometimes', 'in:on_time,late'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $records = $reports->history($filters);
        $positionOptions = Employee::query()
            ->whereNotNull('position')
            ->where('position', '<>', '')
            ->distinct()
            ->orderBy('position')
            ->pluck('position')
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Get Attendance Report History',
            'data' => $records->items(),
            'meta' => [
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'from' => $records->firstItem(),
                'to' => $records->lastItem(),
                'position_options' => $positionOptions,
            ],
        ]);
    }

    public function show(string $attendance, AttendanceReportService $reports): JsonResponse
    {
        $record = Attendance::query()->with('employee')->findOrFail($attendance);

        return response()->json([
            'success' => true,
            'message' => 'Get Attendance Report Detail',
            'data' => $reports->detail($record),
        ]);
    }

    public function pdf(
        Request $request,
        AttendanceReportService $reports,
        PdfReportRenderer $renderer,
    ) {
        $filters = $request->validate([
            ...$this->periodRules(),
            'chart_period' => ['sometimes', 'in:today,week,month,year,custom'],
            'chart_from' => ['required_if:chart_period,custom', 'required_with:chart_to', 'date_format:Y-m-d'],
            'chart_to' => ['required_if:chart_period,custom', 'required_with:chart_from', 'date_format:Y-m-d', 'after_or_equal:chart_from'],
        ]);
        $filters['chart_period'] = $filters['chart_period'] ?? $filters['period'] ?? 'month';
        if ($filters['chart_period'] === 'custom') {
            $filters['chart_from'] = $filters['chart_from'] ?? $filters['from'];
            $filters['chart_to'] = $filters['chart_to'] ?? $filters['to'];
        }
        $data = $reports->pdfData($filters);

        return $renderer->download('pdf.reports.attendance', [
            'reportTitle' => 'Laporan Presensi',
            'reportingPeriod' => $data['reporting_period'],
            'chartPeriodLabel' => $data['chart_period_label'],
            'metrics' => $data['metrics'],
            'chartConfiguration' => [
                'type' => 'line',
                'label' => 'Jumlah presensi',
                'metric' => 'transactions',
                'labels' => $data['chart']['labels'],
                'datasets' => [
                    ['label' => 'Tepat Waktu', 'data' => $data['chart']['series']['on_time'], 'color' => '#287a56'],
                    ['label' => 'Terlambat', 'data' => $data['chart']['series']['late'], 'color' => '#8b5a16'],
                    ['label' => 'Tidak Hadir', 'data' => $data['chart']['series']['absent'], 'color' => '#c7484e'],
                ],
            ],
            'records' => $data['records'],
        ], 'laporan-presensi');
    }

    private function periodFilters(Request $request): array
    {
        return $request->validate($this->periodRules());
    }

    private function periodRules(): array
    {
        return [
            'period' => ['sometimes', 'in:today,week,month,year,custom'],
            'from' => ['required_if:period,custom', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
