<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ProposalExportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProposalExportController extends Controller
{
    /**
     * Download styled Batch Periode Excel XLSX report (Admin only).
     */
    public function batchXlsx(Request $request, ProposalExportService $exportService): StreamedResponse
    {
        $rawSortBy = $request->query('sort_by');
        $sortBy = $rawSortBy !== null && $rawSortBy !== '' ? (string) $rawSortBy : 'date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $scope = (string) $request->query('scope', 'all');
        if (! in_array($scope, ['all', 'available', 'unavailable'], true)) {
            $scope = 'all';
        }

        $filters = [
            'period_year' => $request->query('period_year'),
            'doctor' => $request->query('doctor'),
            'principal' => $request->query('principal'),
            'review_status' => $request->query('review_status'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'search' => $request->query('search'),
            'sort_by' => $sortBy,
            'sort_dir' => $sortDir,
        ];

        $tempPath = $exportService->generateBatchXlsx($filters, $scope);
        $filename = 'rekap_formularium_batch_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->streamDownload(function () use ($tempPath): void {
            $stream = fopen($tempPath, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
            @unlink($tempPath);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download deduplicated vendor-safe export per Principle (single XLSX or all_zip).
     */
    public function principle(Request $request, ProposalExportService $exportService): StreamedResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', Rule::in(['single', 'all_zip'])],
            'principal' => ['required_if:mode,single', 'nullable', 'string', 'max:255'],
        ]);

        $filters = [
            'period_year' => $request->query('period_year'),
            'review_status' => $request->query('review_status'),
            'search' => $request->query('search'),
        ];

        $timestamp = now('Asia/Jakarta')->format('Ymd_His');

        if ($validated['mode'] === 'all_zip') {
            $tempPath = $exportService->generateAllPrinciplesZip($filters);
            $filename = "formularium_per_principle_{$timestamp}.zip";

            return response()->streamDownload(function () use ($tempPath): void {
                $stream = fopen($tempPath, 'rb');
                if ($stream !== false) {
                    fpassthru($stream);
                    fclose($stream);
                }
                @unlink($tempPath);
            }, $filename, [
                'Content-Type' => 'application/zip',
            ]);
        }

        $principal = (string) ($validated['principal'] ?? '');
        $tempPath = $exportService->generatePrincipleXlsx($principal, $filters);
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $principal) ?: 'principle';
        $filename = "formularium_{$safeName}_{$timestamp}.xlsx";

        return response()->streamDownload(function () use ($tempPath): void {
            $stream = fopen($tempPath, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
            @unlink($tempPath);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
