<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTechnicianIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isApprovedTechnician()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your technician account is pending administrator approval.',
                    'error_code' => 'TECHNICIAN_NOT_APPROVED',
                    'errors' => [],
                ], Response::HTTP_FORBIDDEN);
            }

            if ($user?->isTechnician()) {
                return redirect()->route('technician.dashboard')
                    ->with('error', 'Only approved technicians can accept complaints or start maintenance jobs.');
            }

            abort(Response::HTTP_FORBIDDEN, 'Only approved technicians can perform this action.');
        }

        return $next($request);
    }
}
