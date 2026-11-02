<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Services\CheckoutPointService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CheckoutPointController extends Controller
{
    public function update(Request $request, Enrollment $enrollment, CheckoutPointService $service): RedirectResponse
    {
        abort_unless($enrollment->student_id === $request->user()->id, 403);

        $data = $request->validate(['points' => ['required', 'integer', 'min:0']], [
            'points.required' => 'Jumlah poin wajib diisi.',
            'points.integer' => 'Jumlah poin harus berupa angka.',
            'points.min' => 'Jumlah poin tidak boleh negatif.',
        ]);

        try {
            $service->apply($enrollment, (int) $data['points']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['points' => $e->getMessage()]);
        }

        $enrollment->refresh();

        return redirect()->route('student.checkout', $enrollment)->with(
            'status',
            $enrollment->points_used > 0
                ? $enrollment->points_used.' poin dipakai sebagai diskon.'
                : 'Diskon poin dilepas.',
        );
    }
}
