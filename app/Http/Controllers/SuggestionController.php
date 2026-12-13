<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AutocompleteService;
use App\Services\FormularySessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuggestionController extends Controller
{
    public function __construct(
        private readonly FormularySessionService $session
    ) {}

    /**
     * Return autocomplete doctor suggestions.
     */
    public function doctors(Request $request, AutocompleteService $service): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            return response()->json(['data' => []]);
        }

        return response()->json(['data' => $service->suggestDoctors($query)]);
    }

    /**
     * Return autocomplete medicine suggestions.
     */
    public function medicines(Request $request, AutocompleteService $service): JsonResponse
    {
        if ($this->session->isDoctor($request) && ! $this->session->canDoctorEdit($request)) {
            abort(403, 'Akses saran obat hanya tersedia selama periode pengisian aktif.');
        }

        $query = (string) $request->query('q', '');

        if ($this->session->isDoctor($request)) {
            $periodYear = $this->session->periodYear($request);
            $excludeDoctorId = $this->session->doctorId($request);
        } else {
            $periodYearParam = $request->query('period_year');
            $periodYear = is_numeric($periodYearParam) ? (int) $periodYearParam : null;
            $excludeDoctorId = null;
        }

        $data = $service->suggestMedicines(
            query: $query,
            periodYear: $periodYear,
            excludeDoctorId: $excludeDoctorId
        );

        return response()->json(['data' => $data]);
    }

    /**
     * Return autocomplete principal suggestions.
     */
    public function principals(Request $request, AutocompleteService $service): JsonResponse
    {
        if ($this->session->isDoctor($request) && ! $this->session->canDoctorEdit($request)) {
            abort(403, 'Akses saran principle hanya tersedia selama periode pengisian aktif.');
        }

        $query = (string) $request->query('q', '');
        $data = $service->suggestPrincipals($query);

        return response()->json(['data' => $data]);
    }
}
