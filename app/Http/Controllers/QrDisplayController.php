<?php

namespace App\Http\Controllers;

use App\Support\AttendanceQr;
use Illuminate\Http\Request;

class QrDisplayController extends Controller
{
    public function page(Request $request)
    {
        abort_unless($this->authorized($request), 403, 'Kunci akses salah.');

        return view('qr-display');
    }

    public function token(Request $request)
    {
        abort_unless($this->authorized($request), 403);

        return response()
            ->json([
                'payload'    => 'ABSEN:'.AttendanceQr::make(),
                'expires_in' => AttendanceQr::secondsLeft(),
                'ttl'        => AttendanceQr::ttl(),
            ])
            ->header('Cache-Control', 'no-store');
    }

    private function authorized(Request $request): bool
    {
        $expected = (string) config('attendance.qr_display_key');

        return $expected !== ''
            && hash_equals($expected, (string) $request->query('key', ''));
    }
}