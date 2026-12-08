<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Report a visitor post (horses/tools for sale, farriers, transfer board, jockeys, trainers), or report
 * or correct a stable, from the app, for an admin to look at (admin → Mobile app → Reports). Anonymous, like browsing.
 */
class ReportController extends Controller
{
    /**
     * Report a post
     *
     * `section` is one of horses-for-sale, tools-for-sale, farriers, transfer-board, jockeys, trainers, stables; only
     * posts visitors can see. A stable needs `details` (what to correct). Reporting the same post again from the same install (`X-Install-Id`;
     * the same address without one) adds nothing; for a stable, only the same text again.
     *
     * @unauthenticated
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', 'string', Rule::in(array_keys(ContentReport::SECTIONS))],
            'id' => ['required', 'integer'],
            'reason' => ['required', 'string', Rule::in(ContentReport::REASONS)],
            /** What is wrong, in the visitor's words. */
            'details' => ['nullable', 'required_if:section,stables', 'string', 'max:1000'],
            /** The sender's phone, so an admin can check with them. */
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        ContentReport::submit($request, $data['section'], (int) $data['id'], $data);

        return response()->json(['message' => __($data['section'] === 'stables' ? 'stables.report.sent' : 'api.reports.sent')], 201);
    }
}
